<?php

declare(strict_types=1);

namespace App\Postfach;

/** Eine Anlage einer Mail, schon dekodiert (base64 und quoted-printable sind aufgelöst). */
final readonly class Mailanhang
{
    public function __construct(
        public string $dateiname,
        public ?string $mime,
        public string $inhalt,
        /** „inline“ heißt: Teil des Mailtextes (Signaturbild, Logo), nicht als Datei angehängt */
        public bool $eingebettet,
    ) {}

    public function groesse(): int
    {
        return strlen($this->inhalt);
    }
}
