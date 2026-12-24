<?php

declare(strict_types=1);

use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * IBANs von Personen verschlüsselt speichern (E-08, betrieb-sicherheit.md 6).
 *
 *   bankverbindung_zustand  iban             → iban_verschluesselt + iban_suchwert
 *   lastschriftposition     iban             → iban_verschluesselt + iban_suchwert
 *   kontoumsatz             gegenpartei_iban → gegenpartei_iban_verschluesselt + gegenpartei_iban_suchwert
 *   lastschriftdatei        inhalt           → inhalt_verschluesselt (die pain.008-Datei enthält alle IBANs des Laufs)
 *   kontoaenderung, formulareingang: in der JSON-Spalte `angaben` (offene Anträge) der Wert `iban`
 *
 * `*_verschluesselt` ist Laravel-Crypt mit dem APP_KEY (AES-256-CBC, Zufalls-IV, MAC), `*_suchwert` ein
 * HMAC-SHA256 mit FUNDUS_SUCHWERT_KEY (App\Support\Iban). Die Prüfung des IBAN-Formats, bisher ein CHECK
 * auf dem Klartext, macht jetzt der Dienst; die Datenbank prüft das Format des Suchwerts.
 *
 * Nicht verschlüsselt: die IBAN der Vereinskonten (geldkonto_zustand, geldkonto_antrag, lastschriftdatei.iban).
 * Sie sind keine personenbezogenen Daten und ordnen Kontoauszüge per UNIQUE-Schlüssel zu.
 *
 * Bestandsdaten werden hier einmalig umgeschlüsselt (Entscheidung 19.11.2026). Lastschriftposition,
 * Lastschriftdatei, eingelesene Kontoumsätze und Antragsangaben sind gegen Änderungen gesperrt; nur für diese
 * eine Umstellung schaltet die Migration (als fundus_owner, die Anwendung kann das nicht) die Sperr-Trigger
 * der Tabelle ab und gleich wieder an. Der Inhalt ändert sich nicht, nur die Form. Das Änderungsprotokoll
 * bleibt an und hält jede Umstellung als UPDATE fest (Änderungsart „Softwareupdate“); die alte Klartextspalte
 * steht dabei als „(geschützt)“ darin, damit keine weitere Kopie der IBAN ins Protokoll kommt. Ältere
 * Protokolleinträge mit Klartext bleiben, wie sie sind (unveränderlich); sie verschwinden mit der Schwärzung
 * nach Fristablauf (E-35).
 */
