<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Antworten aus dem Vereinspostfach mit Fadenbezug (Fachkonzept 11.3, 11.6).
 *
 *   nachricht.in_antwort_auf, referenzen   Kennungen der Mail, auf die Fundus antwortet (Kopfzeilen
 *                                          In-Reply-To und References), damit das Mailprogramm des
 *                                          Empfängers die Antwort in den Faden einsortiert
 *   nachricht.eingangsmail_id              die Mail, auf die diese Nachricht antwortet; nur beim Zweck „antwort“
 *   eingangsmail.nachricht_id              die Nachricht von Fundus, auf die diese Mail antwortet
 *                                          (über In-Reply-To/References erkannt); nur Hinweis, keine Zuordnung
 *
 * Eine Antwort ist eine gewöhnliche Nachricht (Momentaufnahme, Kanalwahl, Versand in Wellen, Zustellereignisse)
 * mit dem neuen Zweck „antwort“: Der Verein legt dafür eine E-Mail-Vorlage an, der Text kommt aus dem Platzhalter
 * {{antworttext}}. Hart in der Datenbank: Eine Nachricht mit Zweck „antwort“ gehört zu genau einer Mail und
 * umgekehrt hängt nur eine Antwort an einer Mail.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE nachricht ADD COLUMN in_antwort_auf text');
        DB::statement("ALTER TABLE nachricht ADD COLUMN referenzen text[] NOT NULL DEFAULT '{}'");
        DB::statement('ALTER TABLE nachricht ADD COLUMN eingangsmail_id bigint REFERENCES eingangsmail (id)');
        DB::statement("ALTER TABLE nachricht ADD CONSTRAINT nachricht_antwort_mit_mail CHECK ((zweck = 'antwort') = (eingangsmail_id IS NOT NULL))");
        DB::statement("ALTER TABLE nachricht ADD CONSTRAINT nachricht_antwort_nur_per_email CHECK (zweck <> 'antwort' OR kanal = 'email')");
        // Referenzen ohne In-Reply-To ergeben keinen Faden
        DB::statement("ALTER TABLE nachricht ADD CONSTRAINT nachricht_referenzen_mit_antwort CHECK (referenzen = '{}' OR in_antwort_auf IS NOT NULL)");
        // Eine Mail wird höchstens einmal beantwortet; dient zugleich als Index für „wurde beantwortet?“
        DB::statement('CREATE UNIQUE INDEX nachricht_je_mail_eine_antwort ON nachricht (eingangsmail_id) WHERE eingangsmail_id IS NOT NULL');

        DB::statement('ALTER TABLE eingangsmail ADD COLUMN nachricht_id bigint REFERENCES nachricht (id)');

        // Katalogeintrag wie die Zwecke aus der Kanalwahl-Migration: ohne Einwilligung (Antwort auf Anfrage), nur E-Mail
        DB::insert(
            'insert into kommunikationszweck (schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele, standardkanal)
             values (?, ?, ?, ?, ?, ?::text[], ?)',
            ['antwort', 'Antwort auf eine E-Mail', false, 'nie', null, '{email}', 'email'],
        );
    }
};
