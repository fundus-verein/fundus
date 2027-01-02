<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Iban;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/**
 * Nur zum Anzeigen (Reiter Kassenbuch › Kontoumsätze). Geschrieben wird ausschließlich über
 * App\Kassenbuch\Kontoumsaetze, damit Protokoll-Kontext und Regeln (E-30, I48) greifen.
 *
 * @property int $id
 * @property int $geldkonto_id
 * @property string $buchungstag
 * @property string $betrag
 * @property string|null $gegenpartei_name
 * @property string|null $gegenpartei_iban_verschluesselt
 * @property-read string|null $gegenpartei_iban entschlüsselt (E-08)
 * @property string|null $verwendungszweck
 * @property string $herkunft
 * @property string|null $geldkonto
 * @property int|null $buchung_id
 * @property bool $je_gebucht
 * @property int|null $kontoauszug_id eingelesener Auszug (nur Herkunft Import)
 * @property string|null $wertstellung
 * @property string|null $bankreferenz
 * @property string|null $ende_zu_ende_referenz
 * @property string|null $rueckgabegrund
 * @property string|null $bankgebuehr
 * @property int|null $auszug_dokument_id Dokument „Kontoauszug“ (camt), aus dem der Umsatz eingelesen wurde
 * @property int|null $pdf_dokument_id PDF-Kontoauszug der Bank, in dessen Zeitraum der Umsatz liegt (10.7)
 */
final class Kontoumsatz extends Model
{
    protected $table = 'kontoumsatz';

    public $timestamps = false;

    /**
     * Umsätze mit Kontobezeichnung (wie sie am Buchungstag hieß) und der Buchung, in der sie
     * stecken (null = offen, steht auf der Klärungsliste; eine stornierte Buchung zählt nicht).
     *
     * @return Builder<self>
     */
    public static function liste(): Builder
    {
        return self::query()
            ->select('kontoumsatz.*')
            ->selectRaw(
                '(select z.bezeichnung from geldkonto_zustand z where z.geldkonto_id = kontoumsatz.geldkonto_id
                   order by z.gueltig @> kontoumsatz.buchungstag desc, lower(z.gueltig) desc limit 1) as geldkonto',
            )
            ->selectRaw('(select bk.buchung_id from buchung_kontoumsatz_gueltig bk where bk.kontoumsatz_id = kontoumsatz.id) as buchung_id')
            // auch in einer stornierten Buchung: Dann ist der Umsatz wieder offen, aber nicht mehr berichtigbar
            ->selectRaw('exists (select 1 from buchung_kontoumsatz bk where bk.kontoumsatz_id = kontoumsatz.id) as je_gebucht')
            ->selectRaw('(select k.dokument_id from kontoauszug k where k.id = kontoumsatz.kontoauszug_id) as auszug_dokument_id')
            ->selectRaw("(select k.dokument_id from kontoauszug k where k.art = 'pdf' and k.geldkonto_id = kontoumsatz.geldkonto_id
                            and kontoumsatz.buchungstag between k.von and k.bis order by k.von, k.id limit 1) as pdf_dokument_id")
            // Partner zur IBAN der Gegenpartei, nur wenn sie genau einem gehört (Link in der Liste, V2 vom 6.12.2026)
            ->selectRaw('(select min(b.partner_id) from bankverbindung b join bankverbindung_zustand z on z.bankverbindung_id = b.id
                           where z.iban_suchwert = kontoumsatz.gegenpartei_iban_suchwert and b.geloescht_am is null
                          having count(distinct b.partner_id) = 1) as gegenpartei_partner_id');
    }

    public function istOffen(): bool
    {
        return $this->buchung_id === null;
    }

    public function istManuell(): bool
    {
        return $this->herkunft === 'manuell';
    }

    /**
     * Berichtigen und Löschen nur bei von Hand erfassten Umsätzen, die nie in einer Buchung
     * steckten (E-30). Nach einem Storno gehört der Umsatz zur Geschichte einer festgeschriebenen
     * Buchung; eine Korrektur ist dann ein weiterer Umsatz (der Trigger kontoumsatz_pruefen prüft das auch).
     */
    public function istBerichtigbar(): bool
    {
        return $this->istManuell() && ! $this->je_gebucht;
    }

    /**
     * IBAN der Gegenpartei im Klartext; gespeichert ist sie verschlüsselt (E-08, App\Support\Iban).
     *
     * @return Attribute<string|null, never>
     */
    protected function gegenparteiIban(): Attribute
    {
        return Attribute::get(fn (): ?string => Iban::entschluesseln($this->gegenpartei_iban_verschluesselt));
    }

    protected function casts(): array
    {
        return ['je_gebucht' => 'boolean', 'auszug_dokument_id' => 'integer', 'pdf_dokument_id' => 'integer'];
    }
}
