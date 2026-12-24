<?php

declare(strict_types=1);

namespace App\Postfach;

/**
 * Was Fundus aus einer rohen Mail liest ({@see Mailleser}). Nur Tatsachen aus der Mail, noch keine
 * Zuordnung: Absenderadresse und Message-ID sind frei wählbar und fälschbar (11.6).
 */
final readonly class Mail
{
    /**
     * @param  string  $messageId  ohne spitze Klammern; fehlt sie in der Mail: „sha256:“ plus Prüfsumme
     * @param  list<string>  $referenzen  Message-IDs des Fadens, älteste zuerst
     * @param  list<Mailanhang>  $anhaenge
     * @param  string  $art  normal, zustellfehler, abwesenheit oder automatisch (wie `eingangsmail.art`)
     */
    public function __construct(
        public string $messageId,
        public ?string $absenderAdresse,
        public ?string $absenderName,
        public string $betreff,
        public ?\DateTimeImmutable $gesendetAm,
        public ?string $inAntwortAuf,
        public array $referenzen,
        public array $anhaenge,
        public string $art = 'normal',
        public ?Zustellbericht $zustellbericht = null,
    ) {}
}
