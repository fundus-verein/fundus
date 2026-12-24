<?php

declare(strict_types=1);

namespace App\Postfach;

/**
 * Eine Mail, aufbereitet zum Ansehen (Mailansicht). Nichts davon wird gespeichert: Die Quelle bleibt
 * die unveränderte .eml im DMS.
 */
final readonly class Mailinhalt
{
    /**
     * @param  array<string, string>  $kopf  Von, An, Kopie, Datum, Betreff (nur vorhandene)
     * @param  ?string  $html  bereinigtes HTML als vollständiges Dokument für ein iframe mit `sandbox` (Mailansicht::rahmen)
     * @param  list<array{pfad: string, dateiname: string, mime: string, groesse: int, eingebettet: bool}>  $anhaenge
     * @param  list<array{empfaenger: string, ergebnis: string, status: ?string, grund: ?string}>  $bericht  Zustellbericht nach RFC 3464, je Empfänger
     * @param  ?string  $originalkopf  Kopfzeilen der Originalmail, wenn der Server nur sie zurückschickt (text/rfc822-headers)
     * @param  ?Mailinhalt  $original  die im Rückläufer oder in einer Weiterleitung eingebettete Mail (message/rfc822)
     */
    public function __construct(
        public array $kopf,
        public string $text,
        public ?string $html,
        public bool $externeBilder,
        public array $anhaenge,
        public array $bericht = [],
        public ?string $originalkopf = null,
        public ?Mailinhalt $original = null,
    ) {}
}
