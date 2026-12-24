<?php

declare(strict_types=1);

namespace App\Freigaben;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Gemeinsamer Ablauf für Anträge mit Vier-Augen-Freigabe in Tabellen nach dem Muster `rolle_recht_aenderung`
 * (Spalten begruendung, beantragt_von, ohne_zweitfreigabe, in_einrichtung, entschieden_am, entscheidung,
 * entschieden_von, ablehnungsgrund, ergebnis; Fachkonzept 4.2, I63, I64).
 *
 * Genutzt für den Jahresabschluss (`geschaeftsjahr_aenderung`) und die Massenlöschung (`massenloeschung`).
 * Was beim Umsetzen geschieht, entscheidet der Dienst, der die Klasse benutzt; hier stehen nur die Schritte
 * des Antrags: anlegen, umgesetzt vermerken, ablehnen, zurückziehen.
 */
final class Freigabeantraege
{
    public function __construct(private readonly Freigaben $freigaben) {}

    /**
     * Antrag anlegen. Läuft in der Transaktion des Aufrufers. Ohne Zweitfreigabe ($sofort) hat der Aufrufer schon
     * umgesetzt und gibt das Ergebnis mit: Die Entscheidungsspalten lassen sich nur einmal setzen (E-37).
     *
     * @param  array<string, mixed>  $spalten  die eigenen Spalten der Tabelle, z. B. ['geschaeftsjahr_id' => 3]
     */
    public function anlegen(string $tabelle, array $spalten, string $begruendung, int $userId, bool $sofort, bool $inEinrichtung, ?string $ergebnis = null): int
    {
        $zeile = [...$spalten, 'begruendung' => trim($begruendung), 'beantragt_von' => $userId,
            'ohne_zweitfreigabe' => $sofort, 'in_einrichtung' => $sofort && $inEinrichtung];
        if ($sofort) {
            $zeile += ['entschieden_am' => now(), 'entscheidung' => 'umgesetzt', 'ergebnis' => $ergebnis];
        }

        return (int) DB::table($tabelle)->insertGetId($zeile);
    }

    /** Antrag als von der zweiten Person umgesetzt vermerken, mit dem Ergebnis der Umsetzung. */
    public function umgesetzt(string $tabelle, int $antragId, int $freigeberId, string $ergebnis): void
    {
        DB::table($tabelle)->where('id', $antragId)->update(['entschieden_am' => now(), 'entscheidung' => 'umgesetzt',
            'entschieden_von' => $freigeberId, 'ergebnis' => $ergebnis]);
    }

    /** Offenen Antrag lesen, gesperrt für die Entscheidung. */
    public function offen(string $tabelle, int $antragId): \stdClass
    {
        $a = DB::table($tabelle)->where('id', $antragId)->lockForUpdate()->first()
            ?? throw new \DomainException('Den Antrag gibt es nicht.');
        if ($a->entschieden_am !== null) {
            throw new \DomainException('Über diesen Antrag ist schon entschieden.');
        }

        return $a;
    }

    /** I63: Freigeben oder ablehnen darf nur eine andere Person als die, die beantragt hat. */
    public function mussAnderePersonSein(\stdClass $antrag, int $userId): void
    {
        if (! $this->freigaben->darfFreigeben((int) $antrag->beantragt_von, $userId)) {
            throw new \DomainException('Freigeben oder ablehnen darf nur eine andere Person als die, die den Antrag gestellt hat.');
        }
    }

    public function ablehnen(string $tabelle, int $userId, int $antragId, string $grund, string $vorgang): void
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund für die Ablehnung angeben.');
        }
        DB::transaction(function () use ($tabelle, $userId, $antragId, $grund, $vorgang): void {
            $a = $this->offen($tabelle, $antragId);
            $this->mussAnderePersonSein($a, $userId);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $vorgang, "{$tabelle}:{$antragId}", trim($grund));
            DB::table($tabelle)->where('id', $antragId)->update(['entschieden_am' => now(), 'entscheidung' => 'abgelehnt',
                'entschieden_von' => $userId, 'ablehnungsgrund' => trim($grund)]);
        });
    }

    public function zurueckziehen(string $tabelle, int $userId, int $antragId, string $vorgang): void
    {
        DB::transaction(function () use ($tabelle, $userId, $antragId, $vorgang): void {
            $a = $this->offen($tabelle, $antragId);
            if ((int) $a->beantragt_von !== $userId) {
                throw new \DomainException('Zurückziehen kann nur, wer den Antrag gestellt hat.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $vorgang, "{$tabelle}:{$antragId}");
            DB::table($tabelle)->where('id', $antragId)->update(['entschieden_am' => now(), 'entscheidung' => 'zurueckgezogen']);
        });
    }
}
