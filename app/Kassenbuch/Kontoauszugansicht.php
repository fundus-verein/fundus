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
     * @return list<array{id: int, geldkonto_id: int, geldkonto: string, von: string, bis: string, art: string, auszugsnummer: ?string,
     *                    anfangssaldo: ?string, endsaldo: ?string, umsaetze: list<Kontoumsatz>}>
     */
    public static function zumDokument(int $dokumentId): array
    {
        $auszuege = DB::table('kontoauszug as k')
            ->where('k.dokument_id', $dokumentId)
            ->orderBy('k.von')->orderBy('k.id')
            ->get();

        $ergebnis = [];
        foreach ($auszuege as $a) {
            $ergebnis[] = [
                'id' => (int) $a->id,
                'geldkonto_id' => (int) $a->geldkonto_id,
                'geldkonto' => self::konto((int) $a->geldkonto_id, (string) $a->bis),
                'von' => (string) $a->von,
                'bis' => (string) $a->bis,
                'art' => (string) $a->art,
                'auszugsnummer' => $a->auszugsjahr === null ? $a->auszugsnummer : $a->auszugsnummer.'/'.$a->auszugsjahr,
                'anfangssaldo' => $a->anfangssaldo,
                'endsaldo' => $a->endsaldo,
                'umsaetze' => array_values(($a->art === 'pdf'
                    // Eine PDF liefert keine Umsätze; zu ihr gehören alle des Kontos in ihrem Zeitraum (10.7)
                    ? Kontoumsatz::liste()->where('kontoumsatz.geldkonto_id', $a->geldkonto_id)->whereBetween('kontoumsatz.buchungstag', [$a->von, $a->bis])
                    : Kontoumsatz::liste()->where('kontoumsatz.kontoauszug_id', $a->id))
                    ->orderBy('buchungstag')->orderBy('id')->get()->all()),
            ];
        }

        return $ergebnis;
    }

    /**
     * Ein Kontoumsatz mit allem, was die Bank dazu geliefert hat, und dem Auszug, aus dem er stammt (Fenster „Kontoumsatz“
     * über dem Buchungsfenster, Fachkonzept 10.7, 24.11.2026). Von Hand erfasste Umsätze haben keinen Auszug.
     *
     * Dazu die PDF-Auszüge der Bank, in deren Zeitraum der Umsatz liegt; die gibt es auch zu von Hand erfassten.
     *
     * @return array{umsatz: Kontoumsatz, pdfs: list<\stdClass>, auszuege: list<array{id: int, geldkonto_id: int, geldkonto: string, von: string, bis: string, art: string,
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

        $pdfs = array_values(DB::table('kontoauszug')->where('art', 'pdf')->where('geldkonto_id', $umsatz->geldkonto_id)
            ->where('von', '<=', $umsatz->buchungstag)->where('bis', '>=', $umsatz->buchungstag)
            ->orderBy('von')->get(['dokument_id', 'auszugsnummer', 'auszugsjahr'])->all());

        return ['umsatz' => $umsatz, 'pdfs' => $pdfs, 'auszuege' => $auszuege];
    }

    /** Bezeichnung des Kontos am Ende des Auszugs, sonst die jüngste */
    public static function konto(int $geldkontoId, string $bis): string
    {
        return (string) (DB::table('geldkonto_zustand')->where('geldkonto_id', $geldkontoId)
            ->orderByRaw('gueltig @> ?::date desc, lower(gueltig) desc', [$bis])->value('bezeichnung') ?? 'Konto '.$geldkontoId);
    }
}
