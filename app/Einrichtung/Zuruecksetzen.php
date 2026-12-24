<?php

declare(strict_types=1);

namespace App\Einrichtung;

use App\Ablage\AblageLoeschliste;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Benutzerkonten;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Zurücksetzen in der Einrichtung (E-38, Wunsch 18.11.2026): Solange der Verein „in Einrichtung“ ist,
 * lässt sich per Knopf alles oder nur die Mitgliederdaten löschen, zum Beispiel um den Altdatenimport neu zu fahren.
 *
 *   „mitgliederdaten“  die Personen (Partner) und alles, was über Fremdschlüssel daran hängt
 *   „alles“            alle Daten und Einstellungen; es bleiben Plattformkataloge, Konten, Rollen und die Phase
 *
 * Gelöscht wird ohne Spur, auch das Änderungsprotokoll samt Prüfkette: Es gilt bis zur Abnahme nicht als
 * festgeschrieben, und echte Personendaten aus einem missglückten Import sollen nicht darin bleiben. Übrig bleibt
 * nur ein Eintrag in der Betriebsphase (wann, wer, welcher Umfang). Nach der Abnahme tut die Datenbankfunktion nichts
 * mehr, wer sie auch aufruft; die Prüfung liegt dort, nicht hier.
 *
 * Die Konten bleiben, damit niemand ausgesperrt wird. Weil jedes Konto zu einer Person gehört, legt der Dienst
 * danach für jedes Konto wieder eine Person an.
 *
 * Zwei Wege führen hierher: der Knopf unter Verwaltung › Abnahme und der Befehl `fundus:zuruecksetzen` (23.11.2026: der Altdatenimport läuft in der Konsole, also soll man ihn dort auch wieder loswerden).
 */
final class Zuruecksetzen
{
    public const string MITGLIEDERDATEN = 'mitgliederdaten';

    public const string ALLES = 'alles';

    /** Das Wort, das man zur Sicherheit eintippt. */
    public const string BESTAETIGUNG = 'ZURÜCKSETZEN';

    /** Wurzeln für „mitgliederdaten“ */
    public const array WURZELN = ['partner'];

    /**
     * Tabellen, die bei „alles“ bleiben: Plattformkataloge (kommen mit den Migrationen und dem Katalogabgleich),
     * Konten, Rollen, Anmeldeprotokoll und technische Tabellen. Ein Test prüft, dass eine frische Installation
     * außer diesen Tabellen nichts Gefülltes enthält.
     *
     * @var list<string>
     */
    public const array BEHALTEN = [
        'users', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations',
        'anmeldeprotokoll', 'betriebsphase', 'sicherung_lauf',
        // Externe Ablage: Die Dateien auf dem Ziel bleiben, also auch das Wissen darüber und die Löschliste
        'ablage_datei', 'ablage_lauf', 'ablage_loeschung', 'ablage_pruefung', 'vereinsexport',
        'recht', 'rolle', 'rolle_recht', 'rolle_zuweisung',
        'parameter_definition',
        // Kataloge der Plattform mit ihrem heutigen Stand (kommen mit den Migrationen, nicht mit dem Katalogabgleich)
        'antragsart', 'antragsart_zustand', 'antrag_status_uebergang', 'aufbewahrungsklasse', 'belegart', 'dokumentklasse',
        'einwilligungszweck', 'erkennungsregel', 'foerderstufe', 'foerderstufe_zustand', 'kommunikationszweck',
        'mahnstufe', 'mahnstufe_zustand', 'partnerrolle', 'sphaere',
        // Adressverzeichnis (18.7, E-55): öffentliche Referenzdaten aus OpenStreetMap, keine Daten des Vereins; die
        // Steuerzeile ist ein Startwert, die Straßen lädt der Hintergrund neu
        'adressverzeichnis', 'adressverzeichnis_strasse', 'adressverzeichnis_strasse_a', 'adressverzeichnis_strasse_b',
        'adressverzeichnis_ladung',
        // Frühere Tabellennamen (E-46): gehören zum Schema, nicht zu den Daten des Vereins
        'protokoll_tabellenname',
    ];

    public function __construct(private readonly Betriebsphase $phase) {}

