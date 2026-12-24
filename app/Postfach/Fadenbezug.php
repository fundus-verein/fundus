<?php

declare(strict_types=1);

namespace App\Postfach;

use Illuminate\Support\Facades\DB;

/**
 * Erkennt, dass eine eingehende Mail die Antwort auf eine Nachricht von Fundus ist (Fachkonzept 11.6):
 * Ihre Kopfzeilen In-Reply-To und References nennen die Message-ID, die Fundus beim Versand vergeben hat.
 *
 * Das ist nur ein Hinweis für die Anzeige („Antwort auf Nachricht 17“), keine Zuordnung zu einem Partner:
 * Wer die Kennung kennt, kann sie auch in eine gefälschte Mail schreiben.
 */
final class Fadenbezug
{
    /** @return ?int die ID der Nachricht von Fundus, auf die die Mail antwortet (die jüngste, wenn der Faden mehrere nennt) */
    public function nachrichtZu(Mail $mail): ?int
    {
        $kennungen = array_values(array_unique(array_map(
            fn (string $id): string => mb_strtolower(trim($id, '<> ')),
            array_filter([$mail->inAntwortAuf, ...$mail->referenzen], fn (?string $id): bool => $id !== null && $id !== ''),
        )));
        if ($kennungen === []) {
            return null;
        }

        $platzhalter = implode(', ', array_fill(0, count($kennungen), '?'));
        $id = DB::table('nachricht_zustellung')
            ->where('ereignis', 'versendet')
            ->whereRaw("lower(trim(both '<> ' from message_id)) in ({$platzhalter})", $kennungen)
            ->max('nachricht_id');

        return $id === null ? null : (int) $id;
    }
}
