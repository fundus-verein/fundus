<?php

declare(strict_types=1);

namespace App\Http\Controllers\Formulare;

use App\Kommunikation\Abmeldelink;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Abmeldelink aus einer E-Mail (Fachkonzept 11.3, Art. 21 DSGVO). Wie beim Bestätigungslink zeigt der Link nur eine Seite
 * mit Knopf: Virenscanner und Vorschaufunktionen der Mail-Programme rufen Links ab, und das darf niemanden abmelden.
 */
final class Abbestellen
{
    public function __construct(private readonly Abmeldelink $abmeldelink) {}

    public function zeigen(int $partner, string $zweck): View
    {
        return view('formulare.abbestellen', ['bezeichnung' => $this->bezeichnung($zweck), 'erledigt' => null]);
    }

    public function abbestellen(int $partner, string $zweck): View
    {
        $bezeichnung = $this->bezeichnung($zweck);
        abort_unless(DB::table('partner')->where('id', $partner)->exists(), 404);
        $neu = $this->abmeldelink->abbestellen($partner, $zweck);

        return view('formulare.abbestellen', [
            'bezeichnung' => $bezeichnung,
            'erledigt' => $neu ? 'Sie sind abgemeldet. Diese E-Mails bekommen Sie nicht mehr.' : 'Sie waren schon abgemeldet.',
        ]);
    }

    private function bezeichnung(string $zweck): string
    {
        return Abmeldelink::bezeichnung($zweck) ?? abort(404);
    }
}
