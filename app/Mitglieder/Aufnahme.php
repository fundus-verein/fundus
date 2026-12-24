<?php

declare(strict_types=1);

namespace App\Mitglieder;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Dokumente\Dokumente;
use App\Kassenbuch\Betrag;
use App\Kommunikation\Anlaesse;
use App\Kommunikation\Anlassnachrichten;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\Vorlagen;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Lastschrift\Vorabankuendigungen;
use App\Models\Partner;
use App\Partner\Partnerverwaltung;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Ein neues Mitglied in einem Vorgang aufnehmen (Fachkonzept 6.2, 7.2, 8.1, 8.3; 20.11.2026).
 *
 * Bisher waren das fünf Dialoge: Partner suchen oder anlegen, Mitgliedschaft aufnehmen, Beitragsvereinbarung,
 * Bankverbindung, SEPA-Mandat. Jetzt legt dieser Dienst alles zusammen an, oder gar nichts: Scheitert ein
 * Schritt (z. B. IBAN doppelt, Mindestbeitrag unterschritten), gibt es auch Partner und Mitgliedschaft nicht.
 * Er ruft dafür nur die bestehenden Dienste auf, damit jede Regel an ihrer Stelle bleibt und das
 * Änderungsprotokoll jeden Schritt einzeln zeigt.
 *
 * Auf Wunsch geht danach eine Begrüßung mit Mandatsbestätigung hinaus (Zweck „mandatsbestaetigung“). Sie nennt
 * Betrag und Termin und zählt als Dauerankündigung für den nächsten Lastschriftlauf (20.11.2026), wenn
 * der Verein Dauerankündigungen nutzt und der Beitrag jährlich ist; sonst kündigt der Lauf wie bisher an.
 */
