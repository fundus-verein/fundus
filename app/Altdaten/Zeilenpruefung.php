<?php

declare(strict_types=1);

namespace App\Altdaten;

use App\Kassenbuch\Geldkonten;
use App\Partner\Partnertyp;
use Carbon\CarbonImmutable;

/**
 * Macht aus einer Exportzeile einen Altsatz und sammelt dabei alles Unklare als Meldungen
 * (Fachkonzept 6.5, Feldzuordnung). Keine Datenbank, nur Regeln aus Bereinigung.
 *
 * Grundsatz (18.11.2026): Unklares melden, nicht raten. Die wenigen Stellen, an denen
 * trotzdem ein Wert abgeleitet wird (Zahlweise aus dem Mandat, Kontoinhaber = Mitglied), melden das
 * als „klaerung“, damit die Prüfliste sie zeigt.
 */
final class Zeilenpruefung
{
    /**
     * Werte von „Zahlmerkmal“ → Zahlweise der Beitragsvereinbarung. Bekannt ist nur „Abwicklung über
     * Konto“ (Musterexport); die übrigen sind Vermutungen und werden vor dem Echtlauf mit dem echten
     * Export abgeglichen (Wertetabelle, 6.5). Schlüssel in der Vergleichsform von Bereinigung::vergleichsform().
     *
     * @var array<string, string>
     */
    public const array ZAHLMERKMALE = [
        'abwicklungueberkonto' => 'lastschrift',
        'lastschrift' => 'lastschrift', 'bankeinzug' => 'lastschrift', 'einzug' => 'lastschrift', 'sepa' => 'lastschrift',
        'ueberweisung' => 'ueberweisung', 'dauerauftrag' => 'ueberweisung', 'selbstzahler' => 'ueberweisung', 'rechnung' => 'ueberweisung',
        'bar' => 'bar', 'barzahler' => 'bar', 'barzahlung' => 'bar', 'kasse' => 'bar',
        'beitragsfrei' => 'befreit', 'nichtzahler' => 'befreit', 'frei' => 'befreit', 'befreit' => 'befreit', 'ehrenmitglied' => 'befreit', 'keinbeitrag' => 'befreit',
    ];

    /** @var array<string, string> */
    private array $zahlmerkmale;

    private CarbonImmutable $heute;

    /**
     * @param  bool  $austrittIstLetzterTag  true: „Austritt“ ist der letzte Tag der Mitgliedschaft (31.12.),
     *                                       false: der erste Tag danach. Das Fachkonzept lässt es offen (6.5, O11).
     * @param  array<string, string>  $zahlmerkmale  zusätzliche oder abweichende Zuordnungen: alter Wert → Zahlweise
     * @param  array<string, string>  $laender  Länder-Schreibweisen aus dem Vereinsparameter „altdaten.laender“ (Bereinigung::schreibweisen)
     * @param  string  $eintrittErsatz  Eintritt (JJJJ-MM-TT) für Zeilen ohne Eintrittsdatum, Vereinsparameter „altdaten.eintritt_ersatz“
     */
    public function __construct(
        private readonly bool $austrittIstLetzterTag = true,
        array $zahlmerkmale = [],
        ?CarbonImmutable $heute = null,
        private readonly array $laender = [],
        private readonly string $eintrittErsatz = '2025-01-01',
    ) {
        $this->heute = $heute ?? CarbonImmutable::today();
        $this->zahlmerkmale = self::ZAHLMERKMALE;
        foreach ($zahlmerkmale as $alt => $weise) {
            $this->zahlmerkmale[Bereinigung::vergleichsform($alt)] = $weise;
        }
    }

    /**
     * @param  array<string, mixed>  $roh  Zellen unter ihren Spaltennamen (siehe Exportleser::SPALTEN)
     */
    public function pruefen(array $roh, int $zeile): Altsatz
    {
        $satz = new Altsatz($zeile);

        $this->nummer($satz, $roh);
        $this->name($satz, $roh);
        $this->daten($satz, $roh);
        $this->anschrift($satz, $roh);
        $this->emails($satz, $roh);
        $this->bank($satz, $roh);
        $this->beitrag($satz, $roh);

        // „Hinweis“ wird Notiz am Partner (Fachkonzept 6.5, 20.11.2026). Was darin eigentlich Struktur ist
        // („verstorben“, „nur Brief“), wird danach in Fundus nachgetragen; darum steht jede Zeile im Protokoll.
        // Der Text selbst nicht: Das Protokoll wird geteilt, und Freitexte können alles enthalten.
        $satz->hinweis = Bereinigung::freitext($roh['hinweis'] ?? null);
        if ($satz->hinweis !== null) {
            $satz->melden(Meldung::hinweis('hinweis_als_notiz', 'Hinweis aus dem Altsystem als Notiz am Partner übernommen; bitte durchsehen (z. B. verstorben, nur Brief, zahlt für …)'));
        }
        $satz->lieferantenNr = Bereinigung::text($roh['lieferantennr'] ?? null);

        return $satz;
    }

