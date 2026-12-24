<?php

declare(strict_types=1);

namespace App\Kassenbuch\Tabellenformat;

/**
 * Das Kassenbuch-Tabellenformat (Fachkonzept 18.3), Formatversion 1.
 *
 * Ein festgelegtes Tabellenformat für drei Verwendungen: Kassenbuch-Export, Vereins-Export
 * (Takeout) und die leere Vorlage für die Übergangszeit 2027 (E-19). Fundus liest jede Datei
 * in diesem Format wieder ein. Deshalb ist der Aufbau hier an EINER Stelle beschrieben, und
 * docs/technik/kassenbuch-tabellenformat.md (Datenwörterbuch) muss dazu passen.
 *
 * Ändert sich das Format, wird VERSION erhöht; ältere Versionen müssen weiter lesbar bleiben.
 */
final class Tabellenformat
{
    public const int VERSION = 1;

    public const string BLATT_BUCHUNGEN = 'Buchungen';

    public const string BLATT_INFO = 'Info';

    public const string BLATT_LISTEN = 'Listen';

    /** Namen der Bereiche auf dem Blatt "Listen", auf die die Auswahllisten zeigen. */
    public const string LISTE_GELDKONTEN = 'Liste_Geldkonten';

    public const string LISTE_KATEGORIEN = 'Liste_Kategorien';

    public const string LISTE_SPHAEREN = 'Liste_Sphaeren';

    public const string LISTE_SCHLUESSEL = 'Liste_Aufteilungsschluessel';

    /**
     * Spalten des Blatts "Buchungen" in fester Reihenfolge.
     *
     * Schlüssel = Spaltenkennung im Code. typ: text, datum, betrag. liste: Name der Auswahlliste.
     *
     * @var array<string, array{titel: string, typ: 'text'|'datum'|'betrag', liste?: string, pflicht: bool, beschreibung: string}>
     */
    public const array SPALTEN = [
        'buchungskennung' => [
            'titel' => 'Buchungskennung',
            'typ' => 'text',
            'pflicht' => false,
            'beschreibung' => 'Von Fundus vergeben. Bei neuen Zeilen leer lassen; Zeilen mit Kennung erkennt Fundus beim Einlesen wieder und ändert sie nicht.',
        ],
        'buchungsdatum' => [
            'titel' => 'Buchungsdatum',
            'typ' => 'datum',
            'pflicht' => true,
            'beschreibung' => 'Tag der Zahlung laut Kontoauszug bzw. Kassenbericht. Muss im Geschäftsjahr liegen.',
        ],
        'belegnummer' => [
            'titel' => 'Belegnummer',
            'typ' => 'text',
            'pflicht' => true,
            'beschreibung' => 'Fortlaufend im Format des Vereins (siehe Blatt Info), lückenlos je Geschäftsjahr.',
        ],
        'geldkonto' => [
            'titel' => 'Geldkonto',
            'typ' => 'text',
            'liste' => self::LISTE_GELDKONTEN,
            'pflicht' => true,
            'beschreibung' => 'Bezeichnung des Geldkontos aus der Auswahlliste.',
        ],
        'gegenseite' => [
            'titel' => 'Gegenseite',
            'typ' => 'text',
            'pflicht' => false,
            'beschreibung' => 'Wer gezahlt hat oder bezahlt wurde (Name laut Kontoauszug).',
        ],
        'verwendungszweck' => [
            'titel' => 'Verwendungszweck',
            'typ' => 'text',
            'pflicht' => true,
            'beschreibung' => 'Worum es geht, wie bisher die Spalte "Zweck".',
        ],
        'betrag' => [
            'titel' => 'Betrag',
            'typ' => 'betrag',
            'pflicht' => true,
            'beschreibung' => 'In Euro mit zwei Nachkommastellen. Einnahme positiv, Ausgabe negativ.',
        ],
        'kategorie' => [
            'titel' => 'Kategorie',
            'typ' => 'text',
            'liste' => self::LISTE_KATEGORIEN,
            'pflicht' => false,
            'beschreibung' => 'Buchungskategorie aus der Auswahlliste. Leer nur bei Geldtransfer zwischen eigenen Konten.',
        ],
        'sphaere' => [
            'titel' => 'Sphäre',
            'typ' => 'text',
            'liste' => self::LISTE_SPHAEREN,
            'pflicht' => false,
            'beschreibung' => 'Steuerliche Sphäre. Leer lassen, wenn die Kategorie sie vorgibt oder ein Aufteilungsschlüssel gilt.',
        ],
        'aufteilungsschluessel' => [
            'titel' => 'Aufteilungsschlüssel',
            'typ' => 'text',
            'liste' => self::LISTE_SCHLUESSEL,
            'pflicht' => false,
            'beschreibung' => 'Statt einer Sphäre: Schlüssel, nach dem der Betrag auf Sphären verteilt wird. Es gelten die Anteile am Buchungsdatum.',
        ],
        'bezug' => [
            'titel' => 'Bezug',
            'typ' => 'text',
            'pflicht' => false,
            'beschreibung' => 'Antrag, Veranstaltung oder Rücklage, z. B. "A-2027-012" oder "Sommerfest 2027".',
        ],
        'bemerkung' => [
            'titel' => 'Bemerkung',
            'typ' => 'text',
            'pflicht' => false,
            'beschreibung' => 'Freier Hinweis, z. B. Ablageort des Belegs.',
        ],
    ];

    /** Spaltenbuchstabe einer Spalte, z. B. "D" für geldkonto. */
    public static function buchstabe(string $spalte): string
    {
        $index = array_search($spalte, array_keys(self::SPALTEN), true);
        if ($index === false) {
            throw new \InvalidArgumentException("Unbekannte Spalte {$spalte}");
        }

        return chr(ord('A') + $index);
    }
}
