{{--
    Fehler nach dem Absenden (WCAG 2.1 AA, 3.3.1 und 4.1.2; Fachkonzept 19): Die Liste oben liest der Screenreader
    sofort vor (role="alert"). Dazu markiert ein kleines Skript jedes betroffene Feld als ungültig und verweist es auf
    die Liste, damit beim Weitertabben klar ist, welches Feld gemeint ist. Ohne JavaScript bleibt die Liste.
--}}
@if ($errors->any())
    <div id="fehlerliste" role="alert" tabindex="-1" class="mb-4 rounded border border-red-300 bg-red-50 px-3 py-2 text-sm">
        {{ $slot }}
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var felder = @json(array_values(array_unique(array_map(fn (string $k): string => explode('.', $k)[0], $errors->keys()))));
            felder.forEach(function (name) {
                document.querySelectorAll('[name="' + name + '"], [name="' + name + '[]"]').forEach(function (feld) {
                    if (feld.type === 'hidden') { return; }
                    feld.setAttribute('aria-invalid', 'true');
                    var bisher = feld.getAttribute('aria-describedby');
                    feld.setAttribute('aria-describedby', bisher ? bisher + ' fehlerliste' : 'fehlerliste');
                });
            });
        });
    </script>
@endif
