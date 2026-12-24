<?php

declare(strict_types=1);

namespace App\Lastschrift;

use App\Mitglieder\Mitgliedsnummer;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * SEPA-Mandate (Fachkonzept 5.4.4, 8.2). Der Anker ändert sich nie; Kontowechsel und Status
 * (aktiv, gesperrt, widerrufen, verfallen) sind Fortschreibungen mit „gilt ab“.
 *
 * Statuswechsel:
 *   aktiv ⇄ gesperrt     z. B. nach Rücklastschrift „Konto erloschen“, mit Grund
 *   aktiv/gesperrt → widerrufen   endgültig, mit Grund; danach braucht es ein neues Mandat. Nur ein
 *                        irrtümlich erfasster Widerruf lässt sich als Korrektur zurücknehmen
 *                        (widerrufZuruecknehmen())
 *   aktiv/gesperrt → verfallen   nach 36 Monaten ohne Lastschrift (8.2); setzt verfallVermerken(),
 *                        das der Lastschriftlauf beim Erstellen aufruft. Die Datenbank nimmt eine
 *                        Lastschrift mit einem verfallenen Mandat ohnehin nicht an.
 *
 * Die Bankverbindung muss dem Zahlungspflichtigen gehören und bei „aktiv“ für den ganzen
 * Zeitraum gelten (I5); das prüft die Datenbank (Mandatsregeln).
 */
final class Mandate extends AnkerMitZustand
{
    public const array ARTEN = ['wiederkehrend' => 'wiederkehrend', 'einmalig' => 'einmalig'];

    public const array WEGE = ['papier' => 'Papier mit Unterschrift', 'online' => 'Online-Formular'];

    public const array ZWECKE = ['beitrag' => 'Mitgliedsbeitrag', 'dauerspende' => 'Dauerspende', 'sonstige' => 'sonstige Forderungen'];

    public const array STATUS = ['aktiv' => 'aktiv', 'gesperrt' => 'gesperrt', 'widerrufen' => 'widerrufen', 'verfallen' => 'verfallen'];

    public function __construct(private readonly Vereinsparameter $parameter) {}

    protected function anker(): string
    {
        return 'sepa_mandat';
    }

    protected function zustandsspalten(): array
    {
        return ['bankverbindung_id', 'status', 'grund'];
    }

    protected function bezeichnung(): string
    {
        return 'SEPA-Mandat';
    }

    /**
     * Neues Mandat, aktiv ab dem Erteilungstag.
     *
     * @param  string|null  $referenz  nur bei Übernahme oder vorgedrucktem Formular; sonst vergibt Fundus sie
     * @return int die ID des Mandats
     */
    public function erteilen(
        int $partnerId,
        int $bankverbindungId,
        string $erteiltAm,
        string $fassung,
        string $zweck = 'beitrag',
        string $mandatsart = 'wiederkehrend',
        string $erteilungsweg = 'papier',
        ?string $referenz = null,
        ?int $dokumentId = null,
        ?bool $uebernahmeGenutzt = null,
        ?string $uebernahmeLetzteNutzung = null,
        ?string $kommentar = null,
        ?string $bisherigeReferenz = null,
    ): int {
        foreach ([[$zweck, self::ZWECKE, 'Zweck'], [$mandatsart, self::ARTEN, 'Mandatsart'], [$erteilungsweg, self::WEGE, 'Erteilungsweg']] as [$wert, $erlaubt, $name]) {
            if (! array_key_exists($wert, $erlaubt)) {
                throw new \DomainException("{$name} „{$wert}“ gibt es nicht.");
            }
        }
        if (trim($fassung) === '') {
            throw new \DomainException('Bitte die Fassung des Mandatstexts angeben, z. B. „Beitrittserklärung Fassung 03/2024“.');
        }

        return DB::transaction(function () use ($partnerId, $bankverbindungId, $erteiltAm, $fassung, $zweck, $mandatsart, $erteilungsweg, $referenz, $dokumentId, $uebernahmeGenutzt, $uebernahmeLetzteNutzung, $kommentar, $bisherigeReferenz): int {
            $referenz = $referenz === null || trim($referenz) === '' ? $this->neueReferenz($erteiltAm) : trim($referenz);
            if (DB::table('sepa_mandat')->where('mandatsreferenz', $referenz)->exists()) {
                throw new \DomainException("Die Mandatsreferenz {$referenz} gibt es schon. Referenzen werden nie wiederverwendet.");
            }
            $id = $this->neu([
                'mandatsreferenz' => $referenz,
                'partner_id' => $partnerId,
                'erteilt_am' => $erteiltAm,
                'mandatsart' => $mandatsart,
                'erteilungsweg' => $erteilungsweg,
                'mandatstext_fassung' => trim($fassung),
                'zweck' => $zweck,
                'dokument_id' => $dokumentId,
                'uebernahme_genutzt' => $uebernahmeGenutzt,
                'uebernahme_letzte_nutzung' => $uebernahmeLetzteNutzung,
                // Mandatsänderung: Die Vorabankündigung nennt neue und bisherige Referenz (8.2)
                'bisherige_mandatsreferenz' => $bisherigeReferenz,
            ], $erteiltAm, ['bankverbindung_id' => $bankverbindungId, 'status' => 'aktiv', 'grund' => null], $kommentar);
            Mandatsregeln::jetztPruefen(mandatId: $id);

            return $id;
        });
    }

