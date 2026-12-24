<?php

declare(strict_types=1);

namespace App\Portal;

use App\Beitraege\Beitragsvereinbarungen;
use App\Beitraege\Mitgliedskonto;
use App\Kassenbuch\Betrag;
use App\Support\Anzeige;
use Illuminate\Support\Facades\DB;

/**
 * Beitragsansicht im Mitgliederportal (Fachkonzept 15.2, 7.8): Das Mitglied sieht, was es selbst betrifft, und
 * ändert hier nichts (nur lesen).
 *
 *  - die Beitragsvereinbarung, die heute gilt (Beitragsart, Jahresbetrag, Rhythmus, Zahlweise, ggf. Befreiung),
 *  - seine Forderungen mit Fälligkeit, Betrag, Zahlungsstand und dem Hinweis „im Einzug“ bei Lastschrift,
 *  - was noch zu zahlen ist, was der Verein per Lastschrift einzieht, und ein etwaiges Guthaben.
 *
 * Wer per Lastschrift zahlt, muss nichts tun: Er liest „wird per Lastschrift eingezogen“ mit dem Termin, sobald der Lauf
 * freigegeben ist, und nie „überfällig“, nur weil der Verein noch nicht eingezogen hat (Audit 22.12.2026, N14).
 *
 * Die Person kommt wie überall im Portal über ihr Konto, nie über eine Nummer aus der Anfrage. Forderungen, die
 * ein anderer schuldet (z. B. Eltern zahlen für das Kind), zeigt das Portal nicht: Es sind fremde Angaben, und der
 * Name des Zahlers gehört nicht in die Sicht des Mitglieds. Es gelten dieselben Rechenwege wie in der Verwaltung
 * (Mitgliedskonto, Beitragsvereinbarungen), damit beide Sichten nie auseinanderlaufen.
 */
final class EigeneBeitraege
{
    private const string EINZUG = 'wird per Lastschrift eingezogen';

    public function __construct(
        private readonly Mitgliedskonto $konto,
        private readonly Beitragsvereinbarungen $vereinbarungen,
    ) {}

    /**
     * @return array{
     *     vereinbarungen: list<array{beitragsart: string, mitgliedsnummer: int, jahresbetrag: string|null, rhythmus: string|null, zahlweise: string|null, befreiungsgrund: string|null, ab: string}>,
     *     forderungen: list<array{bezug: string|null, von: string, bis: string, faellig_am: string, betrag: string, gutschrift: string, bezahlt: string, offen: string, status: string, hinweis: string|null}>,
     *     einzug: string|null, saldo: string|null, guthaben: string
     * }
     */
    public function uebersicht(int $partnerId, string $stichtag): array
    {
        $vereinbarungen = [];
        foreach ($this->vereinbarungen->fuerPartner($partnerId, $stichtag)['eigene'] as $e) {
            $heute = null;
            foreach ($e['verlauf'] as $z) {
                if ($z->ab <= $stichtag && ($z->bis === null || $z->bis > $stichtag)) {
                    $heute = $z;
                }
            }
            if ($heute === null) {
                continue; // keine Vereinbarung, die heute gilt (z. B. nur Vergangenheit oder noch nicht angelegt)
            }
            $vereinbarungen[] = [
                'beitragsart' => $e['beitragsart'],
                'mitgliedsnummer' => $e['mitgliedsnummer'],
                'jahresbetrag' => $heute->jahresbetrag === null ? null : Anzeige::euro((string) $heute->jahresbetrag),
                'rhythmus' => $heute->rhythmus === null ? null : (Beitragsvereinbarungen::RHYTHMEN[$heute->rhythmus] ?? $heute->rhythmus),
                'zahlweise' => $heute->zahlweise === null ? null : (Beitragsvereinbarungen::ZAHLWEISEN[$heute->zahlweise] ?? $heute->zahlweise),
                'befreiungsgrund' => $heute->befreiungsgrund,
                'ab' => (string) $heute->ab,
            ];
        }

        $konto = $this->konto->fuerPartner($partnerId, $stichtag);
        $lagen = $this->lagen(array_column($konto['forderungen'], 'id'), $stichtag);
        $forderungen = [];
        $einzug = $zuZahlen = 0;
        foreach ($konto['forderungen'] as $f) {
            if ($f['fremd']) {
                continue;
            }
            $lage = $lagen[$f['id']];
            if ($lage->nach_austritt === true && Betrag::cent($f['bezahlt']) === 0) {
                continue; // Beitrag nach dem Austritt: Die Kasse nimmt ihn unter „Beitrag geändert“ zurück (7.6)
            }
            [$status, $hinweis, $wirdEingezogen] = $this->status($f, $lage);
            $rest = Betrag::cent($f['offen']) - Betrag::cent($f['ausgebucht']);
            $wirdEingezogen ? $einzug += $rest : $zuZahlen += $rest;
            $forderungen[] = [
                'bezug' => $f['bezug'], 'von' => $f['von'], 'bis' => $f['bis'], 'faellig_am' => $f['faellig_am'],
                'betrag' => Anzeige::euro($f['betrag']), 'gutschrift' => Anzeige::euro($f['gutschrift']), 'bezahlt' => Anzeige::euro($f['bezahlt']), 'offen' => Anzeige::euro($f['offen']),
                'status' => $status, 'hinweis' => $hinweis,
            ];
        }

        return ['vereinbarungen' => $vereinbarungen, 'forderungen' => $forderungen,
            'einzug' => $einzug > 0 ? Anzeige::euro(Betrag::euro($einzug)) : null,
            // Zahlt jemand nur per Lastschrift, steht dort kein „Noch zu zahlen: 0,00 €“ daneben
            'saldo' => $zuZahlen === 0 && $einzug > 0 ? null : Anzeige::euro(Betrag::euro($zuZahlen)),
            'guthaben' => Anzeige::euro($konto['guthaben'])];
    }

