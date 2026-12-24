<?php

declare(strict_types=1);

namespace App\Postfach;

/**
 * Was ein Zustellbericht (Rückläufer, „Delivery Status Notification“ nach RFC 3464) über die
 * Mail sagt, auf die er sich bezieht. Nur Tatsachen aus dem Bericht; ob Fundus daraus etwas
 * folgert, entscheidet {@see Zustellfehler}.
 */
final readonly class Zustellbericht
{
    /**
     * @param  ?string  $urspruenglicheMessageId  Kennung der Mail, die Fundus verschickt hat (ohne spitze Klammern)
     * @param  list<string>  $empfaenger  Adressen, an die der Versand endgültig scheiterte
     * @param  bool  $endgueltig  der Server gibt die Mail auf (Aktion „failed“, Status 5.x.x); vorläufige Verzögerungen (4.x.x, „delayed“) sind es nicht
     */
    public function __construct(
        public ?string $urspruenglicheMessageId,
        public array $empfaenger,
        public bool $endgueltig,
        public ?string $status,
        public ?string $grund,
    ) {}
}
