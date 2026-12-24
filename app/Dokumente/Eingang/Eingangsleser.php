<?php

declare(strict_types=1);

namespace App\Dokumente\Eingang;

use App\Dokumente\Erkennung\Bildleser;
use App\Dokumente\Erkennung\Feldantwort;
use App\Dokumente\Erkennung\KiDienstwahl;
use App\Kassenbuch\Erkennung\Belegerkennung;
use App\Mitglieder\Aufnahmevorschlaege;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Den Eingang in einem Aufruf lesen: Seiten teilen, Schriftstücke einordnen, Felder füllen (Fachkonzept 11.7, 11.9;
 * E-43; 23.11.2026). Die Seitenbilder gehen an das Bildmodell von Mistral ({@see Bildleser}); es liest Druck und Handschrift
 * selbst, eine eigene Texterkennung entfällt.
 *
 * Große Stapel gehen in Paketen (Vereinsparameter dokumente.ki_seiten_je_aufruf, Vorgabe 8). Jedes Paket nach dem ersten
 * erfährt, wie das vorige endete; setzt sein erstes Schriftstück das vorige fort, werden beide zusammengeführt.
 *
 * Die Anweisung ist ein Vereinsparameter (dokumente.ki_anweisung, 23.11.2026). Den technischen Teil (Klassen, Seitennummern, Antwortstruktur) hängt Fundus immer selbst an, damit eine
 * geänderte Anweisung die Antwortform nicht zerbrechen kann.
 */
final class Eingangsleser
{
    /** Vorgabe, falls der Parameter fehlt (Tests ohne Katalog) */
    private const int SEITEN_JE_AUFRUF = 8;

    public function __construct(
        private readonly Bildleser $bilder,
        private readonly KiDienstwahl $wahl,
        private readonly Vereinsparameter $parameter,
    ) {}

    /** Liest Mistral den Eingang mit Bildern? Dafür muss Mistral gewählt und die KI im Posteingang eingeschaltet sein. */
    public function bereit(?string $tag = null): bool
    {
        $tag ??= now()->toDateString();

        return $this->wahl->mistral($tag) && $this->parameter->wert('dokumente.ki_eingang', $tag) === true && $this->bilder->eingerichtet();
    }

    /** Liest Mistral einzelne Dokumente mit Bildern („Mit KI auslesen“, Aufnahme)? Es reicht eine eingeschaltete KI. */
    public function bereitFuerEinzelne(?string $tag = null): bool
    {
        return $this->wahl->mistral($tag) && $this->bilder->eingerichtet();
    }

    public function verfahren(): string
    {
        return $this->bilder->verfahren();
    }

    /**
     * Die Schriftstücke eines Eingangs.
     *
     * @param  array<int, string>  $seiten  Seitennummer => Pfad des Seitenbilds; nur Seiten mit Inhalt (ohne Leerseiten)
     * @param  (callable(int $fertig, int $gesamt): void)|null  $fortschritt  vor dem ersten und nach jedem Paket
     * @return list<array{erste_seite: int, letzte_seite: int, dokumentklasse: ?string, titel: ?string, beleg: array<string, mixed>, aufnahme: array<string, mixed>}>
     *
     * @throws \RuntimeException wenn Mistral nicht antwortet
     */
    public function schriftstuecke(array $seiten, ?string $tag = null, ?callable $fortschritt = null): array
    {
        $tag ??= now()->toDateString();
        ksort($seiten);
        $arten = $this->arten();
        $kategorien = array_values(app(Belegerkennung::class)->kategorienFuer($tag));
        $schema = self::schema(array_keys($arten), $kategorien);
        $anweisung = $this->anweisung($arten, $tag);
        $je = max(1, min(20, (int) ($this->parameter->wert('dokumente.ki_seiten_je_aufruf', $tag) ?? self::SEITEN_JE_AUFRUF)));

        /** @var list<array{erste_seite: int, letzte_seite: int, dokumentklasse: ?string, titel: ?string, beleg: array<string, mixed>, aufnahme: array<string, mixed>}> $alle */
        $alle = [];
        $pakete = array_chunk($seiten, $je, true);
        foreach ($pakete as $nummer => $paket) {
            if ($fortschritt !== null) {
                $fortschritt($nummer, count($pakete));
            }
            $nummern = array_keys($paket);
            $vorher = $alle === [] ? null : $alle[count($alle) - 1];
            $frage = self::frage($nummern, $vorher, $arten);
            $antwort = $this->bilder->lesen($anweisung, $frage, array_values($paket), $schema);
            foreach ($this->ordnen($antwort, $nummern, $arten) as $i => $s) {
                if ($i === 0 && $s['fortsetzung'] && $vorher !== null) {
                    $alle[count($alle) - 1] = self::zusammenfuehren($vorher, $s);

                    continue;
                }
                unset($s['fortsetzung']);
                $alle[] = $s;
            }
        }

        // Lücken (z. B. weggelassene Leerseiten am Ende eines Schriftstücks) gehören zum vorigen Schriftstück
        foreach ($alle as $i => $s) {
            if (isset($alle[$i + 1])) {
                $alle[$i]['letzte_seite'] = max($s['letzte_seite'], $alle[$i + 1]['erste_seite'] - 1);
            }
        }

        return $alle;
    }

