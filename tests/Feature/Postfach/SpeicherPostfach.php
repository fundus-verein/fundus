<?php

declare(strict_types=1);

namespace Tests\Feature\Postfach;

use App\Postfach\Postfachtreiber;

/**
 * Ein Postfach im Speicher statt eines Mail-Servers: Tests legen rohe Mails hinein und sehen danach,
 * was Fundus verschoben oder gelöscht hat. Es verhält sich wie der IMAP-Treiber: Eingang und
 * „übernommen“ sind zwei Ordner, UIDs zählen hoch.
 */
final class SpeicherPostfach implements Postfachtreiber
{
    /** @var array<int, string> */
    public array $eingang = [];

    /** @var array<int, string> */
    public array $uebernommen = [];

    /** @var list<\DateTimeImmutable> Stichtage der Aufräum-Aufrufe */
    public array $aufgeraeumtVor = [];

    public int $aufraeumenLiefert = 0;

    /** @var array<int, \Throwable> UID → Fehler beim Holen */
    public array $holenScheitert = [];

    public ?\Throwable $verbindungScheitert = null;

    public bool $geschlossen = false;

    /** @var array<string, list<array{roh: string, versendet: \DateTimeInterface}>> Ordner → abgelegte gesendete Mails */
    public array $abgelegt = [];

    public ?string $ordnerGesendet = 'Sent';

    public ?\Throwable $ablegenScheitert = null;

    private int $naechsteUid = 1;

    public function hinein(string $roh): int
    {
        $uid = $this->naechsteUid++;
        $this->eingang[$uid] = $roh;

        return $uid;
    }

    public function uidValidity(): int
    {
        if ($this->verbindungScheitert !== null) {
            throw $this->verbindungScheitert;
        }

        return 4711;
    }

    public function eingang(): array
    {
        $uids = array_keys($this->eingang);
        sort($uids);

        return $uids;
    }

    public function groesse(int $uid): int
    {
        return strlen($this->eingang[$uid]);
    }

    public function holen(int $uid): string
    {
        if (isset($this->holenScheitert[$uid])) {
            throw $this->holenScheitert[$uid];
        }

        return $this->eingang[$uid];
    }

    public function uebernehmen(int $uid): void
    {
        $this->uebernommen[$uid] = $this->eingang[$uid];
        unset($this->eingang[$uid]);
    }

    public function aufraeumen(\DateTimeImmutable $vor): int
    {
        $this->aufgeraeumtVor[] = $vor;

        return $this->aufraeumenLiefert;
    }

    public function gesendetOrdner(): ?string
    {
        return $this->ordnerGesendet;
    }

    public function gesendetAblegen(string $roh, \DateTimeInterface $versendet): string
    {
        if ($this->ablegenScheitert !== null) {
            throw $this->ablegenScheitert;
        }
        $ordner = $this->ordnerGesendet ?? throw new \RuntimeException('Kein Ordner „Gesendet“.');
        $this->abgelegt[$ordner][] = ['roh' => $roh, 'versendet' => $versendet];

        return $ordner;
    }

    public function schliessen(): void
    {
        $this->geschlossen = true;
    }
}
