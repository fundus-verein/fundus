<?php

declare(strict_types=1);

/*
| Ergänzt die deutsche Filament-Übersetzung um Texte, die dort (noch) fehlen. Laravel legt diese Datei über
| die des Pakets; was hier nicht steht, kommt weiter aus dem Paket. Test: UebersetzungenTest.
*/

return [
    'builder' => [
        'reordering' => [
            'item' => 'Block',
            'position' => ':label, Position :position von :count',
            'moved' => ':label auf Position :position von :count verschoben',
        ],
        'block_picker' => [
            'no_search_results_message' => 'Keine Blöcke passen zur Suche.',
        ],
    ],
    'checkbox_list' => [
        'required_description' => 'Bitte mindestens eine Möglichkeit wählen.',
    ],
    'file_upload' => [
        'placeholder' => 'Keine Dateien hochgeladen',
    ],
    'js_field' => [
        'failed_to_load' => 'Dieses Feld ließ sich nicht laden. Bitte lade die Seite neu.',
    ],
    'key_value' => [
        'actions' => [
            'move_down' => [
                'label' => 'Nach unten',
            ],
            'move_up' => [
                'label' => 'Nach oben',
            ],
        ],
        'reordering' => [
            'row' => 'Zeile',
            'position' => ':label, Position :position von :count',
            'moved' => ':label auf Position :position von :count verschoben',
        ],
    ],
    'repeater' => [
        'reordering' => [
            'item' => 'Eintrag',
            'position' => ':label, Position :position von :count',
            'moved' => ':label auf Position :position von :count verschoben',
        ],
    ],
    'select' => [
        'error_message' => 'Die Auswahl ließ sich nicht laden. Bitte versuche es noch einmal.',
        'required_description' => 'Bitte etwas auswählen.',
        'placeholder' => 'Bitte wählen',
        'search_prompt' => 'Tippen, um zu suchen …',
    ],
    'toggle_buttons' => [
        'required_description' => 'Bitte mindestens eine Möglichkeit wählen.',
    ],
    'rich_editor' => [
        'custom_blocks' => [
            'no_search_results_message' => 'Keine Blöcke passen zur Suche.',
        ],
        'mentions' => [
            'search_prompt' => 'Tippen, um zu suchen …',
        ],
    ],
];