return new class extends Migration
{
    /**
     * Tabelle => [Klartextspalte, Chiffrespalte, Suchwertspalte|null, Pflicht]
     *
     * @var array<string, array{0: string, 1: string, 2: string|null, 3: bool}>
     */
    private const SPALTEN = [
        'bankverbindung_zustand' => ['iban', 'iban_verschluesselt', 'iban_suchwert', true],
        'lastschriftposition' => ['iban', 'iban_verschluesselt', 'iban_suchwert', true],
        'kontoumsatz' => ['gegenpartei_iban', 'gegenpartei_iban_verschluesselt', 'gegenpartei_iban_suchwert', false],
        'lastschriftdatei' => ['inhalt', 'inhalt_verschluesselt', null, true],
    ];

    /** Tabellen mit JSON-Spalte `angaben`, in der eine IBAN stehen kann */
    private const ANGABEN = ['kontoaenderung', 'formulareingang'];

    public function up(): void
    {
        if (DB::table('bankverbindung_zustand')->exists() || DB::table('kontoumsatz')->whereNotNull('gegenpartei_iban')->exists()) {
            // Ohne Suchwert-Schlüssel ließen sich die Bestandsdaten nicht umstellen: lieber hier klar abbrechen
            Iban::suchwert('DE89370400440532013000');
        }

        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'IBAN verschlüsseln (E-08)');

            foreach (self::SPALTEN as $tabelle => [$klar, $chiffre, $suchwert, $pflicht]) {
                $this->spalteUmstellen($tabelle, $klar, $chiffre, $suchwert, $pflicht);
            }
            foreach (self::ANGABEN as $tabelle) {
                $this->ohneSperren($tabelle, function () use ($tabelle): void {
                    foreach (DB::table($tabelle)->whereRaw("coalesce(angaben ->> 'iban', '') <> ''")->orderBy('id')->lazyById(500, 'id') as $zeile) {
                        /** @var array<string, mixed> $angaben */
                        $angaben = json_decode((string) $zeile->angaben, true, 512, JSON_THROW_ON_ERROR);
                        DB::table($tabelle)->where('id', $zeile->id)->update([
                            'angaben' => json_encode(Iban::inAngabenVerschluesseln($angaben), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        ]);
                    }
                });
            }
        });
    }

    private function spalteUmstellen(string $tabelle, string $klar, string $chiffre, ?string $suchwert, bool $pflicht): void
    {
        DB::statement("ALTER TABLE {$tabelle} ADD COLUMN {$chiffre} text".($suchwert === null ? '' : ", ADD COLUMN {$suchwert} text"));

        // Während der Umstellung steht die Klartextspalte nur als „(geschützt)“ im Protokoll
        [$schluessel, $geschuetzt] = $this->protokollArgumente($tabelle);
        $this->protokollNeu($tabelle, $schluessel, [...$geschuetzt, $klar]);

        $this->ohneSperren($tabelle, function () use ($tabelle, $klar, $chiffre, $suchwert): void {
            foreach (DB::table($tabelle)->whereNotNull($klar)->orderBy('id')->lazyById(500, 'id') as $zeile) {
                $wert = (string) $zeile->{$klar};
                $werte = [$chiffre => Crypt::encryptString($suchwert === null ? $wert : strtoupper(str_replace(' ', '', $wert)))];
                if ($suchwert !== null) {
                    $werte[$suchwert] = Iban::suchwert($wert);
                }
                DB::table($tabelle)->where('id', $zeile->id)->update($werte);
            }
        });

        DB::statement("ALTER TABLE {$tabelle} DROP COLUMN {$klar}");
        $this->protokollNeu($tabelle, $schluessel, array_map(fn (string $s): string => $s === $klar ? $chiffre : $s, $geschuetzt));

        if ($suchwert === null) {
            DB::statement("ALTER TABLE {$tabelle} ALTER COLUMN {$chiffre} SET NOT NULL");

            return;
        }
        DB::statement("ALTER TABLE {$tabelle} ADD CONSTRAINT {$suchwert}_format CHECK ({$suchwert} ~ '^[0-9a-f]{64}$')");
        if ($pflicht) {
            DB::statement("ALTER TABLE {$tabelle} ALTER COLUMN {$chiffre} SET NOT NULL, ALTER COLUMN {$suchwert} SET NOT NULL");
        } else {
            DB::statement("ALTER TABLE {$tabelle} ADD CONSTRAINT {$chiffre}_mit_suchwert CHECK (({$chiffre} IS NULL) = ({$suchwert} IS NULL))");
        }
        // Dubletten und Zuordnung von Zahlungseingängen laufen über den Suchwert
        DB::statement("CREATE INDEX {$tabelle}_{$suchwert}_index ON {$tabelle} ({$suchwert})");
    }

    /**
     * Schaltet die Sperr- und Prüf-Trigger der Tabelle (unveraenderlich, einmal_setzen, *_pruefen …) für die
     * Dauer der Umstellung ab. Protokoll und TRUNCATE-Sperre bleiben immer an.
     */
    private function ohneSperren(string $tabelle, Closure $arbeit): void
    {
        $trigger = DB::table('pg_trigger')->whereRaw('tgrelid = ?::regclass', [$tabelle])->where('tgisinternal', false)
            ->whereNotIn('tgname', ['protokoll', 'kein_truncate'])->pluck('tgname')->all();
        // Aufgeschobene Prüfungen erst abarbeiten: Mit ausstehenden Trigger-Ereignissen lehnt PostgreSQL
        // ALTER TABLE … DISABLE/ENABLE TRIGGER ab (55006), etwa wenn dieselbe Transaktion vorher schrieb.
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        foreach ($trigger as $name) {
            DB::statement("ALTER TABLE {$tabelle} DISABLE TRIGGER \"{$name}\"");
        }
        $arbeit();
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        foreach ($trigger as $name) {
            DB::statement("ALTER TABLE {$tabelle} ENABLE TRIGGER \"{$name}\"");
        }
    }

    /** @return array{0: string, 1: list<string>} Schlüsselspalte und geschützte Spalten des Protokoll-Triggers */
    private function protokollArgumente(string $tabelle): array
    {
        $argumente = (string) DB::scalar(
            "select encode(tgargs, 'escape') from pg_trigger where tgrelid = ?::regclass and tgname = 'protokoll'",
            [$tabelle],
        );
        $teile = explode('\\000', $argumente);

        return [$teile[0] !== '' ? $teile[0] : 'id', array_values(array_filter(explode(',', $teile[1] ?? '')))];
    }

    /** @param  list<string>  $geschuetzt */
    private function protokollNeu(string $tabelle, string $schluessel, array $geschuetzt): void
    {
        DB::statement("DROP TRIGGER protokoll ON {$tabelle}");
        DB::statement("CREATE TRIGGER protokoll AFTER INSERT OR UPDATE OR DELETE ON {$tabelle}
                       FOR EACH ROW EXECUTE FUNCTION protokolliere('{$schluessel}', '".implode(',', $geschuetzt)."')");
    }
};
