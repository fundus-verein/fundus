<?php

declare(strict_types=1);

namespace App\Import;

use App\Altdaten\Bereinigung;
use App\Altdaten\Exportleser;
use App\Gruppen\Gruppen;
use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Merkmale\Merkmalswerte;
use App\Partner\Dublettensuche;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Allgemeiner Listen-Import (Fachkonzept 6.4, 18.3 „Import als Gegenstück“): eine beliebige Tabelle (CSV, XLSX, ODS),
 * zum Beispiel eine Helferliste vom Schulfest oder eine Spenderliste, Zeile für Zeile einer Person in Fundus
 * zuordnen und dann alle gefundenen in eine Gruppe aufnehmen und/oder ein freies Merkmal setzen, ab einem Datum.
 *
 * Zuordnung je Zeile, in dieser Reihenfolge: Partnernummer, E-Mail-Adresse, Vor- und Nachname (bei mehreren
 * Treffern zusätzlich die Postleitzahl). Passt eine Nummer, aber der Name in der Zeile nicht, ist die Zeile unklar:
 * lieber nichts tun als die falsche Person ändern. Wer nicht gefunden wird, kann neu angelegt werden, aber nur ohne
 * ähnlichen Eintrag (Dublettenprüfung wie bei den Formularen). Unklares bleibt liegen und steht im Prüfprotokoll.
 *
 * Ausgeführt wird nur, was die Prüfung unmittelbar davor ergibt; alles in einer Transaktion als ein Vorgang mit
 * Änderungsart „Import“ und dem Dateinamen als Bezug, damit das Änderungsprotokoll den Import erkennbar hält.
 */
final class Listenimport
{
    /** Höchstens so viele Zeilen je Datei; größere Bestände kommen über den Altdatenimport */
    public const int HOECHSTENS_ZEILEN = 2000;

    /** Größte Datei: 2.000 Zeilen sind selbst mit vielen Spalten weit kleiner */
    public const int HOECHSTENS_BYTE = 10 * 1024 * 1024;

    /** Felder, denen eine Spalte zugeordnet werden kann */
    public const array FELDER = [
        'partnernummer' => 'Partner-Nr.', 'vorname' => 'Vorname', 'nachname' => 'Nachname', 'email' => 'E-Mail',
        'strasse' => 'Straße', 'hausnummer' => 'Hausnummer', 'plz' => 'PLZ', 'ort' => 'Ort', 'telefon' => 'Telefon',
        'wert' => 'Wert für das Merkmal',
    ];

    /** Überschriften, die ein Feld von selbst erkennt (nach Exportleser::schluessel) */
    private const array ERKENNEN = [
        'partnernummer' => ['partnernummer', 'partnernr', 'mitgliedsnummer', 'mitgliedsnr', 'nummer', 'nr', 'persnr'],
        'vorname' => ['vorname'], 'nachname' => ['nachname', 'name', 'familienname'],
        'email' => ['email', 'emailadresse', 'mail'], 'strasse' => ['strasse', 'str'], 'hausnummer' => ['hausnummer', 'hausnr', 'nr'],
        'plz' => ['plz', 'postleitzahl'], 'ort' => ['ort', 'wohnort', 'stadt'], 'telefon' => ['telefon', 'tel', 'handy', 'mobil', 'telefonnummer'],
        'wert' => ['wert', 'merkmal', 'aufgabe', 'klasse'],
    ];

    public function __construct(
        private readonly Exportleser $leser,
        private readonly Dublettensuche $dubletten,
        private readonly Partnerverwaltung $partner,
        private readonly Gruppen $gruppen,
        private readonly Merkmale $merkmale,
        private readonly Merkmalswerte $werte,
    ) {}

