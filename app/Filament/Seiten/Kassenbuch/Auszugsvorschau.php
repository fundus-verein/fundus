<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Kassenbuch\Kontoauszug\PdfAngaben;
use App\Kassenbuch\Kontoauszug\Posten;
use App\Kassenbuch\Kontoauszug\Pruefung;
use App\Kassenbuch\PdfKontoauszuege;
use App\Support\Anzeige;

/**
 * Vorschau im Dialog „Kontoauszug einlesen“: je Auszug Konto, Zeitraum, was neu ist, Fehler und
 * Hinweise, darunter die neuen Umsätze als dichte Tabelle (UI-Leitbild „bessere Excel-Übersicht“).
 */
final class Auszugsvorschau
{
    /** Mehr Zeilen zeigt die Vorschau nicht; die Zahl darüber nennt alle. */
    private const int HOECHSTENS_ZEILEN = 40;

    /** @param  list<Pruefung>  $pruefungen */
    public static function html(array $pruefungen): string
    {
        return implode('', array_map(self::auszug(...), $pruefungen));
    }

    public static function meldung(string $text, bool $fehler = true): string
    {
        $farbe = $fehler ? 'var(--danger-600)' : 'var(--gray-500)';

        return '<p style="color: '.$farbe.'; margin: 0.25rem 0;">'.e($text).'</p>';
    }

    private static function auszug(Pruefung $p): string
    {
        $a = $p->auszug;
        $kopf = e($p->geldkonto ?? $a->iban).' · '.Anzeige::datum($a->von)
            .($a->von === $a->bis ? '' : '–'.Anzeige::datum($a->bis))
            .($a->auszugsnummer === null ? '' : ' · Auszug Nr. '.e($a->auszugsnummer))
            .' · <strong>'.count($p->neu).' neu</strong>';

        $html = '<div style="margin-bottom: 0.75rem;"><div style="font-weight: 600;">'.$kopf.'</div>';
        foreach ($p->fehler as $f) {
            $html .= self::meldung($f);
        }
        if ($p->geldkontoId === null) {
            // Direkt zum Konto, damit die IBAN ohne Suchen eingetragen ist (öffnet neben dem Dialog)
            $html .= '<p style="margin: 0.25rem 0;"><a href="'.e(Geldkontenliste::getUrl()).'" target="_blank" '
                .'style="color: var(--primary-600); text-decoration: underline;">Kassenbuch › Geldkonten öffnen</a></p>';
        }
        foreach ($p->hinweise as $h) {
            $html .= self::meldung($h, false);
        }
        if ($p->neu !== []) {
            $zeilen = array_map(self::zeile(...), array_slice($p->neu, 0, self::HOECHSTENS_ZEILEN));
            $html .= '<table style="width: 100%; font-size: 0.8125rem;"><thead><tr style="text-align: left; color: var(--gray-500);">'
                .'<th style="padding-right: 0.5rem;">Tag</th><th style="text-align: right; padding-right: 0.5rem;">Betrag</th>'
                .'<th style="padding-right: 0.5rem;">Gegenpartei</th><th>Verwendungszweck</th></tr></thead>'
                .'<tbody>'.implode('', $zeilen).'</tbody></table>';
            if (count($p->neu) > self::HOECHSTENS_ZEILEN) {
                $html .= self::meldung('… und '.(count($p->neu) - self::HOECHSTENS_ZEILEN).' weitere.', false);
            }
        }

        return $html.'</div>';
    }

    /** Eine PDF in der Vorschau: was erkannt ist. Geprüft und ergänzt wird es im nächsten Schritt (10.7). */
    public static function pdf(string $dateiname, PdfAngaben $a): string
    {
        $konto = $a->iban === null ? null : PdfKontoauszuege::konto($a->iban, $a->bis);
        $teile = array_filter([
            $konto['bezeichnung'] ?? null,
            $a->nummer === null ? null : 'Auszug Nr. '.$a->nummer.($a->jahr === null ? '' : '/'.$a->jahr),
            $a->von === null || $a->bis === null ? null : Anzeige::datum($a->von).'–'.Anzeige::datum($a->bis),
        ]);
        $html = '<div style="margin-bottom: 0.75rem;"><div style="font-weight: 600;">'.e($dateiname).' (PDF) · '
            .($teile === [] ? 'nichts erkannt, Angaben im nächsten Schritt' : e(implode(' · ', $teile))).'</div>';

        return $html.($a->iban !== null && $konto === null
            ? self::meldung("Zur IBAN {$a->iban} gibt es kein Geldkonto. Bitte die IBAN beim Geldkonto eintragen.") : '').'</div>';
    }

    private static function zeile(Posten $posten): string
    {
        $farbe = str_starts_with($posten->betrag, '-') ? 'var(--danger-600)' : 'var(--success-600)';
        $zweck = $posten->verwendungszweck ?? '';

        return '<tr><td style="white-space: nowrap; padding-right: 0.5rem;">'.Anzeige::datum($posten->buchungstag).'</td>'
            .'<td style="text-align: right; white-space: nowrap; padding-right: 0.5rem; color: '.$farbe.';">'.e(Anzeige::euro($posten->betrag)).'</td>'
            .'<td style="padding-right: 0.5rem; white-space: nowrap;">'.e($posten->gegenparteiName ?? '–').'</td>'
            .'<td title="'.e($zweck).'">'.e(mb_strimwidth($zweck, 0, 60, '…')).'</td></tr>';
    }
}
