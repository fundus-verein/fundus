<?php

declare(strict_types=1);

namespace App\Mitglieder;

use App\Beitraege\NachAustritt;
use App\Lastschrift\Kontoaenderungen;
use App\Lastschrift\Mandate;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerauskunft;
use App\Partner\Partnertyp;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lebenszyklus einer Mitgliedschaft (Fachkonzept 6.2): aufnehmen, ruhen lassen, kündigen …
 *
 * Jeder Schritt ist ein Statuswechsel ab einem Datum, also eine Fortschreibung der Zeitreihe
 * mitgliedschaft_status. Gibt es schon einen späteren Status (z. B. eine Kündigung zum 01.01.
 * ist erfasst, und ab 01.03. soll die Mitgliedschaft ruhen), bleibt der spätere erhalten: Der neue
 * Status gilt bis dahin (Folgezustaende::Erhalten).
 *
 * Erlaubte Wechsel (geprüft am Tag, ab dem der neue Status gilt):
 *
 *   beantragt → aktiv (annehmen), abgelehnt (ablehnen), beendet (Tod)
 *   aktiv     → ruhend, beendet (Kündigung, Tod, Streichung, Ausschluss)
 *   ruhend    → aktiv, beendet (Kündigung, Tod, Streichung, Ausschluss)
 *
 * Abgelehnt und beendet sind endgültig; ein Wiedereintritt ist eine neue Mitgliedschaft am
 * selben Partner. Dass ein Partner nicht zwei laufende Mitgliedschaften zugleich hat, prüft die
 * Datenbank (Trigger pruefe_eine_mitgliedschaft_je_partner).
 *
 * Rechte prüft die Oberfläche (Recht „Mitglieder ändern“), wie bei den Partnern.
 */
final class Mitgliederverwaltung
{
    /** Anfang des Widerrufsgrunds, wenn ein Mandat mit der Beendigung widerrufen wird; daran erkennt die Rücknahme ihn wieder */
    public const string GRUND_BEENDET = 'Mitgliedschaft beendet';

    public function __construct(
        private readonly Mitgliedsarten $arten,
        private readonly Kuendigungsrechner $rechner,
        private readonly Vereinsparameter $parameter,
        private readonly Partnerauskunft $partner,
    ) {}

    /**
     * Neue Mitgliedschaft anlegen.
     *
     * @param  bool  $nurBeantragt  true: Status „beantragt“ ab $ab, angenommen wird später mit annehmen().
     *                              false: direkt „aktiv“ ab $ab (Aufnahmedatum = Beginn der Gültigkeit).
     * @param  int|null  $mitgliedsnummer  nur beim Import (bisherige Nummer behalten, 6.5), sonst vergibt die Datenbank sie
     * @return int die ID der neuen Mitgliedschaft
     */
    public function aufnehmen(
        int $partnerId,
        string $ab,
        int $mitgliedsartId,
        bool $nurBeantragt = false,
        ?int $mitgliedsnummer = null,
        ?string $bezug = null,
        Quelle $quelle = Quelle::Verwaltung,
        ?string $kommentar = null,
    ): int {
        $anker = $this->partner->partner($partnerId) ?? throw new MitgliedschaftNichtMoeglich("Partner {$partnerId} gibt es nicht.");
        $this->artPasst($mitgliedsartId, Partnertyp::from($anker->typ), $ab);
        // Beim Import bleiben Altmitglieder, wie sie sind (6.5); sonst gilt das Mindestalter (I70)
        if ($quelle !== Quelle::Import) {
            $this->mindestalterPruefen($partnerId, Partnertyp::from($anker->typ), $ab);
        }

        $art = $quelle === Quelle::Import ? Aenderungsart::Import : Aenderungsart::Ersterfassung;

        return $this->vorgang($art, $nurBeantragt ? 'Aufnahmeantrag erfassen' : 'Mitglied aufnehmen', $kommentar, function () use ($partnerId, $ab, $mitgliedsartId, $nurBeantragt, $mitgliedsnummer, $bezug): int {
            if ($mitgliedsnummer === null) {
                $zeile = DB::selectOne('insert into mitgliedschaft (partner_id) values (?) returning id', [$partnerId]);
            } else {
                $zeile = DB::selectOne('insert into mitgliedschaft (partner_id, mitgliedsnummer) values (?, ?) returning id', [$partnerId, $mitgliedsnummer]);
                // Neue Nummern beginnen oberhalb der höchsten übernommenen (6.5)
                DB::select("select setval('mitgliedsnummer_seq', greatest((select max(mitgliedsnummer) from mitgliedschaft), (select last_value from mitgliedsnummer_seq)))");
            }
            $id = (int) $zeile->id;

            $this->status($id)->fortschreiben($ab, $this->statuswerte($nurBeantragt ? Status::Beantragt : Status::Aktiv, bezug: $bezug));
            $this->zuordnung($id)->fortschreiben($ab, ['mitgliedsart_id' => $mitgliedsartId]);

            return $id;
        }, $quelle);
    }

