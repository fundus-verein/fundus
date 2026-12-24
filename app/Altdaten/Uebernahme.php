<?php

declare(strict_types=1);

namespace App\Altdaten;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragsvereinbarungen;
use App\Kassenbuch\Betrag;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\Vorlagen;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Lastschrift\Vorabankuendigungen;
use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Merkmale\Merkmalswerte;
use App\Mitglieder\Aufnahme;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\Mitgliedsnummer;
use App\Partner\Anschriftenart;
use App\Partner\Notizen;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Legt die Daten aus dem Export von FIRMA&VEREIN in Fundus an (Fachkonzept 6.5).
 *
 * Probelauf und Echtlauf sind derselbe Code. Der Probelauf läuft in einer Transaktion, die am Ende
 * zurückgerollt wird: Alle Regeln und Prüfungen der Datenbank greifen wirklich, aber es bleibt nichts
 * zurück. So zeigt der Prüfbericht genau das, was der Echtlauf täte, auch bei Fällen, die wir beim
 * Schreiben der Regeln nicht kannten.
 *
 * Reihenfolge:
 *   1. je Zeile Partner, Mitgliedschaft (mit der alten Nummer), Merkmale, Kündigung/Austritt
 *   2. je Zeile Bankverbindung, Mandat, Beitragsvereinbarung. Ein abweichender Kontoinhaber
 *      („Eltern zahlen“) steht als Text an der Bankverbindung des Mitglieds, nicht als eigener Partner.
 *
 * Fehler in Teil 1 rollen die Zeile zurück (sie bleibt dann ganz draußen). Fehler in Teil 2 lassen
 * das Mitglied bestehen und kommen als Klärung auf die Liste: Lieber ein Mitglied ohne Mandat als
 * kein Mitglied.
 *
 * Alle Schreibzugriffe laufen über die Dienste (E-05, E-07), die Quelle ist „Import“ und der Bezug
 * die Datei, damit das Änderungsprotokoll jeden Wert auf den Import zurückführt.
 */
final class Uebernahme
{
    private const string FASSUNG = 'Übernahme aus FIRMA&VEREIN';

    private const string KOMMENTAR = 'Übernahme aus dem Altsystem';

    /** @var array<string, int> */
    private array $merkmale = [];

    /** @var array<string, int> Bankverbindung je Mitglied und IBAN: ein Konto, mehrere Mandate */
    private array $konten = [];

    /** Jahresbeitrag der zuletzt angelegten Beitragsvereinbarung (für die Mitteilung), null = keiner */
    private ?string $letzterBetrag = null;

    /** @var array{email?: int, brief?: int}|null Vorlagen der Mitteilung je Kanal, einmal je Lauf gelesen */
    private ?array $mitteilungsvorlagen = null;

    public function __construct(
        private readonly Partnerverwaltung $partner,
        private readonly Mitgliederverwaltung $mitglieder,
        private readonly Bankverbindungen $bank,
        private readonly Mandate $mandate,
        private readonly Beitragsvereinbarungen $vereinbarungen,
        private readonly Mitgliedsarten $arten,
        private readonly Beitragsarten $beitragsarten,
        private readonly Merkmale $merkmaleDienst,
        private readonly Merkmalswerte $werte,
        private readonly Vereinsparameter $parameter,
        private readonly Notizen $notizen,
    ) {}

    /**
     * Wird (falls gesetzt) mit Schritt, erledigten und gesamten Zeilen aufgerufen, damit ein langer Import sichtbar läuft.
     *
     * @var (\Closure(string, int, int): void)|null
     */
    public ?\Closure $fortschritt = null;

    /**
     * @param  array{zeilen: list<array{zeile: int, werte: array<string, mixed>}>, fehlend: list<string>, unbekannt: list<string>}  $export
     *
     * @throws \DomainException wenn Mitgliedsart oder Beitragsart nicht eingerichtet sind
     */
    public function ausfuehren(array $export, Einstellungen $einstellungen, bool $echt): Pruefbericht
    {
        $bericht = new Pruefbericht($einstellungen->dateiname, $echt);
        $this->allgemeines($bericht, $export, $einstellungen);

        $laender = Bereinigung::schreibweisen((string) $this->parameter->wert('altdaten.laender', $einstellungen->stichtag));
        $eintrittErsatz = (string) $this->parameter->wert('altdaten.eintritt_ersatz', $einstellungen->stichtag);
        $pruefung = new Zeilenpruefung($einstellungen->austrittIstLetzterTag, $einstellungen->zahlmerkmale, CarbonImmutable::parse($einstellungen->stichtag), $laender, $eintrittErsatz);
        $saetze = [];
        foreach ($export['zeilen'] as $zeile) {
            $saetze[] = $pruefung->pruefen($zeile['werte'], $zeile['zeile']);
        }
        $this->doppelteNummern($saetze);
        // Dieselbe Person mehrfach Mitglied (je Kind eine Mitgliedschaft): eine Person, eine Mitgliedschaft (21.11.2026)
        Dubletten::zusammenfassen($saetze, $einstellungen->beitragAb,
            fn (Altsatz $s): bool => $s->beendetAb !== null && $this->loeschfaelligAb($s->beendetAb) <= $einstellungen->stichtag);
        $this->doppelteReferenzen($saetze);
        $roh = array_column($export['zeilen'], 'werte', 'zeile');
        $bericht->beitragsstart = $einstellungen->beitragAb;
        $bericht->festeDaten = array_values(array_filter([$einstellungen->stichtag, $einstellungen->beitragAb, $einstellungen->letzterLauf]));
        foreach ($saetze as $satz) {
            $bericht->zeile($satz->zeile, $satz->nummer, $satz->anzeigename(), 'offen', $roh[$satz->zeile] ?? []);
            foreach ($satz->meldungen as $meldung) {
                $bericht->melden($satz->zeile, $meldung);
            }
            $this->summenLautDatei($bericht, $satz, $einstellungen);
        }

        $ids = $this->ids($einstellungen);
        $this->artBeginn($bericht, $saetze, $ids, $einstellungen);

        // Eine Sequenz rollt bei ROLLBACK nicht zurück: Ohne diese Sicherung würde schon der Probelauf
        // die Zählung der Mitgliedsnummern über die höchste Nummer der Datei schieben.
        $zaehlung = DB::selectOne('select last_value, is_called from mitgliedsnummer_seq');

        try {
            DB::transaction(function () use ($saetze, $einstellungen, $bericht, $ids, $echt): void {
                // Die Planerstatistik sieht die neuen Zeilen dieser einen Transaktion nicht. Mit „Tabelle fast leer“
                // plant PostgreSQL die Fremdschlüssel-Prüfungen (partner, mitgliedschaft …) als Seq Scan und behält
                // den Plan für die Sitzung; jeder INSERT liest dann die ganze, wachsende Tabelle (Release-Test-VM
                // 19.11.2026). SET LOCAL gilt nur bis zum Ende dieser Transaktion (Migration protokoll_tempo).
                DB::statement('set local enable_seqscan = off');
                Kontext::vorrang(Aenderungsart::Import, Quelle::Import, 'Altdatenimport', $einstellungen->dateiname, function () use ($saetze, $einstellungen, $bericht, $ids): void {
                    $this->durchfuehren($saetze, $einstellungen, $bericht, $ids);
                });
                $bericht->naechsteMitgliedsnummer = (int) DB::scalar('select coalesce(max(mitgliedsnummer), 0) + 1 from mitgliedschaft');
                if (! $echt) {
                    throw new ProbelaufEnde;
                }
            });
        } catch (ProbelaufEnde) {
            // gewollt: Der Probelauf rollt alles zurück, auch die Zählung (siehe oben)
            DB::select('select setval(\'mitgliedsnummer_seq\', ?, ?)', [$zaehlung->last_value, $zaehlung->is_called]);
        }

        return $bericht;
    }

