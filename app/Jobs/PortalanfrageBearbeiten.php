<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Kommunikation\Systemnachricht;
use App\Portal\Portalzugang;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Registrierung und Anmeldelink des Portals im Hintergrund bearbeiten (Fachkonzept 15.2; Sicherheitsprüfung
 * 19.11.2026, N1). Die Seite antwortet für bekannte und unbekannte Adressen gleich. Lief der Mailversand in
 * der Anfrage, dauerte die Antwort bei einer bekannten Adresse messbar länger, und man konnte so abtasten,
 * wer Mitglied ist. In der Warteschlange kostet die Anfrage immer gleich viel Zeit.
 */
final class PortalanfrageBearbeiten implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const string REGISTRIERUNG = 'registrierung';

    public const string ANMELDELINK = 'anmeldelink';

    public int $tries = 3;

    /** @var list<int> Sekunden bis zum nächsten Versuch, falls der Mailserver nicht antwortet */
    public array $backoff = [30, 120];

    public function __construct(public readonly string $art, public readonly string $email)
    {
        // Mit Vorrang: Wer einen Anmeldelink anfordert, wartet darauf, und der Link gilt nur 15 Minuten (27.11.2026)
        $this->onQueue(Systemnachricht::EILIG);
    }

    public function handle(Portalzugang $zugang): void
    {
        match ($this->art) {
            self::REGISTRIERUNG => $zugang->registrierungAnfordern($this->email),
            self::ANMELDELINK => $zugang->anmeldelinkAnfordern($this->email),
            default => throw new \InvalidArgumentException("Unbekannte Portalanfrage „{$this->art}“."),
        };
    }
}
