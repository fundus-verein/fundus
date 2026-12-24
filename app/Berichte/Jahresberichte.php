<?php

declare(strict_types=1);

namespace App\Berichte;

use App\Berichte\Ki\MistralTextmodell;
use App\Berichte\Ki\OllamaTextmodell;
use App\Berichte\Ki\Textmodell;
use App\Dokumente\Eingang\KiAuftraege;
use App\Jobs\JahresberichtEntwurfSchreiben;
use App\Partner\Darstellung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;

/**
 * Jahresbericht des Vorstands (Tätigkeitsbericht, Fachkonzept 10.14): Text für Mitgliederversammlung und Finanzamt
 * (Prüfung der Gemeinnützigkeit), dazu die Kennzahlen des Jahres als Anhang.
 *
 * Der Vorstand schreibt den Text selbst oder lässt sich einen Entwurf von einer KI schreiben (23.11.2026; Entscheidung: wählbar,
 * Vorgabe Mistral). Der Entwurf steht neben dem Text und wird nur auf Knopfdruck übernommen (11.9: KI nur als
 * Vorschlag). Er entsteht im Hintergrund, weil ein Sprachmodell dafür Sekunden bis Minuten braucht.
 *
 * Fertig ist der Bericht, wenn er als Dokument abgelegt ist (Dokumentklasse „Jahresbericht“).
 */
final class Jahresberichte
{
    public const string AUS = 'aus';

    public const string LOKAL = 'lokal (Ollama)';

