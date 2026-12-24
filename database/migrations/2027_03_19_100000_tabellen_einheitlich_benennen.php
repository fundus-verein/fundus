<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 31 Tabellen nach einem einheitlichen Namensschema umbenennen (24.11.2026, Entscheidung „Alle 31
 * umbenennen“; Regeln in docs/technik/datenmodell.md › Namensschema, Entscheidung E-46).
 *
 * Kurz die Regeln, denen die neuen Namen folgen:
 *
 *   - Teil oder Folge einer Hauptsache heißt `<hauptsache>_<teil>`, immer mit Unterstrich
 *     (antragsversion → antrag_version, wie schon antrag_notiz).
 *   - Feste Endungen: `_aenderung` für eine beantragte Änderung mit Zweitfreigabe (statt `_antrag`, weil
 *     „Antrag“ in Fundus der Förderantrag ist), `_lauf`, `_anlage`, `_ereignis`.
 *   - Verknüpfungen heißen `<a>_<b>` (rollenrecht → rolle_recht), keine Abkürzungen (mv_ → versammlung_).
 *   - Eine Verweisspalte heißt wie ihre Zieltabelle plus `_id` (dokumentversion_id → dokument_version_id).
 *
 * Was hier passiert, alles in einer Transaktion:
 *
 *   1. Tabellen und Verweisspalten umbenennen. PostgreSQL führt Fremdschlüssel, Rechte (E-23), Trigger und
 *      Sichten über die interne Nummer der Tabelle mit; es wird nichts kopiert, keine Zeile ändert sich, und
 *      darum entsteht dabei auch kein Protokolleintrag.
 *   2. Namen von Constraints, Indizes und Sequenzen an den neuen Tabellennamen anpassen, damit
 *      Fehlermeldungen („verletzt rolle_zuweisung_vier_augen“) zur Tabelle passen.
 *   3. Datenbankfunktionen neu anlegen, deren Quelltext alte Namen enthält. PL/pgSQL speichert den Quelltext
 *      als Text, der Name einer Tabelle darin wird erst beim Aufruf aufgelöst.
 *   4. Das Änderungsprotokoll wird nie geändert (E-05): Ältere Einträge stehen weiter unter dem alten Namen.
 *      Darum hält `protokoll_tabellenname` fest, welcher alte Name zu welchem neuen gehört. Verlauf, Suche,
 *      Schwärzen und Löschen lesen beide Namen (App\Protokoll\FruehereTabellennamen; in der Datenbank die drei
 *      Funktionen unten, die das Protokoll nach Tabellennamen lesen).
 *
 * Die Namen der Datenbankfunktionen (z. B. pruefe_rollenzuweisung) und der Trigger, die wie ihre Funktion
 * heißen (dokumentversion_schuetzen), bleiben: Sie sind keine Tabellen, ihre Namen stehen im Code und in der
 * Doku, und Trigger und Funktion sollen gleich heißen.
 */