    /**
     * Ein einzelnes Dokument („Mit KI auslesen“, Aufnahme): dieselbe Anweisung, aber ohne Teilung.
     *
     * @param  list<string>  $bilder  Seitenbilder in Reihenfolge (höchstens ein Paket)
     * @return array{dokumentklasse: ?string, titel: ?string, beleg: array<string, mixed>, aufnahme: array<string, mixed>}
     */
    public function einzeln(array $bilder, ?string $tag = null): array
    {
        $tag ??= now()->toDateString();
        $arten = $this->arten();
        $kategorien = array_values(app(Belegerkennung::class)->kategorienFuer($tag));
        $je = max(1, min(20, (int) ($this->parameter->wert('dokumente.ki_seiten_je_aufruf', $tag) ?? self::SEITEN_JE_AUFRUF)));
        $bilder = array_slice($bilder, 0, $je);
        $frage = 'Diese '.count($bilder).' Seite(n) sind EIN Schriftstück. Gib genau ein Schriftstück zurück (erste_seite 1, letzte_seite '
            .count($bilder).', fortsetzung false).';
        $antwort = $this->bilder->lesen($this->anweisung($arten, $tag), $frage, $bilder, self::schema(array_keys($arten), $kategorien));
        $s = $this->ordnen($antwort, range(1, count($bilder)), $arten)[0] ?? null;

        return [
            'dokumentklasse' => $s['dokumentklasse'] ?? null,
            'titel' => $s['titel'] ?? null,
            'beleg' => $s['beleg'] ?? [],
            'aufnahme' => $s['aufnahme'] ?? [],
        ];
    }

    /**
     * Antwortschema: eine Liste von Schriftstücken, jedes mit allen Feldern (strikt: alles ist Pflicht, leere Werte "").
     *
     * @param  list<string>  $arten  Schlüssel der Dokumentklassen
     * @param  list<string>  $kategorien  Bezeichnungen der Buchungskategorien
     * @return array<string, mixed>
     */
    public static function schema(array $arten, array $kategorien): array
    {
        $beleg = array_fill_keys(Belegerkennung::FELDER, ['type' => 'string']);
        $beleg['kategorie'] = ['type' => 'string', 'enum' => [...$kategorien, '']];
        $aufnahme = array_fill_keys(Aufnahmevorschlaege::FELDER, ['type' => 'string']);
        $aufnahme['anrede'] = ['type' => 'string', 'enum' => ['Frau', 'Herr', 'Person', '']];
        $aufnahme['zahlweise'] = ['type' => 'string', 'enum' => ['lastschrift', 'ueberweisung', '']];

        $schriftstueck = [
            'type' => 'object',
            'properties' => [
                'erste_seite' => ['type' => 'integer'],
                'letzte_seite' => ['type' => 'integer'],
                'fortsetzung' => ['type' => 'boolean'],
                'dokumentklasse' => ['type' => 'string', 'enum' => [...$arten, '']],
                'titel' => ['type' => 'string'],
                'beleg' => Feldantwort::schema($beleg),
                'aufnahme' => Feldantwort::schema($aufnahme),
            ],
            'required' => ['erste_seite', 'letzte_seite', 'fortsetzung', 'dokumentklasse', 'titel', 'beleg', 'aufnahme'],
            'additionalProperties' => false,
        ];

        return [
            'type' => 'object',
            'properties' => ['schriftstuecke' => ['type' => 'array', 'items' => $schriftstueck]],
            'required' => ['schriftstuecke'],
            'additionalProperties' => false,
        ];
    }