    /**
     * Datei lesen: erste Zeile ist die Überschrift, leere Zeilen fallen weg (Zeilennummer bleibt die der Datei).
     *
     * @return array{kopf: list<string>, zeilen: list<array{zeile: int, zellen: list<?string>}>}
     */
    public function lesen(string $pfad): array
    {
        // Vorab grob begrenzen, damit eine riesige Datei nicht erst ganz im Speicher landet (Fuzzing 30.11.2026, F8).
        // Leerzeilen zählen hier mit, darum ein großzügiges Vielfaches der eigentlichen Grenze.
        if ((int) filesize($pfad) > self::HOECHSTENS_BYTE) {
            throw new \DomainException('Die Datei ist größer als '.intdiv(self::HOECHSTENS_BYTE, 1024 * 1024).' MB; der Listen-Import nimmt höchstens '.self::HOECHSTENS_ZEILEN.' Zeilen.');
        }
        try {
            $tabelle = $this->leser->rohtabelle($pfad, 5 * self::HOECHSTENS_ZEILEN + 1);
        } catch (\DomainException) {
            throw new \DomainException('Die Datei hat zu viele Zeilen, der Listen-Import nimmt höchstens '.self::HOECHSTENS_ZEILEN.'.');
        }
        if ($tabelle === []) {
            throw new \DomainException('Die Datei enthält keine Zeilen.');
        }
        $kopf = array_map(fn (mixed $z): string => Bereinigung::text($z) ?? '', array_shift($tabelle));
        $zeilen = [];
        foreach ($tabelle as $nr => $zellen) {
            $text = array_map(Bereinigung::text(...), $zellen);
            if (array_filter($text, fn (?string $t): bool => $t !== null) !== []) {
                $zeilen[] = ['zeile' => $nr + 2, 'zellen' => $text];
            }
        }
        if (count($zeilen) > self::HOECHSTENS_ZEILEN) {
            throw new \DomainException('Die Datei hat '.count($zeilen).' Zeilen, der Listen-Import nimmt höchstens '.self::HOECHSTENS_ZEILEN.'.');
        }

        return ['kopf' => $kopf, 'zeilen' => $zeilen];
    }

    /**
     * Spalten an der Überschrift den Feldern zuordnen (Vorschlag für den Dialog)
     *
     * @param  list<string>  $kopf
     * @return array<string, int> Feld => Spaltennummer
     */
    public function zuordnungVorschlagen(array $kopf): array
    {
        $zuordnung = [];
        foreach ($kopf as $i => $ueberschrift) {
            $schluessel = Exportleser::schluessel($ueberschrift);
            foreach (self::ERKENNEN as $feld => $namen) {
                if (! isset($zuordnung[$feld]) && ! in_array($i, $zuordnung, true) && in_array($schluessel, $namen, true)) {
                    $zuordnung[$feld] = $i;
                    break;
                }
            }
        }

        return $zuordnung;
    }

    /**
     * Jede Zeile prüfen, ohne etwas zu ändern (Vorschau und Prüfprotokoll).
     *
     * @param  array{kopf: list<string>, zeilen: list<array{zeile: int, zellen: list<?string>}>}  $tabelle
     * @param  array<string, int|string|null>  $zuordnung  Feld => Spaltennummer
     * @param  array{gruppe_id?: ?int, merkmal_id?: ?int, merkmal_wert?: ?string, neue_anlegen?: bool}  $auftrag
     * @return list<array{zeile: int, name: string, status: string, partner_id: ?int, hinweis: string, werte: array<string, ?string>, merkmal: ?string}>
     */
    public function pruefen(array $tabelle, array $zuordnung, array $auftrag, string $stichtag): array
    {
        $zuordnung = array_filter($zuordnung, fn (mixed $i): bool => $i !== null && $i !== '');
        if (! isset($zuordnung['partnernummer']) && ! isset($zuordnung['email']) && ! (isset($zuordnung['vorname']) && isset($zuordnung['nachname']))) {
            throw new \DomainException('Bitte eine Spalte für die Partner-Nr., die E-Mail-Adresse oder Vor- und Nachname zuordnen.');
        }
        if (($auftrag['gruppe_id'] ?? null) === null && ($auftrag['merkmal_id'] ?? null) === null && ! ($auftrag['neue_anlegen'] ?? false)) {
            throw new \DomainException('Bitte wählen, was mit den gefundenen Personen geschehen soll: Gruppe, Merkmal oder neu anlegen.');
        }
        $merkmal = $this->merkmal($auftrag['merkmal_id'] ?? null, $stichtag);
        $gesehen = [];
        $ergebnisse = [];
        foreach ($tabelle['zeilen'] as $z) {
            $w = [];
            foreach (array_keys(self::FELDER) as $feld) {
                $w[$feld] = isset($zuordnung[$feld]) ? ($z['zellen'][(int) $zuordnung[$feld]] ?? null) : null;
            }
            $name = trim(($w['vorname'] ?? '').' '.($w['nachname'] ?? '')) ?: ($w['email'] ?? '') ?: ($w['partnernummer'] ?? '');
            $ergebnis = ['zeile' => $z['zeile'], 'name' => $name, 'werte' => $w, 'merkmal' => null, ...$this->finden($w, $auftrag, $stichtag)];

            // Merkmalswert prüfen, bevor etwas geschieht
            if ($merkmal !== null && in_array($ergebnis['status'], ['gefunden', 'neu'], true)) {
                $roh = ($auftrag['merkmal_wert'] ?? null) !== null && trim((string) $auftrag['merkmal_wert']) !== '' ? (string) $auftrag['merkmal_wert'] : $w['wert'];
                if ($roh === null) {
                    $ergebnis['hinweis'] = trim($ergebnis['hinweis'].' Ohne Wert: Das Merkmal bleibt, wie es ist.');
                } else {
                    try {
                        $ergebnis['merkmal'] = $merkmal['typ']->normalisieren($roh, $merkmal['auswahl']);
                    } catch (\Throwable $e) {
                        $ergebnis['status'] = 'fehler';
                        $ergebnis['hinweis'] = 'Wert „'.$roh.'“ passt nicht zum Merkmal: '.$e->getMessage();
                    }
                }
            }
            // Dieselbe Person zweimal in der Datei: nur die erste Zeile zählt
            if ($ergebnis['partner_id'] !== null) {
                if (isset($gesehen[$ergebnis['partner_id']])) {
                    $ergebnis['status'] = 'doppelt';
                    $ergebnis['hinweis'] = 'Dieselbe Person wie in Zeile '.$gesehen[$ergebnis['partner_id']].'.';
                } else {
                    $gesehen[$ergebnis['partner_id']] = $z['zeile'];
                }
            }
            $ergebnisse[] = $ergebnis;
        }

        return $ergebnisse;
    }