    /** Aufnahmeantrag annehmen: aktiv ab $ab (= Aufnahmedatum). */
    public function annehmen(int $mitgliedschaftId, string $ab, ?string $kommentar = null): void
    {
        $this->mindestalterPruefen((int) $this->anker($mitgliedschaftId)->partner_id, $this->typ($mitgliedschaftId), $ab);
        $this->wechseln($mitgliedschaftId, $ab, [Status::Beantragt], $this->statuswerte(Status::Aktiv), 'Aufnahmeantrag annehmen', $kommentar);
    }

    /** Aufnahmeantrag ablehnen. Eine Begründung ist gesetzlich nicht nötig (6.2), kann aber in $bezug stehen. */
    public function ablehnen(int $mitgliedschaftId, string $ab, ?string $bezug = null, ?string $kommentar = null): void
    {
        DB::transaction(function () use ($mitgliedschaftId, $ab, $bezug, $kommentar): void {
            $this->wechseln($mitgliedschaftId, $ab, [Status::Beantragt], $this->statuswerte(Status::Abgelehnt, bezug: $bezug), 'Aufnahmeantrag ablehnen', $kommentar);
            // Ein Mandat aus dem Online-Antrag, das noch auf die Kasse wartet, hat sich damit erledigt (8.2)
            app(Kontoaenderungen::class)->aufnahmeAbgelehnt($mitgliedschaftId);
        });
    }

    /** Ruhen lassen (z. B. Auslandsaufenthalt). */
    public function ruhenLassen(int $mitgliedschaftId, string $ab, ?string $bezug = null, ?string $kommentar = null): void
    {
        $this->wechseln($mitgliedschaftId, $ab, [Status::Aktiv], $this->statuswerte(Status::Ruhend, bezug: $bezug), 'Mitgliedschaft ruhen lassen', $kommentar);
    }

    /** Ruhende Mitgliedschaft wieder aufleben lassen. */
    public function reaktivieren(int $mitgliedschaftId, string $ab, ?string $kommentar = null): void
    {
        $this->wechseln($mitgliedschaftId, $ab, [Status::Ruhend], $this->statuswerte(Status::Aktiv), 'Mitgliedschaft wieder aktiv', $kommentar);
    }

    /**
     * Kündigung erfassen, am Tag des Eingangs. Eingang und Wirksamkeit werden getrennt gespeichert.
     *
     * @param  string|null  $beendetAb  erster Tag ohne Mitgliedschaft; null = Vorschlag aus Frist und Termin.
     *                                  Ein früheres Datum als der Vorschlag braucht einen Kommentar.
     */
    public function kuendigen(int $mitgliedschaftId, string $eingangAm, ?string $beendetAb = null, ?string $bezug = null, ?string $kommentar = null, bool $folgenErledigen = false): string
    {
        $vorschlag = $this->rechner->beendetAb($eingangAm);
        $beendetAb ??= $vorschlag;
        // Austritt zum Ende des Geschäftsjahres, in dem die Kündigung einging, geht immer, auch wenn die Satzungsfrist
        // dafür nicht mehr reicht (9.12.2026: Kündigungen nach dem Lastschrifteinzug „ohne Rückfrage oder
        // Blockade“). Statt eines Pflichtkommentars hält Fundus das im Änderungsprotokoll selbst fest (Fachkonzept 6.2).
        if ($beendetAb < $vorschlag && $beendetAb === $this->rechner->geschaeftsjahresende($eingangAm)) {
            $kommentar = self::trotzFrist($kommentar, $vorschlag);
        }
        if ($beendetAb < $vorschlag && blank($kommentar)) {
            throw new MitgliedschaftNichtMoeglich(sprintf(
                'Laut Satzung wirkt die Kündigung erst ab %s. Ein früheres Austrittsdatum braucht einen Kommentar (z. B. Beschluss des Vorstands).',
                Anzeige::datum($vorschlag),
            ));
        }
        if ($beendetAb < $eingangAm) {
            throw new MitgliedschaftNichtMoeglich('Eine Kündigung wirkt frühestens ab dem Tag ihres Eingangs.');
        }

        $this->beenden(
            $mitgliedschaftId, $beendetAb, [Status::Aktiv, Status::Ruhend],
            $this->statuswerte(Status::Beendet, Beendigungsgrund::Kuendigung, $eingangAm, $bezug),
            'Kündigung erfassen', $kommentar, $folgenErledigen ? 'Kündigung zum '.Anzeige::datum(self::vortag($beendetAb)) : null,
        );

        return $beendetAb;
    }

