<?php

declare(strict_types=1);

namespace App\Beitraege;

use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Kassenbuch\Betrag;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Beitragssätze (Fachkonzept 5.4.3, 7.2): je Beitragsart und Mitgliedsart der Fest- bzw.
 * Mindestbetrag je Jahr, ab einem Datum und mit Grundlage (Beitragsordnung, MV-Beschluss).
 *
 * Ein Beitragssatz ist ein finanzieller Wert (5.12 Regel 8): Ändern darf, wer das Recht
 * „Vereinsparameter ändern“ hat, und solange die Freigabe „finanzielle Parameter“ eingeschaltet
 * ist, gilt er erst, wenn eine zweite Person den Antrag umsetzt. Ist sie aus, gilt er sofort und
 * steht als „ohne Zweitfreigabe“ für die Nachkontrolle in beitragssatz_aenderung (I64). Ablauf wie
 * App\Vereinsparameter\Parameteraenderungen.
 *
 * Ein späterer, schon festgelegter Satz bleibt stehen (Folgezustände erhalten): So lässt sich
 * eine Erhöhung zum nächsten Jahr eintragen, und eine Korrektur des heutigen Satzes ändert sie nicht.
 */
final class Beitragssaetze
{
    public const string SOFORT = 'umgesetzt';

    public const string BEANTRAGT = 'beantragt';

    public function __construct(
        private readonly Freigaben $freigaben,
        private readonly Berechtigungen $berechtigungen,
    ) {}

    /** Der Satz, der am Stichtag gilt, oder null (keine Beitragspflicht festgelegt). */
    public function am(int $beitragsartId, int $mitgliedsartId, string $stichtag): ?\stdClass
    {
        return self::reihe($beitragsartId, $mitgliedsartId)->am($stichtag);
    }

    /**
     * @param  string  $mindestbetrag  je Jahr, Dezimaltext mit Punkt, z. B. "10.22"
     * @param  string|null  $vorschlagsbetrag  im Aufnahmeformular vorbelegt (optional)
     * @return string self::SOFORT oder self::BEANTRAGT
     */
    public function festlegen(
        int $userId,
        int $beitragsartId,
        int $mitgliedsartId,
        string $ab,
        string $mindestbetrag,
        ?string $vorschlagsbetrag,
        string $grundlage,
        ?string $kommentar = null,
    ): string {
        $heute = $this->heute();
        $this->mussDuerfen($userId, $heute);
        $werte = self::werte($mindestbetrag, $vorschlagsbetrag, $grundlage, $kommentar);
        $this->mussGelten($beitragsartId, $mitgliedsartId, $ab);
        $sofort = ! $this->freigaben->verlangt(Freigabeaktion::FinanzielleParameter, $heute);

        DB::transaction(function () use ($userId, $beitragsartId, $mitgliedsartId, $ab, $werte, $sofort): void {
            // Kontext zuerst: Er gilt für alles, was diese Transaktion schreibt (Änderungsprotokoll)
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, $sofort ? 'Beitragssatz festlegen' : 'Beitragssatz beantragen', $werte['grundlage'], $werte['kommentar']);
            if ($sofort) {
                $this->eintragen($beitragsartId, $mitgliedsartId, $ab, $werte);
            }
            DB::table('beitragssatz_aenderung')->insert([
                'beitragsart_id' => $beitragsartId, 'mitgliedsart_id' => $mitgliedsartId, 'ab' => $ab, ...$werte,
                'status' => $sofort ? self::SOFORT : self::BEANTRAGT, 'beantragt_von' => $userId, 'ohne_zweitfreigabe' => $sofort,
            ]);
        });

