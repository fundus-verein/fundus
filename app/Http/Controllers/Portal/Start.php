<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Models\User;
use App\Portal\EigeneMerkmale;
use App\Portal\Portaldateien;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Startseite des Portals mit „Meine Angaben“: die freien Merkmale, die der Verein im Portal freigegeben hat
 * (Fachkonzept 15.2). Jede Änderung fragt „Ab wann gilt das?“, frühestens ab heute.
 */
final class Start
{
    public function __construct(private readonly EigeneMerkmale $merkmale) {}

    public function __invoke(): View
    {
        $user = $this->user();

        return view('portal.start', [
            'name' => $user->name,
            'dateien' => count(app(Portaldateien::class)->fuer($this->partner($user), now()->toDateString())),
            'merkmale' => $this->merkmale->liste($this->partner($user), now()->toDateString()),
        ]);
    }

    public function merkmalSpeichern(Request $request): RedirectResponse
    {
        $daten = $request->validate([
            'definition' => ['required', 'integer'],
            'wert' => ['nullable', 'string', 'max:500'],
            'ab' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], ['ab.after_or_equal' => 'Eine Änderung gilt frühestens ab heute.']);

        try {
            $this->merkmale->setzen($this->partner($this->user()), (int) $daten['definition'], $daten['ab'], $daten['wert'] ?? null);
        } catch (\DomainException $e) {
            return back()->withErrors(['wert' => $e->getMessage()]);
        }

        return back()->with('status', 'Gespeichert. Danke!');
    }

    private function user(): User
    {
        $user = Auth::guard('portal')->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }

    private function partner(User $user): int
    {
        return (int) DB::table('benutzer_partner')->where('user_id', $user->id)->whereRaw('gueltig @> current_date')->value('partner_id');
    }
}
