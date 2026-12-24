<?php

declare(strict_types=1);

/*
| Meldungen beim Kennwort-Zurücksetzen (Laravel Password-Broker). Ohne diese Datei zeigte die Oberfläche
| „passwords.sent“ statt eines Satzes. Laravel speichert je Konto genau einen Link: Ein neu angeforderter
| Link macht den vorigen ungültig. Darum sagen die Meldungen das ausdrücklich.
*/

return [
    'reset' => 'Dein Kennwort ist gesetzt. Du kannst dich jetzt anmelden.',
    // Bewusst neutral: Die Seite verrät nicht, ob es zu einer Adresse ein Konto gibt (App\Filament\Seiten\KennwortAnfordern)
    'sent' => 'Wenn zu dieser Adresse ein Verwaltungskonto gehört, ist der Link jetzt unterwegs.',
    'throttled' => 'Ein Link ist gerade erst verschickt worden. Bitte sieh in dein Postfach (auch in den Spam-Ordner). Ein weiterer Link geht frühestens nach einer Minute raus und macht den vorigen ungültig.',
    'token' => 'Dieser Link gilt nicht mehr: Er ist abgelaufen, schon benutzt oder durch einen neueren Link ersetzt. Bitte fordere einen neuen Link an und nimm immer den zuletzt verschickten.',
    'user' => 'Mit diesem Link lässt sich kein Kennwort setzen. Bitte fordere einen neuen Link an oder wende dich an den Administrator.',
];
