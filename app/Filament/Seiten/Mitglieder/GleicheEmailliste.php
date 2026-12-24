<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Zugang\Recht;

/** Partner mit gleicher E-Mail-Adresse (Stammdatenpflege, 30.11.2026) */
final class GleicheEmailliste extends Gemeinsamkeitsliste
{
    protected static ?string $title = 'Gleiche E-Mail-Adresse';

    protected static ?string $slug = 'gleiche-email';

    protected static array $rechte = [Recht::MitgliederSehen];

    public static function unterreiterTitel(): string
    {
        return 'Gleiche E-Mail';
    }

    public function getSubheading(): string
    {
        return 'Partner, die dieselbe E-Mail-Adresse nutzen, etwa eine Familie. Was geprüft ist, blendet „So lassen“ aus, bis jemand Neues dazukommt.';
    }

    protected static function art(): string
    {
        return 'email';
    }

    protected static function spaltentitel(): string
    {
        return 'E-Mail-Adresse';
    }
}
