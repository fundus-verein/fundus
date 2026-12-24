<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Models\Kontoumsatz;
use Illuminate\Support\Facades\DB;

/**
 * Ein eingelesener Kontoauszug (camt-XML), wie ihn das Fenster „Ansehen“ im Reiter Dokumente zeigt (Fachkonzept 10.7, 11.7;
 * 23.11.2026): je Auszug Konto, Zeitraum und Salden, darunter seine Umsätze mit Stand. Gelesen wird aus der
 * Datenbank, nicht aus der Datei: Dort steht, was eingelesen wurde und ob es gebucht ist. Eine Datei kann mehrere
 * Auszüge enthalten (mehrere Konten oder Tage).
 */
final class Kontoauszugansicht
{
    /**
     * @return list<array{id: int, geldkonto_id: int, geldkonto: string, von: string, bis: string, auszugsnummer: ?string,
     *                    anfangssaldo: ?string, endsaldo: ?string, umsaetze: list<Kontoumsatz>}>
     */
    public static function zumDokument(int $dokumentId): array
    {
        $auszuege = DB::table('kontoauszug as k')
            ->where('k.dokument_id', $dokumentId)
            ->orderBy('k.von')->orderBy('k.id')
            ->select('k.*')
            ->selectRaw('(select z.bezeichnung from geldkonto_zustand z where z.geldkonto_id = k.geldkonto_id
                           order by z.gueltig @> k.bis desc, lower(z.gueltig) desc limit 1) as geldkonto')
            ->get();

        $ergebnis = [];
        foreach ($auszuege as $a) {
            $ergebnis[] = [
                'id' => (int) $a->id,
                'geldkonto_id' => (int) $a->geldkonto_id,
                'geldkonto' => (string) ($a->geldkonto ?? 'Konto '.$a->geldkonto_id),
                'von' => (string) $a->von,
                'bis' => (string) $a->bis,
                'auszugsnummer' => $a->auszugsnummer,
                'anfangssaldo' => $a->anfangssaldo,
                'endsaldo' => $a->endsaldo,
                'umsaetze' => array_values(Kontoumsatz::liste()->where('kontoumsatz.kontoauszug_id', $a->id)
                    ->orderBy('buchungstag')->orderBy('id')->get()->all()),
            ];
        }

        return $ergebnis;
    }

    /**
     * Ein Kontoumsatz mit allem, was die Bank dazu geliefert hat, und dem Auszug, aus dem er stammt (Fenster „Kontoumsatz“
     * über dem Buchungsfenster, Fachkonzept 10.7, 24.11.2026). Von Hand erfasste Umsätze haben keinen Auszug.
     *
     * @return array{umsatz: Kontoumsatz, auszuege: list<array{id: int, geldkonto_id: int, geldkonto: string, von: string, bis: string,
     *                    auszugsnummer: ?string, anfangssaldo: ?string, endsaldo: ?string, umsaetze: list<Kontoumsatz>}>}|null
     */
    public static function zumUmsatz(int $umsatzId): ?array
    {
        $umsatz = Kontoumsatz::liste()->whereKey($umsatzId)->first();
        if ($umsatz === null) {
            return null;
        }
        // Eine Datei kann mehrere Auszüge enthalten (mehrere Konten oder Tage): gezeigt wird nur der eigene
        $auszuege = $umsatz->auszug_dokument_id === null ? [] : array_values(array_filter(
            self::zumDokument((int) $umsatz->auszug_dokument_id),
            fn (array $a): bool => $a['id'] === (int) $umsatz->kontoauszug_id,
        ));

        return ['umsatz' => $umsatz, 'auszuege' => $auszuege];
    }
}