return new class extends Migration
{
    /** alter Name => neuer Name */
    private const array TABELLEN = [
        'geldkonto_antrag' => 'geldkonto_aenderung',
        'beitragssatz_antrag' => 'beitragssatz_aenderung',
        'parameter_antrag' => 'parameter_aenderung',
        'kontoaenderung' => 'bankverbindung_aenderung',
        'antragsversion' => 'antrag_version',
        'antragsstatus' => 'antrag_status',
        'antragsstatus_uebergang' => 'antrag_status_uebergang',
        'beschlussverweis' => 'beschluss_verweis',
        'buchungszeile' => 'buchung_zeile',
        'dokumentversion' => 'dokument_version',
        'dokumentbezug' => 'dokument_bezug',
        'dokumentteil' => 'dokument_teil',
        'ruecklagenbewegung' => 'ruecklage_bewegung',
        'amtsbesetzung' => 'amt_besetzung',
        'dienstzusage' => 'dienst_zusage',
        'stapelseite' => 'stapelanalyse_seite',
        'mitgliedschaftsstatus' => 'mitgliedschaft_status',
        'mitgliedsart_zuordnung' => 'mitgliedschaft_mitgliedsart',
        'gruppenzugehoerigkeit' => 'gruppe_partner',
        'lastschriftposition' => 'lastschriftlauf_position',
        'rollenrecht' => 'rolle_recht',
        'rollenzuweisung' => 'rolle_zuweisung',
        'konto_partner' => 'benutzer_partner',
        'zusammenfassung_stand' => 'benutzer_zusammenfassung',
        'eingangsmail_anhang' => 'eingangsmail_anlage',
        'formularanlage' => 'formulareingang_anlage',
        'sicherungslauf' => 'sicherung_lauf',
        'adressabgleich' => 'adressabgleich_lauf',
        'mv_geborene_stimmberechtigte' => 'versammlung_geborene_stimmberechtigte',
        'inventar_kein_gegenstand' => 'bestandsbestaetigung_leer',
        'nachkontrolle_meldung' => 'nachkontrolle_ereignis',
    ];

    /** Verweisspalten, die nach einer umbenannten Tabelle heißen: alter Name => neuer Name */
    private const array SPALTEN = [
        'dokumentversion_id' => 'dokument_version_id',
        'lastschriftposition_id' => 'lastschriftlauf_position_id',
        'adressabgleich_id' => 'adressabgleich_lauf_id',
        'amtsbesetzung_id' => 'amt_besetzung_id',
        'antragsversion_id' => 'antrag_version_id',
    ];

    /** Funktionen, die das Änderungsprotokoll nach Tabellennamen lesen; sie bekommen alten und neuen Namen (Schritt 4). */
    private const array PROTOKOLL_LESER = ['betriebsphase_pruefen', 'dokument_loeschen', 'protokoll_schwaerzen_kern'];

    public function up(): void
    {
        // 1. Tabellen und Verweisspalten
        foreach (self::TABELLEN as $alt => $neu) {
            DB::statement("ALTER TABLE {$alt} RENAME TO {$neu}");
        }
        foreach (self::SPALTEN as $alt => $neu) {
            foreach (DB::select("select table_name from information_schema.columns where table_schema = 'fundus' and column_name = ?", [$alt]) as $t) {
                DB::statement("ALTER TABLE {$t->table_name} RENAME COLUMN {$alt} TO {$neu}");
            }
        }

        // 2. Namen der Constraints, Indizes und Sequenzen
        $this->nebennamenAnpassen();

        // 3. Funktionen mit alten Namen im Quelltext
        $this->funktionenNeuAnlegen();

        // 4. Alte Namen für das Änderungsprotokoll
        $this->protokollFuerAlteNamen();
    }

    private function nebennamenAnpassen(): void
    {
        foreach (self::TABELLEN as $alt => $neu) {
            $praefix = $alt.'\_%';

            foreach (DB::select('select conname from pg_constraint where conrelid = ?::regclass and conname like ? order by conname', [$neu, $praefix]) as $c) {
                // Umbenennen eines Constraints benennt seinen Index mit um
                if (($name = $this->praefixTauschen($c->conname, $alt, $neu)) !== null) {
                    DB::statement(sprintf('ALTER TABLE %s RENAME CONSTRAINT %s TO %s', $neu, $c->conname, $name));
                }
            }
            foreach (DB::select("select indexname from pg_indexes where schemaname = 'fundus' and tablename = ? and indexname like ? order by indexname", [$neu, $praefix]) as $i) {
                if (($name = $this->praefixTauschen($i->indexname, $alt, $neu)) !== null) {
                    DB::statement(sprintf('ALTER INDEX %s RENAME TO %s', $i->indexname, $name));
                }
            }
            foreach (DB::select(
                "select s.relname from pg_class s join pg_depend d on d.objid = s.oid and d.deptype in ('a', 'i')
                  where s.relkind = 'S' and d.refobjid = ?::regclass and s.relname like ?",
                [$neu, $praefix],
            ) as $s) {
                if (($name = $this->praefixTauschen($s->relname, $alt, $neu)) !== null) {
                    DB::statement(sprintf('ALTER SEQUENCE %s RENAME TO %s', $s->relname, $name));
                }
            }
        }

        // Namen, die eine umbenannte Verweisspalte enthalten (kontoumsatz_dokumentversion_id_fkey …), auf allen Tabellen
        foreach (self::SPALTEN as $alt => $neu) {
            $muster = '/(^|_)'.$alt.'(_|$)/';
            foreach (DB::select("select conrelid::regclass::text as tabelle, conname from pg_constraint where connamespace = 'fundus'::regnamespace and conname like ?", ['%'.$alt.'%']) as $c) {
                $name = $this->kurz((string) preg_replace($muster, '${1}'.$neu.'${2}', $c->conname));
                DB::statement(sprintf('ALTER TABLE %s RENAME CONSTRAINT %s TO %s', $c->tabelle, $c->conname, $name));
            }
            foreach (DB::select("select indexname from pg_indexes where schemaname = 'fundus' and indexname like ?", ['%'.$alt.'%']) as $i) {
                DB::statement(sprintf('ALTER INDEX %s RENAME TO %s', $i->indexname, $this->kurz((string) preg_replace($muster, '${1}'.$neu.'${2}', $i->indexname))));
            }
        }
    }

    /**
     * Name eines Constraints, Index oder einer Sequenz nach dem Tabellenpräfix; null, wenn er schon
     * mit dem neuen Namen beginnt (adressabgleich hatte etwa schon den Primärschlüssel adressabgleich_lauf_pkey).
     */
    private function praefixTauschen(string $name, string $alt, string $neu): ?string
    {
        return str_starts_with($name, $neu.'_') ? null : $this->kurz($neu.substr($name, strlen($alt)));
    }

    /** PostgreSQL kürzt längere Namen stillschweigend; das soll hier nie unbemerkt passieren. */
    private function kurz(string $name): string
    {
        if (strlen($name) > 63) {
            throw new RuntimeException("Name zu lang für PostgreSQL (63 Zeichen): {$name}");
        }

        return $name;
    }

    private function funktionenNeuAnlegen(): void
    {
        $alle = self::TABELLEN + self::SPALTEN;
        uksort($alle, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $muster = '\m('.implode('|', array_keys($alle)).')\M';

        $funktionen = DB::select(
            "select p.oid, p.proname, pg_get_functiondef(p.oid) as def from pg_proc p
              where p.pronamespace = 'fundus'::regnamespace and p.prosrc ~ ? order by p.proname",
            [$muster],
        );
        foreach ($funktionen as $f) {
            $def = $f->def;
            if (in_array($f->proname, self::PROTOKOLL_LESER, true)) {
                $def = $this->protokollLeser($f->proname, $def);
            }
            // Ganze Bezeichner ersetzen: weder Buchstabe, Ziffer noch Unterstrich davor oder dahinter,
            // damit z. B. der Funktionsname pruefe_rollenzuweisung und adressabgleich_ergebnis bleiben.
            foreach ($alle as $alt => $neu) {
                $def = (string) preg_replace('/(?<![a-z0-9_@])'.$alt.'(?![a-z0-9_@])/', $neu, $def);
            }
            // Quelltext aus pg_get_functiondef, darum ohne Vorbereitung ausführen: Ein Fragezeichen im Rumpf
            // wäre sonst ein Platzhalter.
            DB::getPdo()->exec((string) preg_replace('/@@([a-z_]+)@@/', '$1', $def));
        }
    }

    /**
     * Die drei Funktionen, die Protokolleinträge nach Tabellennamen auswählen, sollen ältere Einträge unter dem
     * alten Namen weiter finden. Die alten Namen werden hier in einer Schreibweise eingesetzt, die die
     * anschließende Ersetzung nicht trifft („@@alt@@“); vor dem Anlegen wird sie zurückgewandelt.
     */
    private function protokollLeser(string $funktion, string $def): string
    {
        $ersetzungen = match ($funktion) {
            'betriebsphase_pruefen' => [
                "tabelle IN ('partner', 'rollenzuweisung'," => "tabelle IN ('partner', 'rolle_zuweisung', '@@rollenzuweisung@@',",
            ],
            'dokument_loeschen' => [
                "tabelle IN ('dokumentversion', 'dokumentbezug')" => "tabelle IN ('dokument_version', 'dokument_bezug', '@@dokumentversion@@', '@@dokumentbezug@@')",
            ],
            'protokoll_schwaerzen_kern' => [
                "ARRAY['dokument', 'dokumentversion', 'dokumentbezug']" => "ARRAY['dokument', 'dokument_version', 'dokument_bezug', '@@dokumentversion@@', '@@dokumentbezug@@']",
            ],
            default => throw new LogicException("Für {$funktion} ist keine Ersetzung vorgesehen."),
        };
        foreach ($ersetzungen as $vorher => $nachher) {
            if (substr_count($def, $vorher) !== 1) {
                throw new RuntimeException("{$funktion}: erwartete Stelle „{$vorher}“ nicht genau einmal gefunden.");
            }
            $def = str_replace($vorher, $nachher, $def);
        }

        return $def;
    }

    private function protokollFuerAlteNamen(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE protokoll_tabellenname (
                alt           text PRIMARY KEY CHECK (alt ~ '^[a-z_][a-z0-9_]*$'),
                neu           text NOT NULL CHECK (neu ~ '^[a-z_][a-z0-9_]*$' AND neu <> alt),
                umbenannt_am  date NOT NULL
            )
        SQL);
        Rechte::lesen('protokoll_tabellenname');
        Protokoll::fuehren('protokoll_tabellenname', 'alt');

        foreach (self::TABELLEN as $alt => $neu) {
            DB::table('protokoll_tabellenname')->insert(['alt' => $alt, 'neu' => $neu, 'umbenannt_am' => DB::raw('current_date')]);
        }
    }
};
