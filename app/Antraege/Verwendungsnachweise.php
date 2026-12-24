<?php

declare(strict_types=1);

namespace App\Antraege;

use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Verwendungsnachweis (Fachkonzept 13.7): Der Antragsteller reicht Bericht und Belege ein, der
 * Antragsbetreuer prüft, ggf. mit Rückforderung, danach wird der Antrag abgeschlossen.
 *
 * Bis zum Portal (15.3) erfasst die Verwaltung, was eingegangen ist, mit dem Tag des Eingangs.
 * Die Frist steht an der Entscheidung (antrag_entscheidung.frist_verwendungsnachweis).
 */
final class Verwendungsnachweise
{
    public const ERGEBNIS = [
        'in_ordnung' => 'in Ordnung',
        'rueckforderung' => 'Rückforderung',
    ];

    /** Antrag `a` wartet auf den Verwendungsnachweis, dessen Frist vor dem Tag (?) abgelaufen ist */
    public const UEBERFAELLIG = "(select s.status from antrag_status s where s.antrag_id = a.id order by s.id desc limit 1) in ('ausgezahlt', 'nachweis_offen')
        and not exists (select 1 from antrag_verwendungsnachweis n where n.antrag_id = a.id)
        and (select e.frist_verwendungsnachweis from antrag_entscheidung e where e.antrag_id = a.id and e.betrag is not null
              order by e.id desc limit 1) < ?::date";

    public function __construct(
        private readonly Antraege $antraege,
        private readonly Auszahlungen $auszahlungen,
        private readonly Berechtigungen $berechtigungen,
    ) {}

    /** @return int die ID des Eingangs */
    public function eingangErfassen(int $antragId, string $eingegangenAm, string $inhalt): int
    {
        $userId = $this->bearbeiter();
        if (trim($inhalt) === '') {
            throw new \DomainException('Bitte kurz beschreiben, was eingegangen ist (Bericht, Belege).');
        }
        $this->mussWarten($antragId);

        return DB::transaction(function () use ($antragId, $eingegangenAm, $inhalt, $userId): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Verwendungsnachweis eingegangen');

            return (int) DB::table('antrag_verwendungsnachweis')->insertGetId([
                'antrag_id' => $antragId, 'eingegangen_am' => $eingegangenAm, 'inhalt' => trim($inhalt), 'erfasst_von' => $userId,
            ]);
        });
    }

    /**
     * Prüfung des Nachweises; der Antrag steht danach auf „Verwendungsnachweis geprüft“. Eine
     * Rückforderung ist höchstens der ausgezahlte Betrag; zurückgezahlt und gebucht wird im Kassenbuch.
     */
    public function pruefen(int $antragId, string $geprueftAm, string $ergebnis, ?string $rueckforderung = null, ?string $bemerkung = null): void
    {
        $userId = $this->bearbeiter();
        if (! array_key_exists($ergebnis, self::ERGEBNIS)) {
            throw new \InvalidArgumentException("Unbekanntes Ergebnis: {$ergebnis}");
        }
        $this->mussWarten($antragId);
        if (! DB::table('antrag_verwendungsnachweis')->where('antrag_id', $antragId)->exists()) {
            throw new \DomainException('Es ist noch kein Verwendungsnachweis eingegangen.');
        }
        $rueckforderung = $ergebnis === 'rueckforderung' ? trim((string) $rueckforderung) : null;
        if ($rueckforderung !== null) {
            $cent = Foerderrichtlinie::cent($rueckforderung);
            if ($cent <= 0 || $cent > Foerderrichtlinie::cent($this->auszahlungen->ausgezahlt($antragId))) {
                throw new \DomainException('Die Rückforderung liegt über 0 und höchstens beim ausgezahlten Betrag ('
                    .Anzeige::euro($this->auszahlungen->ausgezahlt($antragId)).').');
            }
        }
        if ($ergebnis === 'rueckforderung' && trim((string) $bemerkung) === '') {
            throw new \DomainException('Eine Rückforderung braucht eine Begründung.');
        }

        DB::transaction(function () use ($antragId, $geprueftAm, $ergebnis, $rueckforderung, $bemerkung, $userId): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Verwendungsnachweis geprüft', kommentar: self::leerAlsNull($bemerkung));
            DB::table('antrag')->where('id', $antragId)->update([
                'nachweis_geprueft_von' => $userId, 'nachweis_geprueft_am' => $geprueftAm, 'nachweis_ergebnis' => $ergebnis,
                'rueckforderung' => $rueckforderung, 'nachweis_bemerkung' => self::leerAlsNull($bemerkung),
            ]);
            $this->antraege->statusFolgt($antragId, Antragsstatus::NachweisGeprueft,
                self::ERGEBNIS[$ergebnis].($rueckforderung === null ? '' : ' '.Anzeige::euro($rueckforderung)));
        });
    }

    /** @return list<\stdClass> */
    public function eingaenge(int $antragId): array
    {
        return array_values(DB::select(
            'select id, eingegangen_am::text as eingegangen_am, inhalt, erfasst_von from antrag_verwendungsnachweis where antrag_id = ? order by eingegangen_am, id',
            [$antragId],
        ));
    }

    public function pruefung(int $antragId): ?\stdClass
    {
        return DB::selectOne(
            'select nachweis_geprueft_am::text as geprueft_am, nachweis_ergebnis as ergebnis, rueckforderung::text as rueckforderung,
                    nachweis_bemerkung as bemerkung, nachweis_geprueft_von as durch
               from antrag where id = ? and nachweis_geprueft_von is not null',
            [$antragId],
        );
    }

    private function mussWarten(int $antragId): void
    {
        $status = $this->antraege->status($antragId);
        if (! in_array($status, [Antragsstatus::Ausgezahlt, Antragsstatus::NachweisOffen], true)) {
            throw new \DomainException("Ein Verwendungsnachweis gehört zu einer Auszahlung (Stand „{$status->bezeichnung()}“).");
        }
    }

    private function bearbeiter(): int
    {
        $userId = (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.'));
        if (! $this->berechtigungen->darf($userId, Recht::AntraegeBearbeiten, now()->toDateString())) {
            throw new \DomainException('Dafür braucht es das Recht „Anträge bearbeiten“.');
        }

        return $userId;
    }

    private static function leerAlsNull(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : trim($text);
    }
}
