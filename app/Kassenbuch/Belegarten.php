<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Support\Datenbank\Katalogschluessel;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Katalog der Belegarten (Fachkonzept 10.6). Die Dokumentklasse legt fest, unter welcher Art eine
 * hochgeladene Datei abgelegt wird und wer sie sehen darf; leer heißt „ohne Datei“ (wie beim Eigenbeleg).
 *
 * Die Datenbank prüft (Trigger belegart_pflegen): nichts löschen, Schlüssel bleibt, feste Arten bleiben
 * aktiv und behalten ihre Dokumentklasse, eine aktive Belegart hat eine aktive Dokumentklasse.
 */
final class Belegarten
{
    /** @var list<string> */
    public const SPALTEN = ['bezeichnung', 'dokumentklasse', 'aktiv'];

    /** @return list<\stdClass> alle Arten, auch abgeschaltete, in Anzeigereihenfolge */
    public function alle(): array
    {
        return array_values(DB::select(
            'select b.*, d.bezeichnung as dokumentklasse_bezeichnung
               from belegart b
               left join dokumentklasse d on d.schluessel = b.dokumentklasse
              order by b.reihenfolge',
        ));
    }

    /** @return string der neue Schlüssel */
    public function anlegen(string $bezeichnung, ?string $dokumentklasse): string
    {
        return DB::transaction(function () use ($bezeichnung, $dokumentklasse): string {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Belegart anlegen');
            $schluessel = Katalogschluessel::neu('belegart', $bezeichnung);
            DB::table('belegart')->insert([
                'schluessel' => $schluessel,
                'bezeichnung' => trim($bezeichnung),
                'dokumentklasse' => $dokumentklasse,
                'reihenfolge' => 1 + (int) DB::table('belegart')->max('reihenfolge'),
            ]);

            return $schluessel;
        });
    }

    /** @param  array<string, mixed>  $werte  nur Spalten aus SPALTEN */
    public function aendern(string $schluessel, array $werte, ?string $kommentar = null): void
    {
        $unbekannt = array_diff(array_keys($werte), self::SPALTEN);
        if ($unbekannt !== []) {
            throw new \InvalidArgumentException('Unbekannte Spalten: '.implode(', ', $unbekannt));
        }
        if (array_key_exists('bezeichnung', $werte)) {
            $werte['bezeichnung'] = trim((string) $werte['bezeichnung']);
        }

        DB::transaction(function () use ($schluessel, $werte, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Belegart ändern', kommentar: $kommentar);
            if (DB::table('belegart')->where('schluessel', $schluessel)->update($werte) !== 1) {
                throw new \DomainException("Die Belegart „{$schluessel}“ gibt es nicht.");
            }
        });
    }
}