    /**
     * @param  list<Altsatz>  $saetze
     * @param  array{person: int, organisation: int, beitragsart: int}  $ids
     */
    private function durchfuehren(array $saetze, Einstellungen $e, Pruefbericht $bericht, array $ids): void
    {
        /** @var array<int, array{satz: Altsatz, partner: int, mitgliedschaft: int}> $angelegt */
        $angelegt = [];
        /** @var array<int, int> $partnerJeZeile Partner je Zeile, für weitere Mitgliedschaften derselben Person (Dubletten) */
        $partnerJeZeile = [];
        $gesamt = count($saetze);
        // Weitere Mitgliedschaften einer Person zuletzt: Ihr Partner entsteht mit der ersten
        usort($saetze, fn (Altsatz $a, Altsatz $b): int => [$a->partnerVon !== null, $a->zeile] <=> [$b->partnerVon !== null, $b->zeile]);
        foreach ($saetze as $nr => $satz) {
            $this->fortschritt?->__invoke('Mitglieder', $nr + 1, $gesamt);
            $this->statistikAktualisieren($nr + 1);
            if ($satz->aufgegangenIn !== null) {
                $bericht->zeilen[$satz->zeile]['ergebnis'] = 'zusammengefasst';
                $bericht->zusammengefasst++;

                continue;
            }
            if ($satz->partnerVon !== null && ! isset($partnerJeZeile[$satz->partnerVon])) {
                $bericht->zeilen[$satz->zeile]['ergebnis'] = 'nicht_uebernommen';
                $bericht->melden($satz->zeile, Meldung::fehler('uebernahme', "Dieselbe Person wie Zeile {$satz->partnerVon}, die nicht übernommen wurde"));
                $bericht->nichtUebernommen++;

                continue;
            }
            if ($satz->hatFehler()) {
                $bericht->zeilen[$satz->zeile]['ergebnis'] = 'nicht_uebernommen';
                $bericht->nichtUebernommen++;

                continue;
            }
            if (DB::table('mitgliedschaft')->where('mitgliedsnummer', $satz->nummer)->exists()) {
                $bericht->zeilen[$satz->zeile]['ergebnis'] = 'schon_vorhanden';
                $bericht->melden($satz->zeile, Meldung::hinweis('schon_vorhanden', "Mitgliedsnummer {$satz->nummer} gibt es in Fundus schon (früherer Import?): übersprungen"));
                $bericht->schonVorhanden++;

                continue;
            }

            try {
                $zeile = DB::transaction(fn (): array => $this->kern($satz, $e, $ids, $bericht, $satz->partnerVon === null ? null : $partnerJeZeile[$satz->partnerVon]));
            } catch (\DomainException|\InvalidArgumentException|QueryException $fehler) {
                $bericht->zeilen[$satz->zeile]['ergebnis'] = 'nicht_uebernommen';
                $bericht->melden($satz->zeile, Meldung::fehler('uebernahme', self::fehlertext($fehler)));
                $bericht->nichtUebernommen++;

                continue;
            }

            $partnerJeZeile[$satz->zeile] = $zeile['partner'];
            if ($zeile['anonym']) {
                $bericht->zeilen[$satz->zeile]['ergebnis'] = 'anonym';
                $bericht->anonymUebernommen++;
                $jahr = substr((string) ($satz->austritt ?? $satz->beendetAb), 0, 4);
                $bericht->anonymNachJahr[$jahr] = ($bericht->anonymNachJahr[$jahr] ?? 0) + 1;

                continue;
            }
            $bericht->zeilen[$satz->zeile]['ergebnis'] = 'uebernommen';
            $bericht->mitgliederUebernommen++;
            // erst hier zählen: Scheitert eine Zeile, rollt ihre Transaktion auch die Notizen zurück
            $bericht->notizenAngelegt += (int) ($satz->hinweis !== null) + (int) ($satz->kuendigungAlsNotiz !== null) + (int) ($satz->zusammengefasst !== []);
            if ($this->laeuftAmBeitragsstart($satz, $e)) {
                $bericht->laufendeUebernommen++;
            }
            $angelegt[$satz->zeile] = ['satz' => $satz, 'partner' => $zeile['partner'], 'mitgliedschaft' => $zeile['mitgliedschaft']];
        }

        $nr = 0;
        foreach ($angelegt as $eintrag) {
            $this->fortschritt?->__invoke('Mandate und Beitragsvereinbarungen', ++$nr, count($angelegt));
            $this->statistikAktualisieren($nr);
            $mandatId = $this->finanzen($eintrag['satz'], $eintrag['partner'], $eintrag['mitgliedschaft'], $e, $ids, $bericht);
            $this->mitteilen($eintrag['satz'], $eintrag['partner'], $mandatId, $e, $bericht);
        }
    }

    /**
     * Alle 100 Zeilen die Planerstatistik der beschriebenen Tabellen auffrischen. Der Import läuft in einer
     * Transaktion, in der Autovacuum die neuen Zeilen nicht sieht; ohne das plant die Datenbank die Prüfregeln
     * für leere Tabellen und der Lauf wird mit jeder Zeile langsamer (Migration import_tempo).
     */
    private function statistikAktualisieren(int $nr): void
    {
        if ($nr % 100 === 0) {
            DB::select('select import_statistik_aktualisieren()');
        }
    }

