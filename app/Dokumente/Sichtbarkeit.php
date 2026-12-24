<?php

declare(strict_types=1);

namespace App\Dokumente;

use App\Models\User;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Wer welches Dokument sehen darf (Fachkonzept 11.7: „Die Suche zeigt nur Dokumente, die die
 * Rolle sehen darf“).
 *
 *   klassifiziert  wer das Recht der Hauptklasse hat (z. B. Rechnung → Kassenbuch einzeln sehen) und das jeder
 *                  weiteren fachlichen Klasse (18.12.2026: die strengste Klasse gilt). Ordnungsklassen
 *                  (nur_ordnung, z. B. „Sommerfest 2026“) haben kein Recht und sieht jede Person.
 *   noch neu       wer Dokumente ablegen und klassifizieren darf; sonst weiß niemand, was es ist
 *
 * Klassifizieren darf nur, wer Dokumente bearbeiten darf, und nur in Arten, die er selbst sehen
 * kann (Matrix 4.3: „nur sichtbare Dokumentklassen“). Sonst könnte man ein Dokument versehentlich
 * vor sich selbst verstecken.
 */
final class Sichtbarkeit
{
    public function __construct(private readonly Berechtigungen $berechtigungen) {}

    /**
     * Schlüssel der Dokumentklassen, die die Person heute sehen darf.
     *
     * @return list<string>
     */
    public function arten(int $userId): array
    {
        $rechte = $this->rechte($userId);

        return array_values(DB::table('dokumentklasse')
            ->where(fn (Builder $query) => $query->whereIn('recht_sehen', $rechte === [] ? [''] : $rechte)->orWhere('nur_ordnung', true))
            ->orderBy('reihenfolge')
            ->pluck('schluessel')
            ->map(fn (mixed $s): string => (string) $s)
            ->all());
    }

    /** Darf die Person neue, noch nicht klassifizierte Dokumente sehen und Dokumente bearbeiten? */
    public function darfBearbeiten(int $userId): bool
    {
        return in_array(Recht::DokumenteBearbeiten->value, $this->rechte($userId), true);
    }

    public function darfSehen(int $userId, ?string $dokumentklasse): bool
    {
        return $dokumentklasse === null
            ? $this->darfBearbeiten($userId)
            : in_array($dokumentklasse, $this->arten($userId), true);
    }

    /**
     * Darf die Person dieses Dokument sehen: Hauptklasse und alle weiteren Klassen (strengste gilt)? Für Stellen, die ein
     * einzelnes Dokument zeigen (Vorschau, Herunterladen, Anhang).
     */
    public function darfDokumentSehen(int $userId, int $dokumentId): bool
    {
        $haupt = DB::table('dokument')->where('id', $dokumentId)->first(['dokumentklasse']);
        if ($haupt === null || ! $this->darfSehen($userId, $haupt->dokumentklasse === null ? null : (string) $haupt->dokumentklasse)) {
            return false;
        }

        return $this->weitereErlaubt($userId, [$dokumentId]) === [$dokumentId];
    }

    /**
     * Von diesen Dokumenten die, deren weitere Klassen die Person alle sehen darf (die Hauptklasse prüft der Aufrufer).
     *
     * @param  list<int>  $dokumentIds
     * @return list<int>
     */
    public function weitereErlaubt(int $userId, array $dokumentIds): array
    {
        if ($dokumentIds === []) {
            return [];
        }
        $arten = $this->arten($userId);
        $gesperrt = DB::table('dokument_klasse')->whereIn('dokument_id', $dokumentIds)->whereNotIn('dokumentklasse', $arten === [] ? [''] : $arten)
            ->distinct()->pluck('dokument_id')->map(fn (mixed $id): int => (int) $id)->all();

        return array_values(array_diff($dokumentIds, $gesperrt));
    }

    /**
     * Eine Abfrage auf `dokument` auf die sichtbaren Dokumente einschränken.
     *
     * @param  Builder|EloquentBuilder<covariant \Illuminate\Database\Eloquent\Model>  $abfrage
     */
    public function einschraenken(int $userId, Builder|EloquentBuilder $abfrage): void
    {
        $arten = $this->arten($userId);
        $neue = $this->darfBearbeiten($userId);

        $abfrage->where(function (Builder|EloquentBuilder $query) use ($arten, $neue): void {
            $query->whereIn('dokument.dokumentklasse', $arten === [] ? [''] : $arten);
            if ($neue) {
                $query->orWhereNull('dokument.dokumentklasse');
            }
        });
        // Jede weitere Klasse muss die Person auch sehen dürfen (strengste gilt, 18.12.2026)
        $abfrage->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('dokument_klasse as wk')
            ->whereColumn('wk.dokument_id', 'dokument.id')->whereNotIn('wk.dokumentklasse', $arten === [] ? [''] : $arten));
    }

    /**
     * Rechte heute, über das Gate, damit auch eine Sperre des Kontos greift.
     *
     * @return list<string>
     */
    private function rechte(int $userId): array
    {
        // Meist fragt die angemeldete Person selbst; ihr Konto hat die Anmeldung in dieser Anfrage schon gelesen
        $user = Auth::id() === $userId ? Auth::user() : User::find($userId);
        if ($user === null) {
            return [];
        }
        $gate = Gate::forUser($user);

        return array_values(array_map(
            fn (Recht $recht): string => $recht->value,
            array_filter(
                $this->berechtigungen->rechteAm($userId, now()->toDateString()),
                fn (Recht $recht): bool => $gate->allows($recht->value),
            ),
        ));
    }
}
