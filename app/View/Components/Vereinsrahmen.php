<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Kommunikation\Erscheinungsbild;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\View\Component;

/**
 * Gemeinsame Daten der Rahmen für öffentliche Formulare und Portal: Name des Vereins (Vereinsparameter
 * verein.name), Logo und Browser-Symbol. Stand vorher wörtlich in beiden Komponenten.
 */
abstract class Vereinsrahmen extends Component
{
    public string $verein;

    /** @var array{adresse: string, alt: string}|null */
    public ?array $logo;

    /** Browser-Symbol aus dem Vereinslogo (data:-Adresse); ohne Logo bleibt das Fundus-Symbol */
    public ?string $favicon;

    public function __construct(Vereinsparameter $parameter, public ?string $titel = null)
    {
        $this->verein = (string) ($parameter->wert('verein.name', now()->toDateString()) ?? config('app.name'));
        $this->logo = Erscheinungsbild::webLogo(now()->toDateString());
        $this->favicon = Erscheinungsbild::favicon(now()->toDateString());
    }
}