    /** @param  array<string, mixed>  $roh */
    private function nummer(Altsatz $satz, array $roh): void
    {
        $nummer = Bereinigung::text($roh['persnr'] ?? null);
        if ($nummer === null || preg_match('/^\d{1,15}$/', $nummer) !== 1 || (int) $nummer < 1) {
            $satz->melden(Meldung::fehler('nummer', 'PersNr fehlt oder ist keine positive ganze Zahl'.($nummer !== null ? " („{$nummer}“)" : '')));

            return;
        }
        $satz->nummer = (int) $nummer;
    }

    /** @param  array<string, mixed>  $roh */
    private function name(Altsatz $satz, array $roh): void
    {
        $name = Bereinigung::text($roh['name'] ?? null);
        $vorname = Bereinigung::text($roh['vorname'] ?? null);
        $satz->titel = Bereinigung::text($roh['titel'] ?? null);
        if ($name === null) {
            $satz->melden(Meldung::fehler('name', $vorname === null ? 'Name und Vorname fehlen' : 'Name (Nachname) fehlt'));
            $satz->name = '';

            return;
        }
        $satz->name = $name;
        $anrede = Bereinigung::text($roh['briefanrede'] ?? null);

        // Familien- und Paareinträge („Sehr geehrte Familie Muster“, Vorname „Renate & Wolf“): eine Mitgliedschaft
        // mit dem Vornamen 1:1, „Familie“ bleibt nur die Briefanrede (Fachkonzept 21.1 Nr. 54, 19.11.2026). Eine
        // Familienmitgliedschaft gibt die Satzung des Beispielvereins (noch) nicht her.
        if (Bereinigung::nenntMehrerePersonen(trim($vorname.' '.$name)) || ($anrede !== null && Bereinigung::nenntFamilie($anrede))) {
            $this->familieneintrag($satz, $vorname, $name, $anrede);

            return;
        }

        if ($vorname === null) {
            $satz->typ = 'organisation';
            $satz->titel = null;
            if (! Bereinigung::istOrganisation($name)) {
                $satz->melden(Meldung::klaerung('organisation_vermutet', "Kein Vorname und keine Rechtsform in „{$name}“: als Organisation übernommen, bitte prüfen (Einzelperson mit fehlendem Vorname?)"));
            }
        } else {
            $satz->vorname = $vorname;
            if (Bereinigung::istOrganisation($name)) {
                $satz->melden(Meldung::klaerung('person_mit_firmenname', "„{$vorname} {$name}“ sieht nach einer Organisation aus, wurde aber als Person übernommen"));
            }
        }

        if ($satz->typ === 'organisation' || $anrede === null) {
            return;
        }
        $satz->anrede = Bereinigung::anrede($anrede);
        if ($satz->anrede === null) {
            // Neutrale Anrede statt einer leeren (19.11.2026): Briefe beginnen dann mit „Guten Tag …“
            $satz->anrede = 'Person';
            $satz->melden(Meldung::hinweis('anrede_unklar', "Aus der Briefanrede „{$anrede}“ lässt sich Frau oder Herr nicht ableiten: Anrede „Person“ eingetragen"));
        }
        // Stimmt sie mit der Standardanrede überein, bleibt das Feld leer (keine Doppelpflege)
        $satz->briefanrede = Bereinigung::briefanredeIstStandard($anrede, $satz->anrede, $satz->titel, (string) $satz->vorname, $name) ? null : $anrede;
    }

