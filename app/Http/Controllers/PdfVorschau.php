<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Pdf\Vorschau;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Liefert ein mit Vorschau::ablegen() bereitgelegtes PDF an den Browser: zum Ansehen im Dialog (inline)
 * oder mit ?herunterladen=1 als Datei. Nur diese Adresse darf in einem Rahmen der eigenen Seite stehen
 * (X-Frame-Options SAMEORIGIN); alle anderen Antworten bleiben DENY (Caddyfile).
 */
final class PdfVorschau
{
    public function __invoke(Request $request, string $schluessel): Response
    {
        $userId = $request->user()?->getAuthIdentifier();
        $eintrag = is_int($userId) ? Vorschau::holen($schluessel, $userId) : null;
        abort_if($eintrag === null, 404, 'Die Vorschau ist abgelaufen. Bitte neu erzeugen.');

        $art = $request->boolean('herunterladen') ? 'attachment' : 'inline';

        return response($eintrag['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $art.'; filename="'.addcslashes($eintrag['dateiname'], '"\\').'"',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            // Eigene Policy statt der allgemeinen aus dem Caddyfile, die jeden Rahmen verbietet (dort „?“:
            // gesetzt wird nur, wenn die Anwendung keine eigene mitgibt)
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'self'",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