    /**
     * Anweisung des Vereins und der feste technische Teil.
     *
     * @param  array<string, string>  $arten  Schlüssel => Bezeichnung
     */
    public function anweisung(array $arten, string $tag): string
    {
        $eigene = $this->parameter->wert('dokumente.ki_anweisung', $tag);
        $klassen = implode("\n", array_map(fn (string $s, string $b): string => '- '.$s.': '.$b, array_keys($arten), $arten));

        return (is_string($eigene) && trim($eigene) !== '' ? trim($eigene) : self::ANWEISUNG)."\n\n"
            ."Dokumentklassen (Schlüssel: Bezeichnung):\n".$klassen."\n\n"
            ."Antworte ausschließlich mit JSON in dieser Struktur:\n"
            .'{"schriftstuecke": [{"erste_seite": 1, "letzte_seite": 2, "fortsetzung": false, "dokumentklasse": "rechnung", "titel": "…",'."\n"
            .'  "beleg": {"aussteller": {"wert": "", "sicherheit": 0}, …, "kategorie": {"wert": "", "sicherheit": 0}},'."\n"
            .'  "aufnahme": {"vorname": {"wert": "", "sicherheit": 0}, …}}]}'."\n"
            ."- erste_seite und letzte_seite sind die Seitennummern des Stapels, wie in der Frage genannt.\n"
            ."- fortsetzung ist nur beim ersten Schriftstück eines Pakets true, wenn es das letzte Schriftstück des vorigen Pakets fortsetzt.\n"
            ."- dokumentklasse ist ein Schlüssel aus der Liste oder \"\", wenn keiner passt.\n"
            ."- Felder, die nicht zur Klasse passen (z. B. Aufnahmefelder bei einer Rechnung), bleiben leer mit sicherheit 0.\n"
            ."- sicherheit ist deine Einschätzung in Prozent (0 bis 100), dass wert genau so auf der Seite steht und ins richtige Feld\n"
            ."  gehört: 90 bis 100 nur, wenn eindeutig und gut lesbar; 50 bis 89, wenn du raten musstest (z. B. Handschrift, unsichere\n"
            .'  Ziffern); unter 50 bei einer Vermutung; 0, wenn wert leer ist. Schätze jedes Feld einzeln.';
    }