    /**
     * Import ausführen: unmittelbar davor neu prüfen, dann nur „gefunden“ und „neu“ übernehmen.
     *
     * @param  array{kopf: list<string>, zeilen: list<array{zeile: int, zellen: list<?string>}>}  $tabelle
     * @param  array<string, int|string|null>  $zuordnung
     * @param  array{gruppe_id?: ?int, merkmal_id?: ?int, merkmal_wert?: ?string, neue_anlegen?: bool}  $auftrag
     * @return array{zeilen: list<array{zeile: int, name: string, status: string, partner_id: ?int, hinweis: string, werte: array<string, ?string>, merkmal: ?string}>, angelegt: int, gruppe: int, merkmal: int, liegen: int}
     */
    public function ausfuehren(array $tabelle, array $zuordnung, array $auftrag, string $ab, string $dateiname, string $kommentar): array
    {
        if (trim($kommentar) === '') {
            throw new \DomainException('Bitte kurz sagen, woher die Liste stammt, z. B. „Helferliste Sommerfest 2027“.');
        }
        if ($ab > now()->toDateString() && ($auftrag['neue_anlegen'] ?? false)) {
            throw new \DomainException('Neue Personen lassen sich nur ab heute oder früher anlegen.');
        }

        return DB::transaction(function () use ($tabelle, $zuordnung, $auftrag, $ab, $dateiname, $kommentar): array {
            Kontext::vorgang(Aenderungsart::Import, Quelle::Import, 'Listen-Import', 'datei:'.$dateiname, $kommentar);

            return Kontext::vorrang(Aenderungsart::Import, Quelle::Import, 'Listen-Import', 'datei:'.$dateiname, function () use ($tabelle, $zuordnung, $auftrag, $ab, $kommentar): array {
                $zeilen = $this->pruefen($tabelle, $zuordnung, $auftrag, $ab);
                $angelegt = 0;
                $merkmal = 0;
                $fuerGruppe = [];
                foreach ($zeilen as &$z) {
                    if ($z['status'] === 'neu') {
                        $w = $z['werte'];
                        $anschrift = $w['ort'] === null ? null : ['strasse' => $w['strasse'], 'hausnummer' => $w['hausnummer'], 'plz' => $w['plz'], 'ort' => $w['ort']];
                        $z['partner_id'] = $this->partner->personAnlegen($ab, ['vorname' => $w['vorname'], 'nachname' => $w['nachname']],
                            anschrift: $anschrift, email: $w['email'], telefon: $w['telefon'], quelle: Quelle::Import, kommentar: $kommentar);
                        $z['hinweis'] = 'neu angelegt';
                        $angelegt++;
                    }
                    if (! in_array($z['status'], ['gefunden', 'neu'], true) || $z['partner_id'] === null) {
                        continue;
                    }
                    if (($auftrag['merkmal_id'] ?? null) !== null && $z['merkmal'] !== null) {
                        $this->werte->setzen($z['partner_id'], (int) $auftrag['merkmal_id'], $ab, $z['merkmal'], kommentar: $kommentar);
                        $merkmal++;
                    }
                    $fuerGruppe[] = $z['partner_id'];
                }
                unset($z);
                $gruppe = ($auftrag['gruppe_id'] ?? null) === null || $fuerGruppe === [] ? 0 : $this->gruppen->aufnehmen((int) $auftrag['gruppe_id'], $fuerGruppe, $ab);

                return ['zeilen' => $zeilen, 'angelegt' => $angelegt, 'gruppe' => $gruppe, 'merkmal' => $merkmal,
                    'liegen' => count(array_filter($zeilen, fn (array $z): bool => ! in_array($z['status'], ['gefunden', 'neu'], true)))];
            });
        });
    }

