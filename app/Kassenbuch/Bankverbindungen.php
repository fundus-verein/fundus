<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigaben;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Bankverbindung des Vereins ändern (Fachkonzept 4.2, 4.3): IBAN, BIC und Bank eines Geldkontos
 * mit Vier-Augen-Prinzip. Ablauf wie bei finanziellen Vereinsparametern:
 *
 *   beantragen()    Person A mit Recht „Bankverbindung des Vereins ändern“ gibt die neue
 *                   Bankverbindung ab einem Datum ein.
 *                   - Freigabe „bankverbindung_verein“ eingeschaltet: Antrag, wartet auf Person B.
 *                   - Freigabe ausgeschaltet: gilt sofort, steht als „ohne Zweitfreigabe“ in
 *                     geldkonto_aenderung für die Nachkontrolle (I64).
 *   umsetzen()      Person B (nicht A) setzt um; erst dann gilt die neue Bankverbindung.
 *   ablehnen()      Person B lehnt mit Grund ab.
 *   zurueckziehen() A zieht den eigenen Antrag zurück.
 *
 * Warum so streng: An der IBAN hängen die Zuordnung der Kontoauszüge und später Lastschriften
 * und Gläubigerangaben. Eine falsche oder untergeschobene IBAN wäre teuer.
 */
final class Bankverbindungen
{
    public const string SOFORT = 'umgesetzt';

    public const string BEANTRAGT = 'beantragt';

    public function __construct(
        private readonly Geldkonten $geldkonten,
        private readonly Freigaben $freigaben,
        private readonly Berechtigungen $berechtigungen,
    ) {}

    /** @return string self::SOFORT oder self::BEANTRAGT */
    public function beantragen(int $userId, int $geldkontoId, string $ab, ?string $iban, ?string $bic, ?string $bank, ?string $kommentar = null): string
    {
        $heute = $this->heute();
        $this->mussDuerfen($userId, $heute);
        $iban = self::leer($iban) === null ? null : Geldkonten::ibanOhneLeerzeichen((string) $iban);
        $bic = self::leer($bic) === null ? null : strtoupper((string) self::leer($bic));
        // Schon beim Beantragen prüfen, damit die zweite Person keinen ungültigen Antrag sieht
        $this->geldkonten->ibanPruefen($iban, $geldkontoId, $ab);
        if ($this->geldkonten->am($geldkontoId, $ab) === null) {
            throw new \DomainException('Das Geldkonto gilt am '.Anzeige::datum($ab).' nicht; bitte ein Datum in seiner Laufzeit wählen.');
        }
        $sofort = ! $this->freigaben->verlangt(Freigabeaktion::BankverbindungVerein, $heute);

        DB::transaction(function () use ($userId, $geldkontoId, $ab, $iban, $bic, $bank, $kommentar, $sofort): void {
            if ($sofort) {
                $this->geldkonten->bankverbindungAendern($geldkontoId, $ab, ['iban' => $iban, 'bic' => $bic, 'bank' => self::leer($bank)], self::leer($kommentar));
            }
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Bankverbindung des Vereins beantragen', kommentar: self::leer($kommentar));
            DB::table('geldkonto_aenderung')->insert([
                'geldkonto_id' => $geldkontoId, 'ab' => $ab, 'iban' => $iban, 'bic' => $bic, 'bank' => self::leer($bank),
                'kommentar' => self::leer($kommentar), 'status' => $sofort ? self::SOFORT : self::BEANTRAGT,
                'beantragt_von' => $userId, 'ohne_zweitfreigabe' => $sofort,
            ]);
        });

        return $sofort ? self::SOFORT : self::BEANTRAGT;
    }

    /** Eine zweite Person setzt um: Jetzt erst gilt die neue Bankverbindung. */
    public function umsetzen(int $userId, int $antragId): void
    {
        $this->mussDuerfen($userId, $this->heute());

        DB::transaction(function () use ($userId, $antragId): void {
            $antrag = $this->offenerAntrag($antragId);
            $this->mussAnderePersonSein($userId, $antrag);
            $this->geldkonten->bankverbindungAendern((int) $antrag->geldkonto_id, $antrag->ab,
                ['iban' => $antrag->iban, 'bic' => $antrag->bic, 'bank' => $antrag->bank], $antrag->kommentar);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Bankverbindung des Vereins umsetzen');
            DB::table('geldkonto_aenderung')->where('id', $antragId)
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
            $antrag = $this->offenerAntrag($antragId);
            $this->mussAnderePersonSein($userId, $antrag);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Bankverbindung des Vereins ablehnen', kommentar: $grund);
            DB::table('geldkonto_aenderung')->where('id', $antragId)
                ->update(['status' => 'abgelehnt', 'entschieden_von' => $userId, 'entschieden_am' => now(), 'ablehnungsgrund' => trim($grund)]);
        });
    }

    public function zurueckziehen(int $userId, int $antragId): void
    {
        DB::transaction(function () use ($userId, $antragId): void {
            $antrag = $this->offenerAntrag($antragId);
            if ((int) $antrag->beantragt_von !== $userId) {
                throw new \DomainException('Zurückziehen kann nur, wer den Antrag gestellt hat.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Bankverbindung des Vereins zurückziehen');
            DB::table('geldkonto_aenderung')->where('id', $antragId)->update(['status' => 'zurueckgezogen']);
        });
    }

    /** Offene Anträge, die diese Person entscheiden darf (nicht die eigenen). */
    public function zuEntscheiden(int $userId): int
    {
        return DB::table('geldkonto_aenderung')->where('status', self::BEANTRAGT)->where('beantragt_von', '<>', $userId)->count();
    }

    private function offenerAntrag(int $antragId): \stdClass
    {
        // FOR UPDATE: zwei Personen, die gleichzeitig umsetzen und ablehnen, kommen nacheinander dran
        $antrag = DB::selectOne('select id, geldkonto_id, ab::text as ab, iban, bic, bank, kommentar, status, beantragt_von from geldkonto_aenderung where id = ? for update', [$antragId])
            ?? throw new \DomainException('Den Antrag gibt es nicht.');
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
        if (! $this->berechtigungen->darf($userId, Recht::BankverbindungVereinAendern, $heute)) {
            throw new \DomainException('Dafür fehlt das Recht „Bankverbindung des Vereins ändern“.');
        }
    }

    private static function leer(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : trim($text);
    }

    private function heute(): string
    {
        return CarbonImmutable::today()->toDateString();
    }
}
