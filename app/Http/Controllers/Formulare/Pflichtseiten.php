<?php

declare(strict_types=1);

namespace App\Http\Controllers\Formulare;

use App\Vereinsparameter\Vereinsparameter;
use Illuminate\View\View;

/** Impressum und Datenschutzhinweise des Vereins (Fachkonzept 15.4), Texte aus den Vereinsparametern. */
final class Pflichtseiten
{
    public function __construct(private readonly Vereinsparameter $parameter) {}

    public function impressum(): View
    {
        return $this->seite('Impressum', 'verein.impressum');
    }

    public function datenschutz(): View
    {
        return $this->seite('Datenschutzhinweise', 'verein.datenschutzhinweise');
    }

    private function seite(string $titel, string $schluessel): View
    {
        $text = $this->parameter->wert($schluessel, now()->toDateString());
        abort_unless(is_string($text) && trim($text) !== '', 404);

        return view('formulare.text', ['titel' => $titel, 'text' => $text]);
    }
}
