<?php

declare(strict_types=1);

namespace App\Berichte;

use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;

/**
 * Welche Zeiträume darf eine Person in den Berichten sehen? (Fachkonzept 4.1, I62; 23.11.2026, Entscheidung:
 * „Kassenprüfer sehen im Bereich Berichte nur ihren Prüfungszeitraum“.)
 *
 * Prüfrollen (Kassenprüfung, Betriebsprüfung, Steuerberatung) tragen an der Rollenzuweisung einen Bezugszeitraum
 * (rolle.mit_bezugszeitraum). Hat eine Person das gefragte Recht NUR über solche Rollen, sieht sie nur Jahre, die
 * ihren Bezugszeitraum berühren. Hat sie es (auch) über eine andere Rolle, etwa Vorstand oder Kasse, ist nichts
 * beschränkt: Die Rechte einer Person sind die Summe ihrer Rollen (4.2).
 *
 * Eine Prüfrolle ohne Bezugszeitraum gibt keinen Zeitraum frei. Die Vergabe verlangt ihn ohnehin; so öffnet ein
 * Fehler in den Daten nicht alle Jahre.
 */
final class Pruefzeitraum
{
    /** @var array<string, list<array{0: string, 1: string}>|null> je Person, Recht und Tag; die Klasse ist je Anfrage gebunden (scoped) */
    private array $gemerkt = [];

    /** @var list<\stdClass>|null alle Geschäftsjahre; Knöpfe, Kopf und Bericht einer Seite fragen gut 20-mal danach */
    private ?array $jahre = null;

    /**
     * @return list<array{0: string, 1: string}>|null null = unbeschränkt, sonst die Zeiträume [von, bis) als Datum
     */
    public function zeitraeume(int $userId, Recht $recht, string $heute): ?array
    {
        $schluessel = "{$userId}|{$recht->value}|{$heute}";
        if (! array_key_exists($schluessel, $this->gemerkt)) {
            $this->gemerkt[$schluessel] = $this->lesen($userId, $recht, $heute);
        }

        return $this->gemerkt[$schluessel];
    }

    /** Nach einer Änderung an Rollen oder Geschäftsjahren in derselben Anfrage neu lesen ({@see Berechtigungen::vergessen()}). */
    public function vergessen(): void
    {
        $this->gemerkt = [];
        $this->jahre = null;
    }

    /** @return list<array{0: string, 1: string}>|null */
    private function lesen(int $userId, Recht $recht, string $heute): ?array
    {
        $zeilen = DB::select(
            "select r.mit_bezugszeitraum, lower(z.bezugszeitraum)::text as von, upper(z.bezugszeitraum)::text as bis
               from rolle_zuweisung z
               join rolle r on r.schluessel = z.rolle
               join rolle_recht rr on rr.rolle = z.rolle and rr.recht = ? and rr.gueltig @> ?::date
              where z.user_id = ? and z.status = 'aktiv' and z.gueltig @> ?::date",
            [$recht->value, $heute, $userId, $heute],
        );

        $zeitraeume = [];
        foreach ($zeilen as $z) {
            if (! $z->mit_bezugszeitraum) {
                return null;
            }
            if ($z->von !== null && $z->bis !== null) {
                $zeitraeume[] = [(string) $z->von, (string) $z->bis];
            }
        }

        return $zeitraeume;
    }

    /** Darf die Person den Zeitraum [von, bis) sehen? Ein Tag Überschneidung genügt. */
    public function erlaubt(int $userId, Recht $recht, string $von, string $bis, string $heute): bool
    {
        $zeitraeume = $this->zeitraeume($userId, $recht, $heute);
        if ($zeitraeume === null) {
            return true;
        }
        foreach ($zeitraeume as [$a, $b]) {
            if ($a < $bis && $von < $b) {
                return true;
            }
        }

        return false;
    }

    /**
     * Geschäftsjahre, die die Person sehen darf, das jüngste zuerst.
     *
     * @return list<\stdClass> mit id, bezeichnung, beginn, ende (letzter Tag), bis (erster Tag danach)
     */
    public function geschaeftsjahre(int $userId, Recht $recht, string $heute): array
    {
        $this->jahre ??= array_values(DB::select(
            'select id, bezeichnung, lower(zeitraum)::text as beginn, (upper(zeitraum) - 1)::text as ende, upper(zeitraum)::text as bis
               from geschaeftsjahr order by lower(zeitraum) desc',
        ));

        return array_values(array_filter($this->jahre, fn (\stdClass $j): bool => $this->erlaubt($userId, $recht, $j->beginn, $j->bis, $heute)));
    }

    /**
     * Mit welchem Geschäftsjahr ein Bericht beginnt, wenn niemand eines gewählt hat: das jüngste, das schon begonnen hat.
     * Ein im Voraus angelegtes Jahr hat noch keine Zahlen. Für alle Berichte gleich (22.12.2026).
     *
     * @param  list<\stdClass>  $jahre  aus geschaeftsjahre(), das jüngste zuerst
     */
    public static function vorgabe(array $jahre, string $heute): ?\stdClass
    {
        return array_find($jahre, fn (\stdClass $j): bool => $j->beginn <= $heute) ?? ($jahre === [] ? null : $jahre[array_key_last($jahre)]);
    }

    /**
     * Kalenderjahre aus der Liste, die die Person sehen darf.
     *
     * @param  list<int>  $jahre
     * @return list<int>
     */
    public function kalenderjahre(int $userId, Recht $recht, string $heute, array $jahre): array
    {
        return array_values(array_filter($jahre, fn (int $j): bool => $this->erlaubt($userId, $recht, "{$j}-01-01", ($j + 1).'-01-01', $heute)));
    }
}
