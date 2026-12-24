<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Antwort auf eine Mail mit dem Zweck der gewählten Vorlage (Fachkonzept 11.6; 5.12.2026).
 *
 * Kam eine Kündigung per Mail, geht die Kündigungsbestätigung als Antwort auf diese Mail hinaus („Re: …“, im Faden). Sie
 * muss trotzdem Zweck „kuendigungsbestaetigung“ tragen, damit Sperren, Einwilligungen und die Liste „Kündigung ohne
 * Bestätigung“ greifen. Bisher hatte nur eine Nachricht mit Zweck „antwort“ oder „weiterleitung“ eine Eingangsmail.
 *
 *   nachricht_eingangsmail_passt   Antwort und Weiterleitung nennen weiter immer ihre Eingangsmail; jede andere Nachricht
 *                                  darf eine nennen (dann ist sie eine Antwort mit eigenem Zweck), außer der Kontaktantwort,
 *                                  die zu einem Formulareingang gehört.
 *   nachricht_je_mail_eine_antwort gilt jetzt für jede Antwort auf eine Mail, nicht nur für Zweck „antwort“.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE nachricht DROP CONSTRAINT nachricht_eingangsmail_passt,
                ADD CONSTRAINT nachricht_eingangsmail_passt CHECK (
                    (zweck NOT IN ('antwort', 'weiterleitung') OR eingangsmail_id IS NOT NULL)
                    AND (zweck <> 'kontaktantwort' OR eingangsmail_id IS NULL));

            DROP INDEX nachricht_je_mail_eine_antwort;
            CREATE UNIQUE INDEX nachricht_je_mail_eine_antwort ON nachricht (eingangsmail_id) WHERE zweck <> 'weiterleitung';
        SQL);
    }
};
