<?php

declare(strict_types=1);

namespace App\Einrichtung;

use App\Freigaben\Freigabeaktion;
use App\Models\User;
use App\Protokoll\FruehereTabellennamen;
use App\Vereinsparameter\Herkunft;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Benutzerkonten;
use App\Zugang\Berechtigungen;
use Illuminate\Support\Facades\DB;

/**
 * Der Einrichtungsstand zur Abnahme (Fachkonzept 5.12, E-38): alles, was der Administrator allein eingestellt hat,
 * auf einer Seite für den Vorstand. Parameter, Freigabe-Schalter, Konten mit Rollen und Prüfpunkte.
 *
 * Die Prüfsumme deckt genau diesen Inhalt ab. Der Vorstand nimmt damit den Stand ab, den er gesehen hat:
 * Ändert der Administrator nach der Vorlage etwas, passt die Prüfsumme nicht mehr, und die Datenbank lehnt die
 * Abnahme ab (betriebsphase_pruefen).
 */
final class Einrichtungsstand
{
    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Berechtigungen $berechtigungen,
    ) {}

    /**
     * @return array{
     *     pruefpunkte: list<array{punkt: string, status: string, detail: string}>,
     *     freigaben: list<array{schluessel: string, bezeichnung: string, an: bool}>,
     *     parameter: list<array{schluessel: string, bereich: string, bezeichnung: string, wert: mixed, herkunft: string, ab: ?string, grundlage: ?string, pflicht: bool}>,
     *     konten: list<array{name: string, email: string, zweiter_faktor: bool, rollen: list<string>, hinweise: list<string>}>
     * }
     */
    public function erheben(): array
    {
        $heute = now()->toDateString();
        $konten = $this->konten($heute);
        $parameter = $this->parameter($heute);

        return [
            'pruefpunkte' => $this->pruefpunkte($heute, $konten, $parameter),
            'freigaben' => $this->freigaben($heute),
            'parameter' => $parameter,
            'konten' => $konten,
        ];
    }

    /** @param  array<string, mixed>  $stand */
    public function pruefsumme(array $stand): string
    {
        return hash('sha256', json_encode($stand, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** @return list<array{schluessel: string, bezeichnung: string, an: bool}> */
    private function freigaben(string $heute): array
    {
        $namen = DB::table('parameter_definition')->where('bereich', 'Freigaben')->pluck('bezeichnung', 'schluessel');
        $zeilen = [];
        foreach (Freigabeaktion::cases() as $aktion) {
            // Der eingestellte Wert, der nach der Abnahme gilt; Freigaben::verlangt() meldet in der Einrichtung „nein“
            $zeilen[] = [
                'schluessel' => $aktion->parameter(),
                'bezeichnung' => (string) ($namen[$aktion->parameter()] ?? $aktion->value),
                'an' => (bool) $this->parameter->wert($aktion->parameter(), $heute),
            ];
        }

        return $zeilen;
    }

    /** @return list<array{schluessel: string, bereich: string, bezeichnung: string, wert: mixed, herkunft: string, ab: ?string, grundlage: ?string, pflicht: bool}> */
    private function parameter(string $heute): array
    {
        $zeilen = DB::select(
            "select d.schluessel, d.bereich, d.bezeichnung, d.pflicht, d.vorgabe, w.wert, w.herkunft,
                    lower(w.gueltig)::text as ab, w.grundlage
               from parameter_definition d
               left join parameter_wert w on w.schluessel = d.schluessel and w.gueltig @> ?::date
              where d.bereich <> 'Freigaben' and (d.pflicht or w.id is not null)
              order by d.bereich, d.schluessel",
            [$heute],
        );

        return array_values(array_map(fn (\stdClass $z): array => [
            'schluessel' => $z->schluessel,
            'bereich' => $z->bereich,
            'bezeichnung' => $z->bezeichnung,
            'wert' => json_decode((string) ($z->wert ?? $z->vorgabe ?? 'null'), true, flags: JSON_THROW_ON_ERROR),
            'herkunft' => $z->herkunft ?? 'Plattform-Vorgabe',
            'ab' => $z->ab,
            'grundlage' => $z->grundlage,
            'pflicht' => (bool) $z->pflicht,
        ], $zeilen));
    }

    /** @return list<array{name: string, email: string, zweiter_faktor: bool, rollen: list<string>, hinweise: list<string>}> */
    private function konten(string $heute): array
    {
        $bezeichnungen = DB::table('rolle')->pluck('bezeichnung', 'schluessel');
        $hinweise = [];
        foreach (DB::select(
            "select user_id, rolle, ohne_zweitfreigabe, beantragt_von
               from rolle_zuweisung where status = 'aktiv' and gueltig @> ?::date and ohne_zweitfreigabe",
            [$heute],
        ) as $z) {
            $rolle = (string) ($bezeichnungen[$z->rolle] ?? $z->rolle);
            $hinweise[$z->user_id][] = (int) $z->beantragt_von === (int) $z->user_id
                ? "{$rolle}: sich selbst gegeben, gilt sofort"
                : "{$rolle}: allein vergeben, gilt sofort";
        }

        $konten = [];
        foreach (User::query()->orderBy('name')->orderBy('id')->get() as $u) {
            $konten[] = [
                'name' => $u->name,
                'email' => $u->email,
                'zweiter_faktor' => filled($u->getAppAuthenticationSecret()),
                'rollen' => array_map(
                    fn (string $r): string => (string) ($bezeichnungen[$r] ?? $r),
                    $this->berechtigungen->rollenAm($u->id, $heute),
                ),
                'hinweise' => $hinweise[$u->id] ?? [],
            ];
        }

        return $konten;
    }

    /**
     * @param  list<array{name: string, email: string, zweiter_faktor: bool, rollen: list<string>, hinweise: list<string>}>  $konten
     * @param  list<array{schluessel: string, bereich: string, bezeichnung: string, wert: mixed, herkunft: string, ab: ?string, grundlage: ?string, pflicht: bool}>  $parameter
     * @return list<array{punkt: string, status: string, detail: string}>
     */
    private function pruefpunkte(string $heute, array $konten, array $parameter): array
    {
        $punkte = [];
        $punkt = function (string $text, string $status, string $detail = '') use (&$punkte): void {
            $punkte[] = ['punkt' => $text, 'status' => $status, 'detail' => $detail];
        };

        $hatRolle = static fn (string $schluessel): bool => (bool) DB::scalar(
            "select exists (select 1 from rolle_zuweisung where rolle = ? and status = 'aktiv' and gueltig @> ?::date)",
            [$schluessel, $heute],
        );
        $punkt('Vorsitz besetzt (nimmt die Einrichtung ab)', $hatRolle('vorsitz') ? 'erledigt' : 'offen',
            $hatRolle('vorsitz') ? '' : 'Ohne Vorsitz kann niemand abnehmen; eine Stellvertretung mit dem Recht genügt. Im Ein-Personen-Betrieb bekommt das Fachkonto der Person den Vorsitz.');
        $punkt('Kasse besetzt', $hatRolle('kasse') ? 'erledigt' : 'offen');

        $ohneFaktor = array_values(array_filter($konten, fn (array $k): bool => $k['rollen'] !== [] && ! $k['zweiter_faktor']));
        $punkt('Zweiter Faktor bei allen Konten mit Rolle', $ohneFaktor === [] ? 'erledigt' : 'offen',
            implode(', ', array_column($ohneFaktor, 'name')));

        $unbestaetigt = array_values(array_filter($parameter, fn (array $p): bool => $p['pflicht']
            && ! in_array($p['herkunft'], [Herkunft::Bestaetigt->value, Herkunft::Festgelegt->value], true)));
        $punkt('Pflichtparameter vom Verein bestätigt', $unbestaetigt === [] ? 'erledigt' : 'offen',
            $unbestaetigt === [] ? '' : count($unbestaetigt).' tragen nur die Plattform-Vorgabe; das Bestätigen führt der Einrichtungsassistent.');

        $offeneRollen = (int) DB::scalar("select count(*) from rolle_zuweisung where status = 'beantragt'");
        $offeneParameter = (int) DB::scalar("select count(*) from parameter_aenderung where status = 'beantragt'");
        $punkt('Keine offenen Anträge auf Rollen oder Parameter', $offeneRollen + $offeneParameter === 0 ? 'erledigt' : 'offen',
            $offeneRollen + $offeneParameter === 0 ? '' : "{$offeneRollen} Rollenanträge, {$offeneParameter} Parameteranträge");

        $selbst = (int) DB::scalar(
            "select count(*) from rolle_zuweisung where status = 'aktiv' and ohne_zweitfreigabe and beantragt_von = user_id",
        );
        $punkt('Rollen, die der Administrator sich selbst gegeben hat', $selbst === 0 ? 'erledigt' : 'pruefen',
            $selbst === 0 ? '' : "{$selbst} Rolle(n) hat sich jemand selbst gegeben: bitte im Vorstand prüfen (ab der Abnahme entscheidet über die eigene Rolle wieder immer eine andere Person).");

        // E-40: Administration und Fachrollen auf getrennten Konten. Ältere Zuweisungen von vor der Regel zeigt das hier.
        $gemischt = app(Benutzerkonten::class)->mitAdministrationUndFachrolle($heute);
        $punkt('Administration und Fachrollen auf getrennten Konten', $gemischt === [] ? 'erledigt' : 'pruefen',
            $gemischt === [] ? '' : implode(', ', $gemischt).': bitte ein Zweitkonto für die Administration anlegen und die Fachrollen oder die Administration auf diesem Konto beenden.');

        // Sicherheitsprüfung 19.11.2026, M4: IBANs aus der Zeit vor der Verschlüsselung (E-08) stehen im
        // Änderungsprotokoll noch im Klartext. Vor dem Echtstart sollen sie weg (Zurücksetzen der Einrichtung).
        $klartext = $this->klartextIbanImProtokoll();
        $punkt('Keine IBAN im Klartext im Änderungsprotokoll', $klartext === 0 ? 'erledigt' : 'pruefen',
            $klartext === 0 ? '' : "{$klartext} Einträge aus der Zeit vor der Verschlüsselung. Vor dem Echtstart die Einrichtung zurücksetzen, sonst bleiben sie bis zur Schwärzung lesbar.");

        return $punkte;
    }

    /** Protokolleinträge, deren alt oder neu noch eine IBAN im Klartext tragen (Spalten vor E-08) */
    public function klartextIbanImProtokoll(): int
    {
        $tabellen = FruehereTabellennamen::mit('bankverbindung_zustand', 'lastschriftlauf_position', 'kontoumsatz', 'bankverbindung_aenderung');

        return (int) DB::scalar(
            "select count(*) from aenderungsprotokoll
              where tabelle = any(?::text[])
                and (coalesce(alt ->> 'iban', neu ->> 'iban', alt ->> 'gegenpartei_iban', neu ->> 'gegenpartei_iban',
                              alt -> 'angaben' ->> 'iban', neu -> 'angaben' ->> 'iban') is not null)",
            ['{'.implode(',', $tabellen).'}'],
        );
    }
}