    /**
     * @param  array<string, ?string>  $w
     * @param  array{neue_anlegen?: bool}  $auftrag
     * @return array{status: string, partner_id: ?int, hinweis: string}
     */
    private function finden(array $w, array $auftrag, string $stichtag): array
    {
        $ergebnis = fn (string $status, ?int $id, string $hinweis): array => ['status' => $status, 'partner_id' => $id, 'hinweis' => $hinweis];

        if ($w['partnernummer'] !== null) {
            $id = DB::scalar('select id from partner where partnernummer::text = ?', [ltrim($w['partnernummer'], '0') ?: '0']);
            if ($id === null) {
                return $ergebnis('unklar', null, 'Partner-Nr. '.$w['partnernummer'].' gibt es nicht.');
            }
            if ($w['nachname'] !== null && ! $this->heisst((int) $id, $w['vorname'], $w['nachname'], $stichtag)) {
                return $ergebnis('unklar', null, 'Partner-Nr. '.$w['partnernummer'].' gehört zu jemand anderem ('.$this->anzeige((int) $id, $stichtag).').');
            }

            return $ergebnis('gefunden', (int) $id, 'über die Partner-Nr.');
        }
        if ($w['email'] !== null) {
            $ids = array_map(intval(...), array_column(DB::select('select distinct partner_id from partner_zur_email(?, ?::date)', [$w['email'], $stichtag]), 'partner_id'));
            // Familien teilen oft eine Adresse: Passt weder Vor- noch Nachname, lieber nichts tun (27.11.2026)
            if (count($ids) === 1 && ($w['vorname'] !== null || $w['nachname'] !== null) && ! $this->teilweiseGleich($ids[0], $w['vorname'], $w['nachname'], $stichtag)) {
                return $ergebnis('unklar', null, 'Die E-Mail-Adresse gehört zu jemand anderem ('.$this->anzeige($ids[0], $stichtag).').');
            }
            if (count($ids) === 1) {
                return $ergebnis('gefunden', $ids[0], 'über die E-Mail-Adresse');
            }
            if (count($ids) > 1) {
                return $ergebnis('unklar', null, 'Mehrere Personen haben diese E-Mail-Adresse.');
            }
        }
        if ($w['vorname'] !== null && $w['nachname'] !== null) {
            $ids = array_map(intval(...), DB::table('personenname')->whereRaw('lower(vorname) = lower(?) and lower(nachname) = lower(?) and gueltig @> ?::date',
                [trim($w['vorname']), trim($w['nachname']), $stichtag])->distinct()->pluck('partner_id')->all());
            if (count($ids) > 1 && $w['plz'] !== null) {
                $ids = array_map(intval(...), DB::table('anschrift as a')->join('anschrift_zustand as z', 'z.anschrift_id', '=', 'a.id')
                    ->whereIn('a.partner_id', $ids)->where('z.plz', trim($w['plz']))->whereRaw('z.gueltig @> ?::date', [$stichtag])->distinct()->pluck('a.partner_id')->all());
            }
            if (count($ids) === 1) {
                return $ergebnis('gefunden', $ids[0], 'über den Namen');
            }
            if (count($ids) > 1) {
                return $ergebnis('unklar', null, count($ids).' Personen heißen so. Bitte Partner-Nr. oder E-Mail-Adresse ergänzen.');
            }
        }
        if (! ($auftrag['neue_anlegen'] ?? false)) {
            return $ergebnis('unklar', null, 'Nicht gefunden.');
        }
        if ($w['vorname'] === null || $w['nachname'] === null) {
            return $ergebnis('unklar', null, 'Nicht gefunden; zum Anlegen fehlen Vor- oder Nachname.');
        }
        $aehnlich = $this->dubletten->aehnliche($w['vorname'], $w['nachname'], $w['email'], $w['plz'], $w['strasse'], $w['hausnummer'] ?? null, null, $stichtag);
        if ($aehnlich !== []) {
            return $ergebnis('unklar', null, 'Nicht angelegt, ähnlicher Eintrag: '.$aehnlich[0]['anzeige'].' ('.$aehnlich[0]['gruende'].'). Bitte von Hand prüfen.');
        }
        // Dieselben Regeln wie die Datenbank (anschrift_plz_deutschland, email_adresse_zustand_adresse_check): Vorher kippte
        // eine einzige falsche Zeile den ganzen Import mit einem Datenbankfehler (Fuzzing 30.11.2026, F9)
        if ($w['ort'] !== null && preg_match('/^\d{5}$/', trim((string) $w['plz'])) !== 1) {
            return $ergebnis('fehler', null, 'Nicht angelegt: Postleitzahl „'.($w['plz'] ?? '').'“ ist keine deutsche Postleitzahl (5 Ziffern).');
        }
        if ($w['email'] !== null && preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/u', trim($w['email'])) !== 1) {
            return $ergebnis('fehler', null, 'Nicht angelegt: „'.$w['email'].'“ ist keine E-Mail-Adresse.');
        }

        return $ergebnis('neu', null, 'wird neu angelegt');
    }

