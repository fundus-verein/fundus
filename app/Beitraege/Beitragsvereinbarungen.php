<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Kassenbuch\Betrag;
use App\Mitglieder\Mitgliederauskunft;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Beitragsvereinbarung (Fachkonzept 5.4.3, 7.1 bis 7.3): was dieses Mitglied je Beitragsart zahlt,
 * mit „gilt ab“. Die Datenbank sichert „zahlend oder befreit“; hier stehen die Regeln, die von
 * Vereinsparametern und Beitragssätzen abhängen und deshalb nur beim Erfassen gelten:
 *
 *   - Die Mitgliedschaft läuft am ersten Tag (beantragt, aktiv oder ruhend).
 *   - Nur regelmäßige Beitragsarten; Aufnahmegebühr und Umlage entstehen als Forderung (7.4).
 *   - Der Rhythmus ist laut Vereinsparameter „Erlaubte Beitragsrhythmen“ erlaubt (7.3).
 *   - Festes Beitragsmodell: kein eigener Betrag, es gilt der Beitragssatz.
 *     Freies Beitragsmodell: eigener Betrag, mindestens der Mindestbeitrag der Mitgliedsart (7.2).
 *   - Befreiung nur mit Grund (z. B. Ehrenmitglied, Härtefall mit Vorstandsbeschluss).
 *   - Ein SEPA-Mandat nur bei Lastschrift. Es darf fehlen (Klärungsfall im Beitragslauf); dass es
 *     dem Mitglied gehört, prüft die Datenbank (Trigger beitragsvereinbarung_mandat_pruefen).
 *
 * Steigt der Mindestbeitrag später über einen vereinbarten Betrag, bleibt die Vereinbarung
 * bestehen; das meldet der Beitragslauf (I28).
 */
final class Beitragsvereinbarungen extends AnkerMitZustand
{
    public const array RHYTHMEN = [
        'jaehrlich' => 'jährlich',
        'halbjaehrlich' => 'halbjährlich',
        'vierteljaehrlich' => 'vierteljährlich',
        'monatlich' => 'monatlich',
    ];