    /**
     * Teil 1: Partner, Mitgliedschaft, Merkmale, Kündigung und Austritt.
     *
     * @param  array{person: int, organisation: int, beitragsart: int}  $ids
     * @return array{anonym: bool, partner: int, mitgliedschaft: int}
     */
    private function kern(Altsatz $satz, Einstellungen $e, array $ids, Pruefbericht $bericht, ?int $vorhandenerPartner = null): array
    {
        $ab = (string) $satz->eintritt;
        $bezug = "Altsystem PersNr {$satz->nummer}";
        $nummer = (int) $satz->nummer;
        $anonym = $satz->beendetAb !== null && $this->loeschfaelligAb($satz->beendetAb) <= $e->stichtag;

        if ($vorhandenerPartner !== null) {
            // Weitere Mitgliedschaft derselben Person mit getrenntem Zeitraum (Dubletten): Partner, Merkmale und
            // E-Mail-Adressen hat die erste Mitgliedschaft schon angelegt
            $partnerId = $vorhandenerPartner;
        } elseif ($anonym) {
            // Löschfrist schon abgelaufen (6.5): nur die Zahlen für die Statistik, keine Person
            $partnerId = match ($satz->typ) {
                'person' => $this->partner->personAnlegen($ab, ['vorname' => 'Anonymisiert', 'nachname' => "Altmitglied {$nummer}"], quelle: Quelle::Import, kommentar: self::KOMMENTAR),
                'familie' => $this->partner->familieAnlegen($ab, ['name' => "Anonymisiert (Altmitglied {$nummer})"], quelle: Quelle::Import, kommentar: self::KOMMENTAR),
                default => $this->partner->organisationAnlegen($ab, ['name' => "Anonymisiert (Altmitglied {$nummer})"], quelle: Quelle::Import, kommentar: self::KOMMENTAR),
            };
            $bericht->melden($satz->zeile, Meldung::hinweis('anonym', 'Löschfrist abgelaufen: nur anonym übernommen (Nummer, Eintritt, Austritt, Mitgliedsart)'));
        } elseif ($satz->typ === 'person') {
            $partnerId = $this->partner->personAnlegen(
                $ab,
                ['anrede' => $satz->anrede, 'titel' => $satz->titel, 'vorname' => $satz->vorname, 'nachname' => $satz->name, 'briefanrede' => $satz->briefanrede],
                anschrift: $this->anschrift($satz),
                quelle: Quelle::Import,
                kommentar: self::KOMMENTAR,
            );
        } elseif ($satz->typ === 'familie') {
            // Familieneintrag ohne Vorname (Zeilenpruefung::familieneintrag): Familie mit dem Namen aus dem Altsystem
            $partnerId = $this->partner->familieAnlegen($ab, ['name' => $satz->name, 'briefanrede' => $satz->briefanrede], anschrift: $this->anschrift($satz), quelle: Quelle::Import, kommentar: self::KOMMENTAR);
        } else {
            $partnerId = $this->partner->organisationAnlegen($ab, ['name' => $satz->name], anschrift: $this->anschrift($satz), quelle: Quelle::Import, kommentar: self::KOMMENTAR);
        }

        $mitgliedschaftId = $this->mitglieder->aufnehmen(
            $partnerId, $ab, $ids[$satz->typ === 'organisation' ? 'organisation' : 'person'], mitgliedsnummer: $nummer, bezug: $bezug, quelle: Quelle::Import, kommentar: self::KOMMENTAR,
        );

        if (! $anonym && $vorhandenerPartner === null) {
            foreach ($satz->emails as $adresse) {
                $this->partner->emailHinzufuegen($partnerId, $ab, $adresse, self::KOMMENTAR);
            }
            // Bei einer Dublette alle PersNr der Person, damit man sie im Altsystem wiederfindet
            $this->merkmalSetzen($partnerId, 'Nr. im Altsystem', $satz->nummernDerPerson === [] ? (string) $nummer : implode(', ', $satz->nummernDerPerson), $e);
            $this->merkmalSetzen($partnerId, 'Lieferantennummer (Altsystem)', $satz->lieferantenNr, $e);
        }
        if (! $anonym) {
            // Freitexte als Notiz am Partner (Fachkonzept 6.5, 20.11.2026); Datum = Importtag
            if ($satz->hinweis !== null) {
                $this->notizen->anlegen($partnerId, $e->stichtag, "Hinweis aus dem Altsystem:\n{$satz->hinweis}", Quelle::Import, self::KOMMENTAR);
            }
            if ($satz->kuendigungAlsNotiz !== null) {
                $this->notizen->anlegen($partnerId, $e->stichtag, $satz->kuendigungAlsNotiz, Quelle::Import, self::KOMMENTAR);
            }
            if ($satz->zusammengefasst !== []) {
                $this->notizen->anlegen($partnerId, $e->stichtag, self::zusammenfassungNotiz($satz), Quelle::Import, self::KOMMENTAR);
            }
        }

        if ($satz->beendetAb !== null) {
            if ($satz->kuendigung !== null) {
                $this->mitglieder->kuendigen($mitgliedschaftId, $satz->kuendigung, $satz->beendetAb, $bezug, self::KOMMENTAR);
            } else {
                $this->mitglieder->beendenOhneGrund($mitgliedschaftId, $satz->beendetAb, $bezug, self::KOMMENTAR);
            }
        } elseif ($satz->kuendigung !== null) {
            $beendetAb = $this->mitglieder->kuendigen($mitgliedschaftId, $satz->kuendigung, null, $bezug, self::KOMMENTAR);
            $bericht->melden($satz->zeile, Meldung::klaerung('austritt_vorgeschlagen', 'Austritt aus Kündigungseingang und Satzung berechnet: '.CarbonImmutable::parse($beendetAb)->format('d.m.Y').' (erster Tag ohne Mitgliedschaft)'));
            $satz->beendetAb = $beendetAb;
        }

        return ['anonym' => $anonym, 'partner' => $partnerId, 'mitgliedschaft' => $mitgliedschaftId];
    }