    /**
     * Familien- oder Paareintrag als eine Mitgliedschaft übernehmen (21.1 Nr. 54). Der Vorname kommt 1:1 aus dem
     * Altsystem, auch wenn er mehrere Personen nennt („Renate & Wolf“): Fundus teilt ihn nicht auf und bereinigt ihn
     * nicht, eine zweite Mitgliedschaft entsteht nicht (19.11.2026). Ohne Vorname wird nicht geraten.
     */
    private function familieneintrag(Altsatz $satz, ?string $vorname, string $name, ?string $anrede): void
    {
        $nachname = Bereinigung::ohneFamilienwort($name);
        if ($vorname === null || $nachname === '') {
            // Ohne Vorname steht nicht in der Zeile, welche Person gemeint ist. Statt die Zeile abzulehnen, wird sie
            // als Familie mit dem Namen übernommen (Partnertyp Familie, 5.4.1) und kommt als Hinweis ins Protokoll;
            // die Person wird in Fundus nachgetragen (19.11.2026, Fachkonzept 6.5)
            $satz->typ = 'familie';
            $satz->titel = null;
            $satz->vorname = null;
            $satz->name = $name;
            $satz->anrede = null;
            $standard = 'Sehr geehrte Familie '.Partnertyp::familiennachname($name);
            $satz->briefanrede = $anrede !== null && Bereinigung::vergleichsform($anrede) !== Bereinigung::vergleichsform($standard) ? $anrede : null;
            $satz->melden(Meldung::hinweis('familie_ohne_vorname', 'Familieneintrag „'.trim($vorname.' '.$name).'“ ohne Vorname: als Familie übernommen (eine Mitgliedschaft, eine Stimme); welche Person Mitglied ist, bitte in Fundus nachtragen'));

            return;
        }
        // Vorname 1:1, nur „Familie“, „Fam.“, „Eheleute“ vor dem Nachnamen fallen weg (das ist kein Name)
        $satz->vorname = $vorname;
        $satz->name = $nachname;
        // „Sehr geehrte Familie …“ oder die Paaranrede bleibt als abweichende Briefanrede; Frau oder Herr lässt sich
        // daraus nicht ableiten, das ist hier aber kein Klärungsfall
        $satz->anrede = $anrede !== null && ! Bereinigung::nenntFamilie($anrede) ? Bereinigung::anrede($anrede) : null;
        $satz->briefanrede = Bereinigung::briefanredeIstStandard($anrede, $satz->anrede, $satz->titel, $satz->vorname, $satz->name) ? null : $anrede;
        $satz->melden(Meldung::hinweis('familie', "Familieneintrag: „{$satz->anzeigename()}“ als eine Mitgliedschaft übernommen, Vorname unverändert".($anrede !== null ? ', die Briefanrede bleibt' : '')));
    }

