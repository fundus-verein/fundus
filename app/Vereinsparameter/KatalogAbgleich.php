<?php

declare(strict_types=1);

namespace App\Vereinsparameter;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Spielt den Plattform-Katalog (resources/katalog/vereinsparameter.json) in die Tabelle
 * parameter_definition ein. Läuft als Eigentümer (pgsql_owner), weil die Anwendung die
 * Definitionen nur lesen darf. Neue Definitionen werden angelegt, geänderte aktualisiert;
 * nichts wird gelöscht (Schlüssel werden nie wiederverwendet). Jede Änderung steht im
 * Änderungsprotokoll mit der Änderungsart „Softwareupdate“.
 */
final class KatalogAbgleich
{
    public const DATEI = 'resources/katalog/vereinsparameter.json';

    private const SPALTEN = [
        'bereich', 'gruppe', 'reihenfolge', 'bezeichnung', 'erklaerung', 'werttyp', 'leitplanken', 'vorgabe', 'herkunft_vorgabe',
        'stichtagsregel', 'grundlage_erforderlich', 'pflicht', 'finanziell', 'kapitel',
    ];

    /** @return array{neu: int, geaendert: int, unveraendert: int} */
    public function abgleichen(): array
    {
        $katalog = json_decode((string) file_get_contents(base_path(self::DATEI)), true, flags: JSON_THROW_ON_ERROR);
        $db = DB::connection('pgsql_owner');
        $ergebnis = ['neu' => 0, 'geaendert' => 0, 'unveraendert' => 0];

        $db->transaction(function () use ($katalog, $db, &$ergebnis): void {
            Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'Katalog Vereinsparameter Version '.$katalog['version'], verbindung: $db);

            foreach ($katalog['parameter'] as $p) {
                // Jeder Eintrag muss einen gültigen Typ haben, und seine Vorgabe muss zu Typ und Leitplanken passen.
                $typ = Werttyp::from($p['werttyp']);
                if ($p['vorgabe'] !== null && ($fehler = $typ->pruefe($p['vorgabe'], $p['leitplanken'])) !== null) {
                    throw new ParameterUngueltig("Katalog: Vorgabe von {$p['schluessel']} ungültig: {$fehler}");
                }

                $werte = [];
                foreach (self::SPALTEN as $spalte) {
                    $werte[$spalte] = match ($spalte) {
                        'leitplanken' => json_encode((object) $p['leitplanken'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        'vorgabe' => $p['vorgabe'] === null ? null : json_encode($p['vorgabe'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        default => $p[$spalte],
                    };
                }

                $vorhanden = $db->selectOne('select * from parameter_definition where schluessel = ?', [$p['schluessel']]);
                if ($vorhanden === null) {
                    $db->table('parameter_definition')->insert(['schluessel' => $p['schluessel'], ...$werte]);
                    $ergebnis['neu']++;
                } elseif ($this->unterschiedlich($vorhanden, $werte)) {
                    $db->table('parameter_definition')->where('schluessel', $p['schluessel'])->update($werte);
                    $ergebnis['geaendert']++;
                } else {
                    $ergebnis['unveraendert']++;
                }
            }
        });
        // Vereinsparameter merkt sich alle Definitionen je Prozess: nach dem Abgleich frisch lesen
        app(Vereinsparameter::class)->vergessen();

        return $ergebnis;
    }

    /** @param  array<string, mixed>  $werte */
    private function unterschiedlich(\stdClass $vorhanden, array $werte): bool
    {
        foreach ($werte as $spalte => $wert) {
            $alt = $vorhanden->{$spalte};
            if (in_array($spalte, ['leitplanken', 'vorgabe'], true)) {
                // jsonb kommt normalisiert zurück; zum Vergleich beide Seiten dekodieren
                if (json_decode((string) $alt, true) != json_decode((string) $wert, true)) {
                    return true;
                }
            } elseif ($alt !== $wert) {
                return true;
            }
        }

        return false;
    }
}