final class Aufnahme
{
    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Mitgliedsarten $arten,
        private readonly Beitragsarten $beitragsarten,
        private readonly Beitragssaetze $saetze,
    ) {}

    /**
     * Regelmäßige Beitragsarten am Stichtag (meist genau eine, „Mitgliedsbeitrag“).
     *
     * @return array<int, string> ID => Bezeichnung
     */
    public function beitragsarten(string $stichtag): array
    {
        $arten = [];
        foreach ($this->beitragsarten->gueltigAm($stichtag) as $art) {
            if ($art->kategorie === 'regelmaessig') {
                $arten[(int) $art->id] = (string) $art->bezeichnung;
            }
        }

        return $arten;
    }

    /** Zahlt diese Mitgliedsart Beitrag? Beitragsfreie Arten (z. B. Ehrenmitglied) bekommen keine Vereinbarung. */
    public function beitragspflichtig(?int $mitgliedsartId, string $stichtag): bool
    {
        return $mitgliedsartId !== null && (bool) ($this->arten->am($mitgliedsartId, $stichtag)->beitragspflichtig ?? false);
    }

    /**
     * Beitragssatz für die Vorbelegung: Mindest- und Vorschlagsbetrag (freies Modell) bzw. Festbetrag.
     *
     * @return array{modell: string, mindestbetrag: ?string, vorschlag: ?string}
     */
    public function satz(int $beitragsartId, int $mitgliedsartId, string $stichtag): array
    {
        $satz = $this->saetze->am($beitragsartId, $mitgliedsartId, $stichtag);
        $modell = (string) $this->parameter->wert('beitrag.modell', $stichtag);

        return [
            'modell' => $modell,
            'mindestbetrag' => $satz?->mindestbetrag === null ? null : (string) $satz->mindestbetrag,
            'vorschlag' => $satz === null ? null : (string) ($satz->vorschlagsbetrag ?? $satz->mindestbetrag),
        ];
    }

    /**
     * Erster regulärer Fälligkeitstag eines jährlichen Beitrags, an dem die Vorabankündigung von heute noch
     * rechtzeitig ist (Vorlauf) und der nicht vor der Aufnahme liegt. Ein Lauf mit einem anderen Tag kündigt
     * selbst neu an (Vorabankuendigungen::grund), dann geht nichts verloren.
     */
    public function ersterTermin(string $ab, string $heute): string
    {
        $vorlauf = (int) $this->parameter->wert('lastschrift.vorabankuendigung_vorlauf_tage', $heute);
        $fruehestens = max($ab, CarbonImmutable::parse($heute)->addDays($vorlauf)->toDateString());

        return app(Vorabankuendigungen::class)->naechsterBeitragstermin($fruehestens);
    }

    /**
     * Vorlagen des Zwecks „mandatsbestaetigung“ je Kanal (die erste je Kanal), für die Auswahl beim Versand.
     *
     * @return array{email?: int, brief?: int}
     */
    public function vorlagen(): array
    {
        return app(Vorlagen::class)->jeKanal('mandatsbestaetigung');
    }

    /** Warum die Begrüßung mit Mandatsbestätigung nicht gehen kann, oder null, wenn sie geht. */
    public function begruessungNichtMoeglich(string $tag): ?string
    {
        return match (true) {
            $this->vorlagen() === [] => 'erst die Vorlage „Begrüßung mit Mandatsbestätigung“ anlegen: Post & Dokumente › Texte › Mustertexte',
            blank($this->parameter->wert('lastschrift.glaeubiger_id', $tag)) => 'erst die Gläubiger-ID des Vereins eintragen: Verwaltung › Einrichtung',
            default => null,
        };
    }

    /**
     * Legt alles an und gibt zurück, was entstanden ist.
     *
     * @param  array{
     *     partner_id?: int|null,
     *     name?: array<string, mixed>, geburtsdatum?: ?string, email?: ?string, telefon?: ?string,
     *     anschrift?: array<string, mixed>|null,
     *     ab: string, mitgliedsart_id: int, nur_beantragt?: bool,
     *     beitragsart_id?: int|null, jahresbetrag?: ?string, rhythmus?: ?string, zahlweise?: ?string,
     *     iban?: ?string, bic?: ?string, kontoinhaber?: ?string, erteilt_am?: ?string, fassung?: ?string,
     *     senden?: bool,
     *     dokument_id?: int|null, aufnahmevorschlag?: array{id: int, werte: array<string, mixed>}|null,
     * }  $d
     * @return array{partner_id: int, mitgliedschaft_id: int, mandat_id: ?int, nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    public function aufnehmen(int $userId, array $d, ?string $heute = null): array
    {
        $heute ??= now()->toDateString();
        $ab = $d['ab'];

        return DB::transaction(function () use ($userId, $d, $heute, $ab): array {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Mitglied aufnehmen');

            // 1. Partner: vorhandener (aus dem Dublettenhinweis) oder neue Person, bekannt ab dem Aufnahmetag
            $partnerId = $d['partner_id'] ?? null;
            if ($partnerId === null) {
                $partnerId = app(Partnerverwaltung::class)->personAnlegen($ab, $d['name'] ?? [], $d['geburtsdatum'] ?? null,
                    self::anschrift($d['anschrift'] ?? null), $d['email'] ?? null, $d['telefon'] ?? null);
            }

            // 2. Mitgliedschaft (Mindestalter, erlaubte Art und „eine laufende je Partner“ prüft die Mitgliederverwaltung)
            $mitgliedschaftId = app(Mitgliederverwaltung::class)->aufnehmen($partnerId, $ab, $d['mitgliedsart_id'], (bool) ($d['nur_beantragt'] ?? false));

            // Aus der Dokumentliste („Als Mitglied aufnehmen“): Die Beitrittserklärung gehört dann zur Mitgliedschaft, und
            // am KI-Vorschlag steht, ob er übernommen oder geändert wurde (11.9)
            if (($d['dokument_id'] ?? null) !== null) {
                app(Dokumente::class)->mitgliedschaftBezug((int) $d['dokument_id'], $mitgliedschaftId);
            }
            if (($d['aufnahmevorschlag'] ?? null) !== null) {
                app(Aufnahmevorschlaege::class)->ergebnisVermerken($d['aufnahmevorschlag']['id'], $d['aufnahmevorschlag']['werte'], $partnerId);
            }

            $ergebnis = ['partner_id' => $partnerId, 'mitgliedschaft_id' => $mitgliedschaftId, 'mandat_id' => null, 'nachricht_id' => null, 'angekuendigt' => false, 'hinweis' => null];
            // Begrüßung laut Anlass „aufnahme“ (23.11.2026); ein Aufnahmeantrag bekommt sie erst beim Annehmen
            $begruessen = ! ($d['nur_beantragt'] ?? false) && app(Anlaesse::class)->gewuenscht('aufnahme', ($d['senden'] ?? false) === true, $heute);
            if (! $this->beitragspflichtig($d['mitgliedsart_id'], $ab) || ($d['beitragsart_id'] ?? null) === null) {
                return $begruessen ? $this->ohneMandatBegruessen($userId, $ergebnis, $heute) : $ergebnis;
            }

            // 3. Bankverbindung und Mandat, nur bei Lastschrift und eingegebener IBAN
            $lastschrift = ($d['zahlweise'] ?? null) === 'lastschrift';
            $mandatId = $bankverbindungId = null;
            $erteiltAm = $d['erteilt_am'] ?? $ab;
            if ($lastschrift && filled($d['iban'] ?? null)) {
                $bankverbindungId = app(Bankverbindungen::class)->anlegen($partnerId, $erteiltAm, $d['kontoinhaber'] ?? null, (string) $d['iban'], $d['bic'] ?? null);
                $mandatId = app(Mandate::class)->erteilen($partnerId, $bankverbindungId, $erteiltAm, (string) ($d['fassung'] ?? ''));
            }

            // 4. Beitragsvereinbarung. Ein Mandat, das erst nach der Aufnahme erteilt ist, gilt ab seinem Tag (I5-Trigger)
            $zustand = ['jahresbetrag' => $d['jahresbetrag'] ?? null, 'rhythmus' => $d['rhythmus'] ?? null, 'zahlweise' => $d['zahlweise'] ?? null];
            $vereinbarungen = app(Beitragsvereinbarungen::class);
            $vereinbarung = $vereinbarungen->vereinbaren($mitgliedschaftId, (int) $d['beitragsart_id'], $ab,
                $zustand + ['sepa_mandat_id' => $mandatId !== null && $erteiltAm <= $ab ? $mandatId : null]);
            if ($mandatId !== null && $erteiltAm > $ab) {
                $vereinbarungen->aendern($vereinbarung, $erteiltAm, ['sepa_mandat_id' => $mandatId]);
            }
            $ergebnis['mandat_id'] = $mandatId;

            // 5. Begrüßung: mit Mandat samt Mandatsbestätigung und, wenn möglich, Dauerankündigung; sonst die einfache
            if ($begruessen && $mandatId !== null) {
                $ergebnis = $this->begruessen($userId, $ergebnis, $mandatId, $bankverbindungId, $vereinbarung, $d, $erteiltAm, $heute);
            } elseif ($begruessen) {
                $ergebnis = $this->ohneMandatBegruessen($userId, $ergebnis, $heute);
            }

            return $ergebnis;
        });
    }

    /**
     * Begrüßung ohne Mandat (Zweck „begruessung“, 23.11.2026), z. B. bei Überweisung oder beitragsfrei.
     *
     * @param  array{partner_id: int, mitgliedschaft_id: int, mandat_id: ?int, nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}  $ergebnis
     * @return array{partner_id: int, mitgliedschaft_id: int, mandat_id: ?int, nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    private function ohneMandatBegruessen(int $userId, array $ergebnis, string $heute): array
    {
        $b = app(Anlassnachrichten::class)->begruessung($userId, $ergebnis['partner_id'], $heute);

        return ['nachricht_id' => $b['nachricht_id'], 'hinweis' => $b['hinweis'] === null ? null : str_replace('Keine Begrüßung:', 'Die Begrüßung ging nicht hinaus:', $b['hinweis'])] + $ergebnis;
    }

    /**
     * @param  array{partner_id: int, mitgliedschaft_id: int, mandat_id: ?int, nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}  $ergebnis
     * @param  array<string, mixed>  $d
     * @return array{partner_id: int, mitgliedschaft_id: int, mandat_id: ?int, nachricht_id: ?int, angekuendigt: bool, hinweis: ?string}
     */
    private function begruessen(int $userId, array $ergebnis, int $mandatId, int $bankverbindungId, int $vereinbarung, array $d, string $erteiltAm, string $heute): array
    {
        $partnerId = $ergebnis['partner_id'];
        $grund = $this->begruessungNichtMoeglich($heute);
        if ($grund !== null) {
            $ergebnis['hinweis'] = 'Die Begrüßung ging nicht hinaus: '.$grund.'.';

            return $ergebnis;
        }
        $termin = $this->ersterTermin(max((string) $d['ab'], $erteiltAm), $heute);
        $betrag = app(Beitragsvereinbarungen::class)->jahresbetragAm($vereinbarung, $termin);
        $dauer = ($d['rhythmus'] ?? null) === 'jaehrlich' && (bool) $this->parameter->wert('lastschrift.dauerankuendigung', $termin)
            && $betrag !== null && Betrag::cent($betrag) > 0;

        $mandat = DB::table('sepa_mandat')->where('id', $mandatId)->first(['mandatsreferenz']);
        $konto = app(Bankverbindungen::class)->am($bankverbindungId, $erteiltAm);
        $kontoinhaber = filled($konto?->kontoinhaber) ? (string) $konto->kontoinhaber
            : (string) Partner::zumStichtag($erteiltAm)->find($partnerId)?->anzeigename;
        $werte = [
            'glaeubiger_id' => (string) $this->parameter->wert('lastschrift.glaeubiger_id', $termin),
            'mandatsreferenz' => (string) $mandat?->mandatsreferenz,
            'erteilt_am' => Anzeige::datum($erteiltAm),
            'iban_gekuerzt' => Vorabankuendigungen::ibanGekuerzt((string) ($konto->iban ?? '')),
            'kontoinhaber' => $kontoinhaber,
        ] + Vorabankuendigungen::einzugswerte($betrag, $termin, $dauer);

        $weg = app(Kanalwahl::class)->fuer($partnerId, 'mandatsbestaetigung', $heute);
        $nachricht = $weg->wirdVersendet() ? app(Nachrichten::class)->erzeugen($partnerId, 'mandatsbestaetigung', $this->vorlagen(), $heute, $werte, $weg) : null;
        if ($nachricht === null) {
            $ergebnis['hinweis'] = match (true) {
                ! $weg->wirdVersendet() => 'Die Begrüßung ging nicht hinaus: '.$weg->ausgeschlossen.'.',
                default => 'Die Begrüßung ging nicht hinaus: Für '.($weg->kanal === 'email' ? 'E-Mail' : 'Brief').' gibt es keine Vorlage „Begrüßung mit Mandatsbestätigung“ (Post & Dokumente › Texte).',
            };

            return $ergebnis;
        }
        $ergebnis['nachricht_id'] = $nachricht;
        // Die Begrüßung liegt im Ausgang, bis sie freigegeben ist (21.11.2026). Bis dahin zählt sie auch nicht
        // als Dauerankündigung (Vorabankuendigungen::mandate liest nur freigegebene).
        app(Ausgang::class)->ablegen($nachricht, $userId);

        if ($dauer) {
            app(Vorabankuendigungen::class)->ohneLaufVermerken($userId, $mandatId, $bankverbindungId, $betrag, $termin, $weg, $nachricht, $heute);
            $ergebnis['angekuendigt'] = true;
        }

        return $ergebnis;
    }

    /**
     * Anschrift aus dem Formular in die Form der Partnerverwaltung (leere Felder als null, Land Vorgabe DE).
     *
     * @param  array<string, mixed>|null  $a
     * @return array{c_o?: ?string, strasse?: ?string, hausnummer?: ?string, adresszusatz?: ?string, plz?: ?string, ort: string, land?: string}|null
     */
    private static function anschrift(?array $a): ?array
    {
        if ($a === null) {
            return null;
        }
        $text = fn (string $feld): ?string => is_string($a[$feld] ?? null) && trim($a[$feld]) !== '' ? trim($a[$feld]) : null;

        return ['c_o' => $text('c_o'), 'strasse' => $text('strasse'), 'hausnummer' => $text('hausnummer'), 'adresszusatz' => $text('adresszusatz'),
            'plz' => $text('plz'), 'ort' => (string) $text('ort'), 'land' => $text('land') ?? 'DE'];
    }
}