    /**
     * Schnellaktion „Kündigen zum GJ-Ende“: Kündigung mit Eingang am Stichtag, Austritt zum Ende des
     * laufenden Geschäftsjahres (17.11.2026).
     *
     * Reicht die Kündigungsfrist laut Satzung dafür nicht mehr, gilt der Austritt trotzdem zum Ende des
     * laufenden Geschäftsjahres; kuendigen() vermerkt das im Kommentar des Vorgangs (9.12.2026).
     *
     * @return string erster Tag ohne Mitgliedschaft
     */
    public function kuendigenZumGeschaeftsjahresende(int $mitgliedschaftId, string $eingangAm, ?string $bezug = null, ?string $kommentar = null, bool $folgenErledigen = false): string
    {
        return $this->kuendigen($mitgliedschaftId, $eingangAm, $this->rechner->geschaeftsjahresende($eingangAm), $bezug, $kommentar, $folgenErledigen);
    }

    /**
     * Austritt aus der Übernahme: Im Altsystem steht ein Austrittsdatum ohne Kündigung (6.5). Der
     * Grund bleibt „unbekannt (Übernahme)“, bis jemand Tod oder Ausschluss nachträgt.
     *
     * @param  string  $beendetAb  erster Tag ohne Mitgliedschaft
     */
    public function beendenOhneGrund(int $mitgliedschaftId, string $beendetAb, ?string $bezug = null, ?string $kommentar = null): void
    {
        $this->wechseln(
            $mitgliedschaftId, $beendetAb, [Status::Aktiv, Status::Ruhend],
            $this->statuswerte(Status::Beendet, Beendigungsgrund::Unbekannt, bezug: $bezug),
            'Austritt aus der Übernahme erfassen', $kommentar,
        );
    }

    /**
     * Doppelte Mitgliedschaft beim Zusammenführen beenden (Fachkonzept 6.4, 26.11.2026): Die Person bleibt mit
     * der Mitgliedschaft des führenden Eintrags Mitglied. Beitragsvereinbarungen enden, Beitragsmandate werden widerrufen
     * (NachAustritt), wie bei jedem Ende; der Grund zählt aber nicht als Austritt.
     *
     * @param  string  $ab  erster Tag ohne diese Mitgliedschaft
     */
    public function beendenWegenZusammenfuehrung(int $mitgliedschaftId, string $ab, string $bezug, string $kommentar): void
    {
        $this->beenden(
            $mitgliedschaftId, $ab, [Status::Beantragt, Status::Aktiv, Status::Ruhend],
            $this->statuswerte(Status::Beendet, Beendigungsgrund::Zusammenfuehrung, bezug: $bezug),
            'Doppelte Mitgliedschaft beenden (Zusammenführung)', $kommentar, 'Zusammenführung ab '.Anzeige::datum($ab),
        );
    }

