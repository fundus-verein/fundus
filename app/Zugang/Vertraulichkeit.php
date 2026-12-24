<?php

declare(strict_types=1);

namespace App\Zugang;

use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Verpflichtung auf Vertraulichkeit (Fachkonzept 17.7; Art. 29, 32 Abs. 4 DSGVO). Der Text steht im Vereinsparameter
 * verein.vertraulichkeitsverpflichtung; Fassung = der Tag, ab dem er gilt. Solange er leer ist, fragt Fundus nicht.
 * Die Middleware App\Http\Middleware\VertraulichkeitBestaetigen schickt jedes Konto ohne Bestätigung der geltenden
 * Fassung auf die Seite App\Filament\Seiten\Vertraulichkeit, bevor es irgendetwas anderes sieht.
 */
final class Vertraulichkeit
{
    public const string PARAMETER = 'verein.vertraulichkeitsverpflichtung';

    /** @return array{ab: string, text: string}|null die am Tag geltende Fassung, null ohne Text */
    public function fassungAm(string $tag): ?array
    {
        $zeile = (new Zeitreihe('parameter_wert', ['schluessel' => self::PARAMETER]))->am($tag);
        if ($zeile === null) {
            return null;
        }
        $text = json_decode((string) $zeile->wert, true, flags: JSON_THROW_ON_ERROR);

        return is_string($text) && trim($text) !== '' ? ['ab' => (string) $zeile->ab, 'text' => $text] : null;
    }

    /** Muss das Konto heute (noch) bestätigen? */
    public function offen(int $userId, string $heute): bool
    {
        $fassung = $this->fassungAm($heute);

        return $fassung !== null && ! DB::table('vertraulichkeitsverpflichtung')
            ->where('user_id', $userId)->where('fassung_ab', $fassung['ab'])->exists();
    }

    public function bestaetigen(int $userId, string $heute): void
    {
        $fassung = $this->fassungAm($heute) ?? throw new \DomainException('Der Verein hat keine Verpflichtung auf Vertraulichkeit hinterlegt.');
        DB::transaction(function () use ($userId, $fassung): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Vertraulichkeit bestätigen', bezug: 'user:'.$userId);
            DB::table('vertraulichkeitsverpflichtung')->insertOrIgnore(['user_id' => $userId, 'fassung_ab' => $fassung['ab']]);
        });
    }

    /** Zuletzt bestätigt (Tag und Fassung) je Konto, für die Benutzerverwaltung */
    public function zuletzt(int $userId): ?\stdClass
    {
        return DB::table('vertraulichkeitsverpflichtung')->where('user_id', $userId)->orderByDesc('fassung_ab')
            ->selectRaw('bestaetigt_am, fassung_ab::text as fassung_ab')->first();
    }
}
