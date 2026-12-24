<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Models\User;
use App\Portal\EigeneBeitraege;
use App\Portal\EigeneMerkmale;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Portal › Meine Beiträge (Fachkonzept 15.2): nur lesen. Die Person kommt über ihr Konto, nie über eine Nummer aus der Anfrage.
 */
final class Beitraege
{
    public function __construct(private readonly EigeneBeitraege $beitraege, private readonly EigeneMerkmale $merkmale) {}

    public function __invoke(): View
    {
        $user = Auth::guard('portal')->user();
        $partner = $user instanceof User ? $this->merkmale->partnerDesKontos($user->id) : null;
        if ($partner === null) {
            abort(403);
        }

        return view('portal.beitraege', ['uebersicht' => $this->beitraege->uebersicht($partner, now()->toDateString())]);
    }
}
