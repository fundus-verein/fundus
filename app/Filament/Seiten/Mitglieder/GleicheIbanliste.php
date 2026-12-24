<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Zugang\Recht;
use Illuminate\Support\Facades\Gate;

/** Partner mit gleicher IBAN (Stammdatenpflege, 30.11.2026); nur mit Recht „Bankdaten sehen“, IBAN nur gekürzt */
final class GleicheIbanliste extends Gemeinsamkeitsliste
{
    protected static ?string $title = 'Gleiche IBAN';

    protected static ?string $slug = 'gleiche-iban';

    /** Beide Rechte nötig, nicht eines davon (Listenseite::$rechte) */
    public static function canAccess(): bool
    {
        return Gate::allows(Recht::MitgliederSehen->value) && Gate::allows(Recht::BankdatenSehen->value);
    }

    public static function unterreiterTitel(): string
    {
        return 'Gleiche IBAN';
    }

    public function getSubheading(): string
    {
        return 'Partner mit demselben Konto, etwa Eltern, die für mehrere zahlen. Gelöschte Bankdaten zählen nicht. Was geprüft ist, blendet „So lassen“ aus, bis jemand Neues dazukommt.';
    }

    protected static function art(): string
    {
        return 'iban';
    }

    protected static function spaltentitel(): string
    {
        return 'IBAN';
    }
}
