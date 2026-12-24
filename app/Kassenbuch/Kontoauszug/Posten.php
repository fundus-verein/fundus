<?php

declare(strict_types=1);

namespace App\Kassenbuch\Kontoauszug;

/** Ein gebuchter Posten eines Kontoauszugs (camt.053: Ntry). Wird ein Kontoumsatz. */
final readonly class Posten
{
    /**
     * @param  string  $betrag  Dezimaltext mit Vorzeichen ("-22.13"), nie float
     * @param  string  $importschluessel  woran Fundus den Posten bei einem zweiten Einlesen wiedererkennt
     * @param  string|null  $endeZuEndeReferenz  EndToEndId der einzelnen Zahlung (bei Rücklastschriften die der ursprünglichen Lastschrift)
     * @param  string|null  $rueckgabegrund  Rückgabegrund der Bank (RtrInf/Rsn/Cd, z. B. AC04), nur bei Rückgaben
     * @param  string|null  $bankgebuehr  Entgelt der Bank (Chrgs), falls der Auszug es ausweist
     */
    public function __construct(
        public string $buchungstag,
        public ?string $wertstellung,
        public string $betrag,
        public ?string $gegenparteiName,
        public ?string $gegenparteiIban,
        public ?string $verwendungszweck,
        public ?string $bankreferenz,
        public string $importschluessel,
        public ?string $endeZuEndeReferenz = null,
        public ?string $rueckgabegrund = null,
        public ?string $bankgebuehr = null,
    ) {}
}
