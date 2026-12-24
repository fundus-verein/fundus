<?php

declare(strict_types=1);

namespace App\Protokoll;

use App\Models\Protokolleintrag;

/**
 * Lesbare Fassung des Änderungsprotokolls (Fachkonzept 5.3, Backlog 3): wie Tabellen heißen und was ein einzelner
 * Eintrag sagt. Die Arbeit machen Protokollzeilen (zusammenfassen, Titel wie „SEPA-Mandat gesperrt ab …“),
 * Protokollfelder (Feldnamen, Codes, Beträge) und Protokollbezuege (Name statt Nummer). Hier stehen die Zugänge
 * für Stellen, die einen einzelnen Eintrag zeigen: die Seite „Änderungsprotokoll“, ihr Dialog und „zuletzt geändert“.
 *
 * Felder mit Geheimnissen (Kennwort-Hash, Anmeldegeheimnis) zeigt die Oberfläche nie; die IBAN nur gekürzt und nur
 * mit dem Recht „Bankdaten sehen“ (TOMs, Zugriff auf alte Werte).
 */
final class Protokollanzeige
{
    /** @var array<string, string> */
    public const array TABELLEN = [
        'partner' => 'Partner',
        'personenname' => 'Name',
        'personendaten' => 'Geburts- und Sterbedatum',
        'organisationsname' => 'Name der Organisation',
        'anschrift' => 'Anschrift',
        'anschrift_zustand' => 'Anschrift',
        'email_adresse' => 'E-Mail-Adresse',
        'email_adresse_zustand' => 'E-Mail-Adresse',
        'telefonnummer' => 'Telefonnummer',
        'telefonnummer_zustand' => 'Telefonnummer',
        'notiz' => 'Notiz',
        'mitgliedschaft' => 'Mitgliedschaft',
        'mitgliedschaft_status' => 'Mitgliedschaftsstatus',
        'mitgliedschaft_mitgliedsart' => 'Mitgliedsart',
        'beitragsvereinbarung' => 'Beitragsvereinbarung',
        'beitragsvereinbarung_zustand' => 'Beitragsvereinbarung',
        'beitragskorrektur' => 'Beitragskorrektur',
        'bankverbindung' => 'Bankverbindung',
        'bankverbindung_zustand' => 'Bankverbindung',
        'sepa_mandat' => 'SEPA-Mandat',
        'sepa_mandat_zustand' => 'SEPA-Mandat',
        'einwilligung' => 'Einwilligung',
        'kommunikationsvorgabe' => 'Kommunikationsvorgabe',
        'gruppe_partner' => 'Gruppenzugehörigkeit',
        'merkmalswert' => 'Merkmal',
        'merkmalswert_zustand' => 'Merkmal',
        'benutzer_partner' => 'Mitgliedskonto',
        'bankverbindung_aenderung' => 'Kontoänderung',
        'mahnsperre' => 'Mahnsperre',
        'mahnung' => 'Mahnung',
        'zahlung' => 'Zahlung',
        'ausbuchung' => 'Ausbuchung',
        'spende' => 'Spende',
        'zuwendungsbestaetigung' => 'Zuwendungsbestätigung',
        'guthaben' => 'Guthaben',
        'partner_verarbeitungssperre' => 'Verarbeitungssperre',
        'partner_name_aenderung' => 'Antrag auf Namensänderung',
        'amt_besetzung' => 'Amt',
        'spendenvereinbarung' => 'Dauerspende',
        'spendenvereinbarung_zustand' => 'Dauerspende',
        'leistungsvereinbarung' => 'Leistungsvereinbarung',
        'leistungsvereinbarung_zustand' => 'Leistungsvereinbarung',
        'forderung' => 'Forderung',
        'users' => 'Benutzerkonto',
        'rolle_zuweisung' => 'Rollenzuweisung',
        'rolle_recht' => 'Recht einer Rolle',
        'parameter_wert' => 'Vereinsparameter',
        'dokument' => 'Dokument',
        'dokument_version' => 'Dokumentversion',
        'dokument_bezug' => 'Dokumentbezug',
        'nachricht' => 'Nachricht',
        'kontoumsatz' => 'Kontoumsatz',
    ];

    /** Für die Einzelansicht geteilt: einmal gelesene Bezeichnungen gelten für alle Zeilen einer Seite */
    private static ?Protokollbezuege $bezuege = null;

    public static function tabelle(string $tabelle): string
    {
        if (! isset(self::TABELLEN[$tabelle])) {
            $tabelle = FruehereTabellennamen::heute($tabelle); // ältere Einträge tragen den früheren Namen (E-46)
        }

        return self::TABELLEN[$tabelle] ?? ucfirst(str_replace('_', ' ', $tabelle));
    }

    /**
     * Bezug eines Vorgangs, lesbar: „formulareingang:12“ → „Online-Formular Nr. 12“. Von Hand geschriebene Bezüge
     * („Brief vom 10.09.2026“) bleiben, wie sie sind.
     */
    public static function bezug(?string $bezug): string
    {
        if (preg_match('/^([a-z][a-z_]*):(\d+)$/', (string) $bezug, $t) !== 1) {
            return (string) $bezug;
        }

        return ($t[1] === 'formulareingang' ? 'Online-Formular' : self::tabelle($t[1] === 'user' ? 'users' : $t[1])).' Nr. '.$t[2];
    }

    /** Die technische Aktion (für Filter der Protokollseite); was sie fachlich bedeutet, sagt was() */
    public static function aktion(string $aktion): string
    {
        return match ($aktion) {
            'INSERT' => 'angelegt',
            'UPDATE' => 'geändert',
            'DELETE' => 'gelöscht',
            default => $aktion,
        };
    }

    public static function feld(string $name): string
    {
        return Protokollfelder::name($name);
    }

    public static function istGeheim(string $feld): bool
    {
        return Protokollfelder::istGeheim($feld) || $feld === 'iban_verschluesselt';
    }

    /** Was der einzelne Eintrag fachlich sagt: „SEPA-Mandat eingetragen ab 04.12.2026“, „Anschrift beendet zum …“ */
    public static function was(Protokolleintrag $eintrag): string
    {
        return self::zeile($eintrag)->was;
    }

    /**
     * Was sich in diesem Eintrag geändert hat, feldweise und lesbar. Beim Anlegen und Löschen alle gefüllten Felder,
     * beim Ändern nur die, die sich unterscheiden.
     *
     * @return list<array{feld: string, name: string, alt: ?string, neu: ?string}>
     */
    public static function aenderungen(Protokolleintrag $eintrag): array
    {
        return self::zeile($eintrag)->felder;
    }

    /** Kurzfassung für eine Tabellenzelle: „Ort: Mannheim → Heidelberg; PLZ: …“, höchstens drei Felder */
    public static function kurz(Protokolleintrag $eintrag, int $felder = 3): string
    {
        return self::zeile($eintrag)->kurz($felder);
    }

    /** Für Tests, die Rechte oder Daten zwischen zwei Anzeigen ändern */
    public static function vergessen(): void
    {
        self::$bezuege = null;
    }

    private static function zeile(Protokolleintrag $eintrag): Protokollzeile
    {
        $zeilen = (new Protokollzeilen(bezuege: self::$bezuege ??= new Protokollbezuege))->aus([$eintrag]);

        return $zeilen[0];
    }
}
