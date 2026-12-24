<?php

declare(strict_types=1);

namespace App\Kommunikation;

/**
 * Ergebnis der Kanalwahl (Fachkonzept 5.6) für einen Partner, einen Zweck und einen Versandtag.
 *
 * kanal = null heißt: kein Versand; warum, steht in $ausgeschlossen. Sonst steht das Ziel in
 * $email bzw. $anschrift (beim Portal gibt es kein Ziel). $begruendung erklärt jeden Schritt in
 * Klartext, damit die Vorschau einer Aussendung und der Bericht „Wer bekommt Briefe und warum?“
 * nachvollziehbar zeigen, wie es zu diesem Kanal kam. $klaerung markiert einen Rückfall, weil die
 * eigentlich gewünschte E-Mail fehlt oder unzustellbar ist (11.3: Klärungsfall).
 */
final readonly class Zustellweg
{
    /**
     * @param  'email'|'brief'|'portal'|null  $kanal
     * @param  list<string>  $begruendung
     */
    public function __construct(
        public ?string $kanal,
        public ?int $emailAdresseId = null,
        public ?string $email = null,
        public ?int $anschriftId = null,
        public ?string $anschrift = null,
        public array $begruendung = [],
        public bool $klaerung = false,
        public ?string $ausgeschlossen = null,
    ) {}

    public function wirdVersendet(): bool
    {
        return $this->kanal !== null;
    }
}
