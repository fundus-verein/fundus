<?php

declare(strict_types=1);

namespace App\Portal;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;

/**
 * Die Portalsitzung im Browser beenden (Fachkonzept 15.2, 17).
 *
 * Gebraucht vom Knopf „Abmelden“ und, zur Sicherheit, von Seiten, auf denen ein anderer Mensch am selben Gerät landen
 * kann (27.11.2026): /portal/anmelden und der Code aus dem Brief
 * (/p/CODE). Typischer Fall ist ein Familien-Tablet, auf dem noch jemand angemeldet ist.
 *
 * Nur das Portal (Sicherheitsprüfung 19.11.2026, N3): Verwaltung und Portal teilen sich im selben Browser eine Sitzung.
 * Ist dort noch die Verwaltung angemeldet, bekommt die Sitzung nur eine neue Kennung und ein neues CSRF-Token, statt
 * ganz verworfen zu werden; sonst wird sie verworfen. Die Abmeldung landet über das Laravel-Ereignis im Anmeldeprotokoll.
 */
final class Portalsitzung
{
    public const string HINWEIS_ABGEMELDET = 'Sie waren noch im Portal angemeldet und sind jetzt zur Sicherheit abgemeldet.';

    public function __construct(private readonly EigeneMerkmale $merkmale) {}

    public function angemeldet(): ?User
    {
        $user = Auth::guard('portal')->user();

        return $user instanceof User ? $user : null;
    }

    /** Person (Partner) des angemeldeten Portalkontos, falls eines angemeldet ist */
    public function partner(): ?int
    {
        $user = $this->angemeldet();

        return $user === null ? null : $this->merkmale->partnerDesKontos((int) $user->id);
    }

    public function abmelden(Request $request): void
    {
        Auth::guard('portal')->logout();
        if (Auth::guard('web')->check()) {
            $request->session()->migrate(true);
        } else {
            $request->session()->invalidate();
        }
        $request->session()->regenerateToken();
    }

    /** Zur Sicherheit abmelden und das auf der gerade erzeugten Seite sagen (nur für diese Anfrage, nicht für die nächste) */
    public function sicherheitshalberAbmelden(Request $request): void
    {
        $this->abmelden($request);
        $sitzung = $request->session();
        if ($sitzung instanceof Store) {
            $sitzung->now('status', self::HINWEIS_ABGEMELDET);
        }
    }
}
