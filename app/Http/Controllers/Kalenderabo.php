<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Veranstaltungen\Kalenderabos;
use Illuminate\Http\Response;

/** Kalender-Abo: Abruf mit geheimem Schlüssel, ohne Anmeldung und ohne Sitzung (Fachkonzept 14.2) */
final class Kalenderabo
{
    public function __invoke(Kalenderabos $abos, string $token): Response
    {
        $kalender = $abos->kalender($token) ?? abort(404);

        return response($kalender, 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'inline; filename="verein.ics"',
            'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex']);
    }
}