    /** Tod: beendet ab dem Tag nach dem Sterbedatum. */
    public function verstorben(int $mitgliedschaftId, string $sterbedatum, ?string $bezug = null, ?string $kommentar = null, bool $folgenErledigen = false): void
    {
        $ab = CarbonImmutable::parse($sterbedatum)->addDay()->toDateString();
        $this->beenden(
            $mitgliedschaftId, $ab, [Status::Beantragt, Status::Aktiv, Status::Ruhend],
            $this->statuswerte(Status::Beendet, Beendigungsgrund::Tod, bezug: $bezug),
            'Tod eines Mitglieds erfassen', $kommentar, $folgenErledigen ? 'Tod am '.Anzeige::datum($sterbedatum) : null,
        );
    }

    /** Streichung aus der Mitgliederliste, nur wenn die Satzung sie vorsieht (Vereinsparameter). */
    public function streichen(int $mitgliedschaftId, string $ab, string $bezug, ?string $kommentar = null, bool $folgenErledigen = false): void
    {
        if ($this->parameter->wert('mitgliedschaft.streichung_erlaubt', $ab) !== true) {
            throw new MitgliedschaftNichtMoeglich('Die Satzung sieht keine Streichung vor (Vereinsparameter „Streichung aus der Mitgliederliste“).');
        }
        if (blank($bezug)) {
            throw new MitgliedschaftNichtMoeglich('Bei einer Streichung muss der Bezug angegeben werden, z. B. die Mahnung.');
        }
        $this->beenden(
            $mitgliedschaftId, $ab, [Status::Aktiv, Status::Ruhend],
            $this->statuswerte(Status::Beendet, Beendigungsgrund::Streichung, bezug: $bezug),
            'Mitglied streichen', $kommentar, $folgenErledigen ? 'Streichung ab '.Anzeige::datum($ab) : null,
        );
    }

    /**
     * Ausschluss aus dem Verfahren (Ausschlussverfahren::beschliessen). Ohne Beschluss und dokumentierte Anhörung
     * lehnt die Datenbank den Status ab (I54).
     */
    public function ausschliessen(int $mitgliedschaftId, string $ab, string $bezug, ?string $kommentar = null, bool $folgenErledigen = false): void
    {
        $this->beenden(
            $mitgliedschaftId, $ab, [Status::Aktiv, Status::Ruhend],
            $this->statuswerte(Status::Beendet, Beendigungsgrund::Ausschluss, bezug: $bezug),
            'Mitglied ausschließen', $kommentar, $folgenErledigen ? 'Ausschluss ab '.Anzeige::datum($ab) : null,
        );
    }

    /** Die Berufung hatte Erfolg: Der Zustand vor dem Ausschluss gilt wieder durchgehend, Beitrag und Mandat auch (6.2). */
    public function ausschlussZuruecknehmen(int $mitgliedschaftId, string $ab, string $kommentar): void
    {
        $this->vorgang(Aenderungsart::Korrektur, 'Ausschluss aufheben', $kommentar, function () use ($mitgliedschaftId, $ab, $kommentar): void {
            $this->beendigungZuruecknehmen($mitgliedschaftId, $ab, 'Ausschluss aufheben', $kommentar);
        });
    }

