<?php

declare(strict_types=1);

namespace Tests\Feature\Adressen;

use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Hilfen für Tests mit dem Adressverzeichnis (E-55): ein kleines, erfundenes Verzeichnis direkt in Bestand A.
 * Laden aus dem Auszug prüft AdressverzeichnisladungTest.
 */
trait MitAdressverzeichnis
{
    /** Straßen für die meisten Tests: [PLZ, Ort, Ortsteil, Straße, Hausnummern] */
    private const STRASSEN = [
        ['68259', 'Mannheim', 'Feudenheim', 'Hauptstraße', '1,3,5,7'],
        ['68219', 'Mannheim', 'Rheinau', 'Hauptstraße', '2,4,6'],
        ['68219', 'Mannheim', 'Rheinau', 'Rheinaustraße', '10'],
        ['68163', 'Mannheim', 'Lindenhof', 'Meerwiesenstraße', '21,23,25'],
        ['68163', 'Mannheim', 'Lindenhof', 'Draisstraße', '1'],
        ['68163', 'Mannheim', 'Lindenhof', 'Lanzstraße', '2'],
        ['68161', 'Mannheim', 'Innenstadt', 'Q 7', ''],
        ['68159', 'Mannheim', 'Innenstadt', 'Q 1', '1,2'],
        ['68199', 'Mannheim', 'Neckarau', 'Trützschlerstraße', '1,21,23,25'],
        ['69115', 'Heidelberg', 'Weststadt', 'Mannheimer Straße', ''],
        ['09117', 'Chemnitz', null, 'Trützschlerstraße', '4'],
    ];

    /** Adressprüfung einschalten und ein leeres Verzeichnis beginnen (die Transaktion des Tests stellt alles zurück) */
    private function adressverzeichnisEinschalten(): void
    {
        app(Vereinsparameter::class)->festlegen('adresspruefung.aktiv', '2020-01-01', true, kommentar: 'Test', heute: '2020-01-01');
        DB::update('UPDATE adressverzeichnis SET aktiv = NULL, geladen_am = NULL');
        DB::select("SELECT adressverzeichnis_leeren('a'), adressverzeichnis_leeren('b')");
    }

    /**
     * Straßen in Bestand A schreiben und ihn gelten lassen.
     *
     * @param  list<array{0: string, 1: string, 2: ?string, 3: string, 4?: string}>  $strassen
     */
    private function verzeichnis(array $strassen = self::STRASSEN): void
    {
        foreach ($strassen as $s) {
            DB::insert('INSERT INTO adressverzeichnis_strasse (bestand, plz, ort, ortsteil, name, hausnummern) VALUES (?, ?, ?, ?, ?, ?)',
                ['a', $s[0], $s[1], $s[2], $s[3], $s[4] ?? '']);
        }
        DB::update("UPDATE adressverzeichnis SET aktiv = 'a', geladen_am = now(), stand = '2026-11-29', strassen = ?", [count($strassen)]);
    }
}