    /** Kontowechsel zu einer anderen Bankverbindung desselben Inhabers; die Referenz bleibt (8.2). */
    public function kontoWechseln(int $id, string $ab, int $bankverbindungId, ?string $kommentar = null): void
    {
        // Spätere Zustände mit dem bisherigen Konto bekommen das neue mit (z. B. Widerruf zum Austritt);
        // ein späterer Wechsel zu einem dritten Konto bleibt stehen
        $bisher = $this->zeitreihe($id)->amOderDanach($ab)?->bankverbindung_id;
        $this->schreiben($id, $ab, ['bankverbindung_id' => $bankverbindungId], $kommentar,
            fn (\stdClass $spaeter): bool => (int) $spaeter->bankverbindung_id === (int) $bisher);
    }

    public function sperren(int $id, string $ab, string $grund, ?string $kommentar = null): void
    {
        $this->statusWechsel($id, $ab, 'gesperrt', $grund, ['aktiv'], $kommentar);
    }

    public function entsperren(int $id, string $ab, ?string $kommentar = null): void
    {
        $this->statusWechsel($id, $ab, 'aktiv', null, ['gesperrt'], $kommentar);
    }

    public function widerrufen(int $id, string $ab, string $grund, ?string $kommentar = null): void
    {
        $this->statusWechsel($id, $ab, 'widerrufen', $grund, ['aktiv', 'gesperrt'], $kommentar);
    }

    /**
     * Einen irrtümlich erfassten Widerruf zurücknehmen (21.11.2026): Das Mandat gilt dann so, als wäre
     * es nie widerrufen worden. Ab dem Widerrufstag gilt wieder der Zustand davor (Status, Grund, Bankverbindung),
     * und die Zeitreihe ist wieder eine durchgehende Zeile. Das ist eine Korrektur mit Begründung; das
     * Änderungsprotokoll hält den Widerruf und seine Rücknahme fest (E-05, Fachkonzept 3.8).
     *
     * Hat der Zahler das Mandat wirklich widerrufen, ist das endgültig (SEPA-Regelwerk); dann braucht es ein
     * neues Mandat. Darum geht es nicht, wenn
     *   - das Mandat inzwischen verfallen ist (36 Monate ohne Lastschrift bis heute, 8.2),
     *   - die Bankdaten schon gelöscht sind (Löschliste, E-35),
     *   - die Bankverbindung ab dem Widerrufstag nicht mehr gilt (I5, prüft die Datenbank).
     *
     * @return string der Tag, ab dem der Widerruf galt
     */
    public function widerrufZuruecknehmen(int $id, string $kommentar, ?string $heute = null): string
    {
        $heute ??= now()->toDateString();
        if (trim($kommentar) === '') {
            throw new \DomainException('Bitte begründen, warum der Widerruf nicht gilt, z. B. „irrtümlich beim falschen Mitglied erfasst“.');
        }

        return DB::transaction(function () use ($id, $kommentar, $heute): string {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Widerruf des SEPA-Mandats zurücknehmen', kommentar: $kommentar);
            $widerruf = $this->letzterWiderruf($id)
                ?? throw new \DomainException('Dieses Mandat ist nicht widerrufen; es gibt nichts zurückzunehmen.');

            $verfall = $this->verfaelltAm($id);
            if ($verfall <= $heute) {
                throw new \DomainException('Das Mandat ist am '.Anzeige::datum($verfall).' verfallen (36 Monate ohne Lastschrift, 8.2). Dafür braucht es ein neues Mandat.');
            }
            $vorher = $this->zeitreihe($id)->am(date('Y-m-d', (int) strtotime($widerruf->ab.' -1 day')));
            if ($vorher !== null && DB::table('bankverbindung')->where('id', $vorher->bankverbindung_id)->whereNotNull('geloescht_am')->exists()) {
                throw new \DomainException('Die Bankdaten dieses Mandats sind schon gelöscht (Löschliste). Dafür braucht es ein neues Mandat mit der Bankverbindung.');
            }

            $this->zeitreihe($id)->zuruecknehmen((string) $widerruf->ab);
            Mandatsregeln::jetztPruefen(mandatId: $id);

            return (string) $widerruf->ab;
        });
    }

