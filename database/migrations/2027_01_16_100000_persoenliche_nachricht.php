<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Persönliche Nachricht an eine Person (Fachkonzept 11.3; 20.11.2026): Mail oder Brief direkt aus der
 * Partneransicht, Betreff und Text frei, Anrede und Gruß aus der Vorlage (App\Kommunikation\PersoenlicheNachrichten).
 *
 *   kommunikationszweck „persoenlich“   eigener Zweck für Vorlagen und Kommunikationsverlauf. Keine Einwilligung:
 *                                       Einzelkorrespondenz im bestehenden Verhältnis, keine Werbung. Kanal E-Mail
 *                                       oder Brief, den die schreibende Person wählt.
 *
 * Keine neue Tabelle: Die Nachricht ist eine Einzelnachricht (nachricht ohne Aussendung) wie Mahnung oder
 * Vorabankündigung. Eine Aussendung mit diesem Zweck lehnt der Dienst ab (eigene Platzhalter ohne Bezug).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::insert(
            'insert into kommunikationszweck (schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele, standardkanal)
             values (?, ?, ?, ?, ?, ?::text[], ?)',
            ['persoenlich', 'Persönliche Nachricht', false, 'nie', null, '{email,brief}', 'email'],
        );
    }
};