    /** @param  array<string, mixed>  $roh */
    private function daten(Altsatz $satz, array $roh): void
    {
        $eintritt = Bereinigung::datum($roh['eintritt'] ?? null);
        if ($eintritt['wert'] === null) {
            // Ohne Eintritt lässt sich keine Mitgliedschaft anlegen. Statt die Zeile abzulehnen, gilt der Ersatz aus dem
            // Vereinsparameter (19.11.2026); die Zeile kommt auf die Prüfliste, das Datum wird in Fundus berichtigt
            $satz->eintritt = $this->eintrittErsatz;
            $grund = $eintritt['meldung'] !== null ? 'Eintritt: '.$eintritt['meldung'] : 'Eintritt fehlt';
            $satz->melden(Meldung::klaerung('eintritt_ersatz', "{$grund}; {$this->anzeige($this->eintrittErsatz)} eingetragen (Vereinsparameter „altdaten.eintritt_ersatz“), bitte in Fundus berichtigen"));
        } else {
            $satz->eintritt = $eintritt['wert'];
            if ($eintritt['wert'] < '1950-01-01' || $eintritt['wert'] > $this->heute->addYear()->toDateString()) {
                $satz->melden(Meldung::klaerung('eintritt_unplausibel', "Eintritt {$this->anzeige($eintritt['wert'])} ist ungewöhnlich (vor 1950 oder mehr als ein Jahr in der Zukunft)"));
            }
        }

        // „Kündigung“ ist mal der Eingang, mal der Tag der Erfassung (20.11.2026). Was nicht als Eingang
        // taugt, geht nicht verloren, sondern wird Notiz am Partner (unten und in kuendigungAlsNotiz)
        $kuendigung = Bereinigung::datum($roh['kuendigung'] ?? null);
        if ($kuendigung['meldung'] !== null) {
            $satz->kuendigungAlsNotiz = 'Kündigung laut Altsystem: „'.Bereinigung::text($roh['kuendigung']).'“ (kein lesbares Datum)';
            $satz->melden(Meldung::klaerung('kuendigung_unlesbar', 'Kündigung: '.$kuendigung['meldung'].'; als Notiz am Partner übernommen'));
        }
        $satz->kuendigung = $kuendigung['wert'];

        $austritt = Bereinigung::datum($roh['austritt'] ?? null);
        if ($austritt['meldung'] !== null) {
            $satz->melden(Meldung::fehler('austritt', 'Austritt: '.$austritt['meldung'].' (ein ignorierter Austritt würde einen Ehemaligen zum aktiven Mitglied machen)'));
        } elseif ($austritt['wert'] !== null) {
            $letzter = $austritt['wert'];
            $satz->austritt = $letzter;
            $satz->beendetAb = $this->austrittIstLetzterTag ? CarbonImmutable::parse($letzter)->addDay()->toDateString() : $letzter;
            if ($satz->eintritt !== null && $satz->beendetAb <= $satz->eintritt) {
                $satz->melden(Meldung::fehler('austritt_vor_eintritt', "Austritt {$this->anzeige($letzter)} liegt nicht nach dem Eintritt {$this->anzeige($satz->eintritt)}"));
            }
        }

        if ($satz->kuendigung !== null && $satz->beendetAb !== null && $satz->kuendigung >= $satz->beendetAb) {
            // Vermutlich der Tag der Erfassung: nicht als Eingang (eine Kündigung wirkt frühestens ab Eingang), aber als Notiz
            $satz->kuendigungAlsNotiz = "Kündigungsdatum laut Altsystem: {$this->anzeige($satz->kuendigung)}. Es liegt nicht vor dem Austritt am {$this->anzeige((string) $satz->austritt)} und ist darum vermutlich der Tag der Erfassung; der Beendigungsgrund bleibt „unbekannt (Übernahme)“.";
            $satz->melden(Meldung::klaerung('kuendigung_nach_austritt', "Kündigung vom {$this->anzeige($satz->kuendigung)} liegt nicht vor dem Austritt: als Notiz am Partner übernommen, der Grund bleibt „unbekannt“"));
            $satz->kuendigung = null;
        }
        if ($satz->kuendigung !== null && $satz->beendetAb === null) {
            $satz->melden(Meldung::klaerung('kuendigung_ohne_austritt', 'Kündigung ohne Austritt: Fundus schlägt den Austritt nach der Kündigungsfrist vor'));
        }
        if ($satz->beendetAb !== null && $satz->kuendigung === null) {
            $satz->melden(Meldung::klaerung('austritt_ohne_kuendigung', 'Austritt ohne Kündigung: Beendigungsgrund „unbekannt (Übernahme)“; Tod oder Ausschluss bitte nachtragen'));
        }
    }

    /** @param  array<string, mixed>  $roh */
    private function anschrift(Altsatz $satz, array $roh): void
    {
        $land = Bereinigung::land(Bereinigung::text($roh['land'] ?? null), $this->laender);
        $plzRoh = Bereinigung::text($roh['plz'] ?? null);
        $ort = Bereinigung::text($roh['ort'] ?? null);
        $strasse = Bereinigung::text($roh['strasse'] ?? null);
        $hausnr = Bereinigung::text($roh['hausnr'] ?? null);
        $kombi = Bereinigung::text($roh['strassehausnr'] ?? null);

        if ($plzRoh === null && $ort === null && $strasse === null && $kombi === null) {
            $satz->melden(Meldung::hinweis('anschrift_fehlt', 'Keine Anschrift im Altsystem: ohne Anschrift übernommen'));

            return;
        }
        if ($land['wert'] === null) {
            $satz->melden(Meldung::klaerung('land_unbekannt', $land['meldung'].'; Anschrift nicht übernommen'));

            return;
        }
        if ($land['meldung'] !== null) {
            $satz->melden(Meldung::hinweis('land', $land['meldung']));
        }
        if ($ort === null) {
            $satz->melden(Meldung::klaerung('ort_fehlt', 'Ort fehlt; Anschrift nicht übernommen'));

            return;
        }
        $plz = Bereinigung::plz($plzRoh, $land['wert']);
        if ($plz['wert'] === null) {
            $satz->melden(Meldung::klaerung('plz', $plz['meldung'].'; Anschrift nicht übernommen'));

            return;
        }
        if ($plz['meldung'] !== null) {
            $satz->melden(Meldung::hinweis('plz_aufgefuellt', $plz['meldung']));
        }

        $str = Bereinigung::strasse($strasse, $hausnr, $kombi);
        foreach ($str['meldungen'] as $text) {
            $satz->melden(Meldung::klaerung('strasse', $text));
        }
        // Straße ohne Hausnummer: Die Anschrift wird trotzdem übernommen (19.11.2026), eigener Prüfgrund
        if ($str['strasse'] !== null && $str['hausnummer'] === null && preg_match('/^postfach\b/iu', $str['strasse']) !== 1) {
            $satz->melden(Meldung::klaerung('hausnummer_fehlt', "Keine Hausnummer in „{$str['strasse']}“: Anschrift ohne Hausnummer übernommen, bitte in Fundus ergänzen"));
        }
        $satz->anschrift = ['strasse' => $str['strasse'], 'hausnummer' => $str['hausnummer'], 'plz' => $plz['wert'], 'ort' => $ort, 'land' => $land['wert']];
    }