        return $sofort ? self::SOFORT : self::BEANTRAGT;
    }

    /** Eine zweite Person setzt um: Jetzt erst gilt der Satz. */
    public function umsetzen(int $userId, int $antragId): void
    {
        $this->mussDuerfen($userId, $this->heute());

        DB::transaction(function () use ($userId, $antragId): void {
            $a = $this->offenerAntrag($antragId);
            $this->mussAnderePersonSein($userId, $a);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Beitragssatz umsetzen', $a->grundlage, $a->kommentar);
            $this->eintragen((int) $a->beitragsart_id, (int) $a->mitgliedsart_id, $a->ab, [
                'mindestbetrag' => $a->mindestbetrag, 'vorschlagsbetrag' => $a->vorschlagsbetrag,
                'grundlage' => $a->grundlage, 'kommentar' => $a->kommentar,
            ]);
            DB::table('beitragssatz_aenderung')->where('id', $antragId)
                ->update(['status' => 'umgesetzt', 'entschieden_von' => $userId, 'entschieden_am' => now()]);
        });
    }

    public function ablehnen(int $userId, int $antragId, string $grund): void
    {
        $this->mussDuerfen($userId, $this->heute());
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund für die Ablehnung angeben.');
        }

        DB::transaction(function () use ($userId, $antragId, $grund): void {
            $this->mussAnderePersonSein($userId, $this->offenerAntrag($antragId));
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Beitragssatz ablehnen', kommentar: $grund);
            DB::table('beitragssatz_aenderung')->where('id', $antragId)
                ->update(['status' => 'abgelehnt', 'entschieden_von' => $userId, 'entschieden_am' => now(), 'ablehnungsgrund' => trim($grund)]);
        });
    }

    public function zurueckziehen(int $userId, int $antragId): void
    {
        DB::transaction(function () use ($userId, $antragId): void {
            if ((int) $this->offenerAntrag($antragId)->beantragt_von !== $userId) {
                throw new \DomainException('Zurückziehen kann nur, wer den Antrag gestellt hat.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Beitragssatz zurückziehen');
            DB::table('beitragssatz_aenderung')->where('id', $antragId)->update(['status' => 'zurueckgezogen']);
        });
    }

    /** Offene Anträge, die diese Person entscheiden darf (nicht die eigenen). */
    public function zuEntscheiden(int $userId): int
    {
        return DB::table('beitragssatz_aenderung')->where('status', self::BEANTRAGT)->where('beantragt_von', '<>', $userId)->count();
    }

    /** @param  array{mindestbetrag: string, vorschlagsbetrag: ?string, grundlage: string, kommentar: ?string}  $werte */
    private function eintragen(int $beitragsartId, int $mitgliedsartId, string $ab, array $werte): void
    {
        self::reihe($beitragsartId, $mitgliedsartId)->fortschreiben($ab, $werte, Folgezustaende::Erhalten);
    }

    /** @return array{mindestbetrag: string, vorschlagsbetrag: ?string, grundlage: string, kommentar: ?string} */
    private static function werte(string $mindestbetrag, ?string $vorschlagsbetrag, string $grundlage, ?string $kommentar): array
    {
        $mindest = Betrag::pruefen($mindestbetrag);
        $vorschlag = $vorschlagsbetrag === null || trim($vorschlagsbetrag) === '' ? null : Betrag::pruefen($vorschlagsbetrag);
        if (Betrag::cent($mindest) < 0) {
            throw new \DomainException('Der Mindestbetrag kann nicht negativ sein.');
        }
        if ($vorschlag !== null && Betrag::cent($vorschlag) < Betrag::cent($mindest)) {
            throw new \DomainException('Der Vorschlagsbetrag liegt unter dem Mindestbetrag.');
        }
        if (trim($grundlage) === '') {
            // 5.12 Regel 5: Beiträge stehen in der Beitragsordnung; ohne Fundstelle kein Satz
            throw new \DomainException('Bitte die Grundlage angeben, z. B. „Beitragsordnung § 2, MV 14.03.2026“.');
        }

        return ['mindestbetrag' => $mindest, 'vorschlagsbetrag' => $vorschlag, 'grundlage' => trim($grundlage),
            'kommentar' => $kommentar === null || trim($kommentar) === '' ? null : trim($kommentar)];
    }

    private function mussGelten(int $beitragsartId, int $mitgliedsartId, string $ab): void
    {
        if (DB::table('beitragsart_zustand')->where('beitragsart_id', $beitragsartId)->whereRaw('gueltig @> ?::date', [$ab])->doesntExist()) {
            throw new \DomainException('Die Beitragsart gilt am '.Anzeige::datum($ab).' nicht.');
        }
        if (DB::table('mitgliedsart_zustand')->where('mitgliedsart_id', $mitgliedsartId)->whereRaw('gueltig @> ?::date', [$ab])->doesntExist()) {
            throw new \DomainException('Die Mitgliedsart gilt am '.Anzeige::datum($ab).' nicht.');
        }
    }

    private function offenerAntrag(int $antragId): \stdClass
    {
        // FOR UPDATE: zwei Personen, die gleichzeitig umsetzen und ablehnen, kommen nacheinander dran
        $antrag = DB::selectOne(
            'select id, beitragsart_id, mitgliedsart_id, ab::text as ab, mindestbetrag::text as mindestbetrag, vorschlagsbetrag::text as vorschlagsbetrag,
                    grundlage, kommentar, status, beantragt_von from beitragssatz_aenderung where id = ? for update',
            [$antragId],
        ) ?? throw new \DomainException('Den Antrag gibt es nicht.');
        if ($antrag->status !== self::BEANTRAGT) {
            throw new \DomainException("Der Antrag ist schon abgeschlossen ({$antrag->status}).");
        }

        return $antrag;
    }

    private function mussAnderePersonSein(int $userId, \stdClass $antrag): void
    {
        if (! $this->freigaben->darfFreigeben((int) $antrag->beantragt_von, $userId)) {
            throw new \DomainException('Umsetzen oder ablehnen muss eine andere Person als die, die beantragt hat (Vier-Augen-Prinzip).');
        }
    }

    private function mussDuerfen(int $userId, string $heute): void
    {
        if (! $this->berechtigungen->darf($userId, Recht::VereinsparameterAendern, $heute)) {
            throw new \DomainException('Dafür fehlt das Recht „Vereinsparameter ändern“.');
        }
    }

    private static function reihe(int $beitragsartId, int $mitgliedsartId): Zeitreihe
    {
        return new Zeitreihe('beitragssatz', ['beitragsart_id' => $beitragsartId, 'mitgliedsart_id' => $mitgliedsartId]);
    }

    private function heute(): string
    {
        return CarbonImmutable::today()->toDateString();
    }
}
