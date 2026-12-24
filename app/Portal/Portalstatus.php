<?php

declare(strict_types=1);

namespace App\Portal;

use Illuminate\Support\Facades\DB;

/**
 * Hat eine Person Zugang zum Mitgliederportal? (Fachkonzept 6.4, 15.2; 26.11.2026)
 *
 * Zugang heißt: Am Stichtag ist der Person ein gewöhnliches Konto zugeordnet (`benutzer_partner`, kein Zweitkonto der
 * Administration, E-40). Das ist dieselbe Bedingung, mit der `Portalzugang::darfInsPortal` die Anmeldung zulässt.
 * Ein gesperrtes Konto zählt als „gesperrt“. Die Sperre ist ein Zeitpunkt ohne Zeitreihe; sie gilt ab dem Tag, an dem
 * sie gesetzt wurde, und nur, wenn sie schon eingetreten ist (wie `User::istGesperrt`).
 *
 * Die letzte Anmeldung steht bewusst nicht hier: Das Anmeldeprotokoll dient nur der Missbrauchserkennung (17.5), es
 * für die Mitgliederbetreuung zu lesen wäre eine Zweckänderung (26.11.2026).
 */
enum Portalstatus: string
{
    case KeinZugang = 'kein_zugang';
    case Zugang = 'zugang';
    case Gesperrt = 'gesperrt';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::KeinZugang => 'kein Zugang',
            self::Zugang => 'Zugang',
            self::Gesperrt => 'gesperrt',
        };
    }

    public function farbe(): string
    {
        return match ($this) {
            self::KeinZugang => 'gray',
            self::Zugang => 'success',
            self::Gesperrt => 'danger',
        };
    }

    /**
     * SQL-Ausdruck mit dem Status je Person am Stichtag, für Listen und Filter.
     *
     * @param  literal-string  $partnerSpalte  Spalte mit der Partner-ID aus dem Code, etwa `mitgliedschaft.partner_id`
     * @return array{0: literal-string, 1: list<string>} Ausdruck und Platzhalterwerte
     */
    public static function sql(string $partnerSpalte, string $stichtag): array
    {
        return ["coalesce((select case when u.gesperrt_ab is not null and u.gesperrt_ab <= now() and u.gesperrt_ab::date <= ?::date
                        then 'gesperrt' else 'zugang' end
                   from benutzer_partner bp join users u on u.id = bp.user_id
                  where bp.partner_id = {$partnerSpalte} and not bp.zweitkonto and bp.gueltig @> ?::date
                  limit 1), 'kein_zugang')", [$stichtag, $stichtag]];
    }

    /**
     * Status einer Person am Stichtag samt dem Tag, seit dem ihr das Konto zugeordnet ist (Kurzüberblick der Partneransicht).
     *
     * @return array{status: self, seit: string|null}
     */
    public static function fuerPartner(int $partnerId, string $stichtag): array
    {
        $zeile = DB::selectOne(
            'select lower(bp.gueltig)::text as seit, u.gesperrt_ab is not null and u.gesperrt_ab <= now() and u.gesperrt_ab::date <= ?::date as gesperrt
               from benutzer_partner bp join users u on u.id = bp.user_id
              where bp.partner_id = ? and not bp.zweitkonto and bp.gueltig @> ?::date
              limit 1',
            [$stichtag, $partnerId, $stichtag],
        );
        if ($zeile === null) {
            return ['status' => self::KeinZugang, 'seit' => null];
        }

        return ['status' => $zeile->gesperrt ? self::Gesperrt : self::Zugang, 'seit' => (string) $zeile->seit];
    }
}
