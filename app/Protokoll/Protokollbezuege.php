<?php

declare(strict_types=1);

namespace App\Protokoll;

use App\Datenschutz\GesperrtePersonen;
use App\Lastschrift\Kontoaenderungen;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Macht aus Verweisen im Änderungsprotokoll lesbare Bezeichnungen (8.12.2026): statt „Sepa mandat: 3012“
 * steht „SEPA-Mandat: MANDAT-000123“, statt „Partner: 3942“ der Name. Verweise erkennt Protokollschema an den
 * Fremdschlüsseln; hier steht je Zieltabelle, wie sie heißt.
 *
 * Erst werden alle Verweise eines Verlaufs vorgemerkt, dann je Zieltabelle mit einer Abfrage gelesen. Benannt wird
 * nach dem heutigen Stand: Das Protokoll selbst hält den damaligen Wert jeder Zeile ohnehin fest.
 *
 * Bankverbindungen zeigen die IBAN nur gekürzt und nur mit dem Recht „Bankdaten sehen“ (TOMs), sonst nur den
 * Kontoinhaber. ProtokollfelderTest prüft, dass jede Zieltabelle im Verlauf des Partners eine Regel hat.
 */
final class Protokollbezuege
{
    /**
     * Zieltabellen mit eigener Regel: SQL mit Platzhalter für die Schlüssel (bigint[]), liefert id und text.
     * Weitere Zieltabellen mit Bezeichnung im Zustand oder in der Tabelle selbst deckt allgemein() ab.
     *
     * @var array<string, string>
     */
    private const array REGELN = [
        'partner' => "select p.id, coalesce(n.anzeigename, 'ohne Namen') || ' (Nr. ' || p.partnernummer || ')' as text
                        from partner p left join lateral partner_name_am(p.id, current_date) n on true where p.id = any(?::bigint[])",
        'sepa_mandat' => 'select id, mandatsreferenz as text from sepa_mandat where id = any(?::bigint[])',
        'mitgliedschaft' => "select id, 'Mitgliedsnummer ' || mitgliedsnummer as text from mitgliedschaft where id = any(?::bigint[])",
        'users' => 'select id, name as text from users where id = any(?::bigint[])',
        'beitragslauf' => "select id, 'Beitragslauf ' || beitragsjahr as text from beitragslauf where id = any(?::bigint[])",
        'beschluss' => "select id, concat_ws(' ', nummer, titel) as text from beschluss where id = any(?::bigint[])",
        'betroffenenanfrage' => "select id, 'Anfrage vom ' || to_char(eingang_am, 'DD.MM.YYYY') as text from betroffenenanfrage where id = any(?::bigint[])",
        'buchung_zeile' => "select z.id, 'Buchung vom ' || to_char(b.buchungsdatum, 'DD.MM.YYYY') || ': ' || b.buchungstext as text
                              from buchung_zeile z join buchung b on b.id = z.buchung_id where z.id = any(?::bigint[])",
        'dokument' => 'select id, titel as text from dokument where id = any(?::bigint[])',
        'formulareingang' => "select id, 'Formular vom ' || to_char(eingegangen_am, 'DD.MM.YYYY') as text from formulareingang where id = any(?::bigint[])",
        'freistellungsbescheid' => "select id, 'Bescheid vom ' || to_char(bescheid_vom, 'DD.MM.YYYY') as text from freistellungsbescheid where id = any(?::bigint[])",
        'kontoumsatz' => "select id, 'Umsatz vom ' || to_char(buchungstag, 'DD.MM.YYYY') || coalesce(': ' || gegenpartei_name, '') as text from kontoumsatz where id = any(?::bigint[])",
        'lastschriftlauf_position' => "select id, 'Lastschrift ' || mandatsreferenz as text from lastschriftlauf_position where id = any(?::bigint[])",
        'nachricht' => "select id, coalesce(nullif(betreff, ''), 'Nachricht') as text from nachricht where id = any(?::bigint[])",
        'umstellcode' => "select id, 'Code vom ' || to_char(erzeugt_am, 'DD.MM.YYYY') as text from umstellcode where id = any(?::bigint[])",
        'auslagenantrag' => "select id, 'Antrag vom ' || to_char(eingereicht_am, 'DD.MM.YYYY') as text from auslagenantrag where id = any(?::bigint[])",
        'guthaben' => "select id, 'Guthaben vom ' || to_char(angelegt_am, 'DD.MM.YYYY') as text from guthaben where id = any(?::bigint[])",
        'spendenvereinbarung' => "select id, 'Dauerspende vom ' || to_char(angelegt_am, 'DD.MM.YYYY') as text from spendenvereinbarung where id = any(?::bigint[])",
        // Einzelne Anker, nicht der geltende Wert: darum nicht partner_anschrift/partner_email (E-53)
        'anschrift' => "select distinct on (anschrift_id) anschrift_id as id, concat_ws(', ', nullif(concat_ws(' ', strasse, hausnummer), ''), nullif(concat_ws(' ', plz, ort), '')) as text
                          from anschrift_zustand where anschrift_id = any(?::bigint[]) order by anschrift_id, lower(gueltig) desc",
        'email_adresse' => 'select distinct on (email_adresse_id) email_adresse_id as id, adresse as text
                              from email_adresse_zustand where email_adresse_id = any(?::bigint[]) order by email_adresse_id, lower(gueltig) desc',
        'telefonnummer' => 'select distinct on (telefonnummer_id) telefonnummer_id as id, nummer as text
                              from telefonnummer_zustand where telefonnummer_id = any(?::bigint[]) order by telefonnummer_id, lower(gueltig) desc',
        'beitragsvereinbarung' => 'select v.id, z.bezeichnung as text from beitragsvereinbarung v
                                     left join lateral (select bezeichnung from beitragsart_zustand where beitragsart_id = v.beitragsart_id order by lower(gueltig) desc limit 1) z on true
                                    where v.id = any(?::bigint[])',
        'leistungsvereinbarung' => 'select v.id, z.bezeichnung as text from leistungsvereinbarung v
                                     left join lateral (select bezeichnung from leistungsart_zustand where leistungsart_id = v.leistungsart_id order by lower(gueltig) desc limit 1) z on true
                                    where v.id = any(?::bigint[])',
        'merkmalswert' => 'select w.id, z.bezeichnung as text from merkmalswert w
                             left join lateral (select bezeichnung from merkmalsdefinition_zustand where merkmalsdefinition_id = w.merkmalsdefinition_id order by lower(gueltig) desc limit 1) z on true
                            where w.id = any(?::bigint[])',
    ];

