<?php

declare(strict_types=1);

namespace App\Freigaben;

/**
 * Aktionen, für die der Verein eine Vier-Augen-Freigabe verlangen kann (Fachkonzept 4.2, 5.12 „Freigaben“).
 *
 * Der Code kennt nur die Aktionen. OB eine Freigabe verlangt wird, ist je Aktion ein
 * Vereinsparameter mit „gilt ab“ (Schlüssel freigabe.<value>).
 */
enum Freigabeaktion: string
{
    case Lastschriftlauf = 'lastschriftlauf';
    case BankverbindungVerein = 'bankverbindung_verein';
    case Auszahlung = 'auszahlung';
    case Kleinfoerderung = 'kleinfoerderung';
    case Eigenbeleg = 'eigenbeleg';
    case Ausbuchung = 'ausbuchung';
    case Jahresabschluss = 'jahresabschluss';
    case Rollenvergabe = 'rollenvergabe';
    case Massenloeschung = 'massenloeschung';
    /** Ohne Wirkung: Exporte brauchen keine zweite Person, jeder wird protokolliert (6.12.2026) */
    case ExportBankdaten = 'export_bankdaten';
    /** Ohne Wirkung: Vereins-Export ohne zweite Person (25.11.2026) */
    case KomplettExport = 'komplett_export';
    case FinanzielleParameter = 'finanzielle_parameter';
    case PortalBankverbindung = 'portal_bankverbindung';

    public function parameter(): string
    {
        return 'freigabe.'.$this->value;
    }
}
