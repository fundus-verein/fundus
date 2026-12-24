<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Postfach\Postfachtreiber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Kopie einer versendeten Mail in den Ordner „Gesendet“ des Vereinspostfachs legen (Fachkonzept 11.3, 21.11.2026).
 *
 * Fundus verschickt über SMTP. Anders als ein Mailprogramm legt dabei niemand eine Kopie im Postfach ab, und im
 * Webmailer des Vereins fehlte die ausgehende Post. Darum stellt jede erfolgreich versendete Mail (Aussendung,
 * Einzelnachricht, Antwort, Systemmail, Testmail) diesen Auftrag in die Warteschlange; er legt genau die Bytes ab,
 * die hinausgingen (IMAP APPEND, als gelesen).
 *
 * Bewusst im Hintergrund und getrennt vom Versand: Die Mail ist dann schon beim Empfänger. Scheitert die Ablage
 * (Postfach gestört, Kennwort geändert), bleibt der Versand gültig und wird nicht wiederholt; nur die Ablage
 * versucht es über gut eine Stunde verteilt noch einmal und landet danach im Log, ohne Adresse (DSGVO).
 */
final class GesendeteMailAblegen implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> Sekunden bis zum nächsten Versuch */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $roh,
        public readonly string $versendet,
    ) {}

    /**
     * Hört auf jede versendete Mail (AppServiceProvider). Nichts zu tun, wenn das Postfach nicht eingerichtet,
     * die Ablage ausgeschaltet ist oder die Mail nur ins Protokoll ging (MAIL_MAILER=log/array).
     */
    public static function nachVersand(MessageSent $ereignis): void
    {
        if (! self::eingeschaltet()) {
            return;
        }
        // Erst nach dem Commit: Rollt der Versand-Vorgang zurück, gibt es auch keinen Ablageauftrag dazu.
        // Ein Fehler hier darf nie bis zum Versand durchschlagen: Die Mail ist schon draußen und würde sonst
        // als fehlgeschlagen gelten und ein zweites Mal verschickt.
        try {
            self::dispatch($ereignis->sent->toString(), now()->toIso8601String())->afterCommit();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function eingeschaltet(): bool
    {
        return PostfachAbrufen::eingerichtet()
            && (bool) config('postfach.gesendet_ablegen')
            && ! in_array((string) config('mail.default'), ['log', 'array'], true);
    }

    public function handle(Postfachtreiber $postfach): void
    {
        try {
            $postfach->gesendetAblegen($this->roh, new \DateTimeImmutable($this->versendet));
        } finally {
            $postfach->schliessen();
        }
    }

    public function failed(\Throwable $fehler): void
    {
        // Message-ID statt Adresse oder Betreff: genug, um die Mail im Versandprotokoll wiederzufinden
        preg_match('/^Message-ID:\s*(\S+)/mi', $this->roh, $treffer);
        Log::error('Kopie einer gesendeten Mail nicht im Postfach abgelegt: '.($treffer[1] ?? 'ohne Message-ID'), ['fehler' => $fehler->getMessage()]);
    }
}
