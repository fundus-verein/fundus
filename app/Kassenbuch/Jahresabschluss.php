<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Einrichtung\Betriebsphase;
use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigabeantraege;
use App\Freigaben\Freigaben;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Recht;
use App\Zugang\Rechtspruefung;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Abschluss des Geschäftsjahres (Fachkonzept 10.8, 10.14; 6.12.2026).
 *
 * Ablauf: offen → in Prüfung (Kassenprüfung beginnt; Buchungen bleiben möglich, etwa Korrekturen aus der Prüfung)
 * → abgeschlossen. Zurück von „in Prüfung“ nach „offen“ geht, solange kein Abschluss beantragt ist. Abgeschlossen ist
 * endgültig; Fehler danach korrigiert eine Vorjahreskorrektur im Folgejahr (10.8, I12).
 *
 * Beim Abschluss werden alle noch erfassten Buchungen des Jahres festgeschrieben (I19); fehlt einer der gültige
 * Beleg (I18), bricht der Abschluss ab und nennt die Buchungen. Kontoumsätze des Jahres ohne Buchung verhindern ihn
 * ebenfalls. Der Anfangsbestand des Folgejahres ergibt sich aus den Buchungen, er wird nicht erfasst.
 *
 * Vier-Augen: Ist die Freigabe `freigabe.jahresabschluss` an, beantragt eine Person, eine andere setzt um oder lehnt
 * mit Grund ab (I63). Ist sie aus, gilt der Abschluss sofort und steht in der Nachkontrolle (I64).
 */
final class Jahresabschluss
{
    public const string SOFORT = 'abgeschlossen';

    public const string BEANTRAGT = 'beantragt';

    private const string TABELLE = 'geschaeftsjahr_aenderung';

    public function __construct(
        private readonly Freigaben $freigaben,
        private readonly Freigabeantraege $antraege,
        private readonly Betriebsphase $betriebsphase,
    ) {}

    /** Prüfen und abschließen erst nach dem letzten Tag des Jahres (10.8; Audit 22.12.2026, N8); null, wenn es vorbei ist */
    public static function zuFrueh(string $letzterTag): ?string
    {
        return now()->toDateString() > $letzterTag ? null : 'Das Jahr endet erst am '.Anzeige::datum($letzterTag).'.';
    }

    /** offen → in Prüfung */
    public function pruefungBeginnen(int $geschaeftsjahrId): void
    {
        $this->mussDuerfen();
        DB::transaction(function () use ($geschaeftsjahrId): void {
            $jahr = $this->jahr($geschaeftsjahrId);
            if ($jahr->status !== 'offen') {
                throw new \DomainException("Geschäftsjahr {$jahr->bezeichnung} ist nicht offen.");
            }
            if (($zuFrueh = self::zuFrueh((string) $jahr->ende)) !== null) {
                throw new \DomainException($zuFrueh);
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, "Geschäftsjahr {$jahr->bezeichnung} zur Prüfung geben");
            DB::update("update geschaeftsjahr set status = 'in Prüfung' where id = ?", [$geschaeftsjahrId]);
        });
    }

