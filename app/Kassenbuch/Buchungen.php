<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Protokoll\FruehereTabellennamen;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use App\Zugang\Rechtspruefung;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Buchungen: was ein oder mehrere Kontoumsätze fachlich bedeuten (Fachkonzept 10.3 bis 10.5).
 *
 * Bis zum Festschreiben ist eine Buchung frei bearbeitbar: Zeilen ersetzen, Beträge
 * verschieben, Kategorie und Sphäre je Zeile wählen, die Buchung verwerfen (10.5). Was dabei
 * immer stimmen muss (Summen I15, Sphären I17, Geschäftsjahr I12), prüft die Datenbank beim
 * COMMIT; ein Verstoß kommt als QueryException mit lesbarer Meldung zurück.
 *
 * Festgeschrieben wird nur mit Beleg (I18, App\Kassenbuch\Belege); danach ist die Buchung
 * unveränderlich (I19). Ein Fehler wird dann per Storno aufgehoben und neu gebucht (10.8).
 */
final class Buchungen
{
    public function __construct(
        private readonly Geschaeftsjahre $jahre,
        private readonly Buchungskategorien $kategorien,
        private readonly Aufteilungsschluessel $schluessel,
    ) {}

    /**
     * Buchung erfassen.
     *
     * @param  list<int>  $kontoumsaetze  IDs der Umsätze, die diese Buchung erklärt (keine bei Verrechnung)
     * @param  list<Buchungszeile>  $zeilen  keine bei Geldtransfer
     * @param  int|null  $vorjahreskorrekturVon  Buchung aus einem Vorjahr, die hiermit berichtigt wird (10.8)
     * @param  string|null  $nacherfasstBelegnummer  Belegnummer aus der Excel-Tabelle der Übergangszeit (Nacherfassung, 10.8)
     * @return int die ID der Buchung
     */
    public function erfassen(
        Buchungsart $art,
        string $buchungsdatum,
        string $buchungstext,
        array $kontoumsaetze,
        array $zeilen,
        ?int $vorjahreskorrekturVon = null,
        ?string $kommentar = null,
        ?string $nacherfasstBelegnummer = null,
    ): int {
        $jahr = $this->jahre->zumDatum($buchungsdatum)
            ?? throw new \DomainException("Für den {$buchungsdatum} gibt es kein Geschäftsjahr.");

        return DB::transaction(function () use ($art, $buchungsdatum, $buchungstext, $kontoumsaetze, $zeilen, $vorjahreskorrekturVon, $kommentar, $jahr, $nacherfasstBelegnummer): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Buchung erfassen', kommentar: $kommentar);

            $id = (int) DB::table('buchung')->insertGetId([
                'geschaeftsjahr_id' => $jahr->id,
                'buchungsdatum' => $buchungsdatum,
                'buchungsart' => $art->value,
                'buchungstext' => trim($buchungstext),
                'vorjahreskorrektur_von' => $vorjahreskorrekturVon,
                'nacherfasst_belegnummer' => $nacherfasstBelegnummer,
            ]);
            foreach (array_unique($kontoumsaetze) as $umsatz) {
                DB::table('buchung_kontoumsatz')->insert(['buchung_id' => $id, 'kontoumsatz_id' => $umsatz]);
            }
            $this->zeilenAnlegen($id, $zeilen);
            Kassenbuchregeln::jetztPruefen();

            return $id;
        });
    }

    /**
     * Alle Zeilen einer noch nicht festgeschriebenen Buchung ersetzen, z. B. wenn die Kasse den
     * Vorschlag ändert. Alter und neuer Stand stehen im Änderungsprotokoll; ein Kommentar ist
     * möglich, aber keine Pflicht (10.5).
     *
     * @param  list<Buchungszeile>  $zeilen
     */
    public function zeilenErsetzen(int $buchungId, array $zeilen, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($buchungId, $zeilen, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Buchungszeilen ändern', kommentar: $kommentar);
            $this->vorhanden($buchungId);

            DB::table('buchung_zeile')->where('buchung_id', $buchungId)->delete();
            $this->zeilenAnlegen($buchungId, $zeilen);
            Kassenbuchregeln::jetztPruefen();
        });
    }

    /**
     * Eine noch nicht festgeschriebene Buchung verwerfen. Ihre Umsätze stehen danach wieder auf
     * der Klärungsliste. Eine Begründung ist Pflicht (G10), der alte Stand bleibt im Protokoll.
     *
     * Vor dem Festschreiben ist das zulässig (GoBD: unveränderlich erst ab Festschreibung, 10.8),
     * weil das Änderungsprotokoll jede gelöschte Zeile mit Begründung festhält.
     *
     * @return list<int> die Umsätze, die wieder offen sind (zum Neubuchen, „Korrigieren“)
     */
    public function verwerfen(int $buchungId, string $begruendung): array
    {
        return $this->verwerfenAlle([$buchungId], $begruendung);
    }

    /**
     * Mehrere noch nicht festgeschriebene Buchungen in einem Vorgang verwerfen: alle oder keine.
     * Ist eine davon festgeschrieben, bleibt alles, wie es ist; sie wird storniert (10.8).
     *
     * @param  list<int>  $buchungIds
     * @return list<int> die Umsätze, die wieder offen sind
     */
    public function verwerfenAlle(array $buchungIds, string $begruendung): array
    {
        if (trim($begruendung) === '') {
            throw new \InvalidArgumentException('Verwerfen braucht eine Begründung.');
        }

        return DB::transaction(function () use ($buchungIds, $begruendung): array {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Buchung verwerfen', kommentar: $begruendung);
            foreach ($buchungIds as $id) {
                $this->vorhanden($id);
            }
            // Vorab prüfen, damit die Meldung die Nummern nennt (die Datenbank sperrt ohnehin, I19)
            $fest = DB::table('buchung')->whereIn('id', $buchungIds)->where('status', 'festgeschrieben')->orderBy('id')->pluck('id')->all();
            if ($fest !== []) {
                throw new \DomainException('Festgeschrieben und darum nicht verwerfbar: Nr. '.implode(', ', $fest).'. Eine festgeschriebene Buchung wird storniert.');
            }

            $umsaetze = DB::table('buchung_kontoumsatz')->whereIn('buchung_id', $buchungIds)
                ->orderBy('kontoumsatz_id')->pluck('kontoumsatz_id')->map(fn (mixed $id): int => (int) $id)->all();

            // einzeln löschen statt ON DELETE CASCADE, damit jede Zeile im Protokoll steht. Die
            // Belege bleiben (I20) und stehen danach wieder auf der Liste der unverknüpften.
            DB::table('belegverknuepfung')->whereIn('buchung_id', $buchungIds)->delete();
            // Angehängte Dokumente (11.7) bleiben im DMS, nur ihr Bezug zur Buchung entfällt
            DB::table('dokument_bezug')->whereIn('buchung_id', $buchungIds)->delete();
            DB::table('spende_verrechnung')->whereIn('buchung_id', $buchungIds)->delete();
            DB::table('buchung_zeile')->whereIn('buchung_id', $buchungIds)->delete();
            DB::table('buchung_kontoumsatz')->whereIn('buchung_id', $buchungIds)->delete();
            DB::table('buchung')->whereIn('id', $buchungIds)->delete();
            Kassenbuchregeln::jetztPruefen();

            return array_values(array_unique($umsaetze));
        });
    }

    /**
     * Festschreiben (10.8): Danach ist die Buchung unveränderlich, Korrektur nur noch per Storno
     * (I19). Ohne gültigen Beleg weist die Datenbank das ab (I18).
     *
     * @param  list<int>  $buchungIds  mehrere auf einmal, z. B. alle eines Monats; alle oder keine
     * @return int wie viele festgeschrieben wurden (schon festgeschriebene zählen nicht)
     */
    public function festschreiben(array $buchungIds): int
    {
        Rechtspruefung::verlangen(Recht::KassenbuchBuchen, 'Dafür fehlt das Recht „Kassenbuch buchen“.');
        $benutzer = Auth::id() ?? throw new \LogicException('Festschreiben kann nur eine angemeldete Person.');

        return DB::transaction(function () use ($buchungIds, $benutzer): int {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Buchungen festschreiben');

            return DB::table('buchung')
                ->whereIn('id', array_values(array_unique($buchungIds)))
                ->where('status', 'erfasst')
                ->update(['status' => 'festgeschrieben', 'festgeschrieben_von' => $benutzer, 'festgeschrieben_am' => now()]);
        });
    }

    /**
     * Automatisch festschreiben am letzten Tag der Frist (10.8, I50; 30.11.2026, Vereinsparameter
     * kassenbuch.festschreibung_automatisch, Vorgabe aus). Der Zeitplan ruft das jeden Abend auf (routes/console.php):
     * Was bis dahin niemand festgeschrieben hat, wird es jetzt, damit die Aufzeichnungen zeitgerecht bleiben (GoBD).
     *
     * Jede Buchung für sich: Weist die Datenbank eine ab, etwa ohne gültigen Beleg (I18), bleiben die anderen
     * festgeschrieben und sie selbst steht weiter unter „Festschreibung überfällig“. Ohne Person (festgeschrieben_von
     * leer); wer und wann steht im Änderungsprotokoll mit Quelle „System“.
     *
     * @return array{festgeschrieben: int, abgewiesen: list<int>}
     */
    public function festschreibenNachFrist(string $heute): array
    {
        if (! (bool) app(Vereinsparameter::class)->wert('kassenbuch.festschreibung_automatisch', $heute)) {
            return ['festgeschrieben' => 0, 'abgewiesen' => []];
        }
        // Frist läuft heute ab oder ist schon abgelaufen (Buchungen aus der Zeit, als die Automatik aus war)
        $morgen = date('Y-m-d', (int) strtotime($heute.' +1 day'));
        $fest = 0;
        $abgewiesen = [];
        foreach (app(Festschreibungsfrist::class)->ueberfaellig($morgen) as $id) {
            try {
                $fest += DB::transaction(function () use ($id): int {
                    Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::System, 'Buchung automatisch festschreiben (Frist)');

                    return DB::table('buchung')->where('id', $id)->where('status', 'erfasst')
                        ->update(['status' => 'festgeschrieben', 'festgeschrieben_von' => null, 'festgeschrieben_am' => now()]);
                });
            } catch (QueryException) {
                $abgewiesen[] = $id;
            }
        }

        return ['festgeschrieben' => $fest, 'abgewiesen' => $abgewiesen];
    }

    /**
     * „Informationen zur Buchung“ ändern (10.7, 24.11.2026): eine Erläuterung, z. B. warum ein Beleg doppelt
     * anhängt. Eine Notiz, kein Buchungsinhalt: ohne Begründung, auch an einer festgeschriebenen oder stornierten
     * Buchung und im abgeschlossenen Geschäftsjahr. Buchungstext, Zeilen und Belege bleiben gesperrt (I19); das prüft
     * buchung_schuetzen, das nur diese eine Spalte durchlässt. Jeder Stand steht im Änderungsprotokoll.
     */
    public function beschreiben(int $buchungId, ?string $beschreibung): void
    {
        DB::transaction(function () use ($buchungId, $beschreibung): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Informationen zur Buchung ändern');
            $alt = DB::table('buchung')->where('id', $buchungId)->lockForUpdate()->first(['beschreibung'])
                ?? throw new \DomainException("Buchung {$buchungId} gibt es nicht.");
            $neu = trim((string) $beschreibung);
            $neu = $neu === '' ? null : $neu;
            if ($neu !== $alt->beschreibung) {
                DB::table('buchung')->where('id', $buchungId)->update(['beschreibung' => $neu]);
            }
        });
    }

    /**
     * Storno (10.8): hebt eine festgeschriebene Buchung durch eine Gegenbuchung auf. Das Storno
     * hat ihre Zeilen mit umgekehrtem Vorzeichen, verweist auf sie, übernimmt ihre Belege und
     * wird sofort festgeschrieben. Ihre Kontoumsätze stehen danach wieder auf der Klärungsliste
     * und werden neu gebucht (I16).
     *
     * @param  string  $buchungsdatum  Tag des Stornos, in der Regel heute; nicht vor der ursprünglichen Buchung
     * @return int die ID der Storno-Buchung
     */
    public function stornieren(int $buchungId, string $buchungsdatum, string $begruendung): int
    {
        Rechtspruefung::verlangen(Recht::KassenbuchBuchen, 'Dafür fehlt das Recht „Kassenbuch buchen“.');
        if (trim($begruendung) === '') {
            throw new \InvalidArgumentException('Ein Storno braucht eine Begründung.');
        }
        $benutzer = Auth::id() ?? throw new \LogicException('Stornieren kann nur eine angemeldete Person.');
        $jahr = $this->jahre->zumDatum($buchungsdatum)
            ?? throw new \DomainException("Für den {$buchungsdatum} gibt es kein Geschäftsjahr.");

        return DB::transaction(function () use ($buchungId, $buchungsdatum, $begruendung, $benutzer, $jahr): int {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Buchung stornieren', kommentar: $begruendung);

            $original = DB::table('buchung')->where('id', $buchungId)->lockForUpdate()->first();
            if (! $original instanceof \stdClass) {
                throw new \DomainException("Buchung {$buchungId} gibt es nicht.");
            }
            if ($original->status !== 'festgeschrieben') {
                throw new \DomainException('Eine noch nicht festgeschriebene Buchung wird verworfen oder geändert, nicht storniert.');
            }
            if ($original->buchungsart === Buchungsart::Storno->value) {
                throw new \DomainException('Ein Storno wird nicht storniert; die Buchung lässt sich neu buchen.');
            }
            if (DB::table('buchung')->where('storno_von', $buchungId)->exists()) {
                throw new \DomainException("Buchung {$buchungId} ist schon storniert.");
            }

            $id = (int) DB::table('buchung')->insertGetId([
                'geschaeftsjahr_id' => $jahr->id,
                'buchungsdatum' => $buchungsdatum,
                'buchungsart' => Buchungsart::Storno->value,
                'buchungstext' => "Storno zu Nr. {$buchungId}: ".trim($begruendung),
                'storno_von' => $buchungId,
            ]);
            foreach (DB::table('buchung_zeile')->where('buchung_id', $buchungId)->orderBy('id')->get() as $zeile) {
                DB::table('buchung_zeile')->insert([
                    'buchung_id' => $id,
                    'betrag' => Betrag::euro(-Betrag::cent((string) $zeile->betrag)),
                    'buchungskategorie_id' => $zeile->buchungskategorie_id,
                    'sphaere' => $zeile->sphaere,
                    'aufteilungsschluessel_id' => $zeile->aufteilungsschluessel_id,
                    'partner_id' => $zeile->partner_id,
                    'text' => $zeile->text,
                    // Das Storno hebt die Buchung auch in der Projektabrechnung auf (10.11)
                    'projekt_id' => $zeile->projekt_id,
                ]);
            }
            // Die Belege der ursprünglichen Buchung belegen auch ihr Storno (I18)
            foreach (DB::table('belegverknuepfung')->where('buchung_id', $buchungId)->pluck('beleg_id') as $beleg) {
                DB::table('belegverknuepfung')->insert(['beleg_id' => $beleg, 'buchung_id' => $id, 'verknuepft_von' => $benutzer]);
            }
            DB::table('buchung')->where('id', $id)
                ->update(['status' => 'festgeschrieben', 'festgeschrieben_von' => $benutzer, 'festgeschrieben_am' => now()]);
            Kassenbuchregeln::jetztPruefen();

            return $id;
        });
    }

    /**
     * Vorschlag für die Zeilen zu einem Betrag (10.5): Die Kategorie schlägt am Stichtag
     * entweder eine Sphäre vor (eine Zeile) oder einen Aufteilungsschlüssel (eine Zeile je
     * Sphäre, auf den Cent verteilt). Nur ein Vorschlag; die Kasse kann alles ändern.
     *
     * @return list<Buchungszeile>
     */
    public function vorschlag(int $kategorieId, string $betrag, string $stichtag, ?string $text = null): array
    {
        $kategorie = $this->kategorien->am($kategorieId, $stichtag)
            ?? throw new \DomainException("Die Kategorie gilt am {$stichtag} nicht.");

        if ($kategorie->standard_sphaere !== null) {
            return [new Buchungszeile($betrag, $kategorieId, Sphaere::from($kategorie->standard_sphaere), text: $text)];
        }

        $schluesselId = (int) $kategorie->standard_aufteilungsschluessel_id;
        $zeilen = [];
        foreach (Betrag::verteilen($betrag, $this->schluessel->anteileAm($schluesselId, $stichtag)) as $sphaere => $teil) {
            if (Betrag::cent($teil) !== 0) {   // bei sehr kleinen Beträgen kann ein Anteil 0 Cent sein
                $zeilen[] = new Buchungszeile($teil, $kategorieId, Sphaere::from($sphaere), $schluesselId, text: $text);
            }
        }

        return $zeilen;
    }

    /**
     * Eine Buchung mit ihren Umsätzen und Zeilen, zum Anzeigen.
     *
     * @return array{buchung: \stdClass, kontoumsaetze: list<\stdClass>, zeilen: list<\stdClass>, storniert_durch: int|null}|null
     */
    public function auskunft(int $buchungId): ?array
    {
        $buchung = DB::table('buchung')->where('id', $buchungId)->first();
        if ($buchung === null) {
            return null;
        }

        return [
            'buchung' => $buchung,
            'kontoumsaetze' => array_values(DB::table('kontoumsatz as u')
                ->join('buchung_kontoumsatz as bk', 'bk.kontoumsatz_id', '=', 'u.id')
                ->where('bk.buchung_id', $buchungId)
                ->orderBy('u.buchungstag')->orderBy('u.id')
                ->select('u.*')->get()->all()),
            'zeilen' => array_values(DB::table('buchung_zeile')->where('buchung_id', $buchungId)->orderBy('id')->get()->all()),
            'storniert_durch' => ($s = DB::table('buchung')->where('storno_von', $buchungId)->value('id')) === null ? null : (int) $s,
        ];
    }

    /**
     * Was an einer Buchung wann geschah, aus dem Änderungsprotokoll (Fachkonzept 5.3, 10.8; 23.11.2026):
     * ein Eintrag je fachlichem Vorgang (Transaktion und Name des Vorgangs), neueste zuerst. Dazu gehören die Buchung selbst, ihre
     * Zeilen, Umsätze, Beleg-Verknüpfungen und Anlagen sowie ein Storno, das auf sie verweist.
     *
     * Die Zeilen der verbundenen Tabellen findet die Abfrage über ihre Spalte buchung_id im gespeicherten
     * Stand; der Index (tabelle, datensatz) grenzt dabei auf die Tabelle ein.
     *
     * @return list<\stdClass> je Eintrag zeitpunkt, vorgang, aenderungsart, kommentar, wer (Name des Kontos)
     */
    public function verlauf(int $buchungId): array
    {
        $id = (string) $buchungId;

        return array_values(DB::table('aenderungsprotokoll as p')
            ->leftJoin('users as u', 'u.id', '=', 'p.benutzer_id')
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->where('p.tabelle', 'buchung')->where('p.datensatz', $id))
                ->orWhere(fn ($q) => $q->where('p.tabelle', 'buchung')->whereRaw("p.neu->>'storno_von' = ?", [$id]))
                ->orWhere(fn ($q) => $q->whereIn('p.tabelle', FruehereTabellennamen::mit('buchung_zeile', 'buchung_kontoumsatz', 'belegverknuepfung', 'dokument_bezug'))
                    ->whereRaw("coalesce(p.neu, p.alt)->>'buchung_id' = ?", [$id])))
            // Ein Dienst kann mehrere Vorgänge in einer Transaktion ausführen (Beleg hochladen = anlegen + verknüpfen)
            ->groupBy('p.transaktion', 'p.vorgang')
            ->orderByRaw('min(p.lfd_nr) desc')
            ->selectRaw("min(p.zeitpunkt)::text as zeitpunkt, p.vorgang, min(p.aenderungsart) as aenderungsart,
                string_agg(distinct p.kommentar, '; ') as kommentar, min(u.name) as wer")
            ->get()->all());
    }

    /** @param  list<Buchungszeile>  $zeilen */
    private function zeilenAnlegen(int $buchungId, array $zeilen): void
    {
        foreach ($zeilen as $zeile) {
            DB::table('buchung_zeile')->insert($zeile->alsZeile($buchungId));
        }
    }

    private function vorhanden(int $buchungId): void
    {
        if (! DB::table('buchung')->where('id', $buchungId)->exists()) {
            throw new \DomainException("Buchung {$buchungId} gibt es nicht.");
        }
    }
}
