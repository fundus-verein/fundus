<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Beitraege\Beitragsvereinbarungen;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Kontoart;
use App\Support\Anzeige;
use Illuminate\Support\Facades\DB;

/**
 * Was Fundus über den Beitrag einer Person weiß, für Vorlagen und GiroCode (Fachkonzept 7.9, 11.3; 25.11.2026). Nur Werte; den Satz schreibt die Vorlage mit {{#wenn zahlt_selbst}}.
 */
final class Beitragsangaben
{
    /** @var array<string, string> Name => Erklärung; Teil von Platzhalter::KATALOG */
    public const array KATALOG = [
        'zahlt_per_lastschrift' => '„ja“, wenn ein Beitrag der Person per Lastschrift eingezogen wird, sonst leer; für {{#wenn zahlt_per_lastschrift}}',
        'zahlt_selbst' => '„ja“, wenn die Person einen Beitrag selbst überweist oder bar zahlt, sonst leer; für {{#wenn zahlt_selbst}}',
        'beitrag_im_jahr' => 'vereinbarter Beitrag im Jahr, z. B. 24,00 € (leer ohne Vereinbarung oder beitragsfrei)',
        'beitrag_offen' => 'offener Beitrag, den die Person selbst überweist, z. B. 24,00 € (leer, wenn nichts offen ist)',
        'beitrag_teilweise_offen' => '„ja“, wenn vom offenen Beitrag schon ein Teil bezahlt oder erlassen ist, sonst leer; für {{#wenn beitrag_teilweise_offen}}',
        'beitrag_zeitraum' => 'Zeitraum der offenen Beiträge, auch aus Vorjahren, z. B. 2026, „2025 und 2026“ oder 01.07.2026 bis 31.12.2026 (ohne offenen Beitrag das laufende Jahr)',
        'konto_verein' => 'IBAN des Vereinskontos für Überweisungen (leer ohne Girokonto)',
    ];

    /**
     * Bedingung über der Zeile `forderung f`: Beitrag, den die Person selbst überweist, und noch offen (Sicht forderung_stand:
     * abzüglich Gutschriften, nicht aufgehobener Zahlungen und wirksamer Ausbuchung, 7.10). Rechnungen und Gebühren haben ihr eigenes Schreiben. Auch für die
     * Arbeitsliste „Beitragsinformation offen“ (App\Beitraege\Beitragsinformationen).
     */
    public const string OFFEN_ZUR_UEBERWEISUNG = "f.zahlweise = 'ueberweisung' and f.entstehungsgrund not in ('rechnung', 'ruecklastschriftgebuehr')
        and (select s.offen from forderung_stand s where s.forderung_id = f.id) > 0";

    /** @return array<string, string> */
    public static function werte(int $partnerId, string $tag): array
    {
        $vereinbarungen = DB::select('select v.id, z.zahlweise from beitragsvereinbarung v join mitgliedschaft m on m.id = v.mitgliedschaft_id
              join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = v.id and z.gueltig @> ?::date where m.partner_id = ?', [$tag, $partnerId]);
        $wege = array_column($vereinbarungen, 'zahlweise');
        $cent = array_sum(array_map(fn (\stdClass $v): int => Betrag::cent(app(Beitragsvereinbarungen::class)->jahresbetragAm((int) $v->id, $tag) ?? '0.00'), $vereinbarungen));
        $offen = self::offenPerUeberweisung($partnerId);
        $iban = self::vereinskonto($tag);

        return [
            'zahlt_per_lastschrift' => in_array('lastschrift', $wege, true) ? 'ja' : '',
            'zahlt_selbst' => array_intersect(['ueberweisung', 'bar'], $wege) === [] ? '' : 'ja',
            'beitrag_im_jahr' => $cent > 0 ? Anzeige::euro(Betrag::euro($cent)) : '',
            'beitrag_offen' => $offen === '' ? '' : Anzeige::euro($offen),
            'beitrag_teilweise_offen' => $offen !== '' && Betrag::cent($offen) !== self::vollBetrag($partnerId) ? 'ja' : '',
            'beitrag_zeitraum' => self::zeitraum($partnerId, $tag),
            'konto_verein' => $iban === null ? '' : trim(chunk_split($iban, 4, ' ')),
        ];
    }

    /** Offene Beiträge der Person, die sie überweist; leer, wenn nichts offen ist. Rechnungen und Gebühren haben ihr eigenes Schreiben. */
    public static function offenPerUeberweisung(int $partnerId): string
    {
        return (string) DB::scalar('select sum(s.offen)::text
                  from forderung f join forderung_stand s on s.forderung_id = f.id where f.schuldner_partner_id = ? and '.self::OFFEN_ZUR_UEBERWEISUNG, [$partnerId]);
    }

    /** Ursprünglicher Betrag der noch offenen Beiträge in Cent */
    private static function vollBetrag(int $partnerId): int
    {
        return Betrag::cent((string) (DB::scalar('select sum(f.betrag)::text from forderung f where f.schuldner_partner_id = ? and '.self::OFFEN_ZUR_UEBERWEISUNG, [$partnerId]) ?? '0.00'));
    }

    /** Leistungszeiträume der offenen Beiträge, auch aus Vorjahren; volle Kalenderjahre als Jahreszahl: „2024 und 2026“ */
    public static function zeitraum(int $partnerId, string $tag): string
    {
        $zeiten = [];
        foreach (DB::select('select distinct lower(f.leistungszeitraum)::text as von, (upper(f.leistungszeitraum) - 1)::text as bis
              from forderung f where f.schuldner_partner_id = ? and not isempty(f.leistungszeitraum) and '.self::OFFEN_ZUR_UEBERWEISUNG.' order by 1, 2', [$partnerId]) as $z) {
            [$von, $bis] = [(string) $z->von, (string) $z->bis];
            $zeiten[] = str_ends_with($von, '-01-01') && $bis === substr($von, 0, 4).'-12-31' ? substr($von, 0, 4) : Anzeige::datum($von).' bis '.Anzeige::datum($bis);
        }
        $zeiten = array_values(array_unique($zeiten));
        $letzte = array_pop($zeiten);

        return $letzte === null ? substr($tag, 0, 4) : ($zeiten === [] ? $letzte : implode(', ', $zeiten).' und '.$letzte);
    }

    /** IBAN des Girokontos ohne Leerzeichen; auch eines, das Fundus erst ab dem Beginn der Buchführung führt */
    public static function vereinskonto(string $tag): ?string
    {
        $iban = DB::scalar('select z.iban from geldkonto k join geldkonto_zustand z on z.geldkonto_id = k.id where k.kontoart = ? and z.iban is not null and (upper_inf(z.gueltig) or upper(z.gueltig) > ?::date) order by lower(z.gueltig) > ?::date, k.id, lower(z.gueltig) limit 1', [Kontoart::Girokonto->value, $tag, $tag]);

        return is_string($iban) ? str_replace(' ', '', $iban) : null;
    }
}
