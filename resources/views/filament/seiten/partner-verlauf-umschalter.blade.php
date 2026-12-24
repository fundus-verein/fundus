{{--
    Fußzeile einer Verlaufstabelle: blendet ältere Zeilen ein und aus (Teil von partner-ansicht).
    Erwartet: $anzahl (ausgeblendete Zeilen), $spalten; die Tabelle trägt x-data="{ alle: false }".
    Standard ist nur der gültige (und geplante) Wert, damit die Ansicht kurz bleibt; der Verlauf ist ein Klick entfernt.
--}}
@if ($anzahl > 0)
    <tfoot>
        <tr>
            <td colspan="{{ $spalten }}" style="padding: .1rem .5rem; font-size: .75rem;">
                <button type="button" x-on:click="alle = ! alle" style="opacity: .7; text-decoration: underline;">
                    <span x-show="! alle">Verlauf zeigen ({{ $anzahl }} {{ $anzahl === 1 ? 'früherer Eintrag' : 'frühere Einträge' }})</span>
                    <span x-show="alle" style="display: none;">Verlauf ausblenden</span>
                </button>
            </td>
        </tr>
    </tfoot>
@endif