    /** @param  array<string, mixed>  $roh */
    private function emails(Altsatz $satz, array $roh): void
    {
        $e = Bereinigung::emails(Bereinigung::text($roh['email'] ?? null));
        $satz->emails = $e['gueltig'];
        foreach ($e['ungueltig'] as $schlecht) {
            $satz->melden(Meldung::klaerung('email_ungueltig', "E-Mail „{$schlecht}“ ist formal ungültig und wird nicht übernommen"));
        }
        if (count($e['gueltig']) > 1) {
            $satz->melden(Meldung::hinweis('email_mehrere', count($e['gueltig']).' E-Mail-Adressen getrennt angelegt'));
        }
    }

    /** @param  array<string, mixed>  $roh */
    private function bank(Altsatz $satz, array $roh): void
    {
        $iban = Bereinigung::text($roh['iban'] ?? null);
        $bic = Bereinigung::text($roh['bic'] ?? null);
        $satz->kontoinhaber = Bereinigung::text($roh['kontoinhaber'] ?? null);
        $satz->mandatsreferenz = Bereinigung::text($roh['mandatsref'] ?? null);
        $satz->zahlmerkmal = Bereinigung::text($roh['zahlmerkmal'] ?? null);

        $mandatsdatum = Bereinigung::datum($roh['mandatsdat'] ?? null);
        if ($mandatsdatum['meldung'] !== null) {
            $satz->melden(Meldung::klaerung('mandatsdatum', 'Mandatsdatum: '.$mandatsdatum['meldung']));
        }
        $satz->mandatsdatum = $mandatsdatum['wert'];

        if ($iban !== null) {
            $iban = Geldkonten::ibanOhneLeerzeichen($iban);
            if (Geldkonten::ibanGueltig($iban)) {
                $satz->iban = $iban;
            } else {
                // Gekürzt: Die Prüfliste ist eine Datei außerhalb der Datenbank (Sicherheitsprüfung 19.11.2026, M5)
                $gekuerzt = mb_substr($iban, 0, 4).' … '.mb_substr($iban, -4);
                $satz->melden(Meldung::klaerung('iban_ungueltig', "IBAN „{$gekuerzt}“ besteht die Prüfziffernkontrolle nicht; keine Bankverbindung und kein Mandat angelegt"));
            }
        }
        if ($bic !== null) {
            $bic = strtoupper((string) preg_replace('/\s+/', '', $bic));
            if (preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic) === 1) {
                $satz->bic = $bic;
            } else {
                $satz->melden(Meldung::hinweis('bic', "BIC „{$bic}“ hat nicht das richtige Format und wird weggelassen (die BIC ist nicht mehr nötig)"));
            }
        }

        if ($satz->iban !== null && $satz->kontoinhaber === null) {
            $satz->melden(Meldung::klaerung('kontoinhaber_fehlt', 'Kontoinhaber fehlt: das Mitglied selbst wird als Inhaber angenommen'));
        }
        if ($satz->mandatsreferenz !== null && $satz->mandatsdatum === null && $mandatsdatum['meldung'] === null) {
            $satz->melden(Meldung::klaerung('mandatsdatum_fehlt', 'Mandatsreferenz ohne Mandatsdatum: der Eintritt wird als Unterschriftsdatum eingetragen, bitte mit dem Mandat vergleichen'));
        }

