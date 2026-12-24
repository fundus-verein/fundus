<?php

declare(strict_types=1);

namespace Tests\Feature\Datenbank;

use App\Filament\Tabelle\Stammdatenspalten;
use App\Listen\Stammdatenfelder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regel (30.11.2026): Jedes Stammdatenfeld lässt sich in einer Liste ansehen, filtern und exportieren, oder es
 * gibt einen genannten Grund, warum nicht. Geprüft wird das Datenbankschema gegen Stammdatenfelder::ABDECKUNG. Eine
 * neue Spalte oder Tabelle ohne Eintrag macht die CI rot; der Fehler sagt, wo sie nachzutragen ist.
 */
final class StammdatenfelderErreichbarTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, list<string>> Tabelle => fachliche Spalten (ohne id, gueltig und Fremdschlüssel) */
    private function schema(): array
    {
        $spalten = [];
        foreach (DB::select("select c.table_name as t, c.column_name as c from information_schema.columns c
            where c.table_schema = 'fundus' and c.table_name = any(?::text[])
              and c.column_name not in ('id', 'gueltig')
              and not exists (select 1 from pg_constraint k join pg_attribute a on a.attrelid = k.conrelid and a.attnum = any(k.conkey)
                               where k.contype = 'f' and k.conrelid = ('fundus.' || c.table_name)::regclass and a.attname = c.column_name)
            order by c.table_name, c.ordinal_position",
            ['{'.implode(',', Stammdatenfelder::TABELLEN).'}']) as $z) {
            $spalten[(string) $z->t][] = (string) $z->c;
        }

        return $spalten;
    }

    #[Test]
    public function jede_stammdatenspalte_hat_ihren_platz_in_einer_liste(): void
    {
        $fehlend = [];
        foreach ($this->schema() as $tabelle => $spalten) {
            foreach ($spalten as $spalte) {
                if (! array_key_exists("{$tabelle}.{$spalte}", Stammdatenfelder::ABDECKUNG)) {
                    $fehlend[] = "{$tabelle}.{$spalte}";
                }
            }
        }

        $this->assertSame([], $fehlend, 'Bitte in Stammdatenfelder::ABDECKUNG eintragen: als Feld des Katalogs (feld:…), als Spalte einer Fachliste (liste:…) oder mit Grund (ohne:…)');
    }

    #[Test]
    public function abdeckung_nennt_nur_vorhandene_spalten_felder_und_listen(): void
    {
        $schema = $this->schema();
        $felder = app(Stammdatenfelder::class)->alle(now()->toDateString());
        $fehler = [];
        foreach (Stammdatenfelder::ABDECKUNG as $wo => $wie) {
            [$tabelle, $spalte] = explode('.', $wo, 2);
            if (! in_array($spalte, $schema[$tabelle] ?? [], true)) {
                $fehler[] = "{$wo}: gibt es nicht (mehr)";
            }
            [$art, $ziel] = explode(':', $wie, 2);
            match ($art) {
                // Einwilligungen und Merkmale gibt es je Zweck bzw. Definition (einwilligung_…, merkmal_…)
                'feld' => in_array($ziel, ['einwilligung', 'merkmal', Stammdatenspalten::IBAN], true) || isset($felder[$ziel]) ?: $fehler[] = "{$wo}: kein Feld „{$ziel}“ im Katalog",
                'liste' => $this->listeZeigt($ziel, $spalte) ?: $fehler[] = "{$wo}: {$ziel} zeigt die Spalte nicht",
                'ohne' => trim($ziel) !== '' ?: $fehler[] = "{$wo}: Grund fehlt",
                default => $fehler[] = "{$wo}: unbekannte Art „{$art}“",
            };
        }

        $this->assertSame([], $fehler);
    }

    #[Test]
    public function jede_tabelle_des_bereichs_mitglieder_ist_eingeordnet(): void
    {
        $tabellen = array_map(fn (\stdClass $z): string => (string) $z->t, DB::select(
            "select c.relname as t from pg_class c join pg_namespace n on n.oid = c.relnamespace
              where n.nspname = 'fundus' and c.relkind in ('r', 'p') and obj_description(c.oid) like 'Mitglieder:%' order by 1"));
        $offen = array_values(array_diff($tabellen, Stammdatenfelder::TABELLEN, array_keys(Stammdatenfelder::KEINE_STAMMDATEN)));

        $this->assertSame([], $offen, 'Neue Tabelle im Bereich Mitglieder: in Stammdatenfelder::TABELLEN (Stammdaten) oder KEINE_STAMMDATEN (mit Grund) aufnehmen');
    }

    #[Test]
    public function jedes_feld_des_katalogs_laesst_sich_abfragen(): void
    {
        // Jeder Ausdruck einmal gegen die Datenbank: Tippfehler im SQL fallen hier auf, nicht erst in der Liste
        foreach (app(Stammdatenfelder::class)->alle(now()->toDateString()) as $schluessel => $feld) {
            [$sql, $werte] = Stammdatenfelder::ausdruck($feld, 'p.id', 'm.id', now()->toDateString());
            DB::query()->from('partner as p')->leftJoin('mitgliedschaft as m', 'm.partner_id', '=', 'p.id')
                ->selectSub($sql, 'wert')->addBinding($werte, 'select')->limit(1)->get();
            $this->addToAssertionCount(1);
            $this->assertMatchesRegularExpression('/^[a-z0-9_]+$/', $schluessel);
        }
    }

    /** Die Seite gibt es, und sie nennt die Spalte („liste:Klasse#spalte“, wenn sie dort anders heißt) */
    private function listeZeigt(string $ziel, string $spalte): bool
    {
        [$klasse, $name] = array_pad(explode('#', $ziel, 2), 2, $spalte);
        $datei = app_path('Filament/Seiten/'.str_replace('\\', '/', $klasse).'.php');

        // Spalten aus der Fabrik ohne Namen (Spalte::mitgliedsnummer()) stehen als Aufruf da
        $text = str_contains($name, '::') ? $name : "'{$name}'";

        return is_file($datei) && str_contains((string) file_get_contents($datei), $text);
    }
}