    /**
     * Eintritt verlegen: Die Mitgliedschaft ist mit einem falschen Eintrittsdatum erfasst, z. B.
     * 01.06. statt laut Aufnahmeantrag 01.03. (18.11.2026). Das ist eine Korrektur der
     * Gültigkeitszeit, keine Fortschreibung: Der erste aktive Zustand beginnt am neuen Tag, und
     * was direkt davor lag, passt sich an.
     *
     *  - Ging ein Aufnahmeantrag voraus (beantragt → aktiv), verschiebt sich nur die Grenze
     *    zwischen beiden; der Antrag beginnt weiter am selben Tag.
     *  - Sonst beginnt die ganze Mitgliedschaft am neuen Tag, die Mitgliedsart mit ihr.
     *
     * Wohin es geht, prüft Zeitreihe::grenzeVerschieben (nie über einen anderen Zustand hinweg).
     * Spätere Zustände (ruhend, beendet …) bleiben unberührt, Beitragsvereinbarungen auch: Dass sie
     * in der Mitgliedschaft liegen (I4), ist laut Fachkonzept 5.7 eine Warnung mit Klärungsfall,
     * keine harte Regel; wer den Eintritt vorverlegt, verlegt die Vereinbarung bei Bedarf eigens
     * (dort „Ändern ab …“ mit dem früheren Datum). Folgen für schon erhobene Beiträge zeigt
     * Beiträge & Lastschrift › Beitrag geändert (App\Beitraege\Beitragskorrekturen); hier entstehen keine
     * Forderungen oder Gutschriften.
     *
     * Der bisherige Zeitraum steht im Änderungsprotokoll; deshalb ist die Begründung Pflicht (G10).
     *
     * @return string der bisherige Eintritt (JJJJ-MM-TT)
     */
    public function eintrittVerlegen(int $mitgliedschaftId, string $neuerEintritt, string $kommentar): string
    {
        $this->anker($mitgliedschaftId);
        if (trim($kommentar) === '') {
            throw new MitgliedschaftNichtMoeglich('Bitte begründen, warum der Eintritt anders war, z. B. „laut Aufnahmeantrag vom 01.03.2026“.');
        }

        return $this->vorgang(Aenderungsart::Korrektur, 'Eintritt verlegen', $kommentar, function () use ($mitgliedschaftId, $neuerEintritt): string {
            $verlauf = $this->status($mitgliedschaftId)->verlauf();
            $aktiv = null;
            foreach ($verlauf as $i => $z) {
                if ($z->status === Status::Aktiv->value) {
                    $aktiv = $i;
                    break;
                }
            }
            if ($aktiv === null) {
                throw new MitgliedschaftNichtMoeglich('Diese Mitgliedschaft war nie aktiv; es gibt keinen Eintritt, den man verlegen könnte. Einen Antrag nimmt man mit „Annehmen“ an.');
            }
            $bisher = (string) $verlauf[$aktiv]->ab;
            if ($bisher === $neuerEintritt) {
                return $bisher;
            }

            try {
                $this->status($mitgliedschaftId)->grenzeVerschieben($bisher, $neuerEintritt);
                // Beginnt die ganze Mitgliedschaft neu, wandert die Mitgliedsart mit (Zuordnung ab Beginn)
                if ($aktiv === 0) {
                    $zuordnung = $this->zuordnung($mitgliedschaftId);
                    $erste = $zuordnung->verlauf()[0] ?? null;
                    if ($erste !== null && $erste->ab === $bisher) {
                        $zuordnung->grenzeVerschieben($bisher, $neuerEintritt);
                    }
                }
            } catch (\DomainException $e) {
                throw new MitgliedschaftNichtMoeglich('Eintritt '.Anzeige::datum($neuerEintritt).' geht nicht: '.$e->getMessage());
            }

            $erste = $this->zuordnung($mitgliedschaftId)->verlauf()[0] ?? null;
            if ($erste !== null) {
                $this->artPasst((int) $erste->mitgliedsart_id, $this->typ($mitgliedschaftId), (string) $erste->ab);
            }
            $this->mindestalterPruefen((int) $this->anker($mitgliedschaftId)->partner_id, $this->typ($mitgliedschaftId), $neuerEintritt);

            return $bisher;
        });
    }

    /** Mitgliedsart wechseln (z. B. ermäßigt → ordentlich) ab einem Datum. */
    public function artWechseln(int $mitgliedschaftId, string $ab, int $mitgliedsartId, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        $this->artPasst($mitgliedsartId, $this->typ($mitgliedschaftId), $ab);

        $this->vorgang(Aenderungsart::Fortschreibung, 'Mitgliedsart wechseln', $kommentar, function () use ($mitgliedschaftId, $ab, $mitgliedsartId, $folge): void {
            if ($this->zuordnung($mitgliedschaftId)->am($ab) === null) {
                throw new MitgliedschaftNichtMoeglich('Am '.Anzeige::datum($ab).' gibt es noch keine Mitgliedsart; ein Wechsel geht erst ab Beginn der Mitgliedschaft. War der Eintritt früher, zuerst „Eintritt ändern“.');
            }
            $this->zuordnung($mitgliedschaftId)->fortschreiben($ab, ['mitgliedsart_id' => $mitgliedsartId], $folge);
        });
    }

