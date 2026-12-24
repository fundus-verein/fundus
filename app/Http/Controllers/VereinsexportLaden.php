<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Ablage\Exportanforderungen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Download eines Vereins-Exports: nur die Person, die ihn angefordert hat, und nur bis zum Ablauf (18.4 a). */
final class VereinsexportLaden
{
    public function __invoke(Request $request, int $id, Exportanforderungen $anforderungen): BinaryFileResponse
    {
        $userId = $request->user()?->getAuthIdentifier();
        abort_unless(is_int($userId), 404);
        try {
            $pfad = $anforderungen->laden($id, $userId);
        } catch (\DomainException) {
            abort(404);
        }

        return response()->download($pfad, (string) DB::table('vereinsexport_anforderung')->where('id', $id)->value('dateiname'),
            ['Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store']);
    }
}
