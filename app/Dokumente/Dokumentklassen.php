<?php

declare(strict_types=1);

namespace App\Dokumente;

use App\Support\Datenbank\Katalogschluessel;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Katalog der Dokumentklassen des Vereins (Fachkonzept 5.4.13, 11.7): wer ein Dokument sehen darf,
 * wie lange es aufbewahrt wird und ob es auf die externe Ablage darf.
 *
 * Ordnungsklassen (nur_ordnung, 18.12.2026) sind reine Tags wie „Sommerfest 2026“: ohne Recht, ohne Frist,
 * nie Hauptklasse eines Dokuments. Sie ordnen nur und ändern nie, wer ein Dokument sieht oder wie lange es bleibt.
 *
 * Was nie verletzt werden darf, prüft die Datenbank (Trigger dokumentklasse_pflegen): nichts löschen,
 * Schlüssel bleibt, feste Arten bleiben aktiv, Aufbewahrung nie kürzer.
 */
final class Dokumentklassen
{
    /** @var list<string> */
    public const SPALTEN = ['bezeichnung', 'bereich', 'recht_sehen', 'aufbewahrungsklasse', 'extern_ausgeschlossen', 'aktiv'];

    /** @return list<\stdClass> alle Arten, auch abgeschaltete, in Anzeigereihenfolge */
    public function alle(): array
    {
        return array_values(DB::select(
            'select d.*, k.bezeichnung as klasse_bezeichnung, k.frist_monate, k.beginn, r.bezeichnung as recht_bezeichnung
               from dokumentklasse d
               left join aufbewahrungsklasse k on k.schluessel = d.aufbewahrungsklasse
               left join recht r on r.schluessel = d.recht_sehen
              order by d.reihenfolge',
        ));
    }

    /** @return string der neue Schlüssel */
    public function anlegen(string $bezeichnung, string $bereich, string $rechtSehen, string $aufbewahrungsklasse, bool $externAusgeschlossen): string
    {
        return DB::transaction(function () use ($bezeichnung, $bereich, $rechtSehen, $aufbewahrungsklasse, $externAusgeschlossen): string {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Dokumentklasse anlegen');
            $schluessel = Katalogschluessel::neu('dokumentklasse', $bezeichnung);
            DB::table('dokumentklasse')->insert([
                'schluessel' => $schluessel,
                'bezeichnung' => trim($bezeichnung),
                'bereich' => trim($bereich),
                'recht_sehen' => $rechtSehen,
                'aufbewahrungsklasse' => $aufbewahrungsklasse,
                'extern_ausgeschlossen' => $externAusgeschlossen,
                'reihenfolge' => 1 + (int) DB::table('dokumentklasse')->max('reihenfolge'),
            ]);

            return $schluessel;
        });
    }

    /** @return string der neue Schlüssel einer Ordnungsklasse (Tag) ohne Recht und Frist */
    public function ordnungsklasseAnlegen(string $bezeichnung, string $bereich = 'Ordnung'): string
    {
        return DB::transaction(function () use ($bezeichnung, $bereich): string {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Ordnungsklasse anlegen');
            $schluessel = Katalogschluessel::neu('dokumentklasse', $bezeichnung);
            DB::table('dokumentklasse')->insert([
                'schluessel' => $schluessel,
                'bezeichnung' => trim($bezeichnung),
                'bereich' => trim($bereich) === '' ? 'Ordnung' : trim($bereich),
                'recht_sehen' => null,
                'aufbewahrungsklasse' => null,
                'nur_ordnung' => true,
                'reihenfolge' => 1 + (int) DB::table('dokumentklasse')->max('reihenfolge'),
            ]);

            return $schluessel;
        });
    }