    /**
     * Statuswechsel ab $ab, wenn der Status, der dort gilt, einer der erlaubten ist.
     *
     * @param  list<Status>  $erlaubtAus
     * @param  array<string, mixed>  $werte
     */
    private function wechseln(int $mitgliedschaftId, string $ab, array $erlaubtAus, array $werte, string $vorgang, ?string $kommentar): void
    {
        $this->anker($mitgliedschaftId);

        $this->vorgang(Aenderungsart::Fortschreibung, $vorgang, $kommentar, function () use ($mitgliedschaftId, $ab, $erlaubtAus, $werte): void {
            $bisher = $this->status($mitgliedschaftId)->am($ab);
            $status = $bisher === null ? null : Status::from($bisher->status);
            if ($status === null || ! in_array($status, $erlaubtAus, true)) {
                throw new MitgliedschaftNichtMoeglich(sprintf(
                    'Am %s ist die Mitgliedschaft %s; möglich ist das nur, wenn sie %s ist.%s',
                    Anzeige::datum($ab),
                    $status === null ? 'noch nicht begonnen' : $status->bezeichnung(),
                    implode(' oder ', array_map(fn (Status $s): string => $s->bezeichnung(), $erlaubtAus)),
                    $status === null ? ' War der Eintritt früher, zuerst „Eintritt ändern“.' : '',
                ));
            }
            // Eine Beendigung ersetzt, was danach schon erfasst ist, z. B. eine Kündigung zum Jahresende, wenn das
            // Mitglied vorher stirbt (23.11.2026). Sonst stünde ab dem 01.01. wieder „beendet (Kündigung)“.
            // Andere Wechsel (ruhen, wieder aktiv) lassen spätere Zustände stehen.
            $neu = Status::from((string) $werte['status']);
            $this->status($mitgliedschaftId)->fortschreiben($ab, $werte, $neu === Status::Beendet ? Folgezustaende::Ersetzen : Folgezustaende::Erhalten);

            // Endet die Mitgliedschaft (oder wird der Antrag abgelehnt), endet auch die Zuordnung
            // zur Mitgliedsart. Sonst stünde in der Ansicht „ab 2016 Mitglied“ ohne Ende.
            if ($neu === Status::Beendet || $neu === Status::Abgelehnt) {
                $this->zuordnung($mitgliedschaftId)->beenden($ab);
            }
        });
    }

