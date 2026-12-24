<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Partnerart „Familie“ (18.11.2026; Fachkonzept 5.4.1): ein Ehepaar oder eine Familie als ein Partner
 * mit frei geführtem Namen („Anna u. Ben Muster“), ohne Geschlecht, Geburtsdatum und Rechtsform, als Mitglied
 * mit einer Stimme. Weil die Altdaten solche Mitglieder als eine Zeile führen, die Pflicht zum Mindestalter
 * (nur natürliche Personen) und Stimmrecht je Mitgliedschaft aber gleich bleiben, ist das ein eigener Typ
 * und keine Anrede.
 *
 *   - partner.typ erlaubt zusätzlich „familie“.
 *   - Der Name einer Familie steht wie bei Organisationen in organisationsname (keine neue Tabelle, E-37);
 *     der Trigger organisationsname_typ lässt beide Typen zu. personenname und personendaten gibt es
 *     weiter nur für „person“.
 *   - organisationsname.briefanrede: abweichende Briefanrede. Leer heißt bei Organisationen „Sehr geehrte
 *     Damen und Herren“ und bei Familien „Sehr geehrte Familie“ plus letztes Wort des Namens.
 *   - Freie Merkmale mit „gilt für beide“ gelten auch für Familien (merkmalswert_pruefen).
 *
 * Rechte (E-23) ändern sich nicht: Es kommen keine Tabellen dazu.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE partner DROP CONSTRAINT partner_typ_check');
        DB::statement("ALTER TABLE partner ADD CONSTRAINT partner_typ_check CHECK (typ IN ('person', 'organisation', 'familie'))");

        DB::statement('ALTER TABLE organisationsname ADD COLUMN briefanrede text');

        // Der Typ-Trigger bekommt eine Liste erlaubter Typen statt genau eines
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION pruefe_partnertyp() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                typ text;
            BEGIN
                SELECT p.typ INTO typ FROM partner p WHERE p.id = NEW.partner_id;
                IF typ IS NULL OR NOT (typ = ANY (TG_ARGV)) THEN
                    RAISE EXCEPTION '% gibt es nur für Partner vom Typ „%“ (Partner % ist „%“).',
                        TG_TABLE_NAME, array_to_string(TG_ARGV, '“ oder „'), NEW.partner_id, coalesce(typ, '?')
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            DROP TRIGGER organisationsname_typ ON organisationsname;
            CREATE TRIGGER organisationsname_typ BEFORE INSERT OR UPDATE OF partner_id ON organisationsname
                FOR EACH ROW EXECUTE FUNCTION pruefe_partnertyp('organisation', 'familie');
        SQL);

        // Merkmale „für beide“ gelten für alle Partnertypen: die Typliste in der Prüfung erweitern
        $quelle = (string) DB::scalar("select pg_get_functiondef('merkmalswert_pruefen'::regproc)");
        $neu = str_replace("v_typ IN ('person', 'organisation')", "v_typ IN ('person', 'organisation', 'familie')", $quelle);
        if ($neu === $quelle) {
            throw new RuntimeException('merkmalswert_pruefen() hat nicht die erwartete Form.');
        }
        // Kein DB::unprepared(): PHPStan verlangt dort ein Literal, die Funktionsdefinition ist aber berechnet
        DB::connection()->getPdo()->exec($neu);
    }
};