    /**
     * Teil 2: Bankverbindung, Mandat und Beitragsvereinbarung. Jeder Schritt für sich, damit ein Fehler
     * nur diesen Schritt trifft und als Klärung erscheint.
     *
     * @param  array{person: int, organisation: int, beitragsart: int}  $ids
     * @return int|null das Beitragsmandat, wenn eines angelegt wurde
     */
    private function finanzen(Altsatz $satz, int $partnerId, int $mitgliedschaftId, Einstellungen $e, array $ids, Pruefbericht $bericht): ?int
    {
        // Wer vor dem Beitragsstart ausscheidet, braucht weder Beitrag noch Konto (Bankdaten werden nach Austritt gelöscht)
        if ($satz->beendetAb !== null && $satz->beendetAb <= $e->beitragAb) {
            $bericht->melden($satz->zeile, Meldung::hinweis('ohne_beitrag', 'Mitgliedschaft endet vor dem Beitragsstart '.CarbonImmutable::parse($e->beitragAb)->format('d.m.Y').': keine Bankverbindung, kein Mandat, keine Beitragsvereinbarung'));

            return null;
        }

        $bankId = null;
        $mandatId = null;
        $erteiltAm = $satz->mandatsdatum ?? (string) $satz->eintritt;

        if ($satz->iban !== null) {
            try {
                $bankId = DB::transaction(fn (): int => $this->konto($satz, $partnerId, $erteiltAm, $bericht));
            } catch (\DomainException|\InvalidArgumentException|QueryException $fehler) {
                $bericht->melden($satz->zeile, Meldung::klaerung('bankverbindung_fehlt', 'Bankverbindung nicht angelegt: '.self::fehlertext($fehler)));
            }
        }

        // Lastschrift mit IBAN, aber ohne Mandatsreferenz (21.11.2026): Fundus legt das Mandat mit neuer Referenz an.
        // Das unterschriebene Mandat liegt beim Verein; die Mitteilung nennt dem Mitglied die neue Referenz.
        $satz->mandatErgaenzt = $bankId !== null && $satz->zahlweise === 'lastschrift' && $satz->mandatsreferenz === null && $satz->doppelteReferenz === null;
        if ($bankId !== null && ($satz->mandatsreferenz !== null || $satz->doppelteReferenz !== null || $satz->mandatErgaenzt)) {
            try {
                $mandatId = DB::transaction(fn (): int => $this->mandat($satz, $partnerId, $bankId, $erteiltAm, $e, $bericht));
            } catch (\DomainException|\InvalidArgumentException|QueryException $fehler) {
                $bericht->melden($satz->zeile, Meldung::klaerung('mandat_fehlt', 'Mandat nicht angelegt: '.self::fehlertext($fehler)));
                $satz->mandatErgaenzt = false;
            }
        }

        $vereinbarungId = $this->vereinbarung($satz, $mitgliedschaftId, $mandatId, $e, $ids, $bericht);
        $this->nachAustritt($satz, $vereinbarungId, $mandatId, $bericht);

        return $mandatId;
    }

    /**
     * Importregel (20.11.2026): Steht im Altsystem ein Austritt, endet die Beitragsvereinbarung mit der
     * Mitgliedschaft und das Beitragsmandat wird ab dem Austritt widerrufen. Das ist derselbe Schritt wie in der
     * Prüfliste „Nach Austritt“ (App\Beitraege\NachAustritt, 7.4), nur gleich beim Import. Ohne ihn liefe das
     * Mandat weiter und verfiele erst nach 36 Monaten (8.2).
     *
     * Nur bei einem Austritt aus der Datei, nicht bei einem, den Fundus aus der Kündigung nur berechnet hat
     * (austritt_vorgeschlagen): Der ist noch zu klären, und ein Widerruf ist endgültig.
     */
    private function nachAustritt(Altsatz $satz, ?int $vereinbarungId, ?int $mandatId, Pruefbericht $bericht): void
    {
        if ($satz->austritt === null || $satz->beendetAb === null) {
            return;
        }
        $ab = $satz->beendetAb;
        $tag = CarbonImmutable::parse($ab)->format('d.m.Y');

        if ($vereinbarungId !== null) {
            try {
                DB::transaction(fn () => $this->vereinbarungen->beenden($vereinbarungId, $ab, self::KOMMENTAR));
            } catch (\DomainException|\InvalidArgumentException|QueryException $fehler) {
                $bericht->melden($satz->zeile, Meldung::klaerung('vereinbarung_nicht_beendet', "Beitragsvereinbarung nicht zum {$tag} beendet: ".self::fehlertext($fehler)));
            }
        }

        if ($mandatId !== null) {
            try {
                DB::transaction(fn () => $this->mandate->widerrufen($mandatId, $ab, 'Mitgliedschaft beendet (Altsystem)', self::KOMMENTAR));
                $bericht->mandateBeendet++;
                $bericht->melden($satz->zeile, Meldung::hinweis('mandat_beendet', "Austritt im Altsystem: Mandat ab {$tag} widerrufen, Beitragsvereinbarung endet mit der Mitgliedschaft"));
            } catch (\DomainException|\InvalidArgumentException|QueryException $fehler) {
                $bericht->melden($satz->zeile, Meldung::klaerung('mandat_nicht_beendet', "Mandat nicht ab {$tag} widerrufen: ".self::fehlertext($fehler).'; bitte über die Prüfliste „Nach Austritt“ erledigen'));
            }
        }
    }

    /**
     * Bankverbindung des Mitglieds. Ist der Kontoinhaber nicht das Mitglied (Eltern zahlen), steht er als
     * Text „Kontoinhaber, falls abweichend“ an der Bankverbindung; einen Partner „nur Zahler“ legt der
     * Import nicht mehr an (18.11.2026; 6.5, 8.2). Die Datenschutzhinweise und die Vorabankündigung
     * gehen an das Mitglied.
     *
     * @return int Bankverbindung
     */
    private function konto(Altsatz $satz, int $partnerId, string $erteiltAm, Pruefbericht $bericht): int
    {
        $abweichend = null;
        if ($satz->kontoinhaber !== null && ! Bereinigung::kontoinhaberIstMitglied($satz->kontoinhaber, (string) $satz->vorname, $satz->name)) {
            $abweichend = $satz->kontoinhaber;
            $bericht->melden($satz->zeile, Meldung::hinweis('kontoinhaber_abweichend', "Kontoinhaber „{$abweichend}“ weicht vom Mitglied ab: als Text an der Bankverbindung geführt, nicht als eigener Partner. Fundus schreibt ihn nicht an; Vorabankündigung und Datenschutzhinweise (Art. 14) gehen an das Mitglied"));
        }

        $schluessel = $partnerId.'|'.$satz->iban;
        if (! isset($this->konten[$schluessel])) {
            $this->konten[$schluessel] = $this->bank->anlegen($partnerId, $erteiltAm, $abweichend, (string) $satz->iban, $satz->bic, self::KOMMENTAR);
        }

        return $this->konten[$schluessel];
    }

