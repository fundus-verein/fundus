<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Models\User;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Testmail an mich (19.11.2026): Vor jedem Mailversand (Aussendung, Mahnungen, Vorabankündigungen, Antwort
 * auf eine Mail, Vorlage) kann man sich die Mail selbst schicken und im eigenen Postfach ansehen.
 *
 * Empfänger ist immer und nur die Adresse des angemeldeten Kontos; es gibt keinen Parameter für einen anderen
 * Empfänger. Die Testmail entsteht ohne Nachricht, ohne Zustellung und ohne Eintrag im Kommunikationsverlauf des
 * Partners: Sie ist keine Kommunikation mit ihm. Inhalt und Rahmen sind dieselben wie beim echten Versand
 * (Textsatz::email); der Betreff bekommt „[Test]“ davor, damit sie im Postfach nicht mit echter Post verwechselt wird.
 */
final class Testmail
{
    public function __construct(
        private readonly Vorlagen $vorlagen,
        private readonly Anhaenge $anhaenge,
    ) {}

    /**
     * Eine Vorlage, gesetzt für einen Partner (oder mit Beispielwerten), an die eigene Adresse.
     *
     * @param  array<string, string>  $zusatz  Werte der Platzhalter des Zwecks, wie der auslösende Bereich sie liefert
     * @return array{ok: bool, text: string}
     */
    public function ausVorlage(User $an, int $vorlageId, ?int $partnerId = null, array $zusatz = []): array
    {
        try {
            $tag = max(now()->toDateString(), (string) DB::table('vorlage_fassung')->where('vorlage_id', $vorlageId)->min('gilt_ab'));
            $v = $this->vorlagen->vorschau($vorlageId, $tag, $partnerId, $zusatz);
            $html = Textsatz::email($v['html'], $v['betreff'], $tag);
            // Die festen Anhänge der Fassung gehen mit, wie bei jeder Nachricht aus dieser Vorlage
            $fassung = $this->vorlagen->fassung($vorlageId, $tag);
            $fest = $fassung === null ? [] : $this->anhaenge->derFassung((int) $fassung->id);
            $anlagen = $this->anhaenge->dateien(array_map(fn (\stdClass $x): int => $x->id, $this->anhaenge->pruefen($fest, 0, $fest, $tag)));
        } catch (\DomainException $e) {
            return ['ok' => false, 'text' => $e->getMessage()];
        }

        return $this->senden($an, $v['betreff'], $html, $v['text'], $anlagen);
    }

    /**
     * Eine fertig gesetzte Mail (Rahmen schon drum) an die eigene Adresse, sofort statt über die Warteschlange.
     * Logo und Anhänge gehen mit wie beim echten Versand (Mailanhaenge).
     *
     * @param  list<array{name: string, mime: string, inhalt: string}>  $anlagen
     * @return array{ok: bool, text: string}
     */
    public function senden(User $an, string $betreff, string $html, string $text, array $anlagen = []): array
    {
        $adresse = $an->email;
        try {
            Mail::html($html, function (Message $m) use ($adresse, $betreff, $html, $text, $anlagen): void {
                $m->to($adresse)->subject('[Test] '.$betreff)->text($text);
                Mailanhaenge::anhaengen($m, $html, $anlagen);
            });
        } catch (\Throwable $e) {
            return ['ok' => false, 'text' => "Testmail an {$adresse} ließ sich nicht senden: ".mb_strimwidth(trim($e->getMessage()) ?: $e::class, 0, 300, ' …')];
        }

        return ['ok' => true, 'text' => "Testmail an {$adresse} abgeschickt."];
    }
}
