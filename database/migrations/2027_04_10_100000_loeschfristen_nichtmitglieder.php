<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Löschfristen für Personen ohne Mitgliedschaft (Fachkonzept 17.4): Spender, Helfer, abgelehnte oder zurückgezogene
 * Förderanträge. Die Löschliste (App\Datenschutz\Loeschliste) liest sie aus dem Katalog aufbewahrungsklasse; die
 * Tabelle ist schon protokolliert und für die Anwendung nur lesbar.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            ['spender', 'Spender ohne Mitgliedschaft (Stammdaten)', 36, 'Ende des Kalenderjahres', 'Fachkonzept 17.4; Beginn: Ende des Jahres der letzten Spende; mit Zuwendungsbestätigung wie diese (Bücher, 10 Jahre)'],
            ['helfer', 'Helfer ohne Mitgliedschaft', 12, 'Ende des Kalenderjahres', 'Fachkonzept 17.4; Beginn: Ende des Jahres des letzten Dienstes'],
            ['foerderantrag_abgelehnt', 'Abgelehnte oder zurückgezogene Förderanträge', 36, 'Ende des Kalenderjahres', 'Fachkonzept 17.4; Beginn: Ende des Entscheidungsjahres'],
        ] as $klasse) {
            DB::insert('insert into aufbewahrungsklasse (schluessel, bezeichnung, frist_monate, beginn, grundlage) values (?, ?, ?, ?, ?)', $klasse);
        }
    }
};
