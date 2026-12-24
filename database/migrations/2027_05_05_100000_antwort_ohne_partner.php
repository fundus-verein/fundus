<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * E-Mails beantworten, ohne einen Partner anzulegen (Fachkonzept 11.6; 18.12.2026, Entscheidung „Ja, nur neutrale
 * Vorlagen“).
 *
 * Bisher ließ sich eine Mail erst beantworten, wenn ihr Partner bestätigt war. Jetzt geht eine Antwort auch ohne Partner an
 * die Absenderadresse der Mail. Sie ist gebaut wie die Antwort auf eine Kontaktanfrage: ohne Vorlage und Kanalwahl, nur per
 * Mail, Text mit Rahmen als Momentaufnahme. Darin stehen keine Platzhalter mit Partnerdaten: Ein gefälschter Absender
 * erfährt so nichts aus Fundus.
 *
 *   nachricht_ohne_partner          Ohne Partner jetzt auch Zweck „antwort“.
 *   nachricht_ohne_vorlage          Ohne Vorlage sind Weiterleitung, Kontaktantwort und die Antwort ohne Partner; eine
 *                                   Antwort an einen Partner hat weiter immer ihre Vorlage.
 *   nachricht_ohne_vorlage_nur_email, nachricht_ohne_vorlage_adresse
 *                                   Gelten jetzt für jede Nachricht ohne Vorlage statt für eine Liste von Zwecken: Was ohne
 *                                   Vorlage entsteht, geht nur per Mail, nie in einer Aussendung, an eine gültige Adresse.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE nachricht
                DROP CONSTRAINT nachricht_ohne_partner,
                DROP CONSTRAINT nachricht_ohne_vorlage,
                DROP CONSTRAINT nachricht_ohne_vorlage_nur_email,
                DROP CONSTRAINT nachricht_ohne_vorlage_adresse,
                ADD CONSTRAINT nachricht_ohne_partner
                    CHECK (partner_id IS NOT NULL OR zweck IN ('weiterleitung', 'kontaktantwort', 'antwort')),
                ADD CONSTRAINT nachricht_ohne_vorlage
                    CHECK ((vorlage_fassung_id IS NULL) = (zweck IN ('weiterleitung', 'kontaktantwort') OR (zweck = 'antwort' AND partner_id IS NULL))),
                ADD CONSTRAINT nachricht_ohne_vorlage_nur_email
                    CHECK (vorlage_fassung_id IS NOT NULL OR (kanal = 'email' AND aussendung_id IS NULL)),
                ADD CONSTRAINT nachricht_ohne_vorlage_adresse
                    CHECK (vorlage_fassung_id IS NOT NULL OR ziel ~ '^[^@\s<>]+@[^@\s<>]+\.[^@\s<>]+$');

            COMMENT ON COLUMN nachricht.partner_id IS 'Empfänger; leer nur bei Weiterleitung an Benutzer oder freie Adresse, bei Antwort auf Kontaktanfrage und bei Antwort auf eine Mail ohne Partner';
        SQL);
    }
};