    /** Vorgabe der Anweisung, wie im Katalog (dokumente.ki_anweisung) */
    public const string ANWEISUNG = <<<'TXT'
        Du bekommst Seiten aus dem Posteingang eines Vereins als Bilder (Scans oder Fotos, gedruckt oder handschriftlich).
        Lies jede Seite genau, auch Handschrift und angekreuzte Kästchen.
        1. Teile die Seiten in Schriftstücke: Ein neues Schriftstück beginnt bei einem neuen Absender, Briefkopf, einer neuen
           Rechnung oder einem neuen Formular. Folgeseiten („Seite 2 von 3“, Geschäftsbedingungen, Rückseiten) gehören zum vorigen.
        2. Ordne jedem Schriftstück eine Dokumentklasse aus der Liste zu und schlage einen kurzen Titel vor, z. B.
           „Rechnung Papierhaus RE-2027-0815“ oder „Beitrittserklärung Erika Musterfrau“.
        3. Bei Rechnungen und Quittungen fülle die Belegfelder:
           - aussteller ist die Firma oder Person, die die Rechnung geschrieben hat, nicht der Verein als Empfänger.
           - belegdatum ist das Rechnungs- oder Quittungsdatum im Format JJJJ-MM-TT.
           - betrag ist der zu zahlende Gesamtbetrag in Euro mit Komma, z. B. "84,50".
           - rechnungsnummer und iban (Bankverbindung des Ausstellers) genau so, wie sie dastehen.
           - zahlungsreferenz ist ein angegebener Verwendungszweck oder eine Kundennummer.
           - kategorie: die Buchungskategorie aus der Auswahl, die am besten passt; passt keine, leer.
        4. Bei Beitrittserklärungen fülle die Aufnahmefelder der neuen Person. Vordrucke sehen verschieden aus (am Computer
           ausgefüllt, von Hand, mit Ankreuzfeldern); es zählt nur, was eingetragen oder angekreuzt ist, nicht der
           vorgedruckte Text.
           - Nicht hinein gehören: Angaben des Vereins (Name, Anschrift, Gläubiger-Identifikationsnummer, Mandatsreferenz,
             vorgedruckte Mindestbeiträge „mindestens …“, Einzugstermine), Eingangsstempel („Eingegangen am …“) und
             Randnotizen über andere Personen (z. B. „Betr.: Enkelkind …“).
           - Name: „Nachname, Vorname“ (mit Komma) nennt den Nachnamen zuerst. Akademische Titel (Dr., Prof.) gehören in titel.
           - Anschrift: Teile sie in strasse, hausnummer, plz und ort, auch wenn sie in einer Zeile steht. Fehlt die
             Hausnummer, bleibt hausnummer leer. land als Ländercode, z. B. "DE"; ohne Angabe "DE", wenn die Postleitzahl
             deutsch ist.
           - Datumsangaben im Format JJJJ-MM-TT. Handschriftliche Daten stehen als Tag.Monat.Jahr; ein zweistelliges Jahr wie
             „26“ ist 2026. Ist eine Ziffer unsicher, setze die sicherheit niedrig.
           - anrede ist "Frau", "Herr" oder "Person" (anderes Geschlecht), nur wenn es angekreuzt oder geschrieben ist;
             sonst leer.
           - jahresbetrag ist der eingetragene Beitrag je Jahr in Euro mit Komma und zwei Nachkommastellen; „20,–“ ist
             "20,00". Häkchen oder Striche vor der Zahl gehören nicht dazu. Steht ein Betrag je Monat oder Quartal, rechne
             ihn auf das Jahr um und setze die sicherheit höchstens auf 70.
           - ab ist das gewünschte Eintrittsdatum („Mitglied ab“, „Beitritt zum“). Fehlt es, nimm das Datum der Unterschrift
             unter der Beitrittserklärung (nicht die unter dem Mandat, nicht den Eingangsstempel) und setze die sicherheit
             höchstens auf 70.
           - zahlweise ist "lastschrift", wenn das Lastschriftmandat ausgefüllt ist (IBAN eingetragen oder Mandat
             unterschrieben), "ueberweisung", wenn Überweisung angekreuzt ist, sonst leer. Ein nur vorgedruckter
             Mandatstext zählt nicht.
           - iban ohne Leerzeichen, Punkte oder Striche. Handschriftliche IBANs laufen oft über die Linie hinaus oder in die
             nächste Zeile: setze alle Teile in der Reihenfolge zusammen. Eine deutsche IBAN hat 22 Zeichen; hast du mehr
             oder weniger, übernimm, was dasteht, und setze die sicherheit unter 50. Steht nur BLZ und Kontonummer, bleibt
             iban leer; errechne keine IBAN.
           - bic genau wie eingetragen; Name der Bank, BLZ und Kontonummer sind keine Felder.
           - kontoinhaber, wenn ein anderer Name als die neue Person eingetragen ist, auch mehrere („Erika u. Max Muster“).
           - erteilt_am ist das Datum bei der Unterschrift unter dem Mandat; fehlt es dort, das Datum der
             Beitrittsunterschrift.
        Übernimm nur, was auf den Seiten steht. Erfinde nichts. Fehlt eine Angabe oder ist sie unleserlich, lass das Feld leer.
        TXT;

    /** @return array<string, string> Schlüssel => Bezeichnung der aktiven Dokumentklassen */
    private function arten(): array
    {
        /** @var array<string, string> $arten */
        $arten = DB::table('dokumentklasse')->where('aktiv', true)->where('nur_ordnung', false)->orderBy('bezeichnung')->pluck('bezeichnung', 'schluessel')->all();

        return $arten;
    }

    /**
     * Die Frage zu einem Paket: welche Seiten es sind und wie das vorige Paket endete.
     *
     * @param  list<int>  $nummern
     * @param  array{erste_seite: int, letzte_seite: int, dokumentklasse: ?string, titel: ?string, beleg: array<string, mixed>, aufnahme: array<string, mixed>}|null  $vorher
     * @param  array<string, string>  $arten
     */
    private static function frage(array $nummern, ?array $vorher, array $arten): string
    {
        $frage = 'Die Bilder sind die Seiten '.implode(', ', $nummern).' des Stapels, in dieser Reihenfolge.';
        if ($vorher !== null) {
            $frage .= ' Das vorige Paket endete mit einem Schriftstück ab Seite '.$vorher['erste_seite']
                .($vorher['dokumentklasse'] !== null ? ' (Klasse '.($arten[$vorher['dokumentklasse']] ?? $vorher['dokumentklasse']).')' : '')
                .($vorher['titel'] !== null ? ', Titel „'.$vorher['titel'].'“' : '')
                .'. Setzt Seite '.$nummern[0].' es fort, setze beim ersten Schriftstück fortsetzung auf true.';
        }

        return $frage;
    }

