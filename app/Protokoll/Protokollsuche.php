<?php

declare(strict_types=1);

namespace App\Protokoll;

use App\Datenschutz\GesperrtePersonen;
use App\Models\Protokolleintrag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sucht im Änderungsprotokoll (Fachkonzept 5.3, Backlog 3): alle Einträge zu einem Partner samt seinen
 * Unterzeilen und den letzten Eintrag zu einzelnen Zeilen („zuletzt geändert von … am …“).
 *
 * Gelesen wird nur das Protokoll selbst. Es gibt keine Spalte „geändert von“ in den Fachtabellen (E-01):
 * Das Protokoll mit der Hash-Kette bleibt die einzige Quelle für Wer und Wann.
 *
 * Gehört ein Eintrag zu einem Partner, steht das nicht im Eintrag selbst, sondern in der gespeicherten
 * Zeile (alt oder neu, jsonb). Das findet auch gelöschte Zeilen; Zustandstabellen (Anschrift, E-Mail …)
 * kennen nur ihren Anker, darum werden erst die Anker des Partners gesucht.
 */
final class Protokollsuche
{
    /** Tabellen, deren Zeilen selbst eine Spalte partner_id haben */
    public const array MIT_PARTNER = [
        'personenname', 'personendaten', 'organisationsname', 'anschrift', 'email_adresse', 'telefonnummer', 'notiz',
        'mitgliedschaft', 'bankverbindung', 'sepa_mandat', 'einwilligung', 'kommunikationsvorgabe', 'gruppe_partner',
        'merkmalswert', 'benutzer_partner', 'bankverbindung_aenderung', 'mahnsperre',
        // Seit 8.12.2026: auch Geld und Sperren gehören in den Verlauf des Partners
        'spende', 'zuwendungsbestaetigung', 'guthaben', 'partner_verarbeitungssperre', 'partner_name_aenderung',
        'amt_besetzung', 'spendenvereinbarung', 'leistungsvereinbarung',
    ];

    /** Tabellen, deren Zeilen den Partner als Schuldner nennen */
    public const array MIT_SCHULDNER = ['forderung', 'mahnung'];

    /** Tabellen, die an einer Forderung des Partners hängen (Spalte forderung_id): Zahlung, Rücklastschrift, Ausbuchung */
    public const array UEBER_FORDERUNG = ['zahlung', 'ausbuchung'];

    /**
     * Zustandstabelle => [Ankertabelle, Spalte im Zustand]; der Anker hat partner_id.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const array UEBER_ANKER = [
        'anschrift_zustand' => ['anschrift', 'anschrift_id'],
        'email_adresse_zustand' => ['email_adresse', 'email_adresse_id'],
        'telefonnummer_zustand' => ['telefonnummer', 'telefonnummer_id'],
        'bankverbindung_zustand' => ['bankverbindung', 'bankverbindung_id'],
        'sepa_mandat_zustand' => ['sepa_mandat', 'sepa_mandat_id'],
        'merkmalswert_zustand' => ['merkmalswert', 'merkmalswert_id'],
        'spendenvereinbarung_zustand' => ['spendenvereinbarung', 'spendenvereinbarung_id'],
        'leistungsvereinbarung_zustand' => ['leistungsvereinbarung', 'leistungsvereinbarung_id'],
    ];

    /** Tabellen, die über die Mitgliedschaft des Partners hängen (Spalte mitgliedschaft_id) */
    public const array MIT_MITGLIEDSCHAFT = ['mitgliedschaft_status', 'mitgliedschaft_mitgliedsart', 'beitragsvereinbarung', 'beitragskorrektur'];

    /**
     * Alle Tabellen, die im Verlauf eines Partners erscheinen (für ProtokollfelderTest: jede Spalte beschriftet).
     *
     * @return list<string>
     */
    public static function tabellen(): array
    {
        return array_values(array_unique(['partner', 'beitragsvereinbarung_zustand', ...self::MIT_PARTNER, ...array_keys(self::UEBER_ANKER),
            ...self::MIT_MITGLIEDSCHAFT, ...self::MIT_SCHULDNER, ...self::UEBER_FORDERUNG]));
    }

