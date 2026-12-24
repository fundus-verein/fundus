<?php

declare(strict_types=1);

namespace App\Einrichtung;

use App\Support\Gueltigkeit\Folgezustaende;
use App\Vereinsparameter\Herkunft;
use App\Vereinsparameter\ParameterUngueltig;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Der Einrichtungsassistent (Fachkonzept 5.12, Checkliste 21.2): führt Schritt für Schritt durch die Einrichtung.
 *
 * Er pflegt nichts doppelt. Jeder Schritt ist eine Sicht auf Daten, die schon in ihrer eigenen Maske gepflegt
 * werden: Er liest, ob die Pflichtparameter des Bereichs bestätigt sind und ob die nötigen Stammdaten da sind,
 * und meldet daraus „erledigt“ oder „offen“. Den Link zur passenden Maske setzt die Seite. Das Haken-Setzen
 * von Hand gibt es nicht, damit ein Schritt nie „erledigt“ sein kann, ohne dass die Daten stimmen.
 *
 * Eine Aktion ist neu: Pflichtparameter, die noch die Plattform-Vorgabe tragen, vom Verein bestätigen (I33).
 * Das schreibt den unveränderten Wert mit Herkunft „vom Verein bestätigt“ und der Grundlage fest. Es geht nur
 * in der Einrichtung (E-38): Dort ruhen die Zweitfreigaben; nach der Abnahme läuft jede Änderung über die
 * Maske „Einrichtung“ mit ihren Freigaben.
 */
final class Einrichtungsassistent
{
    public const string ERLEDIGT = 'erledigt';

    public const string OFFEN = 'offen';