    /**
     * Mandat mit der Referenz aus dem Altsystem. War die Referenz doppelt, vergibt Fundus eine neue (Format aus dem
     * Vereinsparameter „lastschrift.mandatsreferenz_format“) und hält die bisherige am Mandat fest: Das ist eine
     * Mandatsänderung, die nächste Vorabankündigung teilt sie dem Zahler mit (Fachkonzept 6.5, 8.2). Weil die Bank die neue Referenz
     * noch nicht kennt, läuft die erste Lastschrift darauf als Erstlastschrift.
     */
    private function mandat(Altsatz $satz, int $partnerId, int $bankId, string $erteiltAm, Einstellungen $e, Pruefbericht $bericht): int
    {
        $genutzt = null;
        $letzte = null;
        if ($satz->doppelteReferenz !== null || $satz->mandatErgaenzt) {
            // Die Bank kennt die neue Referenz nicht: die erste Lastschrift darauf ist eine Erstlastschrift
            $genutzt = false;
        } elseif ($e->letzterLauf !== null) {
            // Vor dem letzten Lauf unterschrieben und Mitglied: im Altsystem eingezogen. Alle anderen: Erstlastschrift.
            $genutzt = $erteiltAm < $e->letzterLauf && (string) $satz->eintritt < $e->letzterLauf;
            $letzte = $genutzt ? $e->letzterLauf : null;
        }

        $id = $this->mandate->erteilen(
            $partnerId, $bankId, $erteiltAm, self::FASSUNG,
            referenz: $satz->mandatsreferenz, uebernahmeGenutzt: $genutzt, uebernahmeLetzteNutzung: $letzte, kommentar: self::KOMMENTAR,
            bisherigeReferenz: $satz->doppelteReferenz,
        );
        $referenz = (string) DB::table('sepa_mandat')->where('id', $id)->value('mandatsreferenz');
        if ($satz->doppelteReferenz !== null) {
            $bericht->neueReferenzen++;
            $bericht->melden($satz->zeile, Meldung::klaerung('referenz_neu', "Mandatsreferenz {$satz->doppelteReferenz} steht schon in Zeile {$satz->doppelteReferenzZeile}: neue Referenz {$referenz} vergeben und als Mandatsänderung gekennzeichnet. Die nächste Vorabankündigung teilt sie dem Zahler mit (bisher {$satz->doppelteReferenz}), die erste Lastschrift darauf ist eine Erstlastschrift"));
        }
        if ($satz->mandatErgaenzt) {
            $bericht->mandateErgaenzt++;
            $bericht->melden($satz->zeile, Meldung::klaerung('mandat_ergaenzt', "Lastschrift ohne Mandatsreferenz im Altsystem: Mandat mit neuer Referenz {$referenz} angelegt, unterschrieben am ".CarbonImmutable::parse($erteiltAm)->format('d.m.Y')
                .($satz->mandatsdatum === null ? ' (Eintritt, kein Mandatsdatum)' : '').'. Bitte prüfen, dass das unterschriebene Mandat vorliegt. Die Mitteilung an das Mitglied nennt die Referenz, die erste Lastschrift ist eine Erstlastschrift'));
        }
        $bericht->mandateAngelegt++;
        if ($genutzt === true) {
            $bericht->folgelastschriften++;
        } elseif ($genutzt === false) {
            $bericht->erstlastschriften[] = ['zeile' => $satz->zeile, 'nummer' => (int) $satz->nummer, 'name' => $satz->anzeigename(), 'referenz' => $referenz];
        }

        return $id;
    }

    /**
     * @param  array{person: int, organisation: int, beitragsart: int}  $ids
     */
    private function vereinbarung(Altsatz $satz, int $mitgliedschaftId, ?int $mandatId, Einstellungen $e, array $ids, Pruefbericht $bericht): ?int
    {
        $this->letzterBetrag = null;
        $ab = max($e->beitragAb, (string) $satz->eintritt);
        $festerBetrag = null;
        $zustand = ['rhythmus' => 'jaehrlich', 'zahlweise' => $satz->zahlweise, 'sepa_mandat_id' => $mandatId];

        if ($satz->zahlweise === 'befreit') {
            $zustand = ['befreiungsgrund' => 'Beitragsfrei laut Altsystem (Zahlmerkmal „'.$satz->zahlmerkmal.'“)'];
        } elseif ($satz->betrag === null) {
            return null;   // der Grund steht schon als Meldung an der Zeile (kein, mehrere oder unlesbare Beträge)
        } elseif ((float) $satz->betrag === 0.0) {
            $zustand = ['befreiungsgrund' => 'Beitrag 0,00 € im Altsystem'];
            $bericht->melden($satz->zeile, Meldung::klaerung('betrag_null', 'Beitrag 0,00 € im Altsystem: als Befreiung übernommen (Ehrenmitglied oder Ermäßigung? Mitgliedsart und Grund nachpflegen)'));
        } elseif ($this->parameter->wert('beitrag.modell', $ab) === 'fest') {
            // Festes Beitragsmodell: Es gilt der Beitragssatz, ein eigener Betrag ist nicht vorgesehen (7.2).
            // Weicht der Betrag aus dem Altsystem davon ab, sagt die Meldung es unten.
            $festerBetrag = $satz->betrag;
        } else {
            $zustand['jahresbetrag'] = $satz->betrag;
        }

        // Ein Mandat gilt erst ab dem Tag, an dem es erteilt ist (Trigger an beitragsvereinbarung_zustand).
        // Wurde es nach dem Beginn erteilt (z. B. Beitragsstart 01.01.2026, Mandat vom 21.07.2026), beginnt die
        // Vereinbarung mit Überweisung und wechselt am Erteilungstag auf Lastschrift. Der Beitragslauf liest die
        // Zahlweise am Fälligkeitstag und zieht den Beitrag dieses Jahres dann schon per Lastschrift ein.
        $mandatAb = null;
        if (($zustand['sepa_mandat_id'] ?? null) !== null) {
            $erteilt = (string) DB::table('sepa_mandat')->where('id', $zustand['sepa_mandat_id'])->value('erteilt_am');
            if ($erteilt > $ab) {
                $mandatAb = $erteilt;
                $zustand = [...$zustand, 'zahlweise' => 'ueberweisung', 'sepa_mandat_id' => null];
            }
        }

        try {
            $id = DB::transaction(function () use ($mitgliedschaftId, $ids, $ab, $zustand, $mandatId, $mandatAb): int {
                $id = $this->vereinbarungen->vereinbaren($mitgliedschaftId, $ids['beitragsart'], $ab, $zustand, self::KOMMENTAR);
                if ($mandatAb !== null) {
                    $this->vereinbarungen->aendern($id, $mandatAb, ['zahlweise' => 'lastschrift', 'sepa_mandat_id' => $mandatId], kommentar: self::KOMMENTAR);
                }

                return $id;
            });
        } catch (\DomainException|\InvalidArgumentException|QueryException $fehler) {
            $bericht->melden($satz->zeile, Meldung::klaerung('vereinbarung_fehlt', 'Beitragsvereinbarung nicht angelegt: '.self::fehlertext($fehler)));

            return null;
        }
        $bericht->vereinbarungenAngelegt++;
        if ($mandatAb !== null) {
            $bericht->melden($satz->zeile, Meldung::hinweis('mandat_spaeter', 'Mandat erst am '.CarbonImmutable::parse($mandatAb)->format('d.m.Y').' erteilt: Beitragsvereinbarung ab '.CarbonImmutable::parse($ab)->format('d.m.Y').' mit Überweisung, ab dem Erteilungstag mit Lastschrift. Der Beitragslauf zieht per Lastschrift ein, wenn das Mandat am Fälligkeitstag gilt'));
        }
        if ($satz->zahlweise === 'lastschrift' && $mandatId !== null) {
            $bericht->lastschriftzahlerUebernommen++;
        }
        $betrag = $zustand['jahresbetrag'] ?? null;
        if ($festerBetrag !== null) {
            $betrag = $this->vereinbarungen->jahresbetragAm($id, $ab);
            if ($betrag !== null && Betrag::cent($betrag) !== Betrag::cent($festerBetrag)) {
                $bericht->melden($satz->zeile, Meldung::klaerung('betrag_weicht_ab', "Im Altsystem {$festerBetrag} €, nach dem Beitragssatz (festes Beitragsmodell) {$betrag} €: Es gilt der Beitragssatz"));
            }
        }
        $this->letzterBetrag = $betrag === null ? null : (string) $betrag;
        if ($betrag !== null) {
            $bericht->beitragssummeUebernommen = Betrag::euro(Betrag::cent($bericht->beitragssummeUebernommen) + Betrag::cent((string) $betrag));
        }

        return $id;
    }