    /** in Prüfung → offen, z. B. wenn die Prüfung noch Nacharbeit verlangt */
    public function wiederOeffnen(int $geschaeftsjahrId, string $grund): void
    {
        $this->mussDuerfen();
        if (trim($grund) === '') {
            throw new \DomainException('Bitte kurz begründen, warum das Jahr wieder offen sein soll.');
        }
        DB::transaction(function () use ($geschaeftsjahrId, $grund): void {
            $jahr = $this->jahr($geschaeftsjahrId);
            if ($jahr->status !== 'in Prüfung') {
                throw new \DomainException("Geschäftsjahr {$jahr->bezeichnung} ist nicht in Prüfung.");
            }
            if ($this->offenerAntrag($geschaeftsjahrId) !== null) {
                throw new \DomainException('Für dieses Jahr ist der Abschluss beantragt. Erst den Antrag zurückziehen oder ablehnen.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, "Geschäftsjahr {$jahr->bezeichnung} wieder öffnen", kommentar: trim($grund));
            DB::update("update geschaeftsjahr set status = 'offen' where id = ?", [$geschaeftsjahrId]);
        });
    }

    /**
     * Was einem Abschluss im Weg steht (Hindernisse) und was man vorher ansehen sollte (Hinweise).
     *
     * @return array{hindernisse: list<string>, hinweise: list<string>}
     */
    public function vorbedingungen(int $geschaeftsjahrId): array
    {
        $jahr = $this->jahr($geschaeftsjahrId, sperren: false);
        $hindernisse = [];
        $hinweise = [];
        if (($zuFrueh = self::zuFrueh((string) $jahr->ende)) !== null) {
            $hindernisse[] = $zuFrueh;
        }
        if ($jahr->status !== 'in Prüfung') {
            $hindernisse[] = 'Das Jahr ist nicht „in Prüfung“. Erst „Zur Prüfung geben“.';
        }
        $ungebucht = (int) DB::scalar(
            'select count(*) from kontoumsatz u
              where ?::daterange @> u.buchungstag and not exists (select 1 from buchung_kontoumsatz bk where bk.kontoumsatz_id = u.id)',
            [$jahr->zeitraum],
        );
        if ($ungebucht > 0) {
            $hindernisse[] = "{$ungebucht} Kontoumsätze des Jahres sind noch nicht gebucht.";
        }
        $erfasst = (int) DB::scalar("select count(*) from buchung where geschaeftsjahr_id = ? and status = 'erfasst'", [$geschaeftsjahrId]);
        if ($erfasst > 0) {
            $hinweise[] = "{$erfasst} Buchungen sind noch nicht festgeschrieben; der Abschluss schreibt sie fest (dafür braucht jede einen gültigen Beleg).";
        }
        $ohneAbgleich = DB::select(
            'select (select z.bezeichnung from geldkonto_zustand z where z.geldkonto_id = g.id order by lower(z.gueltig) desc limit 1) as bezeichnung
               from geldkonto g
              where exists (select 1 from kontoumsatz u where u.geldkonto_id = g.id and ?::daterange @> u.buchungstag)
                and not exists (select 1 from kontoabgleich a where a.geldkonto_id = g.id and a.stichtag = upper(?::daterange) - 1)
              order by 1',
            [$jahr->zeitraum, $jahr->zeitraum],
        );
        if ($ohneAbgleich !== []) {
            $hinweise[] = 'Ohne Kontoabgleich zum '.Anzeige::datum($jahr->ende).': '.implode(', ', array_map(fn (\stdClass $g): string => (string) $g->bezeichnung, $ohneAbgleich)).'.';
        }

        return ['hindernisse' => $hindernisse, 'hinweise' => $hinweise];
    }

    /**
     * Abschluss beantragen bzw., ohne Freigabe, gleich abschließen.
     *
     * @return string self::SOFORT oder self::BEANTRAGT
     */
    public function beantragen(int $userId, int $geschaeftsjahrId, string $begruendung): string
    {
        $this->mussDuerfen();
        if (trim($begruendung) === '') {
            throw new \DomainException('Bitte eine Grundlage angeben, z. B. „Kassenprüfung am … ohne Beanstandung“.');
        }
        $hindernisse = $this->vorbedingungen($geschaeftsjahrId)['hindernisse'];
        if ($hindernisse !== []) {
            throw new \DomainException(implode(' ', $hindernisse));
        }
        $inEinrichtung = $this->betriebsphase->inEinrichtung();
        $sofort = ! $this->freigaben->verlangt(Freigabeaktion::Jahresabschluss, now()->toDateString());

        DB::transaction(function () use ($userId, $geschaeftsjahrId, $begruendung, $sofort, $inEinrichtung): void {
            $jahr = $this->jahr($geschaeftsjahrId);
            if ($this->offenerAntrag($geschaeftsjahrId) !== null) {
                throw new \DomainException("Der Abschluss von {$jahr->bezeichnung} ist schon beantragt.");
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung,
                $sofort ? "Geschäftsjahr {$jahr->bezeichnung} abschließen" : "Abschluss von {$jahr->bezeichnung} beantragen", kommentar: trim($begruendung));
            $ergebnis = $sofort ? $this->abschliessen($jahr) : null;
            $this->antraege->anlegen(self::TABELLE, ['geschaeftsjahr_id' => $geschaeftsjahrId], $begruendung, $userId, $sofort, $inEinrichtung, $ergebnis);
        });

        return $sofort ? self::SOFORT : self::BEANTRAGT;
    }

    /** Die zweite Person schließt ab (I63). */
    public function umsetzen(int $userId, int $antragId): void
    {
        $this->mussDuerfen();
        DB::transaction(function () use ($userId, $antragId): void {
            $a = $this->antraege->offen(self::TABELLE, $antragId);
            $this->antraege->mussAnderePersonSein($a, $userId);
            $jahr = $this->jahr((int) $a->geschaeftsjahr_id);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, "Geschäftsjahr {$jahr->bezeichnung} abschließen (Freigabe)", kommentar: $a->begruendung);
            $this->antraege->umgesetzt(self::TABELLE, $antragId, $userId, $this->abschliessen($jahr));
        });
    }

    public function ablehnen(int $userId, int $antragId, string $grund): void
    {
        $this->mussDuerfen();
        $this->antraege->ablehnen(self::TABELLE, $userId, $antragId, $grund, 'Abschluss des Geschäftsjahres ablehnen');
    }

    public function zurueckziehen(int $userId, int $antragId): void
    {
        $this->antraege->zurueckziehen(self::TABELLE, $userId, $antragId, 'Abschluss des Geschäftsjahres zurückziehen');
    }

    /** Der offene Antrag eines Jahres oder null */
    public function offenerAntrag(int $geschaeftsjahrId): ?\stdClass
    {
        return DB::selectOne(
            'select a.id, a.begruendung, a.beantragt_von, a.beantragt_am, u.name as wer
               from geschaeftsjahr_aenderung a join users u on u.id = a.beantragt_von
              where a.geschaeftsjahr_id = ? and a.entschieden_am is null',
            [$geschaeftsjahrId],
        );
    }

    /** Offene Anträge, die diese Person entscheiden darf (Arbeitsliste) */
    public function zuEntscheiden(int $userId): int
    {
        return DB::table(self::TABELLE)->whereNull('entschieden_am')->where('beantragt_von', '<>', $userId)->count();
    }

    /** Festschreiben und Status setzen; gibt das Ergebnis als Text zurück. Läuft in der Transaktion des Aufrufers. */
    private function abschliessen(\stdClass $jahr): string
    {
        $ohneBeleg = [];
        $fest = 0;
        foreach (DB::table('buchung')->where('geschaeftsjahr_id', $jahr->id)->where('status', 'erfasst')->orderBy('id')->pluck('id') as $id) {
            try {
                // Je Buchung ein Sicherungspunkt: Weist die Datenbank eine ab (I18), sammeln wir sie und brechen danach ab
                $fest += DB::transaction(fn (): int => DB::table('buchung')->where('id', $id)
                    ->update(['status' => 'festgeschrieben', 'festgeschrieben_von' => auth()->id(), 'festgeschrieben_am' => now()]));
            } catch (QueryException) {
                $ohneBeleg[] = (int) $id;
            }
        }
        if ($ohneBeleg !== []) {
            throw new \DomainException('Diese Buchungen lassen sich nicht festschreiben, meist fehlt der Beleg: Nr. '.implode(', ', $ohneBeleg).'.');
        }
        DB::update("update geschaeftsjahr set status = 'abgeschlossen' where id = ?", [$jahr->id]);

        return $fest === 0 ? 'alle Buchungen waren festgeschrieben' : "{$fest} Buchungen festgeschrieben";
    }

    private function jahr(int $id, bool $sperren = true): \stdClass
    {
        return DB::selectOne(
            'select id, bezeichnung, status, zeitraum::text as zeitraum, (upper(zeitraum) - 1)::text as ende from geschaeftsjahr where id = ?'.($sperren ? ' for update' : ''),
            [$id],
        ) ?? throw new \DomainException("Geschäftsjahr {$id} gibt es nicht.");
    }

    private function mussDuerfen(): void
    {
        Rechtspruefung::verlangen(Recht::GeschaeftsjahrAbschliessen, 'Dafür fehlt das Recht „Geschäftsjahr abschließen“.');
    }
}
