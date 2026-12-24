<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

use Filament\Actions\ActionGroup;

/**
 * Menü „⋮“ einer Tabellenzeile, das der Browser erst beim Öffnen aufbaut (Audit 22.12.2026, P7).
 *
 * Filament schreibt jedes Menü fertig in die Seite. Im Kassenbuch sind das bei 50 Zeilen rund 2.100 von 6.600 Elementen
 * mit ihren Klicks und Tooltips, die der Browser beim Laden alle einrichtet, obwohl kaum je ein Menü aufgeht. Hier steht der
 * Inhalt in einem <template>: Der Browser liest ihn, richtet ihn aber nicht ein. resources/js/zeilenmenue.js holt ihn
 * heraus, sobald jemand das Menü öffnet. Gemessen: Kassenbuch blockiert den Browser beim Laden rund 0,4 statt 0,65 s (Median aus neun Läufen).
 *
 * Eingehängt als Ersatz für ActionGroup (AppServiceProvider); alle anderen Gruppen bleiben, wie Filament sie zeichnet.
 */
final class Zeilenmenue extends ActionGroup
{
    public function toEmbeddedHtml(): string
    {
        $html = parent::toEmbeddedHtml();
        if (! $this->hasDropdown() || $this->getTable() === null || $this->getRecord() === null) {
            return $html;
        }
        // Inhalt des Panels zwischen role="menu" … > und den letzten zwei </div>. Baut Filament das Menü einmal anders auf,
        // bleibt es unverändert (ZeilenmenueTest meldet das).
        if (preg_match('/^(.*?role="menu"[^>]*>)(.*)(<\/div>\s*<\/div>\s*)$/s', $html, $teile) !== 1) {
            return $html;
        }

        // Der Schlüssel hängt am Inhalt: Ändert er sich (z. B. nach dem Festschreiben), tauscht Livewire das <template> aus
        return $teile[1].'<template data-fu-zeilenmenue wire:key="menue-'.md5($teile[2]).'">'.$teile[2].'</template>'.$teile[3];
    }
}
