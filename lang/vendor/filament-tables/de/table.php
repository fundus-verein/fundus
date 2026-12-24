<?php

declare(strict_types=1);

/*
| Ergänzt die deutsche Filament-Übersetzung um Texte, die dort (noch) fehlen. Laravel legt diese Datei über
| die des Pakets; was hier nicht steht, kommt weiter aus dem Paket. Test: UebersetzungenTest.
*/

return [
    'column_manager' => [
        'position' => 'Position :position von :count.',
        'position_in_group' => 'Position :position von :count in :group.',
        'reordered' => ':column auf Position :position von :count verschoben.',
        'reordered_deferred' => ':column auf Position :position von :count verschoben. Mit „Übernehmen“ speichern.',
        'reordered_in_group' => ':column auf Position :position von :count in :group verschoben.',
        'reordered_in_group_deferred' => ':column auf Position :position von :count in :group verschoben. Mit „Übernehmen“ speichern.',
        'actions' => [
            'move_up' => [
                'label' => ':column nach oben',
            ],
            'move_down' => [
                'label' => ':column nach unten',
            ],
        ],
    ],
    'columns' => [
        'editable' => [
            'saving' => 'Speichert …',
            'saved' => 'Gespeichert.',
            'failure' => 'Das Speichern ist nicht bestätigt. Bitte lade die Seite neu, bevor du es noch einmal versuchst.',
            'unavailable' => 'Dieser Eintrag lässt sich nicht mehr ändern.',
        ],
        'select' => [
            'no_search_results_message' => 'Keine Treffer.',
            'search_prompt' => 'Tippen, um zu suchen …',
        ],
    ],
    'actions' => [
        'move_record_up' => [
            'label' => ':label nach oben',
        ],
        'move_record_down' => [
            'label' => ':label nach unten',
        ],
    ],
    'reordering' => [
        'position' => ':label, Position :position von :count.',
        'moved' => ':label auf Position :position von :count verschoben.',
    ],
];
