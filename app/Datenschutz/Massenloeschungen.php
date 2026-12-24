<?php

declare(strict_types=1);

namespace App\Datenschutz;

use App\Einrichtung\Betriebsphase;
use App\Freigaben\Freigabeaktion;
use App\Freigaben\Freigabeantraege;
use App\Freigaben\Freigaben;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Recht;
use App\Zugang\Rechtspruefung;
use Illuminate\Support\Facades\DB;

/**
 * Massenlöschung in der Löschliste mit Vier-Augen-Freigabe (Fachkonzept 17.4, 4.2; I63, I64; 6.12.2026).
 *
 * Massenlöschung heißt: auf einmal alle fälligen Bankdaten (Bankverbindungen nach Ablauf der Mandatsfrist) oder alle
 * fälligen Werte freier Merkmale löschen. Einzelnes Anonymisieren einer Person und Löschen eines Dokuments bleiben
 * ohne Freigabe; dort sieht man, wen es trifft.
 *
 * Beim Antrag hält Fundus fest, welche Datensätze betroffen sind. Gibt eine zweite Person frei, wird genau das gelöscht,
 * soweit es dann noch fällig ist; was seither neu fällig wurde, braucht einen neuen Antrag. Ist die Freigabe
 * `freigabe.massenloeschung` aus, wird sofort gelöscht und der Vorgang steht in der Nachkontrolle.
 */
final class Massenloeschungen
{
    public const string SOFORT = 'geloescht';

    public const string BEANTRAGT = 'beantragt';

    public const array ARTEN = ['bankdaten' => 'Bankdaten nach Frist', 'merkmalswerte' => 'Abgelaufene Merkmalswerte'];

    private const string TABELLE = 'massenloeschung';

    public function __construct(
        private readonly Freigaben $freigaben,
        private readonly Freigabeantraege $antraege,
        private readonly Betriebsphase $betriebsphase,
        private readonly Bankdatenloeschung $bankdaten,
        private readonly Merkmalsloeschung $merkmale,
    ) {}

    /**
     * Die Datensätze, die heute fällig sind.
     *
     * @return list<int>
     */
    public function faellig(string $art, string $heute): array
    {
        return match ($art) {
            'bankdaten' => array_map(fn (\stdClass $f): int => (int) $f->bankverbindung_id, $this->bankdaten->faellig($heute)),
            'merkmalswerte' => array_map(fn (\stdClass $f): int => (int) $f->zustand_id, $this->merkmale->faellig($heute)),
            default => throw new \InvalidArgumentException("Unbekannte Art der Massenlöschung: {$art}"),
        };
    }

    /**
     * Massenlöschung beantragen bzw., ohne Freigabe, gleich löschen.
     *
     * @return array{0: string, 1: int} self::SOFORT oder self::BEANTRAGT, und wie viele Datensätze es betrifft
     */
    public function beantragen(int $userId, string $art, string $heute, string $begruendung): array
    {
        $this->mussDuerfen();
        if (trim($begruendung) === '') {
            throw new \DomainException('Bitte eine Begründung angeben, z. B. „Aufbewahrungsfrist abgelaufen“.');
        }
        $ids = $this->faellig($art, $heute);
        if ($ids === []) {
            throw new \DomainException('Es ist nichts fällig.');
        }
        $inEinrichtung = $this->betriebsphase->inEinrichtung();
        $sofort = ! $this->freigaben->verlangt(Freigabeaktion::Massenloeschung, $heute);

        $anzahl = DB::transaction(function () use ($userId, $art, $heute, $begruendung, $ids, $sofort, $inEinrichtung): int {
            if (DB::table(self::TABELLE)->where('art', $art)->whereNull('entschieden_am')->exists()) {
                throw new \DomainException('Für „'.self::ARTEN[$art].'“ wartet schon ein Antrag auf Freigabe.');
            }
            Kontext::vorgang($sofort ? Aenderungsart::Anonymisierung : Aenderungsart::Fortschreibung, Quelle::Verwaltung,
                $sofort ? 'Massenlöschung: '.self::ARTEN[$art] : 'Massenlöschung beantragen: '.self::ARTEN[$art], kommentar: trim($begruendung));
            $anzahl = $sofort ? $this->loeschen($art, $userId, $heute, $ids) : count($ids);
            $this->antraege->anlegen(self::TABELLE, ['art' => $art, 'datensaetze' => '{'.implode(',', $ids).'}'], $begruendung, $userId,
                $sofort, $inEinrichtung, $sofort ? "{$anzahl} gelöscht" : null);

            return $anzahl;
        });

        return [$sofort ? self::SOFORT : self::BEANTRAGT, $anzahl];
    }

    /** Die zweite Person gibt frei und löscht (I63). @return int wie viele gelöscht wurden */
    public function umsetzen(int $userId, int $antragId, string $heute): int
    {
        $this->mussDuerfen();

        return DB::transaction(function () use ($userId, $antragId, $heute): int {
            $a = $this->antraege->offen(self::TABELLE, $antragId);
            $this->antraege->mussAnderePersonSein($a, $userId);
            Kontext::vorgang(Aenderungsart::Anonymisierung, Quelle::Verwaltung, 'Massenlöschung freigeben: '.self::ARTEN[$a->art], kommentar: $a->begruendung);
            $ids = array_map('intval', array_values(array_filter(explode(',', trim((string) $a->datensaetze, '{}')), fn (string $id): bool => $id !== '')));
            $anzahl = $this->loeschen((string) $a->art, $userId, $heute, $ids);
            $this->antraege->umgesetzt(self::TABELLE, $antragId, $userId, "{$anzahl} gelöscht");

            return $anzahl;
        });
    }

    public function ablehnen(int $userId, int $antragId, string $grund): void
    {
        $this->mussDuerfen();
        $this->antraege->ablehnen(self::TABELLE, $userId, $antragId, $grund, 'Massenlöschung ablehnen');
    }

    public function zurueckziehen(int $userId, int $antragId): void
    {
        $this->antraege->zurueckziehen(self::TABELLE, $userId, $antragId, 'Massenlöschung zurückziehen');
    }

    /**
     * Offene Anträge, älteste zuerst.
     *
     * @return list<\stdClass> id, art, anzahl, begruendung, beantragt_von, beantragt_am, wer
     */
    public function offene(): array
    {
        return array_values(DB::select(
            'select m.id, m.art, cardinality(m.datensaetze) as anzahl, m.begruendung, m.beantragt_von, m.beantragt_am, u.name as wer
               from massenloeschung m join users u on u.id = m.beantragt_von
              where m.entschieden_am is null order by m.beantragt_am, m.id',
        ));
    }

    /** Offene Anträge, die diese Person entscheiden darf (Arbeitsliste) */
    public function zuEntscheiden(int $userId): int
    {
        return DB::table(self::TABELLE)->whereNull('entschieden_am')->where('beantragt_von', '<>', $userId)->count();
    }

    /** @param  list<int>  $ids */
    private function loeschen(string $art, int $userId, string $heute, array $ids): int
    {
        return $art === 'bankdaten'
            ? $this->bankdaten->loeschen($userId, $heute, $ids)
            : $this->merkmale->loeschen($heute, $ids);
    }

    private function mussDuerfen(): void
    {
        Rechtspruefung::verlangen(Recht::LoeschlisteFreigeben, 'Dafür fehlt das Recht „Löschliste freigeben“.');
    }
}
