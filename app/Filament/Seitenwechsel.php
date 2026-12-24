<?php

declare(strict_types=1);

namespace App\Filament;

/**
 * Seitenwechsel ohne Neuladen in der Verwaltung (Filament-SPA-Modus, 30.11.2026, E-54).
 *
 * Mit ->spa() setzt Filament an seine Links (Seitenleiste, Reiter, Aktionen mit ->url()) „wire:navigate“:
 * Livewire holt die nächste Seite im Hintergrund und tauscht nur den Inhalt aus. Das ist flüssiger, besonders
 * als installierte App (App\Http\Controllers\Verwaltung\AppManifest).
 *
 * Ausnahmen: Adressen, die keine Seite der Verwaltung liefern. Eine Datei (PDF, Anlage, Export) würde
 * „wire:navigate“ per fetch laden statt herunterzuladen oder im neuen Reiter zu zeigen; Portal und öffentliche
 * Formulare haben ein anderes Layout. Die Muster prüft Filament mit Str::is() gegen die ganze Adresse.
 * SeitenwechselTest stellt sicher, dass jede eigene Route unter /verwaltung hier steht.
 *
 * Bewusst ohne Vorladen beim Überfahren (wire:navigate.hover): Jeder Seitenaufruf ist ein Lesezugriff
 * im Zugriffsprotokoll (Fachkonzept 17); Vorladen würde Zugriffe eintragen, die nie stattfanden.
 */
final class Seitenwechsel
{
    /** @var list<string> */
    public const array AUSNAHMEN = [
        // Dateien der Verwaltung (VerwaltungPanelProvider::authenticatedRoutes)
        '*/verwaltung/dokumente/*',
        '*/verwaltung/e-mails/*/anlage/*',
        '*/verwaltung/pdf/*',
        '*/verwaltung/vereins-export/*',
        '*/verwaltung/kassenberichte/*/zaehlprotokoll',
        '*/verwaltung/handbuch/bilder/*',
        // Installierbare App: Manifest, Symbole, Service Worker, Offline-Seite (App\Http\Controllers\Verwaltung)
        '*/verwaltung/app/*',
        // alles außerhalb der Verwaltung
        '*/portal',
        '*/portal/*',
        '*/p',
        '*/p/*',
        '*/formulare/*',
        '*/kalender/*',
    ];
}