    /**
     * Zahlungsstand in Worten für das Mitglied. Ausgebuchtes zeigt das Portal bewusst nicht an: Das ist eine
     * Entscheidung des Vorstands, keine Auskunft an das Mitglied.
     *
     * @param  array<string, mixed>  $f  eine Zeile aus Mitgliedskonto::fuerPartner
     * @param  \stdClass  $lage  dazu die Zeile aus lagen()
     * @return array{0: string, 1: string|null, 2: bool} Status, Hinweis, zieht der Verein ein?
     */
    private function status(array $f, \stdClass $lage): array
    {
        // Mitgliedskonto liefert Beträge als „12.34“ (Punkt, zwei Stellen)
        $offen = (float) $f['offen'];
        if ($offen <= 0.0) {
            $hinweis = $f['vorlaeufig_bis'] === null
                ? null
                : 'Die Lastschrift kann noch bis '.Anzeige::datum((string) $f['vorlaeufig_bis']).' zurückgegeben werden.';

            return ['bezahlt', $hinweis, false];
        }
        if ($lage->einzug_am !== null) {
            return [self::EINZUG, $lage->einzug_am < now()->toDateString()
                ? 'Einzug am '.Anzeige::datum((string) $lage->einzug_am).'; die Zahlung wird noch gebucht.'
                : 'Einzug am '.Anzeige::datum((string) $lage->einzug_am).'.', true];
        }
        if ($lage->lastschrift === true && $f['ausbuchung'] === null) {
            // Ohne nutzbares Mandat (z. B. nach einer Rücklastschrift gesperrt) zieht der nächste Lauf nichts ein
            return $lage->mandat_nutzbar === true
                ? [self::EINZUG, 'Der Termin steht hier, sobald er feststeht.', true]
                : ['offen', 'Der Einzug ist zurzeit nicht möglich, weil uns ein gültiges Lastschriftmandat fehlt. Bitte melden Sie sich beim Verein.', false];
        }

        return [$f['faellig_am'] < now()->toDateString() ? 'überfällig' : 'offen', null, false];
    }

    /**
     * Was das Mitgliedskonto nicht weiß: der Einzugstermin eines feststehenden Laufs (ab der Freigabe), ob der nächste Lauf
     * die Forderung einzieht (wie Lastschriftlaeufe::auswahl(): Es gilt die heutige Vereinbarung, sonst die Zahlweise der
     * Forderung) und ob ihr Zeitraum nach dem Austritt beginnt.
     *
     * @param  list<int>  $ids
     * @return array<int, \stdClass>
     */
    private function lagen(array $ids, string $stichtag): array
    {
        $je = [];
        foreach (DB::select(
            "select f.id, x.einzug_am::text as einzug_am, w.zahlweise = 'lastschrift' as lastschrift, coalesce(m.nutzbar, false) as mandat_nutzbar,
                    x.einzug_am is null and exists (select from mitgliedschaft_status s where s.mitgliedschaft_id = f.mitgliedschaft_id
                                                       and s.status = 'beendet' and lower(s.gueltig) <= lower(f.leistungszeitraum)) as nach_austritt
               from forderung f
               left join mitgliedschaft ms on ms.id = f.mitgliedschaft_id and ms.partner_id = f.schuldner_partner_id
               left join beitragsvereinbarung v on v.mitgliedschaft_id = ms.id and v.beitragsart_id = f.beitragsart_id
               left join beitragsvereinbarung_zustand vz on vz.beitragsvereinbarung_id = v.id and vz.gueltig @> ?::date
              cross join lateral (select case when vz.id is null then f.zahlweise else vz.zahlweise end as zahlweise,
                                         case when vz.id is null then f.sepa_mandat_id else vz.sepa_mandat_id end as mandat) w
               left join sepa_mandat_am(?::date) m on m.sepa_mandat_id = w.mandat and m.partner_id = f.schuldner_partner_id and m.zweck = 'beitrag'
               left join lateral (select l.faelligkeit as einzug_am from lastschriftlauf_position p join lastschriftlauf l on l.id = p.lastschriftlauf_id
                                   where p.forderung_id = f.id and lastschriftposition_bindet(p.id)
                                     and lastschriftlauf_status(l.id) in ('freigegeben', 'datei_erzeugt', 'eingereicht') limit 1) x on true
              where f.id = any (?::bigint[])",
            [$stichtag, $stichtag, '{'.implode(',', $ids).'}'],
        ) as $z) {
            $je[(int) $z->id] = $z;
        }

        return $je;
    }
}
