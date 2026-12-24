<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Support\Suche\Suchmuster;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Belege (Fachkonzept 10.6): anlegen, mit Buchungen verknüpfen, Eigenbelege bestätigen, stornieren.
 *
 * Die Belegnummer vergibt das System, fortlaufend je Geschäftsjahr (I20). Sie entsteht in
 * derselben Transaktion wie der Beleg: Scheitert das Anlegen, ist auch die Nummer nicht verbraucht.
 *
 * Was nie verletzt werden darf (keine Löschung, Vier-Augen beim Eigenbeleg, Belege einer
 * festgeschriebenen Buchung bleiben), prüft die Datenbank (Migration create_belege).
 */
final class Belege
{
    public const EIGENBELEG = 'eigenbeleg';

    /**
     * Wie ein Beleg in Auswahllisten und Tooltips heißt, überall gleich (23.11.2026): „2026-0042 · Rechnung · Bäckerei Krause · 03.11.2026 · 84,50 € · Rechnung R-17 · Brötchen Sommerfest“,
     * zuletzt die Informationen zum Beleg. Fehlende
     * Angaben fallen weg. Als SQL, damit Listen es in einer Abfrage holen; erwartet die Aliase g (beleg) und
     * a (belegart). Der Betrag wie Anzeige::euro: to_char mit festen Zeichen, dann Punkt und Komma getauscht,
     * unabhängig von der Spracheinstellung der Datenbank.
     */
    public const ANZEIGE_SQL = "concat_ws(' · ', g.belegnummer, a.bezeichnung, nullif(btrim(g.aussteller), ''),
            to_char(g.belegdatum, 'DD.MM.YYYY'),
            translate(to_char(g.betrag, 'FM999,999,990.00'), ',.', '.,') || ' €',
            'Rechnung ' || nullif(btrim(g.rechnungsnummer), ''), nullif(btrim(g.beschreibung), ''))";

    /**
     * Belege suchen, über alle Angaben (23.11.2026): Nummer, Art,
     * Aussteller, Informationen zum Beleg, Rechnungsnummer, Datum (03.11.2026 oder 2026-11-03) und Betrag (84,50,
     * 1.234,50 oder 84.50). Jedes Wort der Eingabe muss irgendwo vorkommen, groß oder klein geschrieben: „krause 84“
     * findet die Rechnung der Bäckerei Krause über 84,50 €. Ohne Index: es sind wenige hundert Belege im Jahr.
     * Seit 6.12.2026 in der Suchsprache (App\Support\Suche\Suchmuster).
     *
     * @param  Builder|\Illuminate\Database\Eloquent\Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @param  literal-string  $tabelle  Name oder Alias der Tabelle beleg in der Abfrage
     */
    public static function suchen(Builder|\Illuminate\Database\Eloquent\Builder $query, string $suche, string $tabelle = 'g'): void
    {
        $t = $tabelle;
        $text = "concat_ws(' ', {$t}.belegnummer, (select a.bezeichnung from belegart a where a.schluessel = {$t}.belegart),
            {$t}.aussteller, {$t}.beschreibung, {$t}.rechnungsnummer, to_char({$t}.belegdatum, 'DD.MM.YYYY'), {$t}.belegdatum::text,
            translate(to_char({$t}.betrag, 'FM999,999,990.00'), ',.', '.,'), to_char({$t}.betrag, 'FM999999990.00'),
            translate(to_char({$t}.betrag, 'FM999999990.00'), '.', ','))";
        // Suchsprache (V14): jedes Wort irgendwo, Schreibweise egal, *, ?, Listen, -ohne
        Suchmuster::aus($suche)?->anwenden($query, $text);
    }

    public function __construct(
        private readonly Geschaeftsjahre $jahre,
        private readonly Dokumente $dokumente,
        private readonly Freigaben $freigaben,
        private readonly Eigenbelegdruck $druck,
    ) {}

    /**
     * Beleg zu einem Dokument, das schon im DMS liegt (z. B. eine Rechnung aus dem Posteingang),
     * oder nur mit physischem Ablageort (Papier im Ordner).
     *
     * @param  int  $geschaeftsjahrId  in welchem Jahr die Nummer vergeben wird, in der Regel das Jahr der Buchung
     * @param  string|null  $betrag  Dezimaltext mit Punkt, z. B. "84.50"
     * @param  string|null  $beschreibung  „Informationen zum Beleg“; leer = Dateiname des Dokuments (23.11.2026)
     * @return int die ID des Belegs
     */
    public function anlegen(
        int $geschaeftsjahrId,
        string $belegart,
        string $belegdatum,
        ?string $aussteller = null,
        ?string $betrag = null,
        ?int $dokumentId = null,
        ?string $ablageort = null,
        ?string $rechnungsnummer = null,
        ?string $iban = null,
        ?string $beschreibung = null,
        ?string $zahlungsreferenz = null,
    ): int {
        if ($belegart === self::EIGENBELEG) {
            throw new \DomainException('Einen Eigenbeleg legt eigenbelegAnlegen() an (Begründung und Bestätigung, 10.6).');
        }
        $this->artPruefen($belegart);

        return DB::transaction(function () use ($geschaeftsjahrId, $belegart, $belegdatum, $aussteller, $betrag, $dokumentId, $ablageort, $rechnungsnummer, $iban, $beschreibung, $zahlungsreferenz): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Beleg anlegen');
            if ($dokumentId !== null) {
                $this->dokumentPruefen($dokumentId);
            }

            return $this->eintragen($geschaeftsjahrId, [
                'belegart' => $belegart,
                'belegdatum' => $belegdatum,
                'aussteller' => self::leerZuNull($aussteller),
                'betrag' => $betrag,
                'dokument_id' => $dokumentId,
                'ablageort' => self::leerZuNull($ablageort),
                'rechnungsnummer' => self::leerZuNull($rechnungsnummer),
                'zahlungsreferenz' => self::leerZuNull($zahlungsreferenz),
                ...self::ibanWerte($iban),
                'beschreibung' => self::leerZuNull($beschreibung) ?? ($dokumentId === null ? null : self::dateiname($dokumentId)),
            ]);
        });
    }

    /**
     * Beleg mit einer neuen Datei: legt das Dokument im DMS ab (klassifiziert mit der Dokumentklasse,
     * die zur Belegart gehört) und den Beleg dazu, in einer Transaktion.
     *
     * @return int die ID des Belegs
     */
    public function mitDateiAnlegen(
        int $geschaeftsjahrId,
        string $belegart,
        string $belegdatum,
        string $pfad,
        string $dateiname,
        Eingangsweg $eingangsweg = Eingangsweg::Upload,
        ?string $aussteller = null,
        ?string $betrag = null,
        ?string $ablageort = null,
        ?string $rechnungsnummer = null,
        ?string $iban = null,
        ?string $beschreibung = null,
        ?string $zahlungsreferenz = null,
    ): int {
        $art = $this->artPruefen($belegart);
        if ($art->dokumentklasse === null) {
            throw new \DomainException("Zur Belegart „{$art->bezeichnung}“ gehört keine Datei.");
        }

        return DB::transaction(function () use ($geschaeftsjahrId, $belegart, $belegdatum, $pfad, $dateiname, $eingangsweg, $aussteller, $betrag, $ablageort, $art, $rechnungsnummer, $iban, $beschreibung, $zahlungsreferenz): int {
            $titel = trim($art->bezeichnung.' '.($aussteller ?? '').' '.Anzeige::datum($belegdatum));
            $dokumentId = $this->dokumente->ablegen($pfad, $dateiname, $titel, $eingangsweg, now()->toDateString(), $art->dokumentklasse);

            return $this->anlegen($geschaeftsjahrId, $belegart, $belegdatum, $aussteller, $betrag, $dokumentId, $ablageort, $rechnungsnummer, $iban, $beschreibung, $zahlungsreferenz);
        });
    }

    /**
     * Beleg zu einem Dokument, das schon in Fundus liegt, z. B. einer Rechnung aus dem Eingang oder einer ZIP-Datei
     * (10.6, 23.11.2026). Liegt es noch ohne Art im Eingang, bekommt es die Art der Belegart; ein schon eingeordnetes
     * Dokument behält seine. Ob die Person das Dokument sehen darf, prüft die Oberfläche bei der Auswahl.
     */
    public function ausDokumentAnlegen(
        int $geschaeftsjahrId,
        string $belegart,
        string $belegdatum,
        int $dokumentId,
        ?string $aussteller = null,
        ?string $betrag = null,
        ?string $ablageort = null,
        ?string $rechnungsnummer = null,
        ?string $iban = null,
        ?string $beschreibung = null,
        ?string $zahlungsreferenz = null,
    ): int {
        $art = $this->artPruefen($belegart);
        if ($art->dokumentklasse === null) {
            throw new \DomainException("Zur Belegart „{$art->bezeichnung}“ gehört keine Datei.");
        }

        return DB::transaction(function () use ($geschaeftsjahrId, $belegart, $belegdatum, $dokumentId, $aussteller, $betrag, $ablageort, $art, $rechnungsnummer, $iban, $beschreibung, $zahlungsreferenz): int {
            $dokument = DB::table('dokument')->where('id', $dokumentId)->lockForUpdate()->first();
            if ($dokument === null) {
                throw new \DomainException("Dokument {$dokumentId} gibt es nicht.");
            }
            if (DB::table('beleg')->where('dokument_id', $dokumentId)->whereNull('storniert_am')->exists()) {
                throw new \DomainException("Zu Dokument {$dokumentId} gibt es schon einen Beleg.");
            }
            if ($dokument->dokumentklasse === null) {
                $this->dokumente->klassifizieren($dokumentId, (string) $art->dokumentklasse);
            }

            return $this->anlegen($geschaeftsjahrId, $belegart, $belegdatum, $aussteller, $betrag, $dokumentId, $ablageort, $rechnungsnummer, $iban, $beschreibung, $zahlungsreferenz);
        });
    }

    /**
     * Eigenbeleg (10.6), wenn es keinen Fremdbeleg gibt, z. B. eine verlorene Quittung.
     *
     * Ob eine zweite Person bestätigen muss, entscheidet der Vereinsparameter freigabe.eigenbeleg
     * am Belegdatum. Ist die Freigabe aus, gilt der Eigenbeleg sofort, trägt aber das Kennzeichen
     * „ohne Zweitfreigabe“ für die Nachkontrolle (I64).
     *
     * Ohne Betrag (null) belegt der Eigenbeleg einen Vorgang ohne Geldfluss, z. B. den Ausgleich eines
     * irrtümlich erfassten Umsatzes durch einen Gegenumsatz (Summe 0, Fachkonzept 10.6). Die Datenbank
     * erlaubt einen Beleg ohne Betrag, aber nie einen über 0,00 € (beleg.betrag <> 0).
     *
     * Mit $buchungId wird der Eigenbeleg in derselben Transaktion dieser Buchung zugeordnet
     * (Buchungsansicht, 27.11.2026): Scheitert die Zuordnung, z. B. weil die Buchung
     * inzwischen festgeschrieben ist, gibt es auch keinen Eigenbeleg ohne Buchung.
     */
    public function eigenbelegAnlegen(
        int $geschaeftsjahrId,
        string $belegdatum,
        string $aussteller,
        ?string $betrag,
        string $begruendung,
        ?string $ablageort = null,
        ?string $beschreibung = null,
        ?int $buchungId = null,
    ): int {
        if (trim($begruendung) === '' || trim($aussteller) === '') {
            throw new \InvalidArgumentException('Ein Eigenbeleg braucht Aussteller und Begründung.');
        }
        $ohneZweitfreigabe = ! $this->freigaben->verlangt(Freigabeaktion::Eigenbeleg, $belegdatum);

        return DB::transaction(function () use ($geschaeftsjahrId, $belegdatum, $aussteller, $betrag, $begruendung, $ablageort, $ohneZweitfreigabe, $beschreibung, $buchungId): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Eigenbeleg anlegen', kommentar: $begruendung);

            $id = $this->eintragen($geschaeftsjahrId, [
                'belegart' => self::EIGENBELEG,
                'belegdatum' => $belegdatum,
                'aussteller' => trim($aussteller),
                'betrag' => $betrag,
                'ablageort' => self::leerZuNull($ablageort),
                'eigenbeleg_begruendung' => trim($begruendung),
                'ohne_zweitfreigabe' => $ohneZweitfreigabe,
                'beschreibung' => self::leerZuNull($beschreibung),
            ]);
            // Das Blatt zum Ablegen und Ausdrucken gleich dazu (10.6); scheitert der Satz, gibt es auch keinen Beleg
            $this->druck->ablegen($id, 'Eigenbeleg angelegt');
            if ($buchungId !== null) {
                $this->verknuepfen($id, $buchungId);
            }

            return $id;
        });
    }

    /** Zweite Person bestätigt einen Eigenbeleg (I63). Wer ihn angelegt hat, kann das nicht. */
    public function eigenbelegBestaetigen(int $belegId): void
    {
        $benutzer = Auth::id() ?? throw new \LogicException('Bestätigen kann nur eine angemeldete Person.');

        DB::transaction(function () use ($belegId, $benutzer): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Eigenbeleg bestätigen');
            $beleg = $this->sperren($belegId);
            if ($beleg->belegart !== self::EIGENBELEG || (bool) $beleg->ohne_zweitfreigabe) {
                throw new \DomainException("Beleg {$beleg->belegnummer} braucht keine Bestätigung.");
            }
            if ($beleg->bestaetigt_von !== null) {
                throw new \DomainException("Beleg {$beleg->belegnummer} ist schon bestätigt.");
            }
            if (! $this->freigaben->darfFreigeben((int) $beleg->angelegt_von, (int) $benutzer)) {
                throw new \DomainException('Einen Eigenbeleg bestätigt eine andere Person als die, die ihn angelegt hat.');
            }
            DB::table('beleg')->where('id', $belegId)->update(['bestaetigt_von' => $benutzer, 'bestaetigt_am' => now()]);
            // Neue Version des PDFs mit dem Bestätigungsvermerk; die alte bleibt (3.8 Regel 6)
            $this->druck->ablegen($belegId, 'Eigenbeleg bestätigt');
        });
    }

    /**
     * „Informationen zum Beleg“ ändern (10.6, 23.11.2026). Eine Notiz, kein Beleginhalt: ohne Begründung und
     * auch am Beleg einer festgeschriebenen Buchung (Entscheidung 23.11.2026); das Änderungsprotokoll hält jeden Stand
     * fest. Nur ein stornierter Beleg ändert sich nicht mehr (beleg_schuetzen).
     */
    public function beschreiben(int $belegId, ?string $beschreibung): void
    {
        DB::transaction(function () use ($belegId, $beschreibung): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Informationen zum Beleg ändern');
            $beleg = $this->sperren($belegId);
            $neu = self::leerZuNull($beschreibung);
            if ($neu !== $beleg->beschreibung) {
                DB::table('beleg')->where('id', $belegId)->update(['beschreibung' => $neu]);
            }
        });
    }

    /**
     * Angaben eines Belegs berichtigen (Datum, Aussteller, Betrag, Ablageort). Eine Korrektur
     * braucht eine Begründung (G10); an einer festgeschriebenen Buchung lässt die Datenbank nur
     * noch den Ablageort zu (I19).
     *
     * @param  array{belegdatum?: string, aussteller?: string|null, betrag?: string|null, ablageort?: string|null, rechnungsnummer?: string|null, zahlungsreferenz?: string|null, iban?: string|null}  $angaben
     */
    public function berichtigen(int $belegId, array $angaben, string $begruendung): void
    {
        if (trim($begruendung) === '') {
            throw new \InvalidArgumentException('Eine Korrektur braucht eine Begründung.');
        }
        $erlaubt = array_intersect_key($angaben, array_flip(['belegdatum', 'aussteller', 'betrag', 'ablageort', 'rechnungsnummer', 'zahlungsreferenz']));
        foreach (['aussteller', 'ablageort', 'rechnungsnummer', 'zahlungsreferenz'] as $feld) {
            if (array_key_exists($feld, $erlaubt)) {
                $erlaubt[$feld] = self::leerZuNull($erlaubt[$feld]);
            }
        }
        if (array_key_exists('iban', $angaben)) {
            $erlaubt = [...$erlaubt, ...self::ibanWerte($angaben['iban'])];
        }

        DB::transaction(function () use ($belegId, $erlaubt, $begruendung): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Beleg berichtigen', kommentar: $begruendung);
            $beleg = $this->sperren($belegId);
            if ($erlaubt !== []) {
                DB::table('beleg')->where('id', $belegId)->update($erlaubt);
                // Was auf dem Blatt steht, hat sich geändert: neue Version mit der Begründung als Grund
                if ($beleg->belegart === self::EIGENBELEG && $beleg->dokument_id !== null
                    && array_intersect_key($erlaubt, array_flip(['belegdatum', 'aussteller', 'betrag', 'ablageort'])) !== []) {
                    $this->druck->ablegen($belegId, 'Berichtigt: '.trim($begruendung));
                }
            }
        });
    }

    /** Beleg und Buchung verknüpfen (10.7 Schritt 4). */
    public function verknuepfen(int $belegId, int $buchungId): int
    {
        return DB::transaction(function () use ($belegId, $buchungId): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Beleg verknüpfen');
            $this->sperren($belegId);
            if (DB::table('belegverknuepfung')->where(['beleg_id' => $belegId, 'buchung_id' => $buchungId])->exists()) {
                throw new \DomainException('Beleg und Buchung sind schon verknüpft.');
            }

            return (int) DB::table('belegverknuepfung')->insertGetId([
                'beleg_id' => $belegId,
                'buchung_id' => $buchungId,
                'verknuepft_von' => Auth::id(),
            ]);
        });
    }

    /**
     * Viele Verknüpfungen in einem Vorgang (10.7 Schritt 4): ein Kontoauszug belegt alle Buchungen
     * seines Zeitraums, eine Auslagenerstattung hat mehrere Rechnungen. Schon bestehende Paare
     * werden übersprungen; scheitert eine Verknüpfung, bleibt alles, wie es war.
     *
     * @param  array<int>  $belegIds
     * @param  array<int>  $buchungIds
     * @return int Zahl der neuen Verknüpfungen
     */
    public function verknuepfenAlle(array $belegIds, array $buchungIds): int
    {
        $belegIds = array_values(array_unique(array_map(intval(...), $belegIds)));
        $buchungIds = array_values(array_unique(array_map(intval(...), $buchungIds)));
        if ($belegIds === [] || $buchungIds === []) {
            throw new \InvalidArgumentException('Mindestens ein Beleg und eine Buchung.');
        }

        return DB::transaction(function () use ($belegIds, $buchungIds): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Belege verknüpfen');
            $neu = 0;
            foreach ($belegIds as $belegId) {
                $this->sperren($belegId);
                $vorhanden = DB::table('belegverknuepfung')->where('beleg_id', $belegId)->whereIn('buchung_id', $buchungIds)
                    ->pluck('buchung_id')->map(intval(...))->all();
                foreach (array_diff($buchungIds, $vorhanden) as $buchungId) {
                    DB::table('belegverknuepfung')->insert(['beleg_id' => $belegId, 'buchung_id' => $buchungId, 'verknuepft_von' => Auth::id()]);
                    $neu++;
                }
            }

            return $neu;
        });
    }

    /**
     * Eine falsche Verknüpfung lösen (Gegenereignis, 5.4.11). Nur an einer Buchung, die noch
     * nicht festgeschrieben ist (I19).
     */
    public function loesen(int $belegId, int $buchungId, string $begruendung): void
    {
        if (trim($begruendung) === '') {
            throw new \InvalidArgumentException('Das Lösen einer Verknüpfung braucht eine Begründung.');
        }

        DB::transaction(function () use ($belegId, $buchungId, $begruendung): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Belegverknüpfung lösen', kommentar: $begruendung);
            if (DB::table('belegverknuepfung')->where(['beleg_id' => $belegId, 'buchung_id' => $buchungId])->delete() === 0) {
                throw new \DomainException('Beleg und Buchung sind nicht verknüpft.');
            }
        });
    }

    /**
     * Einen irrtümlich angelegten Beleg stornieren. Er behält seine Nummer (I20) und belegt keine
     * Buchung mehr; vorher müssen seine Verknüpfungen gelöst sein.
     */
    public function stornieren(int $belegId, string $begruendung): void
    {
        if (trim($begruendung) === '') {
            throw new \InvalidArgumentException('Ein Storno braucht eine Begründung.');
        }

        DB::transaction(function () use ($belegId, $begruendung): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Beleg stornieren', kommentar: $begruendung);
            $beleg = $this->sperren($belegId);
            if ($beleg->storniert_am !== null) {
                throw new \DomainException("Beleg {$beleg->belegnummer} ist schon storniert.");
            }
            DB::table('beleg')->where('id', $belegId)->update([
                'storniert_von' => Auth::id(),
                'storniert_am' => now(),
                'storno_grund' => trim($begruendung),
            ]);
        });
    }

    /**
     * Die Kasse hat die Rechnung überwiesen, z. B. per GiroCode (10.6.2, 2.12.2026). Merkhilfe gegen doppeltes
     * Bezahlen, bis der Kontoumsatz da ist; nachgewiesen ist die Zahlung erst durch die Buchung (I18).
     */
    public function bezahltKennzeichnen(int $belegId): void
    {
        DB::transaction(function () use ($belegId): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Beleg als bezahlt kennzeichnen');
            $beleg = $this->sperren($belegId);
            if ($beleg->bezahlt_am !== null) {
                throw new \DomainException("Beleg {$beleg->belegnummer} ist schon als bezahlt gekennzeichnet.");
            }
            if ($beleg->storniert_am !== null || $beleg->ersetzt_durch !== null) {
                throw new \DomainException("Beleg {$beleg->belegnummer} ist storniert oder ersetzt.");
            }
            DB::table('beleg')->where('id', $belegId)->update([
                'bezahlt_am' => now(),
                'bezahlt_von' => Auth::id() ?? throw new \LogicException('Kennzeichnen kann nur eine angemeldete Person.'),
            ]);
        });
    }

    /** Kennzeichnung „bezahlt“ zurücknehmen, z. B. wenn die Überweisung im Banking abgebrochen wurde; mit Begründung (G10). */
    public function bezahltZuruecknehmen(int $belegId, string $begruendung): void
    {
        if (trim($begruendung) === '') {
            throw new \InvalidArgumentException('Zurücknehmen braucht eine Begründung.');
        }
        DB::transaction(function () use ($belegId, $begruendung): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Kennzeichnung „bezahlt“ zurücknehmen', kommentar: $begruendung);
            $beleg = $this->sperren($belegId);
            if ($beleg->bezahlt_am === null) {
                throw new \DomainException("Beleg {$beleg->belegnummer} ist nicht als bezahlt gekennzeichnet.");
            }
            DB::table('beleg')->where('id', $belegId)->update(['bezahlt_am' => null, 'bezahlt_von' => null]);
        });
    }

    /**
     * Den Beleg einer stornierten Buchung durch einen neuen zum selben Dokument ersetzen (10.6, 24.11.2026). Der alte bleibt Nachweis von Buchung und Storno (I18) und ändert sich
     * danach nicht mehr. Ob alle seine Buchungen storniert sind und der neue gültig ist, prüft die Datenbank
     * (beleg_schuetzen); den Weg dorthin geht App\Dokumente\Dokumentaenderung::stornierenUndNeu.
     */
    public function ersetzen(int $belegId, int $durchBelegId, string $begruendung): void
    {
        if (trim($begruendung) === '') {
            throw new \InvalidArgumentException('Ersetzen braucht eine Begründung.');
        }

        DB::transaction(function () use ($belegId, $durchBelegId, $begruendung): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Beleg ersetzen', kommentar: trim($begruendung));
            $this->sperren($belegId);
            DB::table('beleg')->where('id', $belegId)->update(['ersetzt_durch' => $durchBelegId]);
        });
    }

    /**
     * Belege einer Buchung, zum Anzeigen.
     *
     * @return list<\stdClass>
     */
    public function zurBuchung(int $buchungId): array
    {
        return array_values(DB::table('beleg as g')
            ->join('belegverknuepfung as v', 'v.beleg_id', '=', 'g.id')
            ->join('belegart as a', 'a.schluessel', '=', 'g.belegart')
            ->leftJoin('dokument_version as dv', fn ($join) => $join->on('dv.dokument_id', '=', 'g.dokument_id')
                ->whereRaw('dv.nummer = (select max(nummer) from dokument_version w where w.dokument_id = g.dokument_id)'))
            ->where('v.buchung_id', $buchungId)
            ->orderBy('g.belegnummer')
            ->select('g.*', 'a.bezeichnung as art', 'dv.id as version_id')->selectRaw(self::ANZEIGE_SQL.' as anzeige')
            // An wie vielen Buchungen der Beleg hängt: mehr als eine heißt Sammelbeleg, z. B. ein Kontoauszug.
            // Ein Sammelbeleg zählt nicht zur Belegsumme der Buchung (Buchung::liste, belegbetrag)
            ->selectRaw('(select count(*) from belegverknuepfung w where w.beleg_id = g.id) as buchungen')
            ->get()->all());
    }

    /**
     * Gültig im Sinne von I18: nicht storniert, und ein Eigenbeleg ist bestätigt oder braucht
     * keine Bestätigung.
     */
    public static function gueltig(\stdClass $beleg): bool
    {
        return $beleg->storniert_am === null
            && ($beleg->belegart !== self::EIGENBELEG || (bool) $beleg->ohne_zweitfreigabe || $beleg->bestaetigt_von !== null);
    }

    /** @param  array<string, mixed>  $werte */
    private function eintragen(int $geschaeftsjahrId, array $werte): int
    {
        return (int) DB::table('beleg')->insertGetId([
            ...$werte,
            'geschaeftsjahr_id' => $geschaeftsjahrId,
            'belegnummer' => $this->jahre->naechsteBelegnummer($geschaeftsjahrId),
            'angelegt_von' => Auth::id(),
        ]);
    }

    private function artPruefen(string $belegart): \stdClass
    {
        $art = DB::table('belegart')->where('schluessel', $belegart)->where('aktiv', true)->first();
        if (! $art instanceof \stdClass) {
            throw new \DomainException("Die Belegart „{$belegart}“ gibt es nicht.");
        }

        return $art;
    }

    /** Ein Beleg zeigt auf ein eingeordnetes Dokument, sonst wüsste niemand, wer es sehen darf (11.7). */
    private function dokumentPruefen(int $dokumentId): void
    {
        $art = DB::table('dokument')->where('id', $dokumentId)->value('dokumentklasse');
        if ($art === null) {
            throw new \DomainException('Das Dokument gibt es nicht oder es ist noch nicht eingeordnet.');
        }
    }

    private function sperren(int $belegId): \stdClass
    {
        $beleg = DB::table('beleg')->where('id', $belegId)->lockForUpdate()->first();
        if (! $beleg instanceof \stdClass) {
            throw new \DomainException("Beleg {$belegId} gibt es nicht.");
        }

        return $beleg;
    }

    /**
     * IBAN des Zahlungsempfängers verschlüsselt mit Suchwert, wie am Kontoumsatz (E-08). Eine ungültige IBAN lehnt
     * Fundus ab, denn an ihr hängen der Abgleich mit dem Kontoumsatz und die Warnung vor geänderter IBAN.
     *
     * @return array{iban_verschluesselt: ?string, iban_suchwert: ?string}
     */
    private static function ibanWerte(mixed $iban): array
    {
        $iban = self::leerZuNull($iban);
        if ($iban === null) {
            return ['iban_verschluesselt' => null, 'iban_suchwert' => null];
        }
        $iban = Geldkonten::ibanOhneLeerzeichen($iban);
        if (! Geldkonten::ibanGueltig($iban)) {
            throw new \DomainException('Die IBAN des Zahlungsempfängers ist nicht gültig (Prüfziffer).');
        }

        return ['iban_verschluesselt' => Iban::verschluesseln($iban), 'iban_suchwert' => Iban::suchwert($iban)];
    }

    /** Dateiname der neuesten Version eines Dokuments, Vorgabe für „Informationen zum Beleg“. */
    public static function dateiname(int $dokumentId): ?string
    {
        $name = DB::table('dokument_version')->where('dokument_id', $dokumentId)->orderByDesc('nummer')->value('dateiname');

        return self::leerZuNull($name);
    }

    private static function leerZuNull(mixed $wert): ?string
    {
        $text = trim((string) $wert);

        return $text === '' ? null : $text;
    }
}