    /** Freiwillig: zählt nicht für die Abnahme */
    public const string OPTIONAL = 'optional';

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Betriebsphase $phase,
    ) {}

    /**
     * @return list<array{
     *     schluessel: string, titel: string, hinweis: string, status: string, detail: string,
     *     bereiche: list<string>, bestaetigbar: list<string>, parameter: array{gesamt: int, bestaetigt: int, fehlt: int}
     * }>
     */
    public function schritte(): array
    {
        $heute = now()->toDateString();
        $stand = $this->parameterstand($heute);

        $schritte = [];
        $schritte[] = $this->schritt($stand, 'verein', 'Vereinsdaten und Logo', 'Name, Geschäftsjahr, Erscheinungsbild.', ['Verein und Organisation']);
        $schritte[] = $this->schritt($stand, 'satzung', 'Satzung: Mitglieder, Mehrheiten, Löschung', 'Kündigung, Mindestalter, Mehrheiten, Umlauf, Löschung bei Austritt.', ['Mitglieder', 'Gremien und Beschlüsse', 'Anträge']);
        $schritte[] = $this->schritt($stand, 'beitraege', 'Mitgliedsarten und Beiträge', 'Beitragsmodell, Rhythmus, Fälligkeit, Mitgliedsart und Beitragssatz.', ['Beiträge'], [
            'Keine Mitgliedsart angelegt' => $this->vorhanden('mitgliedsart'),
            'Kein Beitragssatz angelegt' => $this->vorhanden('beitragssatz'),
        ]);
        $schritte[] = $this->schritt($stand, 'lastschrift', 'Lastschrift', 'Gläubiger-ID, Vorabankündigung, Dateiformat.', ['Lastschrift'], [
            'Gläubiger-ID fehlt' => filled($this->parameter->wert('lastschrift.glaeubiger_id', $heute)),
        ]);
        $schritte[] = $this->schritt($stand, 'kassenbuch', 'Kassenbuch: Geldkonten und Geschäftsjahr', 'Startjahr, Belegnummern, Geldkonten, erstes Geschäftsjahr.', ['Kassenbuch'], [
            'Kein Geldkonto angelegt' => $this->vorhanden('geldkonto'),
            'Kein Geschäftsjahr angelegt' => $this->vorhanden('geschaeftsjahr'),
        ]);
        $schritte[] = $this->schritt($stand, 'funktionen', 'Funktionsschalter', 'Inventar, Veranstaltungen, Portal, Anrede.', ['Inventar', 'Veranstaltungen', 'Mitgliederportal', 'Kommunikation']);
        $schritte[] = $this->schritt($stand, 'freigaben', 'Freigaben (Vier-Augen)', 'Welche Vorgänge nach der Abnahme eine zweite Person brauchen.', ['Freigaben']);
        $schritte[] = $this->schritt($stand, 'konten', 'Konten und Rollen', 'Vorsitz und Kasse besetzen, Zwei-Faktor für alle Konten mit Rolle.', [], [
            'Vorsitz nicht besetzt' => $this->rolleBesetzt('vorsitz', $heute),
            'Kasse nicht besetzt' => $this->rolleBesetzt('kasse', $heute),
            'Konten mit Rolle ohne zweiten Faktor' => ! $this->kontoOhneZweitenFaktor($heute),
        ]);
        $schritte[] = $this->schritt($stand, 'postfach', 'Mail-Zugang', 'Versand und Vereinspostfach (IMAP). Der Zugang steht in der .env, nicht in der Datenbank: Das Kennwort gehört zur Installation.', [], [
            'Postfach nicht eingerichtet (POSTFACH_HOST) und Mailversand nur im Protokoll' => filled(config('postfach.host')) || ! in_array(config('mail.default'), ['log', 'array'], true),
        ], optional: true);
        $schritte[] = $this->schritt($stand, 'altdaten', 'Altdatenübernahme', 'Mitglieder und Kassenbuch aus dem Altsystem: Probelauf mit Prüfbericht, dann übernehmen.', [], [
            'Noch keine Mitglieder übernommen' => $this->vorhanden('mitgliedschaft'),
        ], optional: true);
        $schritte[] = $this->schritt($stand, 'adressen', 'Adressprüfung', 'Anschriften gegen das Verzeichnis abgleichen (nach der Übernahme).', [], [
            'Noch nicht geprüft' => $this->adressenGeprueft(),
        ], optional: true);

        // Der letzte Schritt hängt von allen Pflichtschritten ab
        $pflichtOffen = count(array_filter($schritte, fn (array $s): bool => $s['status'] === self::OFFEN));
        $vorlage = $this->phase->offeneVorlage();
        $schritte[] = [
            'schluessel' => 'abnahme',
            'titel' => 'Abnahme durch den Vorstand',
            'hinweis' => 'Stand zur Abnahme vorlegen. Der Vorsitz nimmt ihn ab; danach gilt der Normalbetrieb.',
            'status' => $this->phase->inEinrichtung() ? ($vorlage !== null && $pflichtOffen === 0 ? self::ERLEDIGT : self::OFFEN) : self::ERLEDIGT,
            'detail' => $pflichtOffen > 0 ? "Erst {$pflichtOffen} offene Schritte abschließen" : ($vorlage === null && $this->phase->inEinrichtung() ? 'Noch nicht vorgelegt' : ''),
            'bereiche' => [],
            'bestaetigbar' => [],
            'parameter' => ['gesamt' => 0, 'bestaetigt' => 0, 'fehlt' => 0],
        ];

        return $schritte;
    }

    /**
     * Freiwillige Angaben für Briefkopf und Fußzeile (Fachkonzept 21.2 E1): Anschrift, Register, Vertretung, Bankverbindung,
     * Impressum usw. Sie sind keine Pflichtparameter, gehören aber zu den Vereinsdaten und werden in „Grunddaten“ mit erfasst.
     *
     * @return list<array{schluessel: string, bezeichnung: string, erklaerung: string, werttyp: string, leitplanken: mixed, wert: mixed}>
     */
    public function briefangaben(): array
    {
        $heute = now()->toDateString();

        return array_values(array_map(fn (\stdClass $z): array => [
            'schluessel' => $z->schluessel,
            'bezeichnung' => $z->bezeichnung,
            'erklaerung' => $z->erklaerung,
            'werttyp' => $z->werttyp,
            'leitplanken' => json_decode($z->leitplanken, true, flags: JSON_THROW_ON_ERROR),
            'wert' => $this->parameter->wert($z->schluessel, $heute),
        ], DB::select(
            "select schluessel, bezeichnung, erklaerung, werttyp, leitplanken::text as leitplanken
               from parameter_definition
              where schluessel like 'verein.%' and werttyp = 'Text' and not pflicht
              order by case schluessel when 'verein.anschrift' then 1 when 'verein.ort' then 2 when 'verein.sitz' then 3 when 'verein.telefon' then 4
                       when 'verein.email' then 5 when 'verein.website' then 6 when 'verein.registergericht' then 7 when 'verein.registernummer' then 8
                       when 'verein.vertretung' then 9 when 'verein.steuernummer' then 10 when 'verein.freistellung' then 11
                       when 'verein.bankverbindung' then 12 else 20 end, bezeichnung",
        )));
    }

    /**
     * Alle Pflichtparameter, nach Schritten geordnet, für das gemeinsame Formular „Grunddaten“.
     *
     * @return list<array{schluessel: string, titel: string, parameter: list<array{schluessel: string, bezeichnung: string, erklaerung: string, werttyp: string, leitplanken: mixed, wert: mixed, bestaetigt: bool}>}>
     */
    public function grunddaten(): array
    {
        $stand = $this->parameterstand(now()->toDateString());
        $gruppen = [];
        foreach ($this->schritte() as $s) {
            if ($s['bereiche'] === []) {
                continue;
            }
            $gruppen[] = [
                'schluessel' => $s['schluessel'],
                'titel' => $s['titel'],
                'parameter' => array_values(array_map(fn (array $p): array => [
                    'schluessel' => $p['schluessel'],
                    'bezeichnung' => $p['bezeichnung'],
                    'erklaerung' => $p['erklaerung'],
                    'werttyp' => $p['werttyp'],
                    'leitplanken' => $p['leitplanken'],
                    'wert' => $p['wert'],
                    'bestaetigt' => $p['bestaetigt'],
                ], array_filter($stand, fn (array $p): bool => in_array($p['bereich'], $s['bereiche'], true)))),
            ];
        }

        return $gruppen;
    }

    /**
     * Die Grunddaten in einem Zug speichern: Was der Verein geändert hat, wird „vom Verein festgelegt“, was gleich
     * geblieben und noch nicht bestätigt ist, „vom Verein bestätigt“. Ein gemeinsames „gilt ab“ und eine Grundlage.
     *
     * @param  array<string, mixed>  $werte  Schlüssel → Wert im Typ des Dienstes
     * @return array{geaendert: int, bestaetigt: int}
     */
    public function grunddatenSpeichern(int $userId, array $werte, string $ab, string $grundlage, ?string $kommentar = null): array
    {
        $this->phase->mussInEinrichtungSein();
        $this->phase->mussEinrichten($userId);
        if (trim($grundlage) === '') {
            throw new ParameterUngueltig('Bitte eine Grundlage angeben, z. B. den Vorstandsbeschluss oder die Satzung mit Fundstelle.');
        }

        $stand = collect($this->parameterstand(now()->toDateString()))->keyBy('schluessel');
        $geaendertZahl = 0;
        $bestaetigtZahl = 0;

        DB::transaction(function () use ($werte, $stand, $ab, $grundlage, $kommentar, &$geaendertZahl, &$bestaetigtZahl): void {
            foreach ($werte as $schluessel => $wert) {
                $alt = $stand[$schluessel] ?? null;
                if ($alt === null) {
                    continue;
                }
                $geaendert = $alt['wert'] === null || json_encode($alt['wert']) !== json_encode($wert);
                if (! $geaendert && $alt['bestaetigt']) {
                    continue;
                }
                $this->parameter->festlegen($schluessel, $ab, $wert, $geaendert ? Herkunft::Festgelegt : Herkunft::Bestaetigt, trim($grundlage), $kommentar, Folgezustaende::Erhalten);
                $geaendert ? $geaendertZahl++ : $bestaetigtZahl++;
            }
        });

        return ['geaendert' => $geaendertZahl, 'bestaetigt' => $bestaetigtZahl];
    }

    /**
     * Ein Schritt: erledigt, wenn alle Pflichtparameter seiner Bereiche bestätigt sind und alle Bedingungen gelten.
     *
     * @param  list<array{schluessel: string, bereich: string, bezeichnung: string, erklaerung: string, werttyp: string, leitplanken: mixed, wert: mixed, bestaetigt: bool, grundlage_erforderlich: string}>  $stand
     * @param  list<string>  $bereiche
     * @param  array<string, bool>  $bedingungen  Text bei Fehlen → erfüllt?
     * @return array{schluessel: string, titel: string, hinweis: string, status: string, detail: string, bereiche: list<string>, bestaetigbar: list<string>, parameter: array{gesamt: int, bestaetigt: int, fehlt: int}}
     */
    private function schritt(array $stand, string $schluessel, string $titel, string $hinweis, array $bereiche, array $bedingungen = [], bool $optional = false): array
    {
        $zeilen = array_values(array_filter($stand, fn (array $p): bool => in_array($p['bereich'], $bereiche, true)));
        $fehlt = count(array_filter($zeilen, fn (array $p): bool => $p['wert'] === null));
        $bestaetigt = count(array_filter($zeilen, fn (array $p): bool => $p['bestaetigt']));
        $offen = [];
        if ($zeilen !== [] && $bestaetigt < count($zeilen)) {
            $offen[] = "Parameter bestätigt: {$bestaetigt} von ".count($zeilen).($fehlt > 0 ? ", bei {$fehlt} fehlt noch der Wert" : '');
        }
        foreach ($bedingungen as $text => $erfuellt) {
            if (! $erfuellt) {
                $offen[] = $text;
            }
        }

        return [
            'schluessel' => $schluessel,
            'titel' => $titel,
            'hinweis' => $hinweis,
            'status' => $offen === [] ? self::ERLEDIGT : ($optional ? self::OPTIONAL : self::OFFEN),
            'detail' => implode('; ', $offen),
            'bereiche' => $bereiche,
            'bestaetigbar' => array_values(array_map(
                fn (array $p): string => $p['schluessel'],
                array_filter($zeilen, fn (array $p): bool => ! $p['bestaetigt'] && $p['wert'] !== null),
            )),
            'parameter' => ['gesamt' => count($zeilen), 'bestaetigt' => $bestaetigt, 'fehlt' => $fehlt],
        ];
    }

    /**
     * Die Pflichtparameter dieser Schlüssel mit Wert heute, wie sie die Bestätigung zeigt.
     *
     * @param  list<string>  $schluessel
     * @return list<array{schluessel: string, bereich: string, bezeichnung: string, wert: mixed, grundlage_erforderlich: string}>
     */
    public function bestaetigbare(array $schluessel): array
    {
        $heute = now()->toDateString();

        return array_values(array_map(fn (array $p): array => [
            'schluessel' => $p['schluessel'],
            'bereich' => $p['bereich'],
            'bezeichnung' => $p['bezeichnung'],
            'wert' => $p['wert'],
            'grundlage_erforderlich' => $p['grundlage_erforderlich'],
        ], array_filter(
            $this->parameterstand($heute),
            fn (array $p): bool => in_array($p['schluessel'], $schluessel, true) && ! $p['bestaetigt'] && $p['wert'] !== null,
        )));
    }

    /**
     * Pflichtparameter bestätigen: Der heutige Wert bleibt, Herkunft wird „vom Verein bestätigt“ (I33).
     *
     * @param  list<string>  $schluessel
     * @return int Anzahl bestätigter Parameter
     */
    public function bestaetigen(int $userId, array $schluessel, string $ab, string $grundlage, ?string $kommentar = null): int
    {
        $this->phase->mussInEinrichtungSein();
        $this->phase->mussEinrichten($userId);
        if (trim($grundlage) === '') {
            throw new ParameterUngueltig('Bitte eine Grundlage angeben, z. B. den Vorstandsbeschluss oder die Satzung mit Fundstelle.');
        }

        $zeilen = $this->bestaetigbare($schluessel);

        return DB::transaction(function () use ($zeilen, $ab, $grundlage, $kommentar): int {
            foreach ($zeilen as $z) {
                // festlegen() prüft Typ, Leitplanken und Grundlage noch einmal
                // Schon eingetragene spätere Werte (z. B. eine angekündigte Rechtsänderung) bleiben
                $this->parameter->festlegen($z['schluessel'], $ab, $z['wert'], Herkunft::Bestaetigt, trim($grundlage), $kommentar, Folgezustaende::Erhalten);
            }

            return count($zeilen);
        });
    }

    /** @return list<array{schluessel: string, bereich: string, bezeichnung: string, erklaerung: string, werttyp: string, leitplanken: mixed, wert: mixed, bestaetigt: bool, grundlage_erforderlich: string}> */
    private function parameterstand(string $heute): array
    {
        $zeilen = DB::select(
            'select d.schluessel, d.bereich, d.bezeichnung, d.erklaerung, d.werttyp, d.leitplanken::text as leitplanken,
                    d.grundlage_erforderlich, d.vorgabe::text as vorgabe,
                    w.wert::text as wert, w.herkunft
               from parameter_definition d
               left join parameter_wert w on w.schluessel = d.schluessel and w.gueltig @> ?::date
              where d.pflicht
              order by d.bereich, d.bezeichnung',
            [$heute],
        );

        return array_values(array_map(function (\stdClass $z): array {
            $roh = $z->wert ?? $z->vorgabe;

            return [
                'schluessel' => $z->schluessel,
                'bereich' => $z->bereich,
                'bezeichnung' => $z->bezeichnung,
                'erklaerung' => $z->erklaerung,
                'werttyp' => $z->werttyp,
                'leitplanken' => json_decode($z->leitplanken, true, flags: JSON_THROW_ON_ERROR),
                'wert' => $roh === null ? null : json_decode($roh, true, flags: JSON_THROW_ON_ERROR),
                'bestaetigt' => in_array($z->herkunft, [Herkunft::Bestaetigt->value, Herkunft::Festgelegt->value], true),
                'grundlage_erforderlich' => $z->grundlage_erforderlich,
            ];
        }, $zeilen));
    }

    private function vorhanden(string $tabelle): bool
    {
        return DB::table($tabelle)->exists();
    }

    private function rolleBesetzt(string $rolle, string $heute): bool
    {
        return (bool) DB::scalar(
            "select exists (select 1 from rolle_zuweisung where rolle = ? and status = 'aktiv' and gueltig @> ?::date)",
            [$rolle, $heute],
        );
    }

    private function kontoOhneZweitenFaktor(string $heute): bool
    {
        return (bool) DB::scalar(
            "select exists (select 1 from users u where exists (
                select 1 from rolle_zuweisung r where r.user_id = u.id and r.status = 'aktiv' and r.gueltig @> ?::date)
              and coalesce(u.app_authentication_secret, '') = '')",
            [$heute],
        );
    }

    /** Gab es schon einen Adressabgleich? */
    private function adressenGeprueft(): bool
    {
        return $this->vorhanden('adressabgleich_lauf');
    }
}
