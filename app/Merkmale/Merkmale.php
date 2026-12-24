<?php

declare(strict_types=1);

namespace App\Merkmale;

use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Definitionen freier Merkmale (Fachkonzept 5.4.1, 6.4). Einziger Weg, auf dem sie geschrieben
 * werden. Datentyp und „gilt für“ stehen am Anker und ändern sich nie; Bezeichnung, Auswahlwerte,
 * Sichtbarkeit und Aufbewahrungsklasse ändern sich ab einem Datum.
 */
final class Merkmale extends AnkerMitZustand
{
    public const array GILT_FUER = ['person' => 'Personen', 'organisation' => 'Organisationen', 'beide' => 'Personen und Organisationen',
        'mitgliedschaft' => 'Mitgliedschaften'];

    protected function anker(): string
    {
        return 'merkmalsdefinition';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'auswahlwerte', 'recht_sehen', 'im_portal', 'aufbewahrungsklasse', 'erlaeuterung'];
    }

    protected function bezeichnung(): string
    {
        return 'Merkmal';
    }

    /**
     * @param  list<string>|null  $auswahlwerte  nur bei Datentyp Auswahl
     * @return int die ID der Definition
     */
    public function anlegen(string $bezeichnung, Datentyp $datentyp, string $giltFuer, string $ab, string $rechtSehen,
        string $aufbewahrungsklasse, ?array $auswahlwerte = null, bool $imPortal = false, ?string $erlaeuterung = null): int
    {
        if (! array_key_exists($giltFuer, self::GILT_FUER)) {
            throw new \DomainException('Unbekannt, für wen das Merkmal gilt.');
        }
        $this->bezeichnungFrei($bezeichnung, $ab, null);

        return $this->neu(['datentyp' => $datentyp->value, 'gilt_fuer' => $giltFuer], $ab,
            $this->zustand($datentyp, $bezeichnung, $auswahlwerte, $rechtSehen, $imPortal, $aufbewahrungsklasse, $erlaeuterung));
    }

    /** @param  list<string>|null  $auswahlwerte */
    public function aendern(int $id, string $ab, string $bezeichnung, string $rechtSehen, string $aufbewahrungsklasse,
        ?array $auswahlwerte = null, bool $imPortal = false, ?string $erlaeuterung = null, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        $this->bezeichnungFrei($bezeichnung, $ab, $id);
        $this->inFilternSichtbar($id, $ab, $rechtSehen);
        $this->fortschreiben($id, $ab,
            $this->zustand($this->datentyp($id), $bezeichnung, $auswahlwerte, $rechtSehen, $imPortal, $aufbewahrungsklasse, $erlaeuterung), $folge, $kommentar);
    }

    /**
     * Merkmal ab einem Datum auslaufen lassen. Alle Werte enden am selben Tag (I24: Werte nur,
     * solange die Definition gilt); der Verlauf bleibt.
     */
    public function auslaufen(int $id, string $ab, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($id, $ab, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Merkmal auslaufen lassen', kommentar: $kommentar);
            app(Merkmalswerte::class)->alleBeenden($id, $ab);
            $this->zeitreihe($id)->beenden($ab);
        });
    }

    public function datentyp(int $id): Datentyp
    {
        return Datentyp::from((string) DB::table('merkmalsdefinition')->where('id', $id)->value('datentyp'));
    }

    /**
     * Definitionen, die am Stichtag gelten und die die angemeldete Person sehen darf.
     *
     * @return list<\stdClass> mit id, bezeichnung, datentyp, gilt_fuer, auswahlwerte (PHP-Liste), recht_sehen …
     */
    public function sichtbarAm(string $stichtag, ?string $partnertyp = null): array
    {
        return array_values(array_filter(array_map(self::auspacken(...), $this->gueltigAm($stichtag)),
            fn (\stdClass $d): bool => Gate::allows($d->recht_sehen)
                && ($partnertyp === null || $d->gilt_fuer === $partnertyp
                    || ($d->gilt_fuer === 'beide' && $partnertyp !== 'mitgliedschaft'))));
    }

    /** postgres text[] → PHP-Liste */
    public static function auspacken(\stdClass $d): \stdClass
    {
        $d->auswahlwerte = is_string($d->auswahlwerte ?? null) ? self::ausArray($d->auswahlwerte) : null;

        return $d;
    }

    /**
     * postgres-Array-Literal (z. B. {"1a","1b"}) → PHP-Liste; das Zerlegen übernimmt die Datenbank,
     * damit Anführungszeichen und Kommas in Auswahlwerten sicher bleiben.
     *
     * @return list<string>
     */
    public static function ausArray(string $literal): array
    {
        return array_map(fn (\stdClass $z): string => (string) $z->w, array_values(DB::select('select unnest(?::text[]) as w', [$literal])));
    }

    /** @param  list<string>  $werte */
    private static function alsArray(array $werte): string
    {
        return '{'.implode(',', array_map(fn (string $w): string => '"'.addcslashes($w, '"\\').'"', $werte)).'}';
    }

    /**
     * @param  list<string>|null  $auswahlwerte
     * @return array<string, mixed>
     */
    private function zustand(Datentyp $datentyp, string $bezeichnung, ?array $auswahlwerte, string $rechtSehen, bool $imPortal,
        string $aufbewahrungsklasse, ?string $erlaeuterung): array
    {
        $bezeichnung = trim($bezeichnung);
        if ($bezeichnung === '') {
            throw new \DomainException('Das Merkmal braucht eine Bezeichnung.');
        }
        $werte = array_values(array_unique(array_filter(array_map('trim', $auswahlwerte ?? []), fn (string $w): bool => $w !== '')));
        if ($datentyp === Datentyp::Auswahl && $werte === []) {
            throw new \DomainException('Ein Auswahl-Merkmal braucht mindestens einen Auswahlwert.');
        }
        $erlaeuterung = trim((string) $erlaeuterung);

        return [
            'bezeichnung' => $bezeichnung,
            'auswahlwerte' => $datentyp === Datentyp::Auswahl ? self::alsArray($werte) : null,
            'recht_sehen' => $rechtSehen,
            'im_portal' => $imPortal,
            'aufbewahrungsklasse' => $aufbewahrungsklasse,
            'erlaeuterung' => $erlaeuterung === '' ? null : $erlaeuterung,
        ];
    }

    /** Freundliche Meldung vor dem eindeutigen Schlüssel der Datenbank (merkmalsdefinition_bezeichnung_eindeutig) */
    /**
     * Nutzt ein vereinsweiter Filter das Merkmal, bleibt es für alle mit der Mitgliederliste sichtbar
     * (6.4; auch als Trigger merkmal_recht_in_filtern).
     */
    private function inFilternSichtbar(int $id, string $ab, string $rechtSehen): void
    {
        if ($rechtSehen === Recht::MitgliederSehen->value) {
            return;
        }
        $filter = DB::selectOne(
            "select z.bezeichnung from gespeicherter_filter_zustand z join gespeicherter_filter f on f.id = z.gespeicherter_filter_id
              where f.besitzer_id is null and (z.definition -> 'merkmal' ->> 'id')::bigint = ?
                and z.gueltig && daterange(?::date, null) order by lower(z.gueltig) limit 1",
            [$id, $ab],
        );
        if ($filter !== null) {
            throw new \DomainException("Der vereinsweite Filter „{$filter->bezeichnung}“ nutzt dieses Merkmal; es muss für alle mit der Mitgliederliste sichtbar bleiben.");
        }
    }

    private function bezeichnungFrei(string $bezeichnung, string $ab, ?int $eigene): void
    {
        $andere = $this->idZurBezeichnung(trim($bezeichnung), $ab);
        if ($andere !== null && $andere !== $eigene) {
            throw new \DomainException('Ein Merkmal „'.trim($bezeichnung).'“ gibt es schon.');
        }
    }
}
