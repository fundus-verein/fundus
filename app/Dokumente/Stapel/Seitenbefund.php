<?php

declare(strict_types=1);

namespace App\Dokumente\Stapel;

/** Was beim Lesen einer Seite herauskam, bevor entschieden wird, wo Dokumente beginnen. */
final readonly class Seitenbefund
{
    public function __construct(
        public int $seite,
        public bool $leer,
        /** Schlüssel der Dokumentklasse, die die Seite am Text (Erkennungsregel) oder als E-Rechnung erkannt hat, sonst null */
        public ?string $dokumentklasse,
        /** Stichwort einer Erkennungsregel, das die Seite am Text erkannt hat, sonst null */
        public ?string $textStichwort = null,
        /** Hinweis des Sprachmodells: beginnt hier ein neues Schriftstück? Null, wenn nicht gefragt (11.9, dokumente.ki_eingang) */
        public ?bool $kiBeginnt = null,
        /** Dokumentklasse, die das Sprachmodell für das Schriftstück ab dieser Seite vorschlägt */
        public ?string $kiDokumentklasse = null,
        /** Klasse der lernenden Erkennung (11.9, 26.11.2026), nur ab der Sicherheitsschwelle */
        public ?string $gelerntDokumentklasse = null,
        /** Sicherheit dieser Klasse in Prozent */
        public ?int $gelerntSicherheit = null,
        /** Beginnt hier nach der lernenden Erkennung ein Schriftstück? Null, wenn sie es nicht sicher genug weiß */
        public ?bool $gelerntBeginnt = null,
    ) {}

    public function mitKi(?bool $beginnt, ?string $dokumentklasse): self
    {
        return new self($this->seite, $this->leer, $this->dokumentklasse, $this->textStichwort, $beginnt, $dokumentklasse,
            $this->gelerntDokumentklasse, $this->gelerntSicherheit, $this->gelerntBeginnt);
    }

    public function mitGelernt(?string $dokumentklasse, ?int $sicherheit, ?bool $beginnt): self
    {
        return new self($this->seite, $this->leer, $this->dokumentklasse, $this->textStichwort, $this->kiBeginnt, $this->kiDokumentklasse,
            $dokumentklasse, $dokumentklasse === null ? null : $sicherheit, $beginnt);
    }
}
