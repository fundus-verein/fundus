<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Suchform eines Textes (Suchsprache V14, 6.12.2026).
 *
 * Jede Suche verglich bisher mit `ilike`: „Müller“ fand „Mueller“ nicht, „Strasse“ nicht „Straße“, „Jose“ nicht
 * „José“. suchform() bringt beide Seiten auf eine Schreibweise: Kleinbuchstaben, ä/ö/ü → ae/oe/ue, ß → ss, æ/œ →
 * ae/oe, Akzente weg. App\Support\Suche\Suchmuster::form() rechnet in PHP genau dasselbe (ein Test vergleicht beide).
 *
 * IMMUTABLE ohne Unterabfrage: Der Planer setzt sie als Ausdruck ein, und ein Index auf suchform(spalte) ist möglich,
 * falls eine Messung ihn einmal verlangt. Bewusst ohne die Erweiterung unaccent: Deren Wörterbuch ist nur STABLE und
 * hängt an einer Datei des Servers; translate() ist überall gleich. Die Großbuchstaben stehen mit in der Liste, damit das
 * Ergebnis nicht von der Zeichentabelle (LC_CTYPE) des Servers abhängt.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION suchform(p_text text)
            RETURNS text
            LANGUAGE sql IMMUTABLE PARALLEL SAFE STRICT
            AS $$
                SELECT replace(replace(replace(replace(replace(replace(
                    lower(translate(p_text,
                        'ÄÖÜÆŒÀÁÂÃÅĀĂĄÇĆČĎÈÉÊËĒĖĘĚÌÍÎÏĪĮŁÑŃŇÒÓÔÕØŌŐŘŚŠŞŤÙÚÛŮŪŰŲÝŸŽŹŻàáâãåāăąçćčďèéêëēėęěìíîïīįłñńňòóôõøōőřśšşťùúûůūűųýÿžźż',
                        'äöüæœAAAAAAAACCCDEEEEEEEEIIIIIILNNNOOOOOOORSSSTUUUUUUUYYZZZaaaaaaaacccdeeeeeeeeiiiiiilnnnooooooorssstuuuuuuuyyzzz')),
                    'ä', 'ae'), 'ö', 'oe'), 'ü', 'ue'), 'ß', 'ss'), 'æ', 'ae'), 'œ', 'oe')
            $$;

            COMMENT ON FUNCTION suchform(text) IS 'Suche: Text in einheitlicher Schreibweise (klein, ä=ae, ß=ss, ohne Akzente) für Vergleiche';
        SQL);

        DB::statement('GRANT EXECUTE ON FUNCTION suchform(text) TO '.Rechte::ANWENDUNG);
    }
};