    /** @return array{art?: Anschriftenart, strasse: ?string, hausnummer: ?string, plz: ?string, ort: string, land: string}|null */
    private function anschrift(Altsatz $satz): ?array
    {
        return $satz->anschrift;
    }

    /** Freies Merkmal am Partner setzen; die Definition wird beim ersten Mal angelegt. */
    private function merkmalSetzen(int $partnerId, string $bezeichnung, ?string $wert, Einstellungen $e): void
    {
        if ($wert === null) {
            return;
        }
        if (! isset($this->merkmale[$bezeichnung])) {
            $id = $this->merkmaleDienst->idZurBezeichnung($bezeichnung, $e->stichtag)
                ?? $this->merkmaleDienst->anlegen($bezeichnung, Datentyp::Text, 'beide', $e->stichtag, 'mitglied_aendern', 'mitgliedsunterlage');
            $this->merkmale[$bezeichnung] = $id;
        }
        $this->werte->setzen($partnerId, $this->merkmale[$bezeichnung], $e->stichtag, $wert, kommentar: self::KOMMENTAR);
    }

    /**
     * Ab wann die Daten eines Ehemaligen gelöscht werden müssten (wie die Löschliste, 17.4): mit dem
     * Austritt (Satzung des Beispielvereins) oder nach der Frist „Mitgliedsunterlagen“ ab Ende des Austrittsjahres.
     */
    private function loeschfaelligAb(string $beendetAb): string
    {
        if ($this->parameter->wert('datenschutz.verzeichnisdaten_loeschen', $beendetAb) === 'mit Austritt') {
            return $beendetAb;
        }
        $monate = (int) DB::table('aufbewahrungsklasse')->where('schluessel', 'mitgliedsunterlage')->value('frist_monate');
        $jahr = (int) CarbonImmutable::parse($beendetAb)->subDay()->format('Y') + 1;

        return CarbonImmutable::parse("{$jahr}-01-01")->addMonths($monate)->toDateString();
    }

    /**
     * @return array{person: int, organisation: int, beitragsart: int}
     *
     * @throws \DomainException wenn etwas davon fehlt, mit der Liste dessen, was es gibt
     */
    private function ids(Einstellungen $e): array
    {
        $gefunden = [];
        foreach (['person' => $e->artPerson, 'organisation' => $e->artOrganisation] as $schluessel => $name) {
            $gefunden[$schluessel] = $this->arten->idZurBezeichnung($name, $e->stichtag)
                ?? throw new \DomainException("Die Mitgliedsart „{$name}“ gibt es am {$e->stichtag} nicht. Vorhanden: ".(implode(', ', $this->arten->auswahl($e->stichtag)) ?: 'keine').'. Mit --art-person bzw. --art-organisation wählen oder in Fundus anlegen.');
        }
        $gefunden['beitragsart'] = $this->beitragsarten->idZurBezeichnung($e->beitragsart, $e->beitragAb)
            ?? throw new \DomainException("Die Beitragsart „{$e->beitragsart}“ gibt es am {$e->beitragAb} nicht. Mit --beitragsart wählen oder in Fundus anlegen.");

        return $gefunden;
    }

    /**
     * Eine Mitgliedsart, die erst nach dem frühesten Eintritt beginnt, lässt alle älteren Mitglieder
     * scheitern. Das sagt der Bericht gleich oben, damit die Fehlerliste nicht rätselhaft bleibt.
     *
     * @param  list<Altsatz>  $saetze
     * @param  array{person: int, organisation: int, beitragsart: int}  $ids
     */
    private function artBeginn(Pruefbericht $bericht, array $saetze, array $ids, Einstellungen $e): void
    {
        $fruehester = null;
        foreach ($saetze as $satz) {
            if ($satz->eintritt !== null && ($fruehester === null || $satz->eintritt < $fruehester)) {
                $fruehester = $satz->eintritt;
            }
        }
        if ($fruehester === null) {
            return;
        }
        foreach (['person' => $e->artPerson, 'organisation' => $e->artOrganisation] as $typ => $name) {
            $beginn = DB::table('mitgliedsart_zustand')->where('mitgliedsart_id', $ids[$typ])->min(DB::raw('lower(gueltig)'));
            if ($beginn !== null && (string) $beginn > $fruehester) {
                $text = "ACHTUNG: Die Mitgliedsart „{$name}“ gilt erst ab ".CarbonImmutable::parse((string) $beginn)->format('d.m.Y').', der früheste Eintritt in der Datei ist aber der '.CarbonImmutable::parse($fruehester)->format('d.m.Y').'. Alle früheren Mitglieder scheitern; bitte die Mitgliedsart ab einem früheren Datum einrichten.';
                if (! in_array($text, $bericht->allgemein, true)) {
                    $bericht->allgemein[] = $text;
                }
            }
        }
    }

    /**
     * Doppelte PersNr (die zweite Zeile ist ein Fehler) und doppelte Mandatsreferenzen (das zweite Mandat bekommt
     * eine neue Referenz, siehe mandat(); bisher entfiel es, und das Mitglied wäre gar nicht eingezogen worden).
     *
     * @param  list<Altsatz>  $saetze
     */
    private function doppelteNummern(array $saetze): void
    {
        $nummern = [];
        foreach ($saetze as $satz) {
            if ($satz->nummer !== null) {
                if (isset($nummern[$satz->nummer])) {
                    $satz->melden(Meldung::fehler('nummer_doppelt', "PersNr {$satz->nummer} steht schon in Zeile {$nummern[$satz->nummer]}"));
                } else {
                    $nummern[$satz->nummer] = $satz->zeile;
                }
            }
        }
    }

    /**
     * Doppelte Mandatsreferenzen, nach dem Zusammenfassen der Dubletten: Deren übrige Zeilen bringen kein Mandat mehr mit.
     *
     * @param  list<Altsatz>  $saetze
     */
    private function doppelteReferenzen(array $saetze): void
    {
        $referenzen = [];
        foreach ($saetze as $satz) {
            if ($satz->aufgegangenIn !== null) {
                continue;
            }
            if ($satz->mandatsreferenz !== null) {
                if (isset($referenzen[$satz->mandatsreferenz])) {
                    // Gemeldet wird erst beim Anlegen des Mandats (referenz_neu, mit der neuen Referenz), nicht zweimal
                    $satz->doppelteReferenz = $satz->mandatsreferenz;
                    $satz->doppelteReferenzZeile = $referenzen[$satz->mandatsreferenz];
                    $satz->mandatsreferenz = null;
                } else {
                    $referenzen[$satz->mandatsreferenz] = $satz->zeile;
                }
            }
        }
    }

