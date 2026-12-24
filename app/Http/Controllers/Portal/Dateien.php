<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Dokumente\Dokumente;
use App\Models\User;
use App\Portal\EigeneMerkmale;
use App\Portal\Portaldateien;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Portal › Dateien des Vereins (Fachkonzept 15.2). Ob die Person eine Datei sehen darf, prüft jeder Abruf neu. */
final class Dateien
{
    public function __construct(private readonly Portaldateien $dateien, private readonly EigeneMerkmale $merkmale) {}

    public function __invoke(): View
    {
        return view('portal.dateien', ['dateien' => $this->dateien->fuer($this->partner(), now()->toDateString())]);
    }

    public function datei(int $datei): StreamedResponse
    {
        foreach ($this->dateien->fuer($this->partner(), now()->toDateString()) as $d) {
            if ((int) $d->id === $datei) {
                $pfad = Dokumente::ablagepfad((string) $d->sha256);
                abort_unless(Dokumente::ablage()->exists($pfad), 404);

                return Dokumente::ablage()->response($pfad, (string) $d->dateiname, ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store',
                    'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'"]);
            }
        }
        abort(404);
    }

    private function partner(): int
    {
        $user = Auth::guard('portal')->user();

        return ($user instanceof User ? $this->merkmale->partnerDesKontos($user->id) : null) ?? abort(403);
    }
}