    public const string MISTRAL = 'Mistral (EU-Dienst)';

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Statistik $statistik,
        private readonly Steuerauswertung $steuer,
        private readonly Berichtsausgabe $ausgabe,
        private readonly KiAuftraege $auftraege,
    ) {}

    /**
     * Arbeitsstand eines Jahres, null wenn noch nichts gespeichert ist. Der Stand des KI-Entwurfs kommt vom jüngsten
     * Auftrag in ki_auftrag (dasselbe Muster wie bei Dokumenten): ki_status ist „angefordert“, solange der Auftrag
     * wartet oder läuft, sonst „fertig“ oder „fehler“.
     */
    public function stand(int $jahr): ?\stdClass
    {
        return DB::selectOne(
            "select j.*, a.id as ki_auftrag_id, a.fehler as ki_meldung, a.angefordert_am as ki_angefordert_am, a.beendet_am as ki_fertig_am,
                    case when a.status in ('wartet', 'laeuft') then 'angefordert' else a.status end as ki_status
               from jahresbericht j
               left join lateral (select * from ki_auftrag k where k.jahresbericht_id = j.id order by k.id desc limit 1) a on true
              where j.jahr = ?",
            [$jahr],
        );
    }

    public function speichern(int $jahr, string $text): void
    {
        DB::transaction(function () use ($jahr, $text): void {
            $vorhanden = $this->stand($jahr) !== null;
            Kontext::vorgang($vorhanden ? Aenderungsart::Fortschreibung : Aenderungsart::Ersterfassung, Quelle::Verwaltung,
                'Jahresbericht bearbeiten', bezug: "jahresbericht:{$jahr}");
            DB::table('jahresbericht')->upsert([['jahr' => $jahr, 'text' => trim($text)]], ['jahr'], ['text']);
        });
    }

    /** Welches Textmodell der Vereinsparameter am Stichtag wählt; null bei „aus“ */
    public function textmodell(string $stichtag): ?Textmodell
    {
        return match ((string) $this->parameter->wert('berichte.jahresbericht_ki', $stichtag)) {
            self::MISTRAL => app(MistralTextmodell::class),
            self::LOKAL => app(OllamaTextmodell::class),
            default => null,
        };
    }

    /**
     * Grund, warum es keinen KI-Entwurf gibt, oder null, wenn er angefordert werden kann.
     */
    public function kiNichtMoeglich(string $heute): ?string
    {
        $wahl = (string) $this->parameter->wert('berichte.jahresbericht_ki', $heute);
        $modell = $this->textmodell($heute);

        return match (true) {
            $modell === null => 'Der KI-Entwurf ist ausgeschaltet (Vereinsparameter „KI-Entwurf des Jahresberichts“).',
            ! $modell->eingerichtet() => $wahl === self::MISTRAL
                ? 'Für den KI-Entwurf fehlt der Schlüssel für Mistral (MISTRAL_API_KEY in der .env).'
                : 'Für den KI-Entwurf fehlt das lokale Sprachmodell (KI_URL in der .env).',
            default => null,
        };
    }

    /** Einen KI-Entwurf anfordern; der Hintergrund schreibt ihn (App\Jobs\JahresberichtEntwurfSchreiben). */
    public function kiAnfordern(int $jahr, string $heute): void
    {
        if (($grund = $this->kiNichtMoeglich($heute)) !== null) {
            throw new \DomainException($grund);
        }
        if ($this->stand($jahr)?->ki_status === 'angefordert') {
            throw new \DomainException('Der Entwurf wird schon geschrieben. Bitte einen Moment warten.');
        }
        DB::transaction(function () use ($jahr): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'KI-Entwurf des Jahresberichts anfordern', bezug: "jahresbericht:{$jahr}");
            DB::table('jahresbericht')->insertOrIgnore(['jahr' => $jahr]);
            $this->auftraege->anfordernFuerJahresbericht((int) DB::table('jahresbericht')->where('jahr', $jahr)->value('id'));
            JahresberichtEntwurfSchreiben::dispatch($jahr)->afterCommit();
        });
    }

    /**
     * Den Entwurf schreiben (im Hintergrund). Fehler landen als Meldung am Auftrag, nicht im Log mit Daten.
     */
    public function kiSchreiben(int $jahr, string $heute): void
    {
        $stand = $this->stand($jahr);
        if ($stand === null || $stand->ki_status !== 'angefordert') {
            return;
        }
        $auftrag = (int) $stand->ki_auftrag_id;
        $this->auftraege->beginnen($auftrag);
        $modell = $this->textmodell($heute);
        try {
            if ($modell === null || ! $modell->eingerichtet()) {
                throw new \RuntimeException($this->kiNichtMoeglich($heute) ?? 'Kein Sprachmodell eingerichtet.');
            }
            $anweisung = (string) $this->parameter->wert('berichte.jahresbericht_anweisung', $heute);
            $text = $modell->schreiben($anweisung, $this->kennzahlenText($jahr, $heute));
        } catch (\RuntimeException $e) {
            $this->auftraege->abschliessen($auftrag, 'fehler', $e->getMessage());

            return;
        }
        // Das Ergebnis steht am Jahresbericht (mit Änderungsprotokoll), der Auftragsstand in ki_auftrag
        DB::transaction(function () use ($jahr, $text, $modell, $auftrag): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::System, 'KI-Entwurf des Jahresberichts', bezug: "jahresbericht:{$jahr}");
            DB::table('jahresbericht')->where('jahr', $jahr)->update(['ki_entwurf' => $text, 'ki_verfahren' => $modell->verfahren()]);
            $this->auftraege->abschliessen($auftrag, 'fertig');
        });
    }

    /** Den KI-Entwurf als Text übernehmen (der bisherige Text steht weiter im Änderungsprotokoll). */
    public function entwurfUebernehmen(int $jahr): void
    {
        $stand = $this->stand($jahr);
        if ($stand === null || $stand->ki_status !== 'fertig') {
            throw new \DomainException('Es gibt keinen fertigen KI-Entwurf.');
        }
        DB::transaction(function () use ($jahr, $stand): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'KI-Entwurf in den Jahresbericht übernommen',
                bezug: "jahresbericht:{$jahr}", kommentar: 'Entwurf von '.$stand->ki_verfahren);
            DB::table('jahresbericht')->where('jahr', $jahr)->update(['text' => (string) $stand->ki_entwurf]);
        });
    }

    /**
     * Die Kennzahlen des Jahres als Anhang des Berichts: Mitglieder, Förderungen, Vereinsleben und, wenn es das
     * Geschäftsjahr gibt, die Finanzen in Summen.
     */
    public function kennzahlen(int $jahr, string $heute): Bericht
    {
        $jahre = [$jahr - 2, $jahr - 1, $jahr];
        $tabellen = [
            $this->statistik->mitgliederentwicklung($jahre, $heute),
            // Spenden in Summen (Fachkonzept 9, 16): für Mitgliederversammlung und Finanzamt, ohne Namen
            $this->statistik->spenden($jahre),
            $this->statistik->foerderungen($jahre),
            $this->statistik->foerderungenNachArt($jahr),
            $this->statistik->vereinsleben($jahre, $heute),
        ];
        $hinweise = [];
        $geschaeftsjahr = $this->geschaeftsjahr($jahr);
        if ($geschaeftsjahr !== null) {
            $finanzen = $this->steuer->bericht([$geschaeftsjahr]);
            $tabellen[] = $finanzen->tabellen[0];
            foreach ($finanzen->tabellen as $t) {
                if (str_starts_with($t->titel, 'Vermögensübersicht')) {
                    $tabellen[] = $t;
                }
            }
            $hinweise = array_values(array_filter($finanzen->hinweise, fn (string $h): bool => str_starts_with($h, 'Vorläufig')));
        }
        $tabellen[] = $this->veranstaltungen($jahr, $heute);
        $tabellen[] = $this->projekte($jahr);

        return new Bericht('jahresbericht', "Jahresbericht {$jahr}", (string) $jahr, $tabellen, $hinweise);
    }

    /**
     * Die Kennzahlen als Text für die KI. Nur Summen, Anzahlen und Bezeichnungen, keine Personendaten: Namen,
     * Anschriften und Bankdaten kommen in keiner dieser Tabellen vor.
     */
    public function kennzahlenText(int $jahr, string $heute): string
    {
        $bericht = $this->kennzahlen($jahr, $heute);
        $zeilen = ['Verein: '.(string) $this->parameter->wert('verein.name', $heute), "Berichtsjahr: {$jahr}", 'Stand: '.Darstellung::datum($heute), ''];
        foreach ($bericht->hinweise as $h) {
            $zeilen[] = 'Hinweis: '.$h;
        }
        foreach ($bericht->tabellen as $t) {
            $zeilen[] = '';
            $zeilen[] = '## '.$t->titel;
            $zeilen[] = implode(' | ', array_map(fn (array $s): string => $s[0] === '' ? 'Kennzahl' : $s[0], $t->spalten));
            foreach (array_keys($t->zeilen) as $z) {
                $zeilen[] = implode(' | ', array_map(fn (int $s): string => $t->anzeigen($z, $s), array_keys($t->spalten)));
            }
            if ($t->leer()) {
                $zeilen[] = '(keine Einträge)';
            }
            if ($t->hinweis !== null) {
                $zeilen[] = 'Erläuterung: '.$t->hinweis;
            }
        }

        return implode("\n", $zeilen);
    }

    /** Der Bericht mit Text und Kennzahlen als PDF */
    public function pdf(int $jahr, string $heute): string
    {
        return $this->ausgabe->pdf($this->kennzahlen($jahr, $heute), $heute, $this->text($jahr));
    }

    /** Als Dokument ablegen; ab dann liegt diese Fassung unverändert vor (3.8 Regel 6). */
    public function ablegen(int $jahr, string $heute): int
    {
        if (trim($this->text($jahr)) === '') {
            throw new \DomainException('Bitte zuerst den Text des Jahresberichts schreiben oder einen KI-Entwurf übernehmen.');
        }
        $bericht = $this->kennzahlen($jahr, $heute);

        return $this->ausgabe->ablegen($bericht, $this->ausgabe->pdf($bericht, $heute, $this->text($jahr)), 'jahresbericht', $heute);
    }

    /** Darf die Person den Jahresbericht des Jahres sehen (Prüfungszeitraum, I62)? */
    public static function jahrErlaubt(int $userId, int $jahr, string $heute): bool
    {
        return app(Pruefzeitraum::class)->erlaubt($userId, Recht::JahresberichtErstellen, "{$jahr}-01-01", ($jahr + 1).'-01-01', $heute);
    }

    private function text(int $jahr): string
    {
        return (string) ($this->stand($jahr)->text ?? '');
    }

    /** Geschäftsjahr, das im Kalenderjahr beginnt */
    private function geschaeftsjahr(int $jahr): ?\stdClass
    {
        return DB::selectOne(
            'select id, bezeichnung, lower(zeitraum)::text as beginn, (upper(zeitraum) - 1)::text as ende, upper(zeitraum)::text as bis
               from geschaeftsjahr where extract(year from lower(zeitraum)) = ?',
            [$jahr],
        );
    }

    /** Veranstaltungen des Jahres: Bezeichnung, Art, Tag, angemeldete Personen (ohne Namen, ohne Verantwortliche) */
    private function veranstaltungen(int $jahr, string $heute): Tabelle
    {
        $bis = Statistik::stichtag($jahr, $heute);
        $arten = ['fest' => 'Fest', 'benefiz' => 'Benefiz', 'infoabend' => 'Infoabend', 'arbeitseinsatz' => 'Arbeitseinsatz', 'sonstiges' => 'Sonstiges'];
        $zeilen = DB::select(
            "select v.bezeichnung, v.art, v.beginn::date::text as tag, coalesce((
                    select sum(e.personen) from veranstaltung_anmeldung a
                      join lateral (select status, personen from veranstaltung_anmeldung_ereignis
                                     where anmeldung_id = a.id order by id desc limit 1) e on true
                     where a.veranstaltung_id = v.id and e.status in ('angemeldet', 'teilgenommen')), 0) as anmeldungen
               from veranstaltung v
              where not v.abgesagt and v.beginn::date between ?::date and ?::date
              order by v.beginn",
            ["{$jahr}-01-01", $bis],
        );

        return new Tabelle("Veranstaltungen {$jahr}",
            [['Veranstaltung', Tabelle::TEXT], ['Art', Tabelle::TEXT], ['Tag', Tabelle::TEXT], ['Angemeldete Personen', Tabelle::ANZAHL]],
            array_map(fn (\stdClass $z): array => [(string) $z->bezeichnung, $arten[$z->art] ?? (string) $z->art, Darstellung::datum($z->tag), (int) $z->anmeldungen], $zeilen));
    }

    /** Projekte mit Einnahmen und Ausgaben im Jahr (10.11) */
    private function projekte(int $jahr): Tabelle
    {
        $zeilen = DB::select(
            "select coalesce(pz.bezeichnung, 'Projekt '||z.projekt_id) as projekt,
                    coalesce(sum(z.betrag) filter (where (case when b.buchungsart = 'Storno' then -z.betrag else z.betrag end) > 0), 0)::text as einnahmen,
                    coalesce(sum(z.betrag) filter (where (case when b.buchungsart = 'Storno' then -z.betrag else z.betrag end) < 0), 0)::text as ausgaben,
                    sum(z.betrag)::text as ergebnis
               from buchung_zeile z
               join buchung b on b.id = z.buchung_id
               left join projekt_zustand pz on pz.projekt_id = z.projekt_id and pz.gueltig @> b.buchungsdatum
              where z.projekt_id is not null and extract(year from b.buchungsdatum) = ?
              group by 1 order by 1",
            [$jahr],
        );

        return new Tabelle("Projekte {$jahr}",
            [['Projekt', Tabelle::TEXT], ['Einnahmen', Tabelle::EURO], ['Ausgaben', Tabelle::EURO], ['Ergebnis', Tabelle::EURO]],
            array_map(fn (\stdClass $z): array => [(string) $z->projekt, (string) $z->einnahmen, (string) $z->ausgaben, (string) $z->ergebnis], $zeilen));
    }
}