    /**
     * Mitteilung an das Mitglied, wenn sich für es etwas geändert hat (21.11.2026): mehrere Mitgliedschaften
     * zusammengefasst oder ein Mandat mit neuer Referenz ergänzt. Sie entsteht wie jede Nachricht über die Kanalwahl und
     * liegt danach im Ausgang (App\Kommunikation\Ausgang), bis jemand sie freigibt. Sie ersetzt keine Vorabankündigung:
     * Betrag und Termin kündigt der Lastschriftlauf an.
     */
    private function mitteilen(Altsatz $satz, int $partnerId, ?int $mandatId, Einstellungen $e, Pruefbericht $bericht): void
    {
        $betrag = $this->letzterBetrag;
        if (($satz->zusammengefasst === [] && ! $satz->mandatErgaenzt) || ! $this->laeuftAmBeitragsstart($satz, $e) || $e->ersteller === null) {
            return;
        }
        $vorlagen = $this->mitteilungsvorlagen ??= app(Vorlagen::class)->jeKanal('uebernahme_mitteilung');
        if ($vorlagen === []) {
            return;   // allgemeiner Hinweis steht schon oben im Bericht
        }

        // Nur Werte (23.11.2026); die Sätze dazu stehen in der Vorlage, mit {{#wenn …}} je nach Fall
        $nummer = app(Mitgliedsnummer::class);
        $werte = [
            'bisherige_mitgliedsnummern' => implode(', ', array_map(fn (array $z): string => $nummer->anzeigen($z['nummer'], $e->stichtag), $satz->zusammengefasst)),
            'jahresbeitrag' => $betrag === null ? '' : Vorabankuendigungen::euroText($betrag),
            'mandatsreferenz' => '', 'iban_gekuerzt' => '', 'glaeubiger_id' => '', 'mandatsreferenz_neu' => '',
            'entfallene_mandatsreferenzen' => '', 'bisherige_mandatsreferenz' => '',
        ];
        $ankuendigung = $mandatId === null ? null : $this->dauerankuendigung($mandatId, $e);
        if ($mandatId !== null) {
            $mandat = DB::table('sepa_mandat')->where('id', $mandatId)->first(['mandatsreferenz', 'bisherige_mandatsreferenz']);
            $entfallen = array_values(array_filter(array_map(fn (array $z): ?string => $z['mandatsreferenz'], $satz->zusammengefasst),
                fn (?string $r): bool => $r !== null && $r !== $mandat?->mandatsreferenz));
            $werte = [
                'mandatsreferenz' => (string) $mandat?->mandatsreferenz,
                'iban_gekuerzt' => Vorabankuendigungen::ibanGekuerzt((string) $satz->iban),
                'glaeubiger_id' => (string) $this->parameter->wert('lastschrift.glaeubiger_id', $e->stichtag),
                'mandatsreferenz_neu' => $satz->mandatErgaenzt ? 'ja' : '',
                'entfallene_mandatsreferenzen' => implode(', ', $entfallen),
                'bisherige_mandatsreferenz' => (string) ($mandat->bisherige_mandatsreferenz ?? ''),
            ] + $werte;
        }
        $werte += $ankuendigung === null ? Vorabankuendigungen::keinEinzug()
            : Vorabankuendigungen::einzugswerte($ankuendigung['betrag'], $ankuendigung['termin'], true);

        $weg = app(Kanalwahl::class)->fuer($partnerId, 'uebernahme_mitteilung', $e->stichtag);
        if (! $weg->wirdVersendet()) {
            $bericht->melden($satz->zeile, Meldung::klaerung('mitteilung_fehlt', 'Keine Mitteilung an das Mitglied: '.$weg->ausgeschlossen));

            return;
        }
        try {
            $id = DB::transaction(function () use ($partnerId, $vorlagen, $werte, $weg, $e, $mandatId, $ankuendigung): ?int {
                $id = app(Nachrichten::class)->erzeugen($partnerId, 'uebernahme_mitteilung', $vorlagen, $e->stichtag, $werte, $weg);
                if ($id !== null) {
                    app(Ausgang::class)->ablegen($id, (int) $e->ersteller);
                    // Zugleich Dauer-Vorabankündigung wie die Begrüßung (21.11.2026); zählt erst nach der Freigabe
                    if ($ankuendigung !== null) {
                        app(Vorabankuendigungen::class)->ohneLaufVermerken((int) $e->ersteller, $mandatId, $ankuendigung['bankverbindung_id'],
                            $ankuendigung['betrag'], $ankuendigung['termin'], $weg, $id, $e->stichtag);
                    }
                }

                return $id;
            });
        } catch (\DomainException|\InvalidArgumentException|QueryException $fehler) {
            $bericht->melden($satz->zeile, Meldung::klaerung('mitteilung_fehlt', 'Keine Mitteilung an das Mitglied: '.self::fehlertext($fehler)));

            return;
        }
        if ($id === null) {
            $bericht->melden($satz->zeile, Meldung::klaerung('mitteilung_fehlt', 'Keine Mitteilung an das Mitglied: Für '.($weg->kanal === 'email' ? 'E-Mail' : 'Brief').' gibt es keine Vorlage „Mitteilung zur Übernahme aus dem Altsystem“'));

            return;
        }
        $bericht->mitteilungen++;
        $bericht->melden($satz->zeile, Meldung::hinweis('mitteilung', 'Mitteilung an das Mitglied liegt im Ausgang ('.($weg->kanal === 'email' ? 'E-Mail' : 'Brief').') und geht nach der Freigabe hinaus'
            .($ankuendigung !== null ? '; sie gilt zugleich als Dauer-Vorabankündigung ab '.CarbonImmutable::parse($ankuendigung['termin'])->format('d.m.Y') : '')));
    }

