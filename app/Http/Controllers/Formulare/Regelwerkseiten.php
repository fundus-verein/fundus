<?php

declare(strict_types=1);

namespace App\Http\Controllers\Formulare;

use App\Dokumente\Dokumente;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Öffentliche Regelwerke in der geltenden Fassung, mit früheren und angekündigten (Fachkonzept 12.5, 15.1). */
final class Regelwerkseiten
{
    private const string FASSUNGEN = "select f.id, r.bezeichnung, f.nummer, f.aenderungen, regelwerk_fassung_wirksam(f)::text as ab,
               case when regelwerk_fassung_wirksam(f) is null or regelwerk_fassung_wirksam(f) > ?::date then 'kommt' when f.id = regelwerk_fassung_am(r.id, ?::date) then 'gilt' else 'frueher' end as stand, f.gilt_ab::text as gilt_ab
          from regelwerk r join regelwerk_fassung f on f.regelwerk_id = r.id and f.gilt_ab is not null where r.oeffentlich";

    public function __invoke(): View
    {
        $heute = now()->toDateString();
        $zeilen = DB::select(self::FASSUNGEN.' order by r.bezeichnung, f.nummer desc', [$heute, $heute]);

        return view('formulare.regelwerke', ['regelwerke' => collect($zeilen)->groupBy('bezeichnung')]);
    }

    public function wortlaut(int $fassung): StreamedResponse
    {
        $heute = now()->toDateString();
        DB::selectOne(self::FASSUNGEN.' and f.id = ?', [$heute, $heute, $fassung]) ?? abort(404);

        return self::pdf($fassung);
    }

    public static function pdf(int $fassung): StreamedResponse
    {
        $v = DB::selectOne('select v.sha256, v.dateiname, v.mime from regelwerk_fassung f join dokument_version v on v.dokument_id = f.dokument_id where f.id = ? order by v.id desc limit 1', [$fassung]);
        abort_if($v === null || $v->mime !== 'application/pdf', 404);
        $pfad = Dokumente::ablagepfad((string) $v->sha256);
        abort_unless(Dokumente::ablage()->exists($pfad), 404);

        return Dokumente::ablage()->response($pfad, (string) $v->dateiname, ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'"]);
    }
}
