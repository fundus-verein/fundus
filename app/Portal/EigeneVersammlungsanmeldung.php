<?php

declare(strict_types=1);

namespace App\Portal;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vorstand\GeboreneStimmberechtigte;
use App\Vorstand\Versammlungen;
use Illuminate\Support\Facades\DB;

/**
 * Anmeldung zur Mitgliederversammlung im Portal (Fachkonzept 14.1, 15.2).
 *
 * Das Mitglied sieht die Versammlungen, zu denen eingeladen ist und die noch nicht stattgefunden haben, mit Ort,
 * Zeit, Form und Tagesordnung, und meldet sich vor Ort oder online an oder wieder ab. Die Anmeldung verleiht kein
 * Stimmrecht: Wer eine Stimme hat, legt die Teilnehmerliste zum Stichtag fest (I71). Das Portal sagt dem Mitglied
 * nur, ob es nach heutigem Stand stimmberechtigt wäre.
 *
 * Die Person kommt über ihr Konto, nie über eine Nummer aus der Anfrage; die Datenbank prüft das noch einmal
 * (Trigger versammlung_anmeldung_pruefen).
 */
final class EigeneVersammlungsanmeldung
{
    public function __construct(private readonly Versammlungen $versammlungen, private readonly GeboreneStimmberechtigte $stimmberechtigte) {}

    /**
     * @return list<array{id: int, art: string, datum: string, beginn: string, ort: string, form: string, form_text: string, zugangsweg: string|null,
     *     tagesordnung: list<array{nummer: int, titel: string, beschreibung: string|null}>, angemeldet: string|null, stimmberechtigt: bool,
     *     teilnahmearten: array<string, string>}>
     */
    public function liste(int $partnerId): array
    {
        $liste = [];
        foreach (DB::table('versammlung')->where('status', 'eingeladen')->where('datum', '>=', now()->toDateString())->orderBy('datum')->get() as $v) {
            $anmeldung = DB::table('versammlung_anmeldung')->where('versammlung_id', $v->id)->where('partner_id', $partnerId)->whereNull('abgemeldet_am')->first();
            $stimme = collect($this->stimmberechtigte->stimmberechtigte((string) $v->stichtag_stimmrecht))->contains(fn (array $p): bool => $p['partner_id'] === $partnerId);
            $liste[] = [
                'id' => (int) $v->id,
                'art' => Versammlungen::ARTEN[$v->art] ?? (string) $v->art,
                'datum' => (string) $v->datum,
                'beginn' => substr((string) $v->beginn, 0, 5),
                'ort' => (string) $v->ort,
                'form' => (string) $v->form,
                'form_text' => Versammlungen::FORMEN[$v->form] ?? (string) $v->form,
                'zugangsweg' => $v->zugangsweg,
                'tagesordnung' => array_map(fn (\stdClass $t): array => ['nummer' => (int) $t->nummer, 'titel' => (string) $t->titel, 'beschreibung' => $t->beschreibung], $this->versammlungen->tagesordnung((int) $v->id)),
                'angemeldet' => $anmeldung?->teilnahme,
                'stimmberechtigt' => $stimme,
                'teilnahmearten' => self::arten((string) $v->form),
            ];
        }

        return $liste;
    }

    /** @throws \DomainException */
    public function anmelden(int $partnerId, int $versammlungId, string $teilnahme): void
    {
        $v = DB::table('versammlung')->where('id', $versammlungId)->first();
        if ($v === null || $v->status !== 'eingeladen') {
            throw new \DomainException('Zu dieser Versammlung kann man sich nicht anmelden.');
        }
        if ($v->datum < now()->toDateString()) {
            throw new \DomainException('Die Versammlung hat schon stattgefunden.');
        }
        if (! array_key_exists($teilnahme, self::arten((string) $v->form))) {
            throw new \DomainException('Diese Art der Teilnahme gibt es bei dieser Versammlung nicht.');
        }

        DB::transaction(function () use ($partnerId, $versammlungId, $teilnahme): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Portal, 'Im Portal zur Versammlung angemeldet', bezug: "versammlung:{$versammlungId}");
            // Eine frühere Abmeldung wird zurückgenommen; die Vorgeschichte steht im Änderungsprotokoll
            DB::statement(
                'INSERT INTO versammlung_anmeldung (versammlung_id, partner_id, teilnahme) VALUES (?, ?, ?)
                 ON CONFLICT (versammlung_id, partner_id) DO UPDATE SET teilnahme = EXCLUDED.teilnahme, angemeldet_am = now(), abgemeldet_am = NULL',
                [$versammlungId, $partnerId, $teilnahme],
            );
        });
    }

    /** @throws \DomainException */
    public function abmelden(int $partnerId, int $versammlungId): void
    {
        $zeile = DB::table('versammlung_anmeldung')->where('versammlung_id', $versammlungId)->where('partner_id', $partnerId)->whereNull('abgemeldet_am')->first()
            ?? throw new \DomainException('Sie sind zu dieser Versammlung nicht angemeldet.');

        DB::transaction(function () use ($zeile, $versammlungId): void {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Portal, 'Im Portal von der Versammlung abgemeldet', bezug: "versammlung:{$versammlungId}", kommentar: 'Abmeldung durch das Mitglied');
            DB::table('versammlung_anmeldung')->where('id', $zeile->id)->update(['abgemeldet_am' => DB::raw('now()')]);
        });
    }

    /** @return array<string, string> Teilnahmearten, die die Form der Versammlung erlaubt */
    private static function arten(string $form): array
    {
        return match ($form) {
            'virtuell' => ['online' => 'online'],
            'hybrid' => ['praesenz' => 'vor Ort', 'online' => 'online'],
            default => ['praesenz' => 'vor Ort'],
        };
    }
}