    /** Kataloge mit Text als Schlüssel (schluessel => bezeichnung) */
    private const array KATALOGE = ['einwilligungszweck', 'kommunikationszweck'];

    /** @var array<string, array<string, true>> Zieltabelle => vorgemerkte Schlüssel */
    private array $offen = [];

    /** @var array<string, array<string, string>> Zieltabelle => Schlüssel => Text */
    private array $texte = [];

    public function vormerken(string $ziel, mixed $schluessel): void
    {
        if ($schluessel === null || $schluessel === '' || isset($this->texte[$ziel][(string) $schluessel])) {
            return;
        }
        $this->offen[$ziel][(string) $schluessel] = true;
    }

    /** Lesbarer Text zu einem Verweis; unbekannte Zeilen (etwa gelöscht) heißen „Tabelle Nr.“ */
    public function text(string $ziel, mixed $schluessel): ?string
    {
        if ($schluessel === null || $schluessel === '') {
            return null;
        }
        $schluessel = (string) $schluessel;
        $this->vormerken($ziel, $schluessel);
        if (isset($this->offen[$ziel])) {
            $this->laden($ziel);
        }

        $text = $this->texte[$ziel][$schluessel] ?? Protokollanzeige::tabelle($ziel).' '.$schluessel;
        $gesperrt = app(GesperrtePersonen::class);

        // Verweis auf eine gesperrte Person (Art. 18): Platzhalter statt Name
        return $ziel === 'partner' && $gesperrt->verborgen($schluessel) ? GesperrtePersonen::PLATZHALTER : $gesperrt->maskieren($text);
    }

    /** Hat die Zieltabelle eine Regel (eigene, Katalog oder Bezeichnung)? Für ProtokollfelderTest. */
    public static function kennt(string $ziel): bool
    {
        return isset(self::REGELN[$ziel]) || in_array($ziel, ['bankverbindung', 'forderung'], true) || in_array($ziel, self::KATALOGE, true) || self::allgemein($ziel) !== null;
    }

