<?php

declare(strict_types=1);

namespace App\Veranstaltungen;

/** Status-Ereignisse einer Dienstzusage (5.4.12); es gilt je Dienst und Helfer das letzte. */
enum Zusagestatus: string
{
    case Zugesagt = 'zugesagt';
    case Abgesagt = 'abgesagt';
    case Erschienen = 'erschienen';

    /** Zählt als Besetzung des Dienstes. */
    public function besetzt(): bool
    {
        return $this !== self::Abgesagt;
    }

    public function farbe(): string
    {
        return match ($this) {
            self::Zugesagt => 'info',
            self::Abgesagt => 'gray',
            self::Erschienen => 'success',
        };
    }
}