        $this->zahlweise($satz);
    }

    private function zahlweise(Altsatz $satz): void
    {
        $hatMandat = $satz->iban !== null && $satz->mandatsreferenz !== null;
        if ($satz->zahlmerkmal !== null) {
            $satz->zahlweise = $this->zahlmerkmale[Bereinigung::vergleichsform($satz->zahlmerkmal)] ?? null;
            if (Bereinigung::vergleichsform($satz->zahlmerkmal) === 'nichtzahler') {
                // 18.11.2026: „Nichtzahler“ wird als beitragsfrei geführt; nur ein Hinweis im Bericht
                $satz->melden(Meldung::hinweis('zahlmerkmal_nichtzahler', 'Zahlmerkmal „'.$satz->zahlmerkmal.'“ als beitragsfrei übernommen'));
            }
            if ($satz->zahlweise === null) {
                $satz->melden(Meldung::klaerung('zahlmerkmal_unbekannt', "Zahlmerkmal „{$satz->zahlmerkmal}“ ist in der Wertetabelle nicht enthalten (Zuordnung mit --zahlmerkmal=\"{$satz->zahlmerkmal}=…\")"));
            }
        } else {
            $satz->melden(Meldung::klaerung('zahlmerkmal_fehlt', 'Zahlmerkmal fehlt'));
        }
        // Ohne verwertbares Zahlmerkmal bleibt nur das Mandat als Anhaltspunkt: Das wird gemeldet, nicht still entschieden
        if ($satz->zahlweise === null) {
            $satz->zahlweise = $hatMandat ? 'lastschrift' : 'ueberweisung';
            // Ohne Mandat und IBAN ist Überweisung die sichere Annahme (18.11.2026): nur ein Hinweis, Lastschrift bleibt Klärung
            $satz->melden(new Meldung($hatMandat ? Meldung::KLAERUNG : Meldung::HINWEIS, 'zahlweise_abgeleitet', 'Zahlweise "'.($hatMandat ? 'Lastschrift' : 'Überweisung').'" aus '.($hatMandat ? 'IBAN und Mandatsreferenz' : 'dem Fehlen von Mandat und IBAN').' abgeleitet'));
        }
        // Mit IBAN, aber ohne Mandatsreferenz ergänzt die Übernahme das Mandat mit neuer Referenz (Meldung mandat_ergaenzt, 21.11.2026)
        if ($satz->zahlweise === 'lastschrift' && $satz->iban === null) {
            $satz->melden(Meldung::klaerung('lastschrift_ohne_mandat', 'Zahlweise Lastschrift ohne gültige IBAN: ohne Mandat übernommen, das Mandat bitte in Fundus nachholen (bis dahin Klärungsfall im Beitragslauf)'));
        }
        if ($satz->zahlweise !== 'lastschrift' && $hatMandat) {
            $satz->melden(Meldung::klaerung('mandat_ohne_lastschrift', 'Mandatsreferenz und IBAN vorhanden, aber die Zahlweise ist keine Lastschrift: Mandat wird trotzdem übernommen'));
        }
    }

    /** @param  array<string, mixed>  $roh */
    private function beitrag(Altsatz $satz, array $roh): void
    {
        $b = Bereinigung::betraege($roh['betraege'] ?? null);
        foreach ($b['rest'] as $teil) {
            $satz->melden(Meldung::klaerung('betrag_unlesbar', "Betrag „{$teil}“ ist keine Zahl"));
        }
        $verschieden = array_values(array_unique($b['betraege']));
        if (count($verschieden) === 1) {
            $satz->betrag = $verschieden[0];
        } elseif (count($verschieden) > 1) {
            $satz->melden(Meldung::klaerung('betrag_mehrfach', 'Mehrere verschiedene Beträge ('.implode('; ', $verschieden).'): keine Beitragsvereinbarung angelegt, die Zuordnung ist unklar'));
        } elseif ($b['rest'] === [] && $satz->zahlweise !== 'befreit') {
            $satz->melden(Meldung::klaerung('betrag_fehlt', 'Kein Beitrag im Altsystem'));
        }
    }

    private function anzeige(string $iso): string
    {
        return CarbonImmutable::parse($iso)->format('d.m.Y');
    }
}