    /**
     * Was würde gelöscht? Tabellen mit Zeilenzahl, nur gefüllte.
     *
     * @return list<array{tabelle: string, zeilen: int}>
     */
    public function vorschau(string $umfang): array
    {
        $zeilen = [];
        foreach ($this->tabellen($umfang) as $tabelle) {
            if ($tabelle === 'aenderungsprotokoll') {
                continue;
            }
            $anzahl = (int) DB::table($tabelle)->count();
            if ($anzahl > 0) {
                $zeilen[] = ['tabelle' => $tabelle, 'zeilen' => $anzahl];
            }
        }

        return $zeilen;
    }

    public function ausfuehren(int $userId, string $umfang, string $bestaetigung, Quelle $quelle = Quelle::Verwaltung): void
    {
        $this->phase->mussEinrichten($userId);
        $this->phase->mussInEinrichtungSein();
        if (! in_array($umfang, [self::MITGLIEDERDATEN, self::ALLES], true)) {
            throw new EinrichtungNichtMoeglich('Bitte wählen, was zurückgesetzt werden soll.');
        }
        if (mb_strtoupper(trim($bestaetigung)) !== self::BESTAETIGUNG) {
            throw new EinrichtungNichtMoeglich('Zur Sicherheit bitte „'.self::BESTAETIGUNG.'“ eintippen.');
        }

        $konten = User::query()->orderBy('id')->get(['id', 'name', 'email']);
        // Fertige Briefstapel liegen als PDF auf der Platte; bei „alles“ verschwindet auch die Zeile, die auf sie zeigt
        $briefdateien = $umfang === self::ALLES ? DB::table('briefstapel')->whereNotNull('datei')->pluck('datei')->all() : [];

        DB::transaction(function () use ($umfang, $userId, $konten, $quelle): void {
            // Vorgang zuerst: Auch die Zeile der Betriebsphase, die einrichtung_zuruecksetzen() schreibt, gehört dazu
            // (Kontextpflicht, E-07)
            Kontext::vorgang(Aenderungsart::Ersterfassung, $quelle, 'Einrichtung zurückgesetzt');
            if ($umfang === self::ALLES) {
                app(AblageLoeschliste::class)->einrichtungZurueckgesetzt();
            }
            DB::select('select einrichtung_zuruecksetzen(?, ?::text[], ?::text[], ?)', [
                $umfang, $this->liste(self::WURZELN), $this->liste(self::BEHALTEN), $userId,
            ]);
            // Die Funktion schreibt parameter_wert an Vereinsparameter::festlegen() vorbei
            app(Vereinsparameter::class)->vergessen();

            // Jedes Konto gehört zu einer Person (18.11.2026): Die Personen sind weg, also neu anlegen
            $heute = now()->toDateString();
            foreach ($konten as $konto) {
                $partnerId = app(Partnerverwaltung::class)->personAnlegen($heute, Benutzerkonten::namensteile($konto->name),
                    email: $konto->email, quelle: $quelle, kommentar: 'Konto nach dem Zurücksetzen');
                Kontext::vorgang(Aenderungsart::Ersterfassung, $quelle, 'Einrichtung zurückgesetzt');
                DB::insert('insert into benutzer_partner (user_id, partner_id, gueltig) values (?, ?, daterange(?::date, null))', [$konto->id, $partnerId, $heute]);
            }
        });

        // Die abgelegten Dateien gehören zu den gelöschten Dokumenten; ohne Zeile in der Datenbank sind sie Waisen.
        // Bei „mitgliederdaten“ bleiben die Dokumente selbst bestehen, nur ihre Bezüge zu Personen gehen.
        if ($umfang === self::ALLES) {
            Storage::disk('local')->delete($briefdateien);
            $platte = Storage::disk('dokumente');
            foreach ($platte->allFiles() as $datei) {
                $platte->delete($datei);
            }
        }
    }

    /** @return list<string> */
    private function tabellen(string $umfang): array
    {
        return array_values(array_map(
            fn (\stdClass $z): string => (string) $z->t,
            DB::select('select einrichtung_reset_tabellen(?, ?::text[], ?::text[]) as t', [$umfang, $this->liste(self::WURZELN), $this->liste(self::BEHALTEN)]),
        ));
    }

    /** @param  list<string>  $namen */
    private function liste(array $namen): string
    {
        return '{'.implode(',', $namen).'}';
    }
}