    /**
     * Ändert die genannten Spalten. Kein „gilt ab“: Dokumentklassen gelten für alle Dokumente der Art,
     * frühere Stände zeigt das Änderungsprotokoll.
     *
     * @param  array<string, mixed>  $werte  nur Spalten aus SPALTEN
     */
    public function aendern(string $schluessel, array $werte, ?string $kommentar = null): void
    {
        $unbekannt = array_diff(array_keys($werte), self::SPALTEN);
        if ($unbekannt !== []) {
            throw new \InvalidArgumentException('Unbekannte Spalten: '.implode(', ', $unbekannt));
        }
        foreach (['bezeichnung', 'bereich'] as $text) {
            if (array_key_exists($text, $werte)) {
                $werte[$text] = trim((string) $werte[$text]);
            }
        }

        DB::transaction(function () use ($schluessel, $werte, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Dokumentklasse ändern', kommentar: $kommentar);
            if (DB::table('dokumentklasse')->where('schluessel', $schluessel)->update($werte) !== 1) {
                throw new \DomainException("Die Dokumentklasse „{$schluessel}“ gibt es nicht.");
            }
        });
    }

    /**
     * Stichwörter der Erkennungsregeln je Klasse (Tabelle erkennungsregel, Fachkonzept 11.7, 5.12): Sie schlagen beim
     * Einordnen die Klasse vor und sind Lernmaterial der lernenden Erkennung. Abgeschaltete stehen mit aktiv = false da.
     *
     * @return array<string, list<array{id: int, stichwort: string, aktiv: bool}>>
     */
    public function stichwoerter(): array
    {
        $je = [];
        foreach (DB::table('erkennungsregel')->orderBy('stichwort')->get(['id', 'dokumentklasse', 'stichwort', 'aktiv']) as $r) {
            $je[(string) $r->dokumentklasse][] = ['id' => (int) $r->id, 'stichwort' => (string) $r->stichwort, 'aktiv' => (bool) $r->aktiv];
        }

        return $je;
    }

    /**
     * Pflegt die Stichwörter einer Klasse in einem Vorgang: neue anlegen, bestehende ab- oder wieder einschalten.
     * Gelöscht wird nichts, damit nachvollziehbar bleibt, warum früher ein Vorschlag kam (G12).
     *
     * @param  list<int>  $aktiv  IDs der Stichwörter dieser Klasse, die aktiv sein sollen; alle anderen werden abgeschaltet
     * @param  list<string>  $neu  neue Stichwörter; schon vorhandene werden wieder eingeschaltet
     */
    public function stichwoerterPflegen(string $schluessel, array $aktiv, array $neu, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($schluessel, $aktiv, $neu, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Stichwörter der Dokumentklasse pflegen', kommentar: $kommentar);
            if (! DB::table('dokumentklasse')->where('schluessel', $schluessel)->exists()) {
                throw new \DomainException("Die Dokumentklasse „{$schluessel}“ gibt es nicht.");
            }
            $bisher = DB::table('erkennungsregel')->where('dokumentklasse', $schluessel)->pluck('aktiv', 'id');
            foreach ($bisher as $id => $war) {
                $soll = in_array((int) $id, $aktiv, true);
                if ((bool) $war !== $soll) {
                    DB::table('erkennungsregel')->where('id', $id)->update(['aktiv' => $soll]);
                }
            }
            foreach (array_unique(array_filter(array_map(fn (string $w): string => trim($w), $neu))) as $wort) {
                if (mb_strlen((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $wort)) < 4) {
                    throw new \DomainException("Das Stichwort „{$wort}“ ist zu kurz: Es braucht mindestens vier Buchstaben oder Ziffern.");
                }
                $vorhanden = DB::table('erkennungsregel')->where('dokumentklasse', $schluessel)->where('stichwort', $wort)->first(['id', 'aktiv']);
                if ($vorhanden === null) {
                    DB::table('erkennungsregel')->insert(['dokumentklasse' => $schluessel, 'stichwort' => $wort]);
                } elseif (! $vorhanden->aktiv) {
                    DB::table('erkennungsregel')->where('id', $vorhanden->id)->update(['aktiv' => true]);
                }
            }
        });
    }
}