    private function heisst(int $partnerId, ?string $vorname, string $nachname, string $stichtag): bool
    {
        $name = DB::selectOne('select vorname, nachname from personenname where partner_id = ? and gueltig @> ?::date', [$partnerId, $stichtag])
            ?? DB::selectOne('select null as vorname, name as nachname from organisationsname where partner_id = ? and gueltig @> ?::date', [$partnerId, $stichtag]);

        return $name !== null && mb_strtolower(trim((string) $name->nachname)) === mb_strtolower(trim($nachname))
            && ($vorname === null || $name->vorname === null || mb_strtolower(trim((string) $name->vorname)) === mb_strtolower(trim($vorname)));
    }

    /** Vor- oder Nachname stimmt (z. B. nach einer Heirat nur der Vorname) */
    private function teilweiseGleich(int $partnerId, ?string $vorname, ?string $nachname, string $stichtag): bool
    {
        $name = DB::selectOne('select vorname, nachname from personenname where partner_id = ? and gueltig @> ?::date', [$partnerId, $stichtag])
            ?? DB::selectOne('select null as vorname, name as nachname from organisationsname where partner_id = ? and gueltig @> ?::date', [$partnerId, $stichtag]);
        $gleich = fn (?string $a, ?string $b): bool => $a !== null && $b !== null && mb_strtolower(trim($a)) === mb_strtolower(trim($b));

        return $name !== null && ($gleich($name->vorname, $vorname) || $gleich($name->nachname, $nachname));
    }

    private function anzeige(int $partnerId, string $stichtag): string
    {
        $name = DB::selectOne("select concat_ws(' ', vorname, nachname) as n from personenname where partner_id = ? and gueltig @> ?::date", [$partnerId, $stichtag]);

        return (string) ($name->n ?? 'Partner '.$partnerId);
    }

    /** @return array{typ: Datentyp, auswahl: ?list<string>}|null */
    private function merkmal(?int $id, string $stichtag): ?array
    {
        if ($id === null) {
            return null;
        }
        $definition = array_find($this->merkmale->sichtbarAm($stichtag, 'person'), fn (\stdClass $d): bool => (int) $d->id === $id)
            ?? throw new \DomainException('Dieses Merkmal gilt am Stichtag nicht für Personen oder ist für dich nicht sichtbar.');

        return ['typ' => $this->merkmale->datentyp($id), 'auswahl' => $definition->auswahlwerte];
    }
}