    /**
     * Die neuesten Einträge zu einem Partner, neueste zuerst.
     *
     * @return Builder<Protokolleintrag>
     */
    public function fuerPartner(int $partner): Builder
    {
        $mitgliedschaften = DB::table('mitgliedschaft')->where('partner_id', $partner)->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();
        $vereinbarungen = $mitgliedschaften === [] ? [] : DB::table('beitragsvereinbarung')->whereIn('mitgliedschaft_id', $mitgliedschaften)->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();
        $forderungen = DB::table('forderung')->where('schuldner_partner_id', $partner)->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();

        return Protokolleintrag::query()->with('benutzer')->where(function (Builder $wo) use ($partner, $mitgliedschaften, $vereinbarungen, $forderungen): void {
            $wo->where(fn (Builder $q) => $q->where('tabelle', 'partner')->where('datensatz', (string) $partner))
                ->orWhere(fn (Builder $q) => $q->whereIn('tabelle', FruehereTabellennamen::mit(...self::MIT_PARTNER))->whereRaw("coalesce(neu, alt) ->> 'partner_id' = ?", [(string) $partner]))
                ->orWhere(fn (Builder $q) => $q->whereIn('tabelle', FruehereTabellennamen::mit(...self::MIT_SCHULDNER))->whereRaw("coalesce(neu, alt) ->> 'schuldner_partner_id' = ?", [(string) $partner]));
            foreach (self::UEBER_ANKER as $tabelle => [$anker, $spalte]) {
                $ids = DB::table($anker)->where('partner_id', $partner)->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();
                $this->ueberIds($wo, $tabelle, $spalte, $ids);
            }
            foreach (self::MIT_MITGLIEDSCHAFT as $tabelle) {
                $this->ueberIds($wo, $tabelle, 'mitgliedschaft_id', $mitgliedschaften);
            }
            $this->ueberIds($wo, 'beitragsvereinbarung_zustand', 'beitragsvereinbarung_id', $vereinbarungen);
            foreach (self::UEBER_FORDERUNG as $tabelle) {
                $this->ueberIds($wo, $tabelle, 'forderung_id', $forderungen);
            }
        })->orderByDesc('lfd_nr');
    }

    /**
     * Ohne die Einträge gesperrter Personen, wenn die angemeldete Person sie nicht sehen darf (Art. 18, Fachkonzept 17.3).
     *
     * @param  Builder<Protokolleintrag>  $abfrage
     * @return Builder<Protokolleintrag>
     */
    public function ohneGesperrte(Builder $abfrage): Builder
    {
        foreach (app(GesperrtePersonen::class)->ids() as $id) {
            $abfrage->whereNotIn('aenderungsprotokoll.lfd_nr', $this->fuerPartner($id)->withoutEagerLoads()->reorder()->select('aenderungsprotokoll.lfd_nr'))
                // Auch Tabellen, die fuerPartner nicht zum Verlauf der Person zählt (Nachricht, Dokumentbezug …)
                ->whereRaw("coalesce(coalesce(aenderungsprotokoll.neu, aenderungsprotokoll.alt) ->> 'partner_id', '') <> ?", [(string) $id]);
        }

        return $abfrage;
    }

    /**
     * Der letzte Eintrag je Zeile einer Tabelle, für „zuletzt geändert von … am …“.
     *
     * @param  list<int>  $ids  Schlüssel der Zeilen
     * @return array<int, Protokolleintrag> Eintrag je Schlüssel; fehlt ein Schlüssel, gibt es keinen Eintrag (Altbestand)
     */
    public function zuletzt(string $tabelle, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        /** @var list<object{lfd_nr: int|string, datensatz: string}> $zeilen */
        $zeilen = DB::select(
            'select distinct on (datensatz) lfd_nr, datensatz from aenderungsprotokoll where tabelle = any(?::text[]) and datensatz = any(?::text[]) order by datensatz, lfd_nr desc',
            ['{'.implode(',', FruehereTabellennamen::mit($tabelle)).'}', '{'.implode(',', array_map('strval', $ids)).'}'],
        );
        if ($zeilen === []) {
            return [];
        }
        $eintraege = Protokolleintrag::query()->with('benutzer')->whereIn('lfd_nr', array_map(fn (object $z): int => (int) $z->lfd_nr, $zeilen))->get()->keyBy('lfd_nr');

        $je = [];
        foreach ($zeilen as $z) {
            $eintrag = $eintraege->get((int) $z->lfd_nr);
            if ($eintrag !== null) {
                $je[(int) $z->datensatz] = $eintrag;
            }
        }

        return $je;
    }

    /**
     * @param  Builder<Protokolleintrag>  $wo
     * @param  array<int, int|string>  $ids
     */
    private function ueberIds(Builder $wo, string $tabelle, string $spalte, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $wo->orWhere(fn (Builder $q) => $q->whereIn('tabelle', FruehereTabellennamen::mit($tabelle))
            ->whereRaw('(coalesce(neu, alt) ->> ?)::bigint = any(?::bigint[])', [$spalte, '{'.implode(',', $ids).'}']));
    }
}
