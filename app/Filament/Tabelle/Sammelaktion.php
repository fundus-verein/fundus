<?php

declare(strict_types=1);

namespace App\Filament\Tabelle;

use App\Filament\Ablehnung;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Eine Aktion für die markierten Zeilen einer Liste (Mehrfachauswahl), überall gleich gebaut (8.12.2026). Sie ruft für jede Zeile denselben Dienst wie der Knopf in der Zeile; Regeln wie
 * Zweitfreigabe, Rechte am Datensatz oder Status prüft also weiter der Dienst (E-07). Lehnt er eine Zeile ab, bricht
 * die Aktion nicht ab: Die Zeile wird mit Grund übersprungen, alle anderen werden erledigt. Am Ende steht eine Meldung
 * „7 Mahnungen freigegeben, 2 übersprungen: …“.
 *
 * Jede Zeile läuft in einer eigenen Transaktion: Was für eine Zeile halb geschehen ist, wird ganz zurückgenommen.
 *
 * Gebrauch: Sammelaktion::jeZeile('erledigt', 'Erledigt', ['Wiedervorlage', 'Wiedervorlagen'], 'erledigt',
 *     fn (array $zeile, array $data) => $dienst->erledigen((int) $zeile['id']))->icon(…)->recht(…)
 * Passt eine Zeile nicht (etwa „ist schon erledigt“), ruft der Schritt Sammelaktion::ueberspringen('Grund') auf; ein
 * Rückgabewert spielt keine Rolle. Arbeitet ein Dienst lieber mit allen Zeilen auf einmal (z. B. Schreiben mit
 * Kanalwahl::fuerViele), nimmt man fuerAlle() und füllt das Sammelergebnis selbst.
 */
final class Sammelaktion
{
    /**
     * @param  array{0: string, 1: string}  $einheit  Einzahl und Mehrzahl für die Meldung
     * @param  string  $verb  Partizip für die Meldung, z. B. „erledigt“
     * @param  \Closure(mixed, array<string, mixed>): mixed  $schritt  bekommt Zeile und Formulardaten
     * @param  (\Closure(mixed): string)|null  $bezeichnung  wie die Zeile in der Liste „übersprungen“ heißt; Standard: Name, Titel oder Nr.
     * @param  (\Closure(Sammelergebnis): list<Action>)|null  $knoepfe  Knöpfe in der Meldung, z. B. „Zum Ausgang“
     */
    public static function jeZeile(string $name, string $label, array $einheit, string $verb, \Closure $schritt,
        ?\Closure $bezeichnung = null, ?\Closure $knoepfe = null): BulkAction
    {
        return self::fuerAlle($name, $label, function (Collection $zeilen, array $data) use ($einheit, $verb, $schritt, $bezeichnung): Sammelergebnis {
            $ergebnis = new Sammelergebnis($einheit, $verb);
            foreach ($zeilen as $zeile) {
                self::eineZeile($ergebnis, $zeile, fn () => $schritt($zeile, $data), $bezeichnung);
            }

            return $ergebnis;
        }, $knoepfe);
    }

    /**
     * Für Dienste, die alle markierten Zeilen auf einmal bekommen. $schritt liefert das Sammelergebnis; eine
     * Ablehnung des ganzen Schritts erscheint als Fehlermeldung, wie bei einer einzelnen Aktion.
     *
     * @param  \Closure(Collection<array-key, mixed>, array<string, mixed>): Sammelergebnis  $schritt
     * @param  (\Closure(Sammelergebnis): list<Action>)|null  $knoepfe
     */
    public static function fuerAlle(string $name, string $label, \Closure $schritt, ?\Closure $knoepfe = null): BulkAction
    {
        return BulkAction::make($name)->label($label)
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records, array $data, BulkAction $action) use ($schritt, $knoepfe): void {
                try {
                    $ergebnis = $schritt($records, $data);
                } catch (\Throwable $e) {
                    Notification::make()->danger()->title('Nicht möglich')->body(Ablehnung::text($e) ?? throw $e)->send();

                    return;
                }
                self::melden($ergebnis, $knoepfe === null ? [] : $knoepfe($ergebnis));
                $livewire = $action->getLivewire();
                if ($livewire !== null && method_exists($livewire, 'flushCachedTableRecords')) {
                    $livewire->flushCachedTableRecords();
                }
            });
    }

    /**
     * Eine Zeile in eigener Transaktion ausführen und im Ergebnis zählen. Auch für fuerAlle()-Schritte, die je Zeile
     * etwas vorbereiten und dann einzeln speichern.
     *
     * @param  \Closure(): mixed  $schritt
     * @param  (\Closure(mixed): string)|null  $bezeichnung
     */
    public static function eineZeile(Sammelergebnis $ergebnis, mixed $zeile, \Closure $schritt, ?\Closure $bezeichnung = null): void
    {
        try {
            DB::transaction($schritt);
            $ergebnis->erledigt();
        } catch (\Throwable $e) {
            $ergebnis->uebersprungen($bezeichnung !== null ? $bezeichnung($zeile) : self::bezeichnung($zeile), Ablehnung::text($e) ?? throw $e);
        }
    }

    /** Diese Zeile mit Grund überspringen, ohne etwas zu ändern (im Schritt von jeZeile() bzw. eineZeile()) */
    public static function ueberspringen(string $grund): never
    {
        throw new \DomainException($grund);
    }

    /** @param  list<Action>  $knoepfe */
    public static function melden(Sammelergebnis $ergebnis, array $knoepfe = []): void
    {
        $meldung = Notification::make()->title($ergebnis->titel())->actions($knoepfe);
        $bericht = $ergebnis->bericht();
        if ($bericht === null) {
            $meldung->success();
        } else {
            // Übersprungenes bleibt stehen, bis man es gelesen hat
            $meldung->body(nl2br(e($bericht)))->persistent();
            $ergebnis->erledigt === 0 ? $meldung->danger() : $meldung->warning();
        }
        $meldung->send();
    }

    /** Name, Titel oder Nummer einer Zeile, je nachdem, was sie hat */
    private static function bezeichnung(mixed $zeile): string
    {
        $werte = $zeile instanceof Model ? $zeile->getAttributes() : (array) $zeile;
        foreach (['name', 'anzeigename', 'titel', 'betreff', 'nummer'] as $feld) {
            if (isset($werte[$feld]) && is_scalar($werte[$feld]) && (string) $werte[$feld] !== '') {
                return (string) $werte[$feld];
            }
        }

        return 'Nr. '.($werte['id'] ?? '?');
    }
}
