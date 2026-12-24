<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Anonymisieren vervollständigen (Fachkonzept 17.4; 25.11.2026).
 *
 *  1. Reine Portalkonten (nie eine Rolle in der Verwaltung) halten die Löschung nicht mehr auf; ihr Protokoll (Name, E-Mail)
 *     wird mit geschwärzt. Konten, die je eine Rolle hatten, bleiben: Wer gebucht oder entschieden hat, muss nachvollziehbar
 *     bleiben (GoBD).
 *  2. Befund: Die Schwärzung kannte mehrere Tabellen nicht, deren Einträge Anonymisierung mitschickt (Betroffenenanfrage,
 *     Namensantrag, Wiedervorlage, Ausschlussverfahren); sie brach dann ab. Ebenso bei Gästen ohne Mitgliedschaft.
 *
 * Auslagenanträge gehören weiter nicht dazu: Ihr Protokoll ist steuerlich relevant (§ 147 AO). Die Funktionen werden aus ihrem
 * heutigen Stand fortgeschrieben; passt eine Stelle nicht, bricht die Migration ab.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->ersetzen('protokoll_inhalt_partner', [
            "'kommunikationsvorgabe', 'notiz')" => "'kommunikationsvorgabe', 'notiz', 'betroffenenanfrage', 'partner_namensantrag', 'wiedervorlage')",
            "        WHEN p_tabelle = 'email_adresse_zustand'" => "        WHEN p_tabelle = 'mitgliedschaft_ausschluss'
          THEN (SELECT m.partner_id FROM mitgliedschaft m WHERE m.id = (p_inhalt ->> 'mitgliedschaft_id')::bigint)
        -- nur Konten, die nie eine Rolle in der Verwaltung hatten
        WHEN p_tabelle = 'users'
          THEN (SELECT b.partner_id FROM benutzer_partner b
                 WHERE b.user_id = (p_inhalt ->> 'id')::bigint AND NOT b.zweitkonto
                   AND NOT EXISTS (SELECT 1 FROM rolle_zuweisung r WHERE r.user_id = b.user_id)
                 ORDER BY lower(b.gueltig) DESC LIMIT 1)
        WHEN p_tabelle = 'email_adresse_zustand'",
        ]);
        $this->ersetzen('protokoll_schwaerzen_kern', [
            "'telefonnummer_zustand', 'merkmalswert_zustand', 'notiz']" => "'telefonnummer_zustand', 'merkmalswert_zustand', 'notiz',
                                             'betroffenenanfrage', 'partner_namensantrag', 'wiedervorlage', 'mitgliedschaft_ausschluss', 'users']",
            'IF NOT EXISTS (SELECT 1 FROM mitgliedschaft WHERE partner_id = p_partner_id)
               OR EXISTS' => 'IF (NOT EXISTS (SELECT 1 FROM mitgliedschaft WHERE partner_id = p_partner_id)
                -- Gäste ohne Mitgliedschaft: nur, wenn alle ihre Veranstaltungen vorbei sind (14.2)
                AND NOT EXISTS (SELECT 1 FROM veranstaltung_anmeldung a WHERE a.partner_id = p_partner_id))
               OR EXISTS (SELECT 1 FROM veranstaltung_anmeldung a JOIN veranstaltung v ON v.id = a.veranstaltung_id
                           WHERE a.partner_id = p_partner_id AND v.ende::date >= current_date
                             AND NOT EXISTS (SELECT 1 FROM mitgliedschaft m WHERE m.partner_id = p_partner_id))
               OR EXISTS',
            "               OR EXISTS (SELECT 1 FROM notiz WHERE partner_id = p_partner_id)\n" => "               OR EXISTS (SELECT 1 FROM notiz WHERE partner_id = p_partner_id)
               OR EXISTS (SELECT 1 FROM betroffenenanfrage WHERE partner_id = p_partner_id AND person <> 'Anonymisiert')
               OR EXISTS (SELECT 1 FROM partner_namensantrag WHERE partner_id = p_partner_id AND nachname <> 'Anonymisiert')
               OR EXISTS (SELECT 1 FROM wiedervorlage WHERE partner_id = p_partner_id AND titel <> 'Anonymisiert')
               OR EXISTS (SELECT 1 FROM users u JOIN benutzer_partner b ON b.user_id = u.id
                           WHERE b.partner_id = p_partner_id AND NOT b.zweitkonto AND u.name <> 'Anonymisiert'
                             AND NOT EXISTS (SELECT 1 FROM rolle_zuweisung r WHERE r.user_id = u.id))\n",
        ]);
    }

    /** @param  array<string, string>  $stellen */
    private function ersetzen(string $funktion, array $stellen): void
    {
        $text = (string) DB::scalar('select pg_get_functiondef(?::regproc)', ['fundus.'.$funktion]);
        foreach ($stellen as $alt => $neu) {
            if (substr_count($text, $alt) !== 1) {
                throw new RuntimeException("Die Funktion {$funktion} sieht anders aus als erwartet: {$alt}");
            }
            $text = str_replace($alt, $neu, $text);
        }
        DB::connection()->getPdo()->exec($text);
    }
};