    /**
     * Die Antwort prüfen und in Seitenreihenfolge bringen: Seiten nur aus dem Paket, keine Überschneidungen, die erste
     * Seite des Pakets beginnt immer (Fortsetzung oder neues Schriftstück).
     *
     * @param  array<string, mixed>  $antwort
     * @param  list<int>  $nummern
     * @param  array<string, string>  $arten
     * @return list<array{erste_seite: int, letzte_seite: int, fortsetzung: bool, dokumentklasse: ?string, titel: ?string, beleg: array<string, mixed>, aufnahme: array<string, mixed>}>
     */
    private function ordnen(array $antwort, array $nummern, array $arten): array
    {
        $roh = is_array($antwort['schriftstuecke'] ?? null) ? $antwort['schriftstuecke'] : [];
        $anfaenge = [];
        foreach ($roh as $s) {
            if (! is_array($s) || ! is_int($s['erste_seite'] ?? null) || ! in_array($s['erste_seite'], $nummern, true) || isset($anfaenge[$s['erste_seite']])) {
                continue;
            }
            $klasse = is_string($s['dokumentklasse'] ?? null) && isset($arten[$s['dokumentklasse']]) ? $s['dokumentklasse'] : null;
            $titel = is_string($s['titel'] ?? null) && trim($s['titel']) !== '' ? mb_substr(trim($s['titel']), 0, 200) : null;
            $anfaenge[$s['erste_seite']] = [
                'fortsetzung' => ($s['fortsetzung'] ?? false) === true,
                'dokumentklasse' => $klasse,
                'titel' => $titel,
                'beleg' => is_array($s['beleg'] ?? null) ? $s['beleg'] : [],
                'aufnahme' => is_array($s['aufnahme'] ?? null) ? $s['aufnahme'] : [],
            ];
        }
        // Die erste Seite des Pakets beginnt sicher etwas (Fortsetzung oder neues Schriftstück)
        $anfaenge[$nummern[0]] ??= ['fortsetzung' => true, 'dokumentklasse' => null, 'titel' => null, 'beleg' => [], 'aufnahme' => []];
        ksort($anfaenge);

        $ergebnis = [];
        $starts = array_keys($anfaenge);
        foreach ($starts as $i => $erste) {
            $letzte = isset($starts[$i + 1]) ? $starts[$i + 1] - 1 : $nummern[count($nummern) - 1];
            $ergebnis[] = ['erste_seite' => $erste, 'letzte_seite' => $letzte, ...$anfaenge[$erste]];
        }

        return $ergebnis;
    }

    /**
     * Ein Schriftstück über die Paketgrenze: Seiten verlängern, leere Felder mit dem Fortsetzungsteil füllen.
     *
     * @param  array{erste_seite: int, letzte_seite: int, dokumentklasse: ?string, titel: ?string, beleg: array<string, mixed>, aufnahme: array<string, mixed>}  $vorher
     * @param  array{erste_seite: int, letzte_seite: int, fortsetzung: bool, dokumentklasse: ?string, titel: ?string, beleg: array<string, mixed>, aufnahme: array<string, mixed>}  $weiter
     * @return array{erste_seite: int, letzte_seite: int, dokumentklasse: ?string, titel: ?string, beleg: array<string, mixed>, aufnahme: array<string, mixed>}
     */
    private static function zusammenfuehren(array $vorher, array $weiter): array
    {
        $fuellen = function (array $alt, array $neu): array {
            foreach ($neu as $feld => $inhalt) {
                $leer = ! is_array($alt[$feld] ?? null) || trim((string) ($alt[$feld]['wert'] ?? '')) === '';
                if ($leer && is_array($inhalt) && trim((string) ($inhalt['wert'] ?? '')) !== '') {
                    $alt[$feld] = $inhalt;
                }
            }

            return $alt;
        };

        return [
            'erste_seite' => $vorher['erste_seite'],
            'letzte_seite' => $weiter['letzte_seite'],
            'dokumentklasse' => $vorher['dokumentklasse'] ?? $weiter['dokumentklasse'],
            'titel' => $vorher['titel'] ?? $weiter['titel'],
            'beleg' => $fuellen($vorher['beleg'], $weiter['beleg']),
            'aufnahme' => $fuellen($vorher['aufnahme'], $weiter['aufnahme']),
        ];
    }
}