    /**
     * Kann die Mitteilung zugleich Dauer-Vorabankündigung sein (21.11.2026, wie die Begrüßung bei der Aufnahme)?
     * Nur wenn der Verein Dauerankündigungen nutzt und am ersten Termin eine jährliche Lastschrift-Vereinbarung über
     * dieses Mandat mit einem Betrag läuft. Erster Termin wie bei der Aufnahme: der erste Fälligkeitstag ab Beitragsstart,
     * an dem die Ankündigung vom Importtag aus noch rechtzeitig ist.
     *
     * @return array{termin: string, betrag: string, bankverbindung_id: int}|null
     */
    private function dauerankuendigung(int $mandatId, Einstellungen $e): ?array
    {
        $termin = app(Aufnahme::class)->ersterTermin($e->beitragAb, $e->stichtag);
        if (! (bool) $this->parameter->wert('lastschrift.dauerankuendigung', $termin)) {
            return null;
        }
        $v = DB::selectOne(
            "select z.jahresbetrag::text as betrag, mz.bankverbindung_id
               from beitragsvereinbarung_zustand z
               join sepa_mandat_zustand mz on mz.sepa_mandat_id = z.sepa_mandat_id and mz.gueltig @> ?::date and mz.status = 'aktiv'
              where z.sepa_mandat_id = ? and z.gueltig @> ?::date and z.zahlweise = 'lastschrift' and z.rhythmus = 'jaehrlich'
                and z.jahresbetrag > 0",
            [$termin, $mandatId, $termin],
        );

        return $v === null ? null : ['termin' => $termin, 'betrag' => (string) $v->betrag, 'bankverbindung_id' => (int) $v->bankverbindung_id];
    }

    /** Notiz am Partner: welche Zeilen des Altsystems in dieser Mitgliedschaft stecken (Dubletten). */
    private static function zusammenfassungNotiz(Altsatz $satz): string
    {
        $datum = fn (?string $d): string => $d === null ? '' : CarbonImmutable::parse($d)->format('d.m.Y');
        $zeilen = array_map(fn (array $z): string => "- PersNr {$z['nummer']}: Eintritt {$datum($z['eintritt'])}"
            .($z['austritt'] !== null ? ", Austritt {$datum($z['austritt'])}" : '')
            .($z['betrag'] !== null ? ', Beitrag '.str_replace('.', ',', $z['betrag']).' €' : '')
            .($z['mandatsreferenz'] !== null ? ", Mandat {$z['mandatsreferenz']}" : ''), $satz->zusammengefasst);

        return "Im Altsystem mehrfach Mitglied, beim Import zu einer Mitgliedschaft zusammengefasst:\n".implode("\n", $zeilen);
    }

    /**
     * Läuft die Mitgliedschaft am Beitragsstart noch? Der Abgleich (Schritt 5) zählt beide Seiten zu diesem Stichtag
     * (01.01.2027): Wer zum 31.12. austritt, ist zwar übernommen, aber kein laufendes Mitglied mehr (Probelauf 19.11.2026).
     */
    private function laeuftAmBeitragsstart(Altsatz $satz, Einstellungen $e): bool
    {
        return $satz->beendetAb === null || $satz->beendetAb > $e->beitragAb;
    }

    /** Zahlen laut Datei, zum Abgleich mit dem Altsystem (Schritt 5). */
    private function summenLautDatei(Pruefbericht $bericht, Altsatz $satz, Einstellungen $e): void
    {
        $laeuft = $this->laeuftAmBeitragsstart($satz, $e);
        if ($satz->hatFehler()) {
            return;
        }
        if ($satz->austritt !== null) {
            $tag = CarbonImmutable::parse($satz->austritt)->format('d.m.');
            $bericht->austrittstage[$tag] = ($bericht->austrittstage[$tag] ?? 0) + 1;
        }
        if (! $laeuft) {
            return;
        }
        $bericht->mitgliederLautDatei++;
        if ($satz->zahlweise === 'lastschrift') {
            $bericht->lastschriftzahlerLautDatei++;
        }
        if ($satz->betrag !== null && $satz->zahlweise !== 'befreit') {
            $bericht->beitragssummeLautDatei = Betrag::euro(Betrag::cent($bericht->beitragssummeLautDatei) + Betrag::cent($satz->betrag));
        }
    }

    /** @param  array{zeilen: list<array{zeile: int, werte: array<string, mixed>}>, fehlend: list<string>, unbekannt: list<string>}  $export */
    private function allgemeines(Pruefbericht $bericht, array $export, Einstellungen $e): void
    {
        $bericht->allgemein[] = count($export['zeilen']).' Zeilen gelesen aus '.$e->dateiname.'.';
        foreach ($export['fehlend'] as $spalte) {
            $bericht->allgemein[] = in_array($spalte, Exportleser::PFLICHT, true)
                ? "ACHTUNG: Die Spalte „{$spalte}“ fehlt in der Datei; ohne sie scheitert jede Zeile."
                : "Die Spalte „{$spalte}“ fehlt in der Datei; ihre Werte bleiben leer.";
        }
        if ($export['unbekannt'] !== []) {
            $bericht->allgemein[] = 'Unbekannte Spalten, die nicht übernommen werden: '.implode(', ', $export['unbekannt']).'.';
        }
        $bericht->allgemein[] = 'Beitragsvereinbarungen gelten ab '.CarbonImmutable::parse($e->beitragAb)->format('d.m.Y').' (--beitrag-ab; bei späterem Eintritt ab dem Eintritt).';
        $bericht->allgemein[] = $e->austrittIstLetzterTag
            ? 'Annahme: „Austritt“ ist der letzte Tag der Mitgliedschaft (Mitgliedschaft endet am Folgetag). Gegenprobe unten unter „Austrittsdaten“; mit --austritt-folgetag umstellen.'
            : 'Annahme: „Austritt“ ist der erste Tag ohne Mitgliedschaft.';
        if ($e->ersteller === null) {
            $bericht->allgemein[] = 'Ohne --ersteller entstehen keine Mitteilungen an Mitglieder (zusammengefasste Mitgliedschaften, ergänzte Mandate).';
        } elseif (! DB::table('vorlage_je_kanal')->where('zweck', 'uebernahme_mitteilung')->exists()) {
            $bericht->allgemein[] = 'Es gibt keine Vorlage „Mitteilung zur Übernahme aus dem Altsystem“ (Post und Dokumente › Texte, Mustertext vorhanden): keine Mitteilungen an Mitglieder.';
        } else {
            $bericht->allgemein[] = 'Mitteilungen an Mitglieder (zusammengefasste Mitgliedschaften, ergänzte Mandate) liegen nach dem Import im Ausgang und gehen erst nach der Freigabe hinaus.';
        }
        $bericht->allgemein[] = $e->letzterLauf === null
            ? 'Ohne --letzter-lauf kennt Fundus keine bisherigen Lastschriften: Jedes Mandat würde als „noch nie genutzt“ (Erstlastschrift) behandelt. Bitte das Datum des letzten Laufs im Altsystem angeben.'
            : 'Mandate mit Unterschrift vor dem '.CarbonImmutable::parse($e->letzterLauf)->format('d.m.Y').' (und Eintritt davor) gelten als bereits genutzt (Folgelastschrift), alle anderen als Erstlastschrift.';
    }

    private static function fehlertext(\Throwable $fehler): string
    {
        if ($fehler instanceof QueryException) {
            $text = (string) ($fehler->errorInfo[2] ?? $fehler->getMessage());

            return trim(explode("\n", $text)[0]);
        }

        return $fehler->getMessage();
    }
}