    /**
     * Der Widerruf, den widerrufZuruecknehmen() aufheben würde: der letzte Zustand, wenn er „widerrufen“ ist und
     * direkt an einen Zustand davor anschließt. Sonst null (nicht widerrufen, oder widerrufen ab der Erteilung).
     */
    public function letzterWiderruf(int $id): ?\stdClass
    {
        $verlauf = $this->verlauf($id);
        $letzter = end($verlauf);
        if ($letzter === false || $letzter->status !== 'widerrufen' || count($verlauf) < 2) {
            return null;
        }
        $vorher = $verlauf[count($verlauf) - 2];

        return $vorher->bis === $letzter->ab && $vorher->status !== 'widerrufen' ? $letzter : null;
    }

    /**
     * Erteilungsdatum und -weg korrigieren, wenn sie falsch erfasst wurden (27.11.2026). Die Korrektur steht als eigene
     * Zeile mit altem und neuem Wert und Begründung in sepa_mandat_aenderung; der Anker trägt danach den neuen Wert, den
     * die Datenbank nur zusammen mit dieser Zeile annimmt. Begann das Mandat bisher am Erteilungstag, beginnt es danach am
     * neuen, früher aber nur, wenn die Bankverbindung dann schon galt (I5); gilt es schon vor dem neuen Tag aus einem anderen Grund (z. B. eine Vereinbarung nutzt es), lehnt die
     * Datenbank ab. Schon erzeugte Lastschriften behalten das Datum, mit dem sie eingereicht wurden.
     */
    public function erteilungKorrigieren(int $id, string $erteiltAm, string $erteilungsweg, string $begruendung, ?string $heute = null): void
    {
        $heute ??= now()->toDateString();
        $userId = (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.'));
        if (trim($begruendung) === '') {
            throw new \DomainException('Bitte begründen, was falsch erfasst war, z. B. „Datum laut unterschriebenem Formular“.');
        }
        if (! array_key_exists($erteilungsweg, self::WEGE)) {
            throw new \DomainException('Unbekannter Erteilungsweg.');
        }
        if ($erteiltAm > $heute) {
            throw new \DomainException('Ein Mandat ist nicht in der Zukunft erteilt.');
        }

        DB::transaction(function () use ($id, $erteiltAm, $erteilungsweg, $begruendung, $userId): void {
            Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Erteilung des SEPA-Mandats korrigieren', kommentar: trim($begruendung));
            $m = DB::table('sepa_mandat')->where('id', $id)->lockForUpdate()->first(['erteilt_am', 'erteilungsweg'])
                ?? throw new \DomainException('Dieses Mandat gibt es nicht.');
            $alt = (string) $m->erteilt_am;
            if ($alt === $erteiltAm && $m->erteilungsweg === $erteilungsweg) {
                throw new \DomainException('Erteilungsdatum und -weg sind unverändert.');
            }
            DB::table('sepa_mandat_aenderung')->insert(['sepa_mandat_id' => $id, 'erteilt_am_alt' => $alt, 'erteilt_am' => $erteiltAm,
                'erteilungsweg_alt' => $m->erteilungsweg, 'erteilungsweg' => $erteilungsweg, 'begruendung' => trim($begruendung), 'geaendert_von' => $userId]);

            // Der erste Zustand begann am bisherigen Erteilungstag: er folgt dem neuen. Später: erst den Zustand, dann
            // den Anker (kein Zustand vor der Erteilung); früher: umgekehrt.
            $erster = $this->verlauf($id)[0] ?? null;
            $folgt = $erster !== null && $erster->ab === $alt && $erteiltAm !== $alt;
            // Früher nur, wenn die Bankverbindung dann schon galt (I5); sonst bleibt das Mandat ab dem bisherigen Tag aktiv
            if ($folgt && $erteiltAm < $alt) {
                $folgt = (bool) DB::scalar('select coalesce((select range_agg(b.gueltig) from bankverbindung_zustand b where b.bankverbindung_id = ?) @> daterange(?::date, ?::date), false)',
                    [$erster->bankverbindung_id, $erteiltAm, $alt]);
            }
            if ($folgt && $erteiltAm > $alt) {
                $this->zeitreihe($id)->grenzeVerschieben($alt, $erteiltAm);
            }
            DB::table('sepa_mandat')->where('id', $id)->update(['erteilt_am' => $erteiltAm, 'erteilungsweg' => $erteilungsweg]);
            if ($folgt && $erteiltAm < $alt) {
                $this->zeitreihe($id)->grenzeVerschieben($alt, $erteiltAm);
            }
            Mandatsregeln::jetztPruefen(mandatId: $id);
        });
    }

    /**
     * Korrekturen von Erteilungsdatum und -weg, neueste zuerst, für das „i“ an der Erteilung
     *
     * @return list<\stdClass>
     */
    public function erteilungskorrekturen(int $id): array
    {
        return array_values(DB::select(
            'select a.erteilt_am_alt::text as erteilt_am_alt, a.erteilt_am::text as erteilt_am, a.erteilungsweg_alt, a.erteilungsweg, a.begruendung,
                    a.geaendert_am, u.name as geaendert_von
               from sepa_mandat_aenderung a left join users u on u.id = a.geaendert_von where a.sepa_mandat_id = ? order by a.id desc', [$id]));
    }

    /** Tag, ab dem das Mandat verfallen ist: letzte Lastschrift (sonst Erteilung) plus 36 Monate (8.2) */
    public function verfaelltAm(int $id): string
    {
        return (string) DB::selectOne('select sepa_mandat_verfaellt_am(?)::text as tag', [$id])?->tag;
    }

    /**
     * Setzt Mandate, die bis heute 36 Monate ohne Lastschrift waren und noch aktiv oder gesperrt
     * sind, ab dem Verfallstag auf „verfallen“ (8.2). Ein späterer Zustand (z. B. ein Kontowechsel
     * nach dem Verfall) bleibt unberührt; dann vermerkt es der nächste Aufruf nicht noch einmal.
     *
     * @return list<string> die Referenzen der Mandate, die jetzt verfallen sind
     */
    public function verfallVermerken(string $heute): array
    {
        $faellig = DB::select(
            "select m.id, m.mandatsreferenz, v.tag::text as tag
               from sepa_mandat m
               cross join lateral (select sepa_mandat_verfaellt_am(m.id) as tag) v
               join sepa_mandat_zustand z on z.sepa_mandat_id = m.id and z.gueltig @> v.tag
              where v.tag <= ?::date and z.status in ('aktiv', 'gesperrt')
              order by m.id",
            [$heute],
        );
        $referenzen = [];
        foreach ($faellig as $m) {
            $this->statusWechsel((int) $m->id, (string) $m->tag, 'verfallen', '36 Monate ohne Lastschrift (SEPA-Regelwerk, 8.2)', ['aktiv', 'gesperrt'], 'Verfall nach 36 Monaten');
            $referenzen[] = (string) $m->mandatsreferenz;
        }

        return $referenzen;
    }

    /**
     * Mandate eines Zahlungspflichtigen mit Verlauf, das neueste zuerst. Zu jedem Zustand die IBAN,
     * die am Stichtag gilt, sonst die am nächstliegenden Tag des Zeitraums: Ändert sich die IBAN
     * derselben Bankverbindung, gilt das Mandat für das neue Konto weiter (8.2).
     *
     * @return list<array{mandat: \stdClass, verlauf: list<\stdClass>}>
     */
    public function fuerPartner(int $partnerId, ?string $stichtag = null): array
    {
        $stichtag ??= now()->toDateString();
        $liste = [];
        foreach (DB::table('sepa_mandat')->where('partner_id', $partnerId)->orderByDesc('erteilt_am')->orderByDesc('id')->get() as $m) {
            $verlauf = array_map(function (\stdClass $z) use ($stichtag): \stdClass {
                $tag = max((string) $z->ab, $z->bis === null ? $stichtag : min($stichtag, date('Y-m-d', (int) strtotime($z->bis.' -1 day'))));
                $z->iban = Iban::entschluesseln(DB::table('bankverbindung_zustand')->where('bankverbindung_id', $z->bankverbindung_id)
                    ->whereRaw('gueltig @> ?::date', [$tag])->value('iban_verschluesselt'));

                return $z;
            }, $this->verlauf((int) $m->id));
            $liste[] = ['mandat' => $m, 'verlauf' => $verlauf];
        }

        return $liste;
    }

    /**
     * Mandate eines Zahlers für einen Zweck zur Auswahl, mit Status am Stichtag; widerrufene und
     * verfallene nicht, das aktuell gewählte aber immer (sonst verschwindet es aus dem Formular).
     *
     * @param  bool  $mitIban  nur für Rollen mit „Bankdaten sehen“
     * @return array<int, string> ID => „Referenz (Status, IBAN)“
     */
    public function zurAuswahl(int $partnerId, string $stichtag, string $zweck = 'beitrag', ?int $gewaehlt = null, bool $mitIban = false): array
    {
        $auswahl = [];
        foreach ($this->fuerPartner($partnerId, $stichtag) as $eintrag) {
            $m = $eintrag['mandat'];
            if ($m->zweck !== $zweck) {
                continue;
            }
            $jetzt = null;
            foreach ($eintrag['verlauf'] as $z) {
                if ($z->ab <= $stichtag && ($z->bis === null || $stichtag < $z->bis)) {
                    $jetzt = $z;
                }
            }
            $status = $jetzt->status ?? 'noch nicht erteilt';
            if ((int) $m->id !== $gewaehlt && in_array($status, ['widerrufen', 'verfallen'], true)) {
                continue;
            }
            $auswahl[(int) $m->id] = $m->mandatsreferenz.' ('.$status.($mitIban && $jetzt?->iban ? ', '.Bankverbindungen::ibanAnzeigen((string) $jetzt->iban) : '').')';
        }

        return $auswahl;
    }

    /** Nächste Referenz nach dem Vereinsparameter; die Nummer kommt aus einer Sequenz und wird nie wiederverwendet. */
    private function neueReferenz(string $stichtag): string
    {
        $format = (string) $this->parameter->wert('lastschrift.mandatsreferenz_format', $stichtag);
        $nummer = (int) DB::selectOne("select nextval('mandatsreferenz_seq') as n")->n;

        return Mitgliedsnummer::formatieren($format, $nummer);
    }

    /** @param  list<string>  $erlaubtAus */
    private function statusWechsel(int $id, string $ab, string $status, ?string $grund, array $erlaubtAus, ?string $kommentar): void
    {
        $bisher = $this->am($id, $ab) ?? throw new \DomainException('Das Mandat gilt am '.Anzeige::datum($ab).' nicht.');
        if (! in_array($bisher->status, $erlaubtAus, true)) {
            throw new \DomainException("Ein Mandat im Status „{$bisher->status}“ kann nicht „{$status}“ werden.".($bisher->status === 'widerrufen' || $bisher->status === 'verfallen' ? ' Dafür braucht es ein neues Mandat.' : ''));
        }
        if ($status !== 'aktiv' && trim((string) $grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben, z. B. „Rücklastschrift: Konto erloschen“ oder „Widerruf per Schreiben vom …“.');
        }
        // Spätere Zustände, die noch dieselbe Ausgangslage haben (z. B. ein Kontowechsel ab Januar), werden
        // mit gesperrt; ein späterer Widerruf (etwa zum Austritt nach Kündigung) bleibt, und die Sperre endet
        // dort. So muss kein Dialog nach „erhalten oder ersetzen“ fragen (8.12.2026).
        $this->schreiben($id, $ab, ['status' => $status, 'grund' => $grund === null ? null : trim($grund)], $kommentar,
            fn (\stdClass $spaeter): bool => in_array($spaeter->status, $erlaubtAus, true));
    }

    /**
     * @param  array<string, mixed>  $aenderungen
     * @param  \Closure(\stdClass): bool  $nachziehen  ob ein späterer Zustand die Änderung mitbekommt
     */
    private function schreiben(int $id, string $ab, array $aenderungen, ?string $kommentar, \Closure $nachziehen): void
    {
        // Vor der Erteilung gibt es kein Mandat; rückwirkend ändern geht nur ab dem Erteilungstag
        $erteiltAm = (string) DB::scalar('select erteilt_am::text from sepa_mandat where id = ?', [$id]);
        if ($ab < $erteiltAm) {
            throw new \DomainException('Das Mandat wurde erst am '.Anzeige::datum($erteiltAm).' erteilt; davor lässt sich nichts ändern.');
        }
        DB::transaction(function () use ($id, $ab, $aenderungen, $kommentar, $nachziehen): void {
            $this->fortschreibenUndNachziehen($id, $ab, $aenderungen, $nachziehen, $kommentar);
            Mandatsregeln::jetztPruefen(mandatId: $id);
        });
    }
}