    /**
     * Beenden und, wenn gewünscht, die Folgen gleich mit (23.11.2026, Fachkonzept 6.2, 7.4): Beitragsvereinbarungen
     * enden zum Austritt, Beitragsmandate werden ab dem Austritt widerrufen, soweit keine andere laufende Mitgliedschaft
     * sie braucht. Alles in einer Transaktion; was die Prüfliste „Nach Austritt“ sonst vorschlüge, ist dann erledigt.
     *
     * @param  list<Status>  $erlaubtAus
     * @param  array<string, mixed>  $werte
     * @param  string|null  $folgenAnlass  null = Folgen nicht erledigen; sonst Anlass im Widerrufsgrund
     */
    private function beenden(int $mitgliedschaftId, string $ab, array $erlaubtAus, array $werte, string $vorgang, ?string $kommentar, ?string $folgenAnlass): void
    {
        DB::transaction(function () use ($mitgliedschaftId, $ab, $erlaubtAus, $werte, $vorgang, $kommentar, $folgenAnlass): void {
            $this->wechseln($mitgliedschaftId, $ab, $erlaubtAus, $werte, $vorgang, $kommentar);
            if ($folgenAnlass !== null) {
                Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $vorgang, kommentar: $kommentar);
                app(NachAustritt::class)->folgenErledigen($mitgliedschaftId, self::GRUND_BEENDET." ({$folgenAnlass})", $kommentar);
            }
        });
    }

    /**
     * Kündigung zurücknehmen (23.11.2026): Das Mitglied nimmt seine Kündigung zurück, oder sie wurde beim falschen
     * Mitglied erfasst. Korrektur mit Begründung (3.8): Der Zustand vor der Kündigung gilt wieder durchgehend, die
     * Mitgliedsart auch. Hat die Kündigung Beitragsvereinbarungen beendet und Beitragsmandate widerrufen (Grund
     * „Mitgliedschaft beendet …“, ab dem Austritt), wird das mit zurückgenommen, soweit es geht (Mandate::widerrufZuruecknehmen).
     *
     * @return string der Austritt, der nicht mehr gilt (erster Tag ohne Mitgliedschaft)
     */
    public function kuendigungZuruecknehmen(int $mitgliedschaftId, string $kommentar): string
    {
        if (trim($kommentar) === '') {
            throw new MitgliedschaftNichtMoeglich('Bitte begründen, warum die Kündigung nicht gilt, z. B. „Mitglied nimmt Kündigung per Mail vom … zurück“.');
        }
        $this->anker($mitgliedschaftId);

        return $this->vorgang(Aenderungsart::Korrektur, 'Kündigung zurücknehmen', $kommentar, function () use ($mitgliedschaftId, $kommentar): string {
            $kuendigung = $this->kuendigung($mitgliedschaftId)
                ?? throw new MitgliedschaftNichtMoeglich('Für diese Mitgliedschaft ist keine Kündigung erfasst, die sich zurücknehmen lässt.');
            $austritt = (string) $kuendigung->ab;
            $this->beendigungZuruecknehmen($mitgliedschaftId, $austritt, 'Kündigung zurücknehmen', $kommentar);

            return $austritt;
        });
    }

    private function beendigungZuruecknehmen(int $mitgliedschaftId, string $austritt, string $vorgang, string $kommentar): void
    {
        $this->status($mitgliedschaftId)->zuruecknehmen($austritt);
        $this->zuordnung($mitgliedschaftId)->wiederOeffnen($austritt);

        // Erst die Mandate wieder aktiv, dann die Vereinbarungen wieder offen (der Trigger der Vereinbarung prüft das Mandat)
        $mandate = app(Mandate::class);
        foreach (DB::select(
            'select distinct z.sepa_mandat_id from beitragsvereinbarung_zustand z join beitragsvereinbarung v on v.id = z.beitragsvereinbarung_id
              where v.mitgliedschaft_id = ? and z.sepa_mandat_id is not null', [$mitgliedschaftId]) as $m) {
            $widerruf = $mandate->letzterWiderruf((int) $m->sepa_mandat_id);
            if ($widerruf !== null && (string) $widerruf->ab === $austritt && str_starts_with((string) $widerruf->grund, self::GRUND_BEENDET)) {
                $mandate->widerrufZuruecknehmen((int) $m->sepa_mandat_id, $kommentar);
                Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, $vorgang, kommentar: $kommentar);
            }
        }
        foreach (DB::table('beitragsvereinbarung')->where('mitgliedschaft_id', $mitgliedschaftId)->pluck('id') as $v) {
            new Zeitreihe('beitragsvereinbarung_zustand', ['beitragsvereinbarung_id' => (int) $v])->wiederOeffnen($austritt);
        }
    }

    /**
     * Die erfasste Kündigung, die sich zurücknehmen lässt: der letzte Status ist „beendet“ wegen Kündigung, offen, und
     * schließt direkt an den Zustand davor an. Sonst null.
     */
    public function kuendigung(int $mitgliedschaftId): ?\stdClass
    {
        $zeilen = $this->status($mitgliedschaftId)->verlauf();
        $letzte = $zeilen[count($zeilen) - 1] ?? null;
        $davor = $zeilen[count($zeilen) - 2] ?? null;
        if ($letzte === null || $davor === null || $letzte->status !== Status::Beendet->value
            || $letzte->beendigungsgrund !== Beendigungsgrund::Kuendigung->value || $letzte->bis !== null || $davor->bis !== $letzte->ab) {
            return null;
        }

        return $letzte;
    }

    /** @return array<string, mixed> alle Spalten von mitgliedschaft_status außer Schlüssel und gueltig */
    private function statuswerte(Status $status, ?Beendigungsgrund $grund = null, ?string $eingangAm = null, ?string $bezug = null): array
    {
        $bezug = $bezug === null ? null : trim($bezug);

        return [
            'status' => $status->value,
            'beendigungsgrund' => $grund?->value,
            'eingang_am' => $eingangAm,
            'bezug' => $bezug === '' ? null : $bezug,
            'berufung_offen' => false,
        ];
    }

    private function artPasst(int $mitgliedsartId, Partnertyp $typ, string $ab): void
    {
        $art = $this->arten->am($mitgliedsartId, $ab)
            ?? throw new MitgliedschaftNichtMoeglich('Diese Mitgliedsart gilt am '.Anzeige::datum($ab).' nicht.');
        if (! $this->arten->erlaubt($mitgliedsartId, $typ, $ab)) {
            throw new MitgliedschaftNichtMoeglich(sprintf(
                'Die Mitgliedsart „%s“ gibt es nur für %s.',
                $art->bezeichnung,
                $art->erlaubt_fuer === 'person' ? 'Personen und Familien' : 'Organisationen',
            ));
        }
    }

    /**
     * Mindestalter am Eintrittsdatum (Fachkonzept 6.1, I70; Vereinsparameter mitgliedschaft.mindestalter).
     *
     * Nur natürliche Personen haben ein Alter. Ist ein Mindestalter eingestellt und kein Geburtsdatum
     * erfasst, wird nicht aufgenommen: Sonst ließe sich die Regel umgehen, indem man das Datum offen lässt.
     */
    private function mindestalterPruefen(int $partnerId, Partnertyp $typ, string $eintritt): void
    {
        $mindestalter = (int) $this->parameter->wert('mitgliedschaft.mindestalter', $eintritt);
        if ($typ !== Partnertyp::Person || $mindestalter <= 0) {
            return;
        }

        // Das Geburtsdatum ändert sich fachlich nicht; gilt am Eintritt keine Zeile, zählt die jüngste mit Datum
        $verlauf = $this->partner->verlauf(Merkmalsgruppe::Personendaten, $partnerId);
        $geburtsdatum = Partnerauskunft::am($verlauf, $eintritt)?->geburtsdatum;
        foreach (array_reverse($verlauf) as $zustand) {
            $geburtsdatum ??= $zustand->geburtsdatum;
        }
        if ($geburtsdatum === null) {
            throw new MitgliedschaftNichtMoeglich("Das Geburtsdatum fehlt. Der Verein verlangt ein Mindestalter von {$mindestalter} Jahren; bitte zuerst das Geburtsdatum erfassen.");
        }

        if (CarbonImmutable::parse((string) $geburtsdatum)->addYears($mindestalter)->toDateString() > $eintritt) {
            throw new MitgliedschaftNichtMoeglich('Eintritt am '.Anzeige::datum($eintritt)." nicht möglich: Die Person ist dann jünger als das Mindestalter von {$mindestalter} Jahren (Satzung des Vereins).");
        }
    }

    private function typ(int $mitgliedschaftId): Partnertyp
    {
        return Partnertyp::from((string) DB::scalar('select typ from partner where id = ?', [$this->anker($mitgliedschaftId)->partner_id]));
    }

    private function anker(int $mitgliedschaftId): \stdClass
    {
        return DB::selectOne('select * from mitgliedschaft where id = ?', [$mitgliedschaftId])
            ?? throw new MitgliedschaftNichtMoeglich("Mitgliedschaft {$mitgliedschaftId} gibt es nicht.");
    }

    private function status(int $mitgliedschaftId): Zeitreihe
    {
        return new Zeitreihe('mitgliedschaft_status', ['mitgliedschaft_id' => $mitgliedschaftId]);
    }

    private function zuordnung(int $mitgliedschaftId): Zeitreihe
    {
        return new Zeitreihe('mitgliedschaft_mitgliedsart', ['mitgliedschaft_id' => $mitgliedschaftId]);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $arbeit
     * @return T
     */
    private function vorgang(Aenderungsart $art, string $vorgang, ?string $kommentar, callable $arbeit, Quelle $quelle = Quelle::Verwaltung): mixed
    {
        return DB::transaction(function () use ($art, $vorgang, $kommentar, $arbeit, $quelle): mixed {
            Kontext::vorgang($art, $quelle, $vorgang, kommentar: $kommentar);

            return $arbeit();
        });
    }

    /** Protokollvermerk, wenn der Austritt zum Ende des laufenden Geschäftsjahres vor dem Satzungstermin liegt (6.2) */
    public static function trotzFrist(?string $kommentar, string $vorschlag): string
    {
        $vermerk = 'Austritt zum Ende des laufenden GJ trotz Frist (laut Satzung erst mit Ablauf des '.Anzeige::datum(self::vortag($vorschlag)).')';

        return blank($kommentar) ? $vermerk : trim((string) $kommentar).' · '.$vermerk;
    }

    private static function vortag(string $iso): string
    {
        return CarbonImmutable::parse($iso)->subDay()->toDateString();
    }
}
