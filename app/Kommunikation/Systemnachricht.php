<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Jobs\SystemnachrichtSenden;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Systemmails, die nicht über Aussendungen und Vorlagen laufen: Bestätigungslinks der öffentlichen Formulare,
 * Portal-Zugang, Rückfrage-Links, Änderungsmeldungen, Nachkontrolle, Prüfwert (Fachkonzept 15.2, 15.3, 4.2).
 *
 * Vorher schickte jeder Dienst selbst mit Mail::send und ging mit einem Fehler des Mailservers anders um.
 * Beim öffentlichen Mitgliedsantrag kam so eine Fehlerseite, der Eingang war aber schon gespeichert und
 * zählte gegen die Grenze je Adresse; der Bestätigungslink kam nie an. Hier gibt es genau zwei Wege:
 *
 *  - senden():  Standard. Die Mail geht erst nach dem Commit in die Warteschlange und wird bei einer
 *               Störung mehrfach wiederholt. Was die Mail auslöst, ist dann sicher gespeichert, und eine
 *               Störung des Mailservers erreicht die Person auf der Webseite nicht.
 *  - eilig():   Wie senden(), aber in der Warteschlange „eilig“ mit eigenem Arbeiter (docker/frankenphp/hintergrund.sh).
 *               Für Mails, auf die jemand gerade wartet: Anmelde-, Kennwort- und Bestätigungslinks. So steht ein
 *               Link, der nur Minuten gilt, nie hinter einer Versandwelle, KI-Lesung oder einem Export (27.11.2026).
 *  - sofort():  Nur, wenn der Aufrufer das Ergebnis festhalten muss (Nachkontrolle: wer wurde informiert).
 *               Ein Fehler wird gemeldet (report) und als false zurückgegeben, nie geworfen.
 *
 * Beide setzen den Vereinsnamen in die Daten der Ansicht und hängen ihn an den Betreff („… – Verein“). Die Ansicht
 * liefert nur den Text; Kopf mit Logo und Fuß kommen aus dem gemeinsamen Mail-Rahmen (Textsatz::email).
 *
 * Kennt der Aufrufer den Partner, steht die Mail nach dem Versand mit vollem Inhalt in der Tabelle systemmail und damit
 * im Kommunikationsverlauf (23.11.2026, Backlog 17). Links mit einem Schlüssel (Anmelde-, Bestätigungs- und
 * Zugangslinks) macht unkenntlich() vorher unbrauchbar: Wer den Verlauf sieht, soll sich damit nicht anmelden können.
 */
final class Systemnachricht
{
    /** Warteschlange für Links, auf die jemand am Bildschirm wartet; ein eigener Arbeiter holt sie zuerst ab */
    public const string EILIG = 'eilig';

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * @param  view-string  $ansicht  Blade-Ansicht mit dem Text der Mail (ohne Rahmen)
     * @param  array<string, mixed>  $daten  nur einfache Werte: sie gehen durch die Warteschlange
     */
    public function senden(string $an, string $betreff, string $ansicht, array $daten = [], ?int $partnerId = null): void
    {
        [$betreff, $daten] = $this->rahmen($betreff, $daten);
        SystemnachrichtSenden::dispatch($an, $betreff, $ansicht, $daten, $partnerId)->afterCommit();
    }

    /**
     * Wie senden(), aber mit Vorrang (Warteschlange „eilig“): für Anmelde-, Kennwort- und Bestätigungslinks.
     *
     * @param  view-string  $ansicht
     * @param  array<string, mixed>  $daten
     */
    public function eilig(string $an, string $betreff, string $ansicht, array $daten = [], ?int $partnerId = null): void
    {
        [$betreff, $daten] = $this->rahmen($betreff, $daten);
        SystemnachrichtSenden::dispatch($an, $betreff, $ansicht, $daten, $partnerId)->onQueue(self::EILIG)->afterCommit();
    }

    /**
     * @param  view-string  $ansicht
     * @param  array<string, mixed>  $daten
     */
    public function sofort(string $an, string $betreff, string $ansicht, array $daten = [], ?int $partnerId = null): bool
    {
        [$betreff, $daten] = $this->rahmen($betreff, $daten);
        try {
            self::verschicken($an, $betreff, $ansicht, $daten, $partnerId);

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Wirklich verschicken; wirft bei einer Störung, damit die Warteschlange es wiederholt.
     *
     * @param  view-string  $ansicht
     * @param  array<string, mixed>  $daten
     */
    public static function verschicken(string $an, string $betreff, string $ansicht, array $daten, ?int $partnerId = null): void
    {
        // Derselbe Rahmen wie bei jeder Vereinsmail, mit Logo rechts oben (5.4.0); Erscheinungsbild vom Versandtag
        $text = view()->make($ansicht, $daten)->render();
        $html = Textsatz::email($text, $betreff, now()->toDateString(), $partnerId);
        Mail::html($html, function (Message $nachricht) use ($an, $betreff, $html): void {
            $nachricht->to($an)->subject($betreff);
            Mailanhaenge::anhaengen($nachricht, $html);
        });
        if ($partnerId !== null) {
            // Erst nach dem Versand: Im Verlauf steht nur, was wirklich hinausging. Nur der Text, ohne Rahmen und Logo
            DB::table('systemmail')->insert(['partner_id' => $partnerId, 'an' => $an, 'betreff' => $betreff, 'inhalt_html' => self::unkenntlich($text)]);
        }
    }

    /**
     * Links mit einem Schlüssel unkenntlich machen: Adressen mit einem langen Zeichenblock (Token, Signatur) oder einem
     * Parameter token/signature. Links wie Impressum und Datenschutz bleiben.
     */
    public static function unkenntlich(string $html): string
    {
        return (string) preg_replace_callback('~https?://[^\s"<>]+~i', fn (array $treffer): string => preg_match('~[A-Za-z0-9_-]{20,}|[?&](token|signature)=~i', $treffer[0]) === 1
            ? '(Link unkenntlich)' : $treffer[0], $html);
    }

    /**
     * @param  array<string, mixed>  $daten
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function rahmen(string $betreff, array $daten): array
    {
        $verein = $this->parameter->vereinsname(now()->toDateString());

        return [$betreff.' – '.$verein, ['verein' => $verein, ...$daten]];
    }
}