    private function laden(string $ziel): void
    {
        $schluessel = array_keys($this->offen[$ziel]);
        unset($this->offen[$ziel]);
        foreach ($schluessel as $s) {
            $this->texte[$ziel][(string) $s] ??= Protokollanzeige::tabelle($ziel).' '.$s;
        }

        if (in_array($ziel, self::KATALOGE, true)) {
            $zeilen = DB::table($ziel)->whereIn('schluessel', $schluessel)->get(['schluessel as id', 'bezeichnung as text']);
        } else {
            $zahlen = array_values(array_filter($schluessel, fn (int|string $s): bool => ctype_digit((string) $s)));
            if ($zahlen === []) {
                return;
            }
            $feld = '{'.implode(',', $zahlen).'}';
            if ($ziel === 'bankverbindung' || $ziel === 'forderung') {
                foreach ($ziel === 'bankverbindung' ? $this->bankverbindungen($feld) : $this->forderungen($feld) as $id => $text) {
                    $this->texte[$ziel][$id] = $text;
                }

                return;
            }
            $sql = self::REGELN[$ziel] ?? self::allgemein($ziel);
            $zeilen = $sql === null ? [] : DB::select($sql, [$feld]);
        }
        foreach ($zeilen as $z) {
            if (filled($z->text)) {
                $this->texte[$ziel][(string) $z->id] = (string) $z->text;
            }
        }
    }

    /**
     * Kontoinhaber und gekürzte IBAN der jüngsten Fassung; die IBAN nur mit dem Recht „Bankdaten sehen“.
     *
     * @return array<string, string> Schlüssel => Text
     */
    private function bankverbindungen(string $feld): array
    {
        $mitIban = Gate::allows(Recht::BankdatenSehen->value);
        $texte = [];
        foreach (DB::select(
            'select distinct on (bankverbindung_id) bankverbindung_id as id, kontoinhaber, iban_verschluesselt
               from bankverbindung_zustand where bankverbindung_id = any(?::bigint[]) order by bankverbindung_id, lower(gueltig) desc',
            [$feld],
        ) as $z) {
            $iban = $mitIban ? self::ibanGekuerzt($z->iban_verschluesselt) : null;
            $texte[(string) $z->id] = implode(', ', array_filter([is_string($z->kontoinhaber) ? $z->kontoinhaber : null, $iban])) ?: 'Bankverbindung';
        }

        return $texte;
    }

    /**
     * „Beitragslauf, fällig am 01.03.2026, 24,00 €“
     *
     * @return array<string, string> Schlüssel => Text
     */
    private function forderungen(string $feld): array
    {
        $texte = [];
        foreach (DB::select('select id, entstehungsgrund, faellig_am::text as faellig_am, betrag from forderung where id = any(?::bigint[])', [$feld]) as $z) {
            $texte[(string) $z->id] = (Protokollfelder::code('forderung', 'entstehungsgrund', (string) $z->entstehungsgrund) ?? 'Forderung')
                .', fällig am '.Anzeige::datum($z->faellig_am).', '.Anzeige::euro((string) $z->betrag);
        }

        return $texte;
    }

    /** „DE12 … 9890“ aus dem verschlüsselten Wert; null, wenn er sich nicht lesen lässt */
    public static function ibanGekuerzt(mixed $verschluesselt): ?string
    {
        if (! is_string($verschluesselt) || $verschluesselt === '') {
            return null;
        }
        try {
            $iban = Iban::entschluesseln($verschluesselt);

            return $iban === null ? null : Kontoaenderungen::maskiert($iban);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Für Kataloge mit Bezeichnung: jüngste Bezeichnung aus `x_zustand`, sonst Spalte bezeichnung/titel/name in `x`.
     */
    private static function allgemein(string $ziel): ?string
    {
        $zustand = $ziel.'_zustand';
        if (Protokollschema::typ($zustand, 'bezeichnung') !== null && Protokollschema::typ($zustand, $ziel.'_id') !== null) {
            return "select distinct on ({$ziel}_id) {$ziel}_id as id, bezeichnung as text from {$zustand}
                     where {$ziel}_id = any(?::bigint[]) order by {$ziel}_id, lower(gueltig) desc";
        }
        foreach (['bezeichnung', 'titel', 'name'] as $spalte) {
            if (Protokollschema::typ($ziel, $spalte) !== null && Protokollschema::typ($ziel, 'id') !== null) {
                return "select id, {$spalte} as text from {$ziel} where id = any(?::bigint[])";
            }
        }

        return null;
    }
}
