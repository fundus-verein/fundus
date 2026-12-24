<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Dokumente\Dokumente;
use App\Models\User;
use App\Partner\Zusammenfuehrung;
use App\Portal\EigeneMerkmale;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Portal › Spenden und Zuwendungsbestätigungen (Fachkonzept 15.2, 9.2). Herunterladen lassen sich nur elektronische. */
final class Spenden
{
    public function __construct(private readonly EigeneMerkmale $merkmale, private readonly Zusammenfuehrung $zusammenfuehrung) {}

    public function __invoke(): View
    {
        $personen = $this->personen();

        return view('portal.spenden', [
            'spenden' => DB::table('spende')->whereIn('partner_id', $personen)->whereNull('storniert_am')->orderByDesc('datum')->orderByDesc('id')->get(['datum', 'art', 'betrag', 'sache']),
            'bestaetigungen' => DB::table('zuwendungsbestaetigung')->whereIn('partner_id', $personen)->whereNull('storniert_am')->orderByDesc('id')->get(['id', 'nummer', 'ausgestellt_am', 'betrag', 'form']),
        ]);
    }

    public function bestaetigung(int $bestaetigung): StreamedResponse
    {
        $b = DB::table('zuwendungsbestaetigung as z')->join('dokument_version as v', 'v.dokument_id', '=', 'z.dokument_id')->where('z.id', $bestaetigung)->whereIn('z.partner_id', $this->personen())
            ->whereNull('z.storniert_am')->where('z.form', 'elektronisch')->orderByDesc('v.id')->first(['v.sha256', 'v.dateiname']) ?? abort(404);
        $pfad = Dokumente::ablagepfad((string) $b->sha256);
        abort_unless(Dokumente::ablage()->exists($pfad), 404);

        return Dokumente::ablage()->download($pfad, (string) $b->dateiname, ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /** @return list<int> */
    private function personen(): array
    {
        $user = Auth::guard('portal')->user();
        $partner = ($user instanceof User ? $this->merkmale->partnerDesKontos($user->id) : null) ?? abort(403);

        return $this->zusammenfuehrung->alle($partner);
    }
}
