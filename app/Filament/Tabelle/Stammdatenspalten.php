<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

use App\Listen\Stammdatenfeld;
use App\Support\Iban;
use App\Zugang\Recht;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Die Felder des Feldkatalogs (App\Listen\Stammdatenfelder) als Spalten einer Liste. Alle sind ausblendbar und
 * zunächst ausgeblendet, damit die Liste auf 1280 px bleibt (UI-Leitbild); eingeblendet wird über „Spalten“.
 * Weil sie echte Spalten sind, kommen Trichterfilter, Sortierung und Export ohne weiteres mit (Listenexport nimmt
 * alle Spalten, auch ausgeblendete, zur Auswahl).
 */
final class Stammdatenspalten
{
    /** Spalte mit der gekürzten IBAN; enthält „iban“ und fehlt darum im Export (Listenexport, Fachkonzept 18.3) */
    public const string IBAN = 'iban_gekuerzt';

    /**
     * @param  array<string, Stammdatenfeld>  $felder  (Stammdatenfelder::sichtbar)
     * @param  string  $partner  Attribut der Zeile mit der Partner-ID (für die IBAN)
     * @param  \Closure(): string  $stichtag  Stichtag der Liste (für die IBAN)
     * @param  list<string>  $sichtbar  Felder, die gleich eingeblendet sind (ausblendbar bleiben sie)
     * @return list<Column>
     */
    public static function spalten(array $felder, string $partner, \Closure $stichtag, array $sichtbar = []): array
    {
        $spalten = [];
        foreach ($felder as $schluessel => $feld) {
            $spalte = match ($feld->art) {
                Stammdatenfeld::DATUM => Spalte::datum($schluessel, $feld->bezeichnung),
                Stammdatenfeld::GELD => Spalte::geld($schluessel, $feld->bezeichnung),
                default => Spalte::kurz($schluessel, $feld->bezeichnung),
            };
            $spalten[] = $spalte->sortable()->toggleable(isToggledHiddenByDefault: ! in_array($schluessel, $sichtbar, true));
            if ($schluessel === 'bic' && Gate::allows(Recht::BankdatenSehen->value)) {
                $spalten[] = self::iban($partner, $stichtag);
            }
        }

        return $spalten;
    }

    /**
     * Gekürzte IBAN („DE89 … 3000“, Iban::gekuerzt) derselben Bankverbindung wie Kontoinhaber und BIC. Sie ist verschlüsselt
     * gespeichert, darum rechnet PHP sie aus, nur für die Zeilen auf dem Bildschirm; filtern und sortieren lässt sie
     * sich nicht.
     *
     * @param  \Closure(): string  $stichtag
     */
    private static function iban(string $partner, \Closure $stichtag): TextColumn
    {
        return TextColumn::make(self::IBAN)->label('IBAN (gekürzt)')->placeholder('–')->toggleable(isToggledHiddenByDefault: true)
            ->getStateUsing(function (Model $record) use ($partner, $stichtag): ?string {
                $chiffre = DB::scalar('select z.iban_verschluesselt from bankverbindung b join bankverbindung_zustand z on z.bankverbindung_id = b.id
                    where b.partner_id = ? and b.geloescht_am is null and z.gueltig @> ?::date order by b.id desc limit 1', [(int) $record->getAttribute($partner), $stichtag()]);

                return is_string($chiffre) ? Iban::gekuerzt(Iban::entschluesseln($chiffre)) : null;
            });
    }
}
