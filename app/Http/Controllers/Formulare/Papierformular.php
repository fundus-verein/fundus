<?php

declare(strict_types=1);

namespace App\Http\Controllers\Formulare;

use App\Regelwerke\Papiervorlagen;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/** Formular zum Ausdrucken neben dem offenen Online-Formular (Fachkonzept 12.5). Kurz zwischengespeichert, weil der Satz Zeit kostet. */
final class Papierformular
{
    public function __invoke(Papiervorlagen $vorlagen, string $art): Response
    {
        abort_unless($vorlagen->oeffentlich($art), 404);
        $tag = now()->toDateString();
        $pdf = base64_decode((string) Cache::remember("papierformular:{$art}:{$tag}", 300, fn (): string => base64_encode($vorlagen->pdf($art, $tag))), true);

        return response((string) $pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$art.'.pdf"', 'X-Content-Type-Options' => 'nosniff']);
    }
}
