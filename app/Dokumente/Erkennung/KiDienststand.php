<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

use App\Betrieb\Hintergrunddienst;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Welche KI liest die Dokumente, und warum (Fachkonzept 11.9, E-42; 23.11.2026). Anlass: Auf der Hauptinstallation las
 * Ollama, obwohl Mistral eingestellt war, weil der Schlüssel unter einem anderen Namen in der .env stand.
 *
 * Zeigt die Bedingungen von {@see KiDienstwahl} einzeln, ob ein Rückfall auf das lokale Modell möglich ist, den
 * letzten Rückfall mit Grund und was der Hintergrunddienst selbst sieht. Der Hintergrund hat eine eigene Umgebung
 * (eigener Container): Er legt seinen Stand jede Minute in sein Lebenszeichen (Datei im gemeinsamen Volume,
 * App\Betrieb\Hintergrunddienst; bis 7.12.2026 im Datenbank-Cache), damit die Einrichtung zeigt, womit die Aufträge
 * wirklich laufen, nicht nur, was der Webserver sieht. Rückfall, Test und Monatszähler bleiben im Cache: Sie entstehen
 * nur bei KI-Aufrufen und sollen ein neues Volume überstehen.
 */
final readonly class KiDienststand
{
    /** Cache-Schlüssel; der Cache liegt in der Datenbank und ist für Web und Hintergrund derselbe */
    public const string RUECKFALL = 'ki.letzter_rueckfall';

    public const string TEST = 'ki.letzter_test';

    /** Präfix des Aufrufzählers je Monat (ki.zaehler.JJJJ-MM) */
    public const string ZAEHLER = 'ki.zaehler.';

    public function __construct(
        private Vereinsparameter $parameter,
        private KiDienstwahl $wahl,
        private OllamaSprachmodell $lokal,
        private MistralSprachmodell $mistral,
        private LernendeErkennung $lernen,
    ) {}

    /**
     * Die Bedingungen für Mistral, je mit Ergebnis und was zu tun ist, wenn sie nicht erfüllt ist.
     *
     * @return list<array{text: string, erfuellt: bool, abhilfe: string}>
     */
    public function bedingungen(?string $tag = null): array
    {
        $tag ??= now()->toDateString();

        return [
            [
                'text' => 'Vereinsparameter „KI-Dienst für Dokumente“ steht auf „'.KiDienstwahl::MISTRAL.'“',
                'erfuellt' => $this->parameter->wert('dokumente.ki_ocr_dienst', $tag) === KiDienstwahl::MISTRAL,
                'abhilfe' => 'Hier im Reiter „Post & Dokumente“ ändern.',
            ],
            [
                'text' => 'MISTRAL_API_KEY ist in der .env gesetzt',
                'erfuellt' => $this->schluessel() !== '',
                'abhilfe' => 'In der .env genau MISTRAL_API_KEY=… eintragen (nicht VISION_API_KEY o. Ä.), dann docker compose up -d app hintergrund.',
            ],
            [
                'text' => '„KI im Posteingang“ oder „KI-Vorbelegung der Aufnahme“ ist eingeschaltet',
                'erfuellt' => $this->parameter->wert('dokumente.ki_eingang', $tag) === true || $this->parameter->wert('dokumente.ki_vorbelegung', $tag) === true,
                'abhilfe' => 'Ohne eingeschaltete KI liest Fundus nur lokal für die Erkennungsregeln.',
            ],
        ];
    }

    /**
     * Gesamtbild für die Anzeige: was gewählt ist, Modelle, Rückfall und die letzten Meldungen.
     *
     * @return array{mistral: bool, gewaehlt: string, schluessel: string, modell: string, ocr_modell: string,
     *     rueckfall_moeglich: bool, ki_url: ?string, bedingungen: list<array{text: string, erfuellt: bool, abhilfe: string}>,
     *     letzter_rueckfall: ?array{zeit: string, dienst: string, meldung: string}, letzter_test: ?array{zeit: string, ok: bool, meldung: string},
     *     hintergrund: ?array{zeit: string, mistral: bool, schluessel: bool, rueckfall_moeglich: bool}, zuletzt_gelesen: ?string,
     *     zaehler: array{monat: string, aufrufe: int, seiten: int}, lernen: ?array{seiten: int, klassen: int,
     *     schlagwortklassen: int, bereit: bool, vorschlaege: int, richtig: int}}
     *
     * @phpstan-impure liest Cache und Lebenszeichen bei jedem Aufruf neu
     */
    public function stand(): array
    {
        $mistral = $this->wahl->mistral();
        $schluessel = $this->schluessel();
        $kiUrl = config('services.ki.url');

        return [
            'mistral' => $mistral,
            'gewaehlt' => $mistral ? 'Mistral (Bildmodell: Seiten, Teilung, Felder)' : 'lokal (Tesseract'.($this->lokal->eingerichtet() ? ' und Ollama' : ', ohne Sprachmodell').')',
            'schluessel' => $schluessel === '' ? 'fehlt' : 'gesetzt, endet auf …'.substr($schluessel, -4),
            'modell' => $this->mistral->verfahren(),
            'ocr_modell' => (string) config('services.mistral.ocr_modell'),
            'rueckfall_moeglich' => $this->lokal->eingerichtet(),
            'ki_url' => is_string($kiUrl) && $kiUrl !== '' ? $kiUrl : null,
            'bedingungen' => $this->bedingungen(),
            'letzter_rueckfall' => self::rueckfall(),
            'letzter_test' => self::letzterTest(),
            'hintergrund' => self::hintergrund(),
            'zuletzt_gelesen' => $this->zuletztGelesen(),
            'zaehler' => self::zaehler(),
            // Lernende Erkennung (Fachkonzept 11.9): wie viel sie schon gelernt hat und wie oft sie richtig lag
            'lernen' => $this->lernen->eingeschaltet() ? $this->lernen->stand() : null,
        ];
    }

    /**
     * Ein Testaufruf an Mistral mit erfundenem Text, wie beim Auslesen eines Belegs. Kostet Bruchteile eines Cents.
     *
     * @return array{zeit: string, ok: bool, meldung: string}
     */
    public function testen(): array
    {
        $beginn = microtime(true);
        try {
            $antwort = $this->mistral->auslesen(
                'Lies Aussteller und Betrag. '.Feldantwort::struktur(['aussteller', 'betrag']),
                'Testladen Muster GmbH, Quittung, Betrag 12,50 EUR',
                Feldantwort::schema(['aussteller' => ['type' => 'string'], 'betrag' => ['type' => 'string']]),
            );
            $werte = Feldantwort::werte($antwort);
            $ergebnis = ['zeit' => now()->toIso8601String(), 'ok' => true, 'meldung' => sprintf(
                'Mistral antwortet in %.1f s: Aussteller „%s“, Betrag „%s“.',
                microtime(true) - $beginn, (string) ($werte['aussteller'] ?? ''), (string) ($werte['betrag'] ?? ''),
            )];
        } catch (\RuntimeException $e) {
            $ergebnis = ['zeit' => now()->toIso8601String(), 'ok' => false, 'meldung' => $e->getMessage()];
        }
        Cache::forever(self::TEST, $ergebnis);

        return $ergebnis;
    }

    /**
     * Was dieser Container von der KI-Wahl sieht. Der Zeitplan des Hintergrunds legt es jede Minute in sein
     * Lebenszeichen (App\Betrieb\Hintergrunddienst, 7.12.2026: Datei statt Datenbank-Cache).
     *
     * @return array{mistral: bool, schluessel: bool, rueckfall_moeglich: bool}
     */
    public function sichtDiesesContainers(): array
    {
        return [
            'mistral' => $this->wahl->mistral(),
            'schluessel' => $this->schluessel() !== '',
            'rueckfall_moeglich' => $this->lokal->eingerichtet(),
        ];
    }

    /** Von GewaehltesSprachmodell und GewaehlterTexterkenner: Mistral scheiterte, lokal sprang ein. */
    public static function rueckfallMerken(string $dienst, string $meldung): void
    {
        try {
            Cache::forever(self::RUECKFALL, ['zeit' => now()->toIso8601String(), 'dienst' => $dienst, 'meldung' => $meldung]);
        } catch (\Throwable) {
            // Nur Anzeige: Ein Fehler beim Merken darf das Lesen nicht aufhalten
        }
    }

    /**
     * Ein Aufruf an Mistral mit so vielen Seiten (0 bei reinem Text). Der Zähler je Monat zeigt in der Einrichtung, wie
     * oft Fundus Mistral fragt (23.11.2026). Nur Anzeige: nicht
     * atomar, ein seltener verlorener Zählschritt ist hinnehmbar.
     */
    public static function zaehlen(int $seiten): void
    {
        try {
            $schluessel = self::ZAEHLER.now()->format('Y-m');
            $alt = self::zaehler();
            Cache::put($schluessel, ['aufrufe' => $alt['aufrufe'] + 1, 'seiten' => $alt['seiten'] + max(0, $seiten)], now()->addMonths(13));
        } catch (\Throwable) {
            // Nur Anzeige: Ein Fehler beim Zählen darf das Lesen nicht aufhalten
        }
    }

    /** @return array{monat: string, aufrufe: int, seiten: int} */
    public static function zaehler(): array
    {
        $monat = now()->format('Y-m');
        $w = Cache::get(self::ZAEHLER.$monat);

        return ['monat' => $monat, 'aufrufe' => is_array($w) && is_int($w['aufrufe'] ?? null) ? $w['aufrufe'] : 0,
            'seiten' => is_array($w) && is_int($w['seiten'] ?? null) ? $w['seiten'] : 0];
    }

    /** Womit der jüngste Belegvorschlag gelesen wurde (Feld „verfahren“). */
    private function zuletztGelesen(): ?string
    {
        $verfahren = DB::table('ki_vorschlag')->where('art', 'beleg')->whereNotNull('verfahren')->orderByDesc('id')->value('verfahren');

        return is_string($verfahren) ? $verfahren : null;
    }

    private function schluessel(): string
    {
        $schluessel = config('services.mistral.schluessel');

        return is_string($schluessel) ? trim($schluessel) : '';
    }

    /** @return array{zeit: string, dienst: string, meldung: string}|null */
    private static function rueckfall(): ?array
    {
        $w = Cache::get(self::RUECKFALL);

        return is_array($w) && is_string($w['zeit'] ?? null) && is_string($w['dienst'] ?? null) && is_string($w['meldung'] ?? null)
            ? ['zeit' => $w['zeit'], 'dienst' => $w['dienst'], 'meldung' => $w['meldung']] : null;
    }

    /** @return array{zeit: string, ok: bool, meldung: string}|null */
    private static function letzterTest(): ?array
    {
        $w = Cache::get(self::TEST);

        return is_array($w) && is_string($w['zeit'] ?? null) && is_bool($w['ok'] ?? null) && is_string($w['meldung'] ?? null)
            ? ['zeit' => $w['zeit'], 'ok' => $w['ok'], 'meldung' => $w['meldung']] : null;
    }

    /** @return array{zeit: string, mistral: bool, schluessel: bool, rueckfall_moeglich: bool}|null */
    private static function hintergrund(): ?array
    {
        $inhalt = app(Hintergrunddienst::class)->zeitplanInhalt();
        $w = is_array($inhalt['ki'] ?? null) ? ['zeit' => $inhalt['zeit']] + $inhalt['ki'] : null;

        return is_array($w) && is_string($w['zeit'] ?? null)
            ? ['zeit' => $w['zeit'], 'mistral' => ($w['mistral'] ?? false) === true, 'schluessel' => ($w['schluessel'] ?? false) === true,
                'rueckfall_moeglich' => ($w['rueckfall_moeglich'] ?? false) === true] : null;
    }
}
