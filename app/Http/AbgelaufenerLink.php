<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Verständliche Seite statt der nackten 403 „Invalid signature“, wenn ein signierter Link aus einer E-Mail abgelaufen oder
 * verändert ist (27.11.2026). Gilt für Portal und öffentliche Formulare; die Verwaltung behält Laravels Fehlerseite.
 *
 * Der Statuscode bleibt 403: An der Sicherheit ändert sich nichts, nur die Anzeige. Die Seite nennt keinen Namen und
 * keine Adresse, denn wer den Link hat, ist nicht unbedingt die Person, an die er ging.
 */
final class AbgelaufenerLink
{
    /** Pfadmuster => [Knopftext, Ziel-Route]; das erste passende gilt. Ohne Eintrag: nur der Hinweis. */
    private const array WEITER = [
        'portal/anmeldelink*' => ['Neuen Anmeldelink anfordern', 'portal.anmelden'],
        'portal/kennwort/*' => ['Neuen Link anfordern', 'portal.registrieren'],
        'portal/registrieren/*' => ['Neuen Link anfordern', 'portal.registrieren'],
        'portal/kontaktdaten/email/bestaetigen' => ['Zu meinen Kontaktdaten', 'portal.kontaktdaten'],
        'portal/einwilligung/bestaetigen' => ['Zu meiner Mitgliedschaft', 'portal.mitgliedschaft'],
        'portal/email-statt-brief-bestaetigen' => ['Noch einmal mit dem Code aus dem Brief', 'portal.email-statt-brief'],
    ];

    public static function antwort(Request $request): ?Response
    {
        $portal = $request->is('portal/*');
        if (! $portal && ! $request->is('formulare/*')) {
            return null;
        }

        $knopf = null;
        foreach (self::WEITER as $muster => [$text, $route]) {
            if ($request->is($muster)) {
                $knopf = ['text' => $text, 'ziel' => route($route)];
                break;
            }
        }

        return response()->view('formulare.link-abgelaufen', [
            'rahmen' => $portal ? 'portal-rahmen' : 'formular-rahmen',
            'knopf' => $knopf,
        ], 403);
    }
}
