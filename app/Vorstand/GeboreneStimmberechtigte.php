<?php

declare(strict_types=1);

namespace App\Vorstand;

use App\Support\Anzeige;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Stimmberechtigte der Mitgliederversammlung, auch ohne Mitgliedschaft (Fachkonzept 14.1, I71).
 *
 * Die Regelliste „geborene Stimmberechtigte“ (Funktion → Person, mit „gilt ab“) kommt aus der Satzung;
 * beim Beispielverein sind es Schulleitung und stellvertretende Schulleitung.
 * stimmberechtigte() gibt für einen Stichtag die Teilnehmerliste der Stimmen zurück: stimmberechtigte
 * Mitglieder plus geborene Stimmberechtigte, jede Person genau einmal (I71). Ist jemand beides, steht
 * er einmal da, mit beiden Gründen. Vollmachtsstimmen kommen mit der Versammlung selbst dazu.
 *
 * Wer geborene Stimmberechtigte pflegt, braucht das Recht „Gremien pflegen“ (Oberfläche).
 */
final class GeboreneStimmberechtigte
{
    private const NAME = "coalesce(
            (select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = g.partner_id and n.gueltig @> ?::date),
            (select o.name from organisationsname o where o.partner_id = g.partner_id and o.gueltig @> ?::date))";

    /**
     * Eine Funktion mit einer Person besetzen (z. B. neue Schulleitung).
     *
     * Hat die Funktion am Beginn schon eine Person, endet deren Zeile am Vortag des Beginns, damit
     * es keine Überschneidung gibt (Nachfolge, wie bei Ämtern).
     *
     * @return int die ID der neuen Zeile
     */
    public function besetzen(string $funktion, int $partnerId, string $ab, ?string $bezug = null, ?string $kommentar = null): int
    {
        $funktion = trim($funktion);
        if ($funktion === '') {
            throw new \DomainException('Bitte eine Funktion angeben, z. B. „Schulleitung“.');
        }
        if (! DB::table('partner')->where('id', $partnerId)->exists()) {
            throw new \DomainException("Partner {$partnerId} gibt es nicht.");
        }

        return DB::transaction(function () use ($funktion, $partnerId, $ab, $bezug, $kommentar): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, "Stimmrecht der MV: {$funktion} besetzen", bezug: self::leerAlsNull($bezug), kommentar: $kommentar);

            // Nachfolge: Wer die Funktion noch am Beginn hat, hört am Beginn auf
            $laufende = DB::select(
                'select id, lower(gueltig)::text as ab from versammlung_geborene_stimmberechtigte
                  where funktion = ? and gueltig @> ?::date',
                [$funktion, $ab],
            );
            foreach ($laufende as $alt) {
                if ($ab <= $alt->ab) {
                    throw new \DomainException('Die Funktion ist schon ab '.Anzeige::datum($alt->ab).' besetzt; der neue Beginn muss danach liegen.');
                }
                new Zeitreihe('versammlung_geborene_stimmberechtigte', ['id' => (int) $alt->id])->beenden($ab);
            }

            // Eine spätere Besetzung begrenzt die neue Zeile, damit sie sich nicht überschneidet
            $spaeter = DB::scalar('select min(lower(gueltig))::text from versammlung_geborene_stimmberechtigte where funktion = ? and lower(gueltig) > ?::date', [$funktion, $ab]);
            $zeile = DB::selectOne(
                'insert into versammlung_geborene_stimmberechtigte (funktion, partner_id, gueltig, bezug)
                 values (?, ?, daterange(?::date, ?::date), ?) returning id',
                [$funktion, $partnerId, $ab, $spaeter, self::leerAlsNull($bezug)],
            );

            return (int) $zeile->id;
        });
    }

    /** Stimmrecht ab einem Tag beenden (Person wechselt, Funktion entfällt). Ab $ab gilt es nicht mehr. */
    public function beenden(int $id, string $ab, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($id, $ab, $kommentar): void {
            $z = DB::selectOne('select funktion, lower(gueltig)::text as ab, upper(gueltig)::text as bis from versammlung_geborene_stimmberechtigte where id = ? for update', [$id])
                ?? throw new \DomainException('Diese Zeile gibt es nicht.');
            if ($ab <= $z->ab) {
                throw new \DomainException('Das Ende muss nach dem Beginn ('.Anzeige::datum($z->ab).') liegen.');
            }
            if ($z->bis !== null && $ab > $z->bis) {
                throw new \DomainException('Das Stimmrecht endet schon am '.Anzeige::datum($z->bis).'.');
            }
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, "Stimmrecht der MV: {$z->funktion} beenden", kommentar: $kommentar);
            new Zeitreihe('versammlung_geborene_stimmberechtigte', ['id' => $id])->beenden($ab);
        });
    }

    /**
     * Geborene Stimmberechtigte am Stichtag.
     *
     * @return list<\stdClass> id, funktion, partner_id, name, ab, bis, bezug, ist_mitglied
     */
    public function am(string $stichtag): array
    {
        return array_values(DB::select(
            'select g.id, g.funktion, g.partner_id, '.self::NAME.' as name, g.bezug,
                    lower(g.gueltig)::text as ab, upper(g.gueltig)::text as bis,
                    exists (select from mitgliedschaft_am(?::date) m where m.partner_id = g.partner_id and m.status = \'aktiv\') as ist_mitglied
               from versammlung_geborene_stimmberechtigte g
              where g.gueltig @> ?::date
              order by g.funktion',
            [$stichtag, $stichtag, $stichtag, $stichtag],
        ));
    }

    /**
     * Wer in einer Versammlung am Stichtag eine eigene Stimme hat: stimmberechtigte Mitglieder und
     * geborene Stimmberechtigte, jede Person einmal (I71).
     *
     * @return list<array{partner_id: int, name: string, gruende: list<string>}> nach Name sortiert
     */
    public function stimmberechtigte(string $stichtag): array
    {
        $personen = [];
        $mitglieder = DB::select(
            "select m.partner_id,
                    coalesce((select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = m.partner_id and n.gueltig @> ?::date),
                             (select o.name from organisationsname o where o.partner_id = m.partner_id and o.gueltig @> ?::date)) as name
               from mitgliedschaft_am(?::date) m
               join mitgliedsart_zustand a on a.mitgliedsart_id = m.mitgliedsart_id and a.gueltig @> ?::date
              where m.status = 'aktiv' and a.stimmberechtigt",
            [$stichtag, $stichtag, $stichtag, $stichtag],
        );
        foreach ($mitglieder as $m) {
            $personen[(int) $m->partner_id] = ['partner_id' => (int) $m->partner_id, 'name' => (string) $m->name, 'gruende' => ['Mitglied']];
        }
        foreach ($this->am($stichtag) as $g) {
            $id = (int) $g->partner_id;
            $personen[$id] ??= ['partner_id' => $id, 'name' => (string) $g->name, 'gruende' => []];
            $personen[$id]['gruende'][] = $g->funktion;
        }
        usort($personen, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $personen;
    }

    private static function leerAlsNull(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : trim($text);
    }
}
