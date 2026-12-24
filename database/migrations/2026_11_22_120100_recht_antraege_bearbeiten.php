<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Neues Recht „Anträge bearbeiten“ (Fachkonzept 4.3, 13.4 bis 13.6): Anträge erfassen, Status
 * wechseln, Rückfragen stellen und Antworten erfassen, interne Notizen schreiben, Entscheidungen
 * mit ihrem Beschluss eintragen.
 *
 * Die Rechtematrix (4.3) kennt nur „Anträge sehen“ und „Über Anträge abstimmen“. Antragsbetreuer
 * ist ein Vorstandsmitglied (13.6), darum Startwert: die Rollen mit „Abstimmen“ (Vorsitz,
 * Stellvertretung, Vorstandsmitglied) und die Schriftführung. Der Verein kann das ändern.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
            SELECT 'antraege_bearbeiten', 'Anträge bearbeiten', 'schreiben', true,
                   'Vorstand & Anträge', '4.3, 13.4–13.6', max(reihenfolge) + 1
              FROM recht
        SQL);
        foreach (['vorsitz', 'stellv_vorsitz', 'vorstand', 'schriftfuehrung'] as $rolle) {
            DB::insert(
                "insert into rollenrecht (rolle, recht, gueltig) values (?, 'antraege_bearbeiten', daterange(null, null))",
                [$rolle],
            );
        }
    }
};