    public const array ZAHLWEISEN = ['lastschrift' => 'Lastschrift', 'ueberweisung' => 'Überweisung', 'bar' => 'bar'];

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Beitragssaetze $saetze,
        private readonly Beitragsarten $arten,
        private readonly Mitgliederauskunft $mitglieder,
    ) {}

    protected function anker(): string
    {
        return 'beitragsvereinbarung';
    }

    protected function zustandsspalten(): array
    {
        return ['jahresbetrag', 'rhythmus', 'zahlweise', 'befreiungsgrund', 'sepa_mandat_id'];
    }

    protected function bezeichnung(): string
    {
        return 'Beitragsvereinbarung';
    }

    /**
     * Neue Vereinbarung ab einem Tag.
     *
     * @param  array{jahresbetrag?: string|null, rhythmus?: string|null, zahlweise?: string|null, befreiungsgrund?: string|null, sepa_mandat_id?: int|null}  $zustand
     * @return int die ID der Vereinbarung
     *
     * @throws \DomainException wenn eine Regel verletzt ist
     */
    public function vereinbaren(int $mitgliedschaftId, int $beitragsartId, string $ab, array $zustand, ?string $kommentar = null): int
    {
        if (DB::table('beitragsvereinbarung')->where(['mitgliedschaft_id' => $mitgliedschaftId, 'beitragsart_id' => $beitragsartId])->exists()) {
            throw new \DomainException('Für diese Mitgliedschaft und Beitragsart gibt es schon eine Vereinbarung. Bitte dort ab einem Datum ändern.');
        }
        $werte = $this->geprueft($mitgliedschaftId, $beitragsartId, $ab, $zustand);

        return $this->neu(['mitgliedschaft_id' => $mitgliedschaftId, 'beitragsart_id' => $beitragsartId], $ab, $werte, $kommentar);
    }

    /**
     * Ab einem Tag ändern, z. B. höherer Betrag ab dem nächsten Beitragszeitraum (7.2).
     * Nicht genannte Angaben bleiben, wie sie am Tag galten.
     *
     * @param  array{jahresbetrag?: string|null, rhythmus?: string|null, zahlweise?: string|null, befreiungsgrund?: string|null, sepa_mandat_id?: int|null}  $aenderungen
     */
    public function aendern(int $id, string $ab, array $aenderungen, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        // Auch rückwirkend vor dem bisherigen Beginn (dann mit den Werten des ersten Zustands);
        // dass die Mitgliedschaft dann schon läuft, prüft geprueft() (I4)
        $bisher = $this->amOderDanach($id, $ab) ?? throw new \DomainException('Die Beitragsvereinbarung gilt ab '.Anzeige::datum($ab).' nicht mehr; ändern geht nur, solange sie gilt.');
        $zustand = [];
        foreach ($this->zustandsspalten() as $spalte) {
            $zustand[$spalte] = array_key_exists($spalte, $aenderungen) ? $aenderungen[$spalte] : $bisher->{$spalte};
        }
        // Wer eine Befreiung aufhebt, setzt den Grund leer; wer befreit, braucht keine Zahlangaben
        $werte = $this->geprueft((int) $bisher->mitgliedschaft_id, (int) $bisher->beitragsart_id, $ab, $zustand);

        parent::fortschreiben($id, $ab, $werte, $folge, $kommentar);
    }

    /**
     * Ab einem Tag per Überweisung statt per Lastschrift, z. B. weil das Mandat nach einer Rücklastschrift gesperrt
     * oder verfallen ist und der Beitrag trotzdem eingehen soll (Beitragslauf-Assistent, 8.12.2026). Das Mandat
     * wird aus der Vereinbarung genommen; das Mandat selbst bleibt, wie es ist.
     *
     * Spätere Stände, die noch per Lastschrift mit demselben Mandat zahlen (etwa ein höherer Betrag ab dem
     * Folgejahr), ziehen mit; ein späterer anderer Stand (neues Mandat, Befreiung) bleibt und beendet die Umstellung
     * dort. So muss niemand nach „erhalten oder ersetzen“ gefragt werden (wie beim Mandat, #392).
     *
     * @throws \DomainException wenn die Vereinbarung am Tag keine Lastschrift vorsieht oder die Begründung fehlt
     */
    public function aufUeberweisungUmstellen(int $id, string $ab, string $begruendung): void
    {
        if (trim($begruendung) === '') {
            throw new \DomainException('Bitte begründen, warum auf Überweisung umgestellt wird (z. B. „Mandat nach Rücklastschrift gesperrt“).');
        }
        $bisher = $this->amOderDanach($id, $ab) ?? throw new \DomainException('Die Beitragsvereinbarung gilt ab '.Anzeige::datum($ab).' nicht mehr.');
        if ($bisher->zahlweise !== 'lastschrift') {
            throw new \DomainException('Die Vereinbarung sieht am '.Anzeige::datum($ab).' keine Lastschrift vor ('
                .($bisher->befreiungsgrund !== null ? 'befreit' : (self::ZAHLWEISEN[(string) $bisher->zahlweise] ?? 'ohne Zahlweise')).').');
        }
        $aenderungen = ['zahlweise' => 'ueberweisung', 'sepa_mandat_id' => null];
        $zustand = [];
        foreach ($this->zustandsspalten() as $spalte) {
            $zustand[$spalte] = array_key_exists($spalte, $aenderungen) ? $aenderungen[$spalte] : $bisher->{$spalte};
        }
        // Dieselben Regeln wie beim Ändern (I4, Rhythmus, Mindestbeitrag)
        $this->geprueft((int) $bisher->mitgliedschaft_id, (int) $bisher->beitragsart_id, $ab, $zustand);

        $mandat = $bisher->sepa_mandat_id === null ? null : (int) $bisher->sepa_mandat_id;
        $this->fortschreibenUndNachziehen($id, $ab, $aenderungen,
            fn (\stdClass $spaeter): bool => $spaeter->zahlweise === 'lastschrift'
                && ($spaeter->sepa_mandat_id === null ? null : (int) $spaeter->sepa_mandat_id) === $mandat,
            trim($begruendung));
    }

    /** Beitragsfreiheit ab einem Tag (7.2: Ehrenmitglieder, Härtefälle), immer mit Grund. */
    public function befreien(int $id, string $ab, string $grund, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        $this->aendern($id, $ab, ['befreiungsgrund' => $grund], $folge, $kommentar);
    }

    /**
     * Der Jahresbetrag, der am Stichtag gilt: der vereinbarte oder (festes Modell) der Beitragssatz.
     * Null, wenn befreit, nicht gültig oder kein Beitragssatz festgelegt ist.
     */
    public function jahresbetragAm(int $id, string $stichtag): ?string
    {
        $v = $this->am($id, $stichtag);
        if ($v === null || $v->befreiungsgrund !== null) {
            return null;
        }
        if ($v->jahresbetrag !== null) {
            return (string) $v->jahresbetrag;
        }
        $art = $this->mitgliedsartAm((int) $v->mitgliedschaft_id, $stichtag);

        return $art === null ? null : $this->saetze->am((int) $v->beitragsart_id, $art, $stichtag)?->mindestbetrag;
    }

    /**
     * Beiträge eines Partners für die Partneransicht (Fachkonzept 5.4.3, 18.11.2026):
     *
     *   - eigene: je laufender oder früherer Mitgliedschaft und regelmäßiger Beitragsart die
     *     Vereinbarung mit Verlauf. Läuft die Mitgliedschaft am Stichtag und fehlt die Vereinbarung,
     *     steht ein Eintrag ohne Verlauf da (Klärungsfall im Beitragslauf, 7.4).
     *
     * Zahlt jemand anderes (Eltern, Großeltern), steht er als „Kontoinhaber, falls abweichend“ an der
     * Bankverbindung des Mitglieds, nicht als eigener Partner (18.11.2026).
     *
     * @return array{
     *     eigene: list<array{id: int|null, mitgliedschaft_id: int, mitgliedsnummer: int, beitragsart_id: int, beitragsart: string, verlauf: list<\stdClass>, jahresbetrag: string|null}>
     * }
     */
    public function fuerPartner(int $partnerId, string $stichtag): array
    {
        $arten = [];
        foreach ($this->arten->gueltigAm($stichtag) as $art) {
            if ($art->kategorie === 'regelmaessig') {
                $arten[(int) $art->id] = (string) $art->bezeichnung;
            }
        }
        // Bezeichnung auch für Beitragsarten, die am Stichtag nicht mehr gelten
        $bezeichnung = fn (int $artId): string => $arten[$artId]
            ?? (string) (DB::table('beitragsart_zustand')->where('beitragsart_id', $artId)->orderByDesc(DB::raw('lower(gueltig)'))->value('bezeichnung') ?? 'Beitrag');

        $eigene = [];
        foreach (DB::table('mitgliedschaft')->where('partner_id', $partnerId)->orderBy('mitgliedsnummer')->get(['id', 'mitgliedsnummer']) as $m) {
            $vorhanden = DB::table('beitragsvereinbarung')->where('mitgliedschaft_id', $m->id)->orderBy('beitragsart_id')->get(['id', 'beitragsart_id']);
            foreach ($vorhanden as $v) {
                $eigene[] = [
                    'id' => (int) $v->id, 'mitgliedschaft_id' => (int) $m->id, 'mitgliedsnummer' => (int) $m->mitgliedsnummer,
                    'beitragsart_id' => (int) $v->beitragsart_id, 'beitragsart' => $bezeichnung((int) $v->beitragsart_id),
                    'verlauf' => $this->verlauf((int) $v->id), 'jahresbetrag' => $this->jahresbetragAm((int) $v->id, $stichtag),
                ];
            }
            if ($this->mitglieder->statusAm((int) $m->id, $stichtag)?->laufend() === true) {
                foreach (array_diff_key($arten, array_flip($vorhanden->pluck('beitragsart_id')->map(fn ($id): int => (int) $id)->all())) as $artId => $name) {
                    $eigene[] = [
                        'id' => null, 'mitgliedschaft_id' => (int) $m->id, 'mitgliedsnummer' => (int) $m->mitgliedsnummer,
                        'beitragsart_id' => $artId, 'beitragsart' => $name, 'verlauf' => [], 'jahresbetrag' => null,
                    ];
                }
            }
        }

        return ['eigene' => $eigene];
    }

    /**
     * Vorbelegung für das Formular: Vorschlagsbetrag laut Beitragssatz (nur freies Modell) und der
     * erste erlaubte Rhythmus.
     *
     * @return array{jahresbetrag: string|null, rhythmus: string|null, modell: string}
     */
    public function vorschlag(int $mitgliedschaftId, int $beitragsartId, string $ab): array
    {
        $modell = (string) $this->parameter->wert('beitrag.modell', $ab);
        $art = $this->mitgliedsartAm($mitgliedschaftId, $ab);
        $satz = $art === null ? null : $this->saetze->am($beitragsartId, $art, $ab);
        /** @var list<string> $rhythmen */
        $rhythmen = $this->parameter->wert('beitrag.rhythmen', $ab) ?? [];

        return [
            'jahresbetrag' => $modell === 'frei' ? ($satz->vorschlagsbetrag ?? $satz->mindestbetrag ?? null) : null,
            'rhythmus' => $rhythmen[0] ?? null,
            'modell' => $modell,
        ];
    }

    /**
     * Prüft einen Zustand und bringt ihn in die gespeicherte Form.
     *
     * @param  array<string, mixed>  $zustand
     * @return array<string, mixed>
     */
    private function geprueft(int $mitgliedschaftId, int $beitragsartId, string $ab, array $zustand): array
    {
        $status = $this->mitglieder->statusAm($mitgliedschaftId, $ab);
        if ($status === null || ! $status->laufend()) {
            throw new \DomainException('Die Mitgliedschaft läuft am '.Anzeige::datum($ab).' nicht'.($status === null ? '' : " (Status {$status->bezeichnung()})").'. Eine Beitragsvereinbarung muss innerhalb der Mitgliedschaft liegen.');
        }
        $art = $this->arten->am($beitragsartId, $ab) ?? throw new \DomainException('Die Beitragsart gilt am '.Anzeige::datum($ab).' nicht.');
        if ($art->kategorie !== 'regelmaessig') {
            throw new \DomainException("„{$art->bezeichnung}“ ist keine regelmäßige Beitragsart. Einmalige Beiträge und Umlagen entstehen als Forderung, nicht als Vereinbarung.");
        }

        $grund = trim((string) ($zustand['befreiungsgrund'] ?? ''));
        if ($grund !== '') {
            return ['jahresbetrag' => null, 'rhythmus' => null, 'zahlweise' => null, 'befreiungsgrund' => $grund, 'sepa_mandat_id' => null];
        }

        $rhythmus = (string) ($zustand['rhythmus'] ?? '');
        /** @var list<string> $erlaubt */
        $erlaubt = $this->parameter->wert('beitrag.rhythmen', $ab) ?? [];
        if (! in_array($rhythmus, $erlaubt, true)) {
            throw new \DomainException('Rhythmus „'.(self::RHYTHMEN[$rhythmus] ?? $rhythmus).'“ ist am '.Anzeige::datum($ab).' nicht erlaubt. Erlaubt: '
                .implode(', ', array_map(fn (string $r): string => self::RHYTHMEN[$r] ?? $r, $erlaubt)).' (Vereinsparameter „Erlaubte Beitragsrhythmen“).');
        }
        $zahlweise = (string) ($zustand['zahlweise'] ?? '');
        if (! array_key_exists($zahlweise, self::ZAHLWEISEN)) {
            throw new \DomainException('Bitte eine Zahlweise wählen: Lastschrift, Überweisung oder bar.');
        }

        $mitgliedsart = $this->mitgliedsartAm($mitgliedschaftId, $ab);
        $satz = $mitgliedsart === null ? null : $this->saetze->am($beitragsartId, $mitgliedsart, $ab);
        if ($satz === null) {
            throw new \DomainException("Für „{$art->bezeichnung}“ und die Mitgliedsart dieses Mitglieds gibt es am ".Anzeige::datum($ab).' keinen Beitragssatz (Beiträge & Lastschrift › Beitragssätze).');
        }
        $betrag = $zustand['jahresbetrag'] ?? null;
        $betrag = $betrag === null || trim((string) $betrag) === '' ? null : Betrag::pruefen((string) $betrag);
        if ($this->parameter->wert('beitrag.modell', $ab) === 'fest') {
            if ($betrag !== null) {
                throw new \DomainException('Beim festen Beitragsmodell gilt der Beitragssatz ('.Anzeige::euro($satz->mindestbetrag).'); ein eigener Betrag ist nicht vorgesehen. Für Ausnahmen gibt es die Befreiung mit Grund.');
            }
        } elseif ($betrag === null) {
            throw new \DomainException('Beim freien Beitragsmodell wählt das Mitglied seinen Jahresbetrag, mindestens '.Anzeige::euro($satz->mindestbetrag).'.');
        } elseif (Betrag::cent($betrag) < Betrag::cent($satz->mindestbetrag)) {
            throw new \DomainException('Der Jahresbetrag '.Anzeige::euro($betrag).' liegt unter dem Mindestbeitrag von '.Anzeige::euro($satz->mindestbetrag).' (ab '.Anzeige::datum($satz->ab).').');
        }

        // Das Mandat zählt nur bei Lastschrift; bei Überweisung oder bar fällt es weg
        $mandat = $zustand['sepa_mandat_id'] ?? null;
        $mandat = $zahlweise === 'lastschrift' && $mandat !== null && $mandat !== '' ? (int) $mandat : null;

        return ['jahresbetrag' => $betrag, 'rhythmus' => $rhythmus, 'zahlweise' => $zahlweise, 'befreiungsgrund' => null, 'sepa_mandat_id' => $mandat];
    }

    private function mitgliedsartAm(int $mitgliedschaftId, string $stichtag): ?int
    {
        $zeile = new Zeitreihe('mitgliedschaft_mitgliedsart', ['mitgliedschaft_id' => $mitgliedschaftId])->am($stichtag);

        return $zeile === null ? null : (int) $zeile->mitgliedsart_id;
    }
}
