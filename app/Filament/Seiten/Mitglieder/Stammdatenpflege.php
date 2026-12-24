<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Reiterzaehler;
use Filament\Pages\Page;

/**
 * Reiter „Stammdatenpflege“ im Bereich Mitglieder (30.11.2026): Adressabgleich, Dubletten, gleiche E-Mail-Adresse und
 * gleiche IBAN als Unterreiter einer gemeinsamen Pflege, statt verstreut (Dubletten saßen hinter einem Knopf der Partnerliste).
 * Nur der erste Unterreiter steht in der Reiterleiste des Bereichs; er leuchtet für alle vier und zählt ihre offenen Punkte
 * zusammen. Die Unterreiter selbst zeigt jede der Seiten über ihrer Liste (unterreiter()).
 */
final class Stammdatenpflege
{
    public const string TITEL = 'Stammdatenpflege';

    /** @return list<class-string<Page&Unterreiter>> in der Reihenfolge der Unterreiter */
    public static function seiten(): array
    {
        return [Adressabgleichliste::class, Dublettenliste::class, GleicheEmailliste::class, GleicheIbanliste::class];
    }

    /** @return list<string> Routen aller Unterreiter, für den hervorgehobenen Reiter */
    public static function routen(): array
    {
        return array_map(fn (string $seite): string => $seite::getRouteName(), self::seiten());
    }

    /** Offene Punkte aller Unterreiter zusammen, nur die, die die Person öffnen darf */
    public static function anzahl(): int
    {
        return array_sum(array_map(fn (string $seite): int => $seite::canAccess() ? Reiterzaehler::anzahl($seite::getUrl()) : 0, self::seiten()));
    }

    /**
     * Die Unterreiter als HTML, dazu die Marke, dass Partnerlinks dieser Listen im Seitenpanel öffnen (teile/partnerpanel, das
     * seit 5.12.2026 an jeder Seite hängt); $aktiv ist die Seite, auf der man steht
     */
    public static function unterreiter(string $aktiv): string
    {
        $reiter = [];
        foreach (self::seiten() as $seite) {
            if (! $seite::canAccess()) {
                continue;
            }
            $anzahl = Reiterzaehler::anzahl($seite::getUrl());
            $reiter[] = ['titel' => $seite::unterreiterTitel(), 'url' => $seite::getUrl(), 'aktiv' => $seite === $aktiv, 'anzahl' => $anzahl > 0 ? (string) $anzahl : null];
        }

        return view('filament.teile.unterreiter', ['reiter' => $reiter])->render().'<span data-partnerpanel-liste hidden></span>';
    }
}
