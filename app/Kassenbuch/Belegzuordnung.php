<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use Illuminate\Support\Facades\DB;

/**
 * Einen Beleg mit einem Kontoumsatz zusammenbringen (Fachkonzept 10.6.1; 21.11.2026).
 *
 * Ist der Umsatz schon gebucht, wird der Beleg nur mit dieser Buchung verknüpft. Ist er offen, entsteht eine Buchung
 * „Einnahme/Ausgabe“ nach dem Vorschlag der gewählten Kategorie (Sphäre oder Aufteilungsschlüssel, 10.5) und der Beleg
 * wird damit verknüpft. Die Buchung bleibt ein Entwurf, bis sie wie jede andere festgeschrieben wird.
 *
 * Beides geschieht in einer Transaktion: Scheitert das Verknüpfen, gibt es auch keine Buchung.
 */
final class Belegzuordnung
{
    public function __construct(
        private readonly Buchungen $buchungen,
        private readonly Belege $belege,
    ) {}

    /** @return int die Buchung, mit der der Beleg jetzt verknüpft ist */
    public function zuordnen(int $belegId, int $umsatzId, ?int $kategorieId, ?string $buchungstext = null): int
    {
        return DB::transaction(function () use ($belegId, $umsatzId, $kategorieId, $buchungstext): int {
            $umsatz = DB::table('kontoumsatz as k')->leftJoin('buchung_kontoumsatz_gueltig as bk', 'bk.kontoumsatz_id', '=', 'k.id')
                ->where('k.id', $umsatzId)->first(['k.id', 'k.buchungstag', 'k.betrag', 'k.verwendungszweck', 'k.gegenpartei_name', 'bk.buchung_id']);
            if (! $umsatz instanceof \stdClass) {
                throw new \DomainException('Diesen Kontoumsatz gibt es nicht.');
            }

            $buchungId = $umsatz->buchung_id === null ? null : (int) $umsatz->buchung_id;
            if ($buchungId === null) {
                if ($kategorieId === null) {
                    throw new \DomainException('Der Umsatz ist noch nicht gebucht: Bitte eine Kategorie wählen.');
                }
                $tag = (string) $umsatz->buchungstag;
                $text = trim((string) ($buchungstext ?? $umsatz->verwendungszweck ?? $umsatz->gegenpartei_name ?? ''));
                $buchungId = $this->buchungen->erfassen(
                    Buchungsart::EinnahmeAusgabe,
                    $tag,
                    $text !== '' ? mb_substr($text, 0, 200) : 'Buchung zum Beleg',
                    [$umsatzId],
                    $this->buchungen->vorschlag($kategorieId, (string) $umsatz->betrag, $tag),
                );
            }
            $this->belege->verknuepfen($belegId, $buchungId);

            return $buchungId;
        });
    }
}
