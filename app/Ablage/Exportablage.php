<?php

declare(strict_types=1);

namespace App\Ablage;

use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Lesbare Sicherung in der externen Ablage (Fachkonzept 18.5 Aufgabe 2): Der Vereins-Export kommt im Rhythmus aus
 * ablage.export_rhythmus (Vorgabe monatlich) als eigener Ordner „JJJJ-MM-TT“ in das Ziel „export“. Fundus löscht
 * alte Stände nicht selbst; was über ablage.export_generationen hinausgeht, steht auf der Löschliste (21.11.2026), damit Löschungen nach 17.4 nicht unbegrenzt nachwirken.
 *
 * Der Zeitplan fragt jede Nacht, ob ein Export fällig ist. Scheitert er (Ziel nicht erreichbar), ist er in der
 * nächsten Nacht wieder fällig.
 */
final class Exportablage
{
    public function __construct(
        private readonly Ablageziele $ziele,
        private readonly Vereinsexport $export,
        private readonly Ablagelaeufe $laeufe,
        private readonly AblageLoeschliste $loeschliste,
        private readonly Vereinsparameter $parameter,
    ) {}

    public function faellig(string $heute): bool
    {
        $letzter = DB::table('vereinsexport')->max('stichtag');

        return match ($this->parameter->wert('ablage.export_rhythmus', $heute)) {
            'monatlich' => $letzter === null || substr((string) $letzter, 0, 7) < substr($heute, 0, 7),
            'wöchentlich' => $letzter === null || (string) $letzter <= date('Y-m-d', (int) strtotime($heute.' -7 days')),
            default => false,
        };
    }

    /** @return ?int ID des neuen Exports; null, wenn kein Ziel eingerichtet ist */
    public function ablegen(string $heute): ?int
    {
        $treiber = $this->ziele->treiber(Ablageziele::EXPORT);
        if ($treiber === null) {
            return null;
        }

        $beginn = now();
        $arbeit = sys_get_temp_dir().'/fundus-export-'.bin2hex(random_bytes(6));
        try {
            $protokoll = $this->export->erstellen($arbeit, $heute);
            $ordner = Ablageplan::frei($heute, fn (string $o): bool => DB::table('vereinsexport')->where('ordner', $o)->exists()
                || $treiber->existiert($o.'/exportprotokoll.csv'));

            $dateien = [...array_column($protokoll, 'datei'), 'exportprotokoll.csv', 'pruefsummen.sha256'];
            foreach ($dateien as $datei) {
                $treiber->schreiben("{$arbeit}/{$datei}", "{$ordner}/{$datei}");
            }

            $id = DB::transaction(function () use ($heute, $ordner, $dateien, $arbeit): int {
                $id = (int) DB::table('vereinsexport')->insertGetId([
                    'stichtag' => $heute, 'ordner' => $ordner, 'dateien' => count($dateien),
                    'groesse' => array_sum(array_map(fn (string $d): int => (int) filesize("{$arbeit}/{$d}"), $dateien)),
                    'pruefsumme' => (string) hash_file('sha256', $arbeit.'/pruefsummen.sha256'), 'erstellt_am' => now(),
                ]);
                foreach ($dateien as $datei) {
                    DB::table('ablage_datei')->insert([
                        'ziel' => Ablageziele::EXPORT, 'pfad' => "{$ordner}/{$datei}", 'vereinsexport_id' => $id,
                        'sha256' => (string) hash_file('sha256', "{$arbeit}/{$datei}"), 'groesse' => (int) filesize("{$arbeit}/{$datei}"),
                    ]);
                }
                $this->alteVormerken($heute);

                return $id;
            });
            $this->laeufe->eintragen(Ablageziele::EXPORT, $beginn, true, count($dateien), null);

            return $id;
        } catch (AblageNichtErreichbar $e) {
            $this->laeufe->eintragen(Ablageziele::EXPORT, $beginn, false, 0, $e->getMessage());

            throw $e;
        } finally {
            File::deleteDirectory($arbeit);   // Klartext nicht auf dem Server liegen lassen
        }
    }

    /** Exporte jenseits der Generationen auf die Löschliste */
    private function alteVormerken(string $heute): void
    {
        $behalten = max(1, (int) $this->parameter->wert('ablage.export_generationen', $heute));
        $alte = DB::table('vereinsexport')->orderByDesc('stichtag')->orderByDesc('id')->offset($behalten)->limit(1000)->get(['id', 'ordner', 'stichtag']);
        foreach ($alte as $alt) {
            if (! DB::table('ablage_loeschung')->where('vereinsexport_id', $alt->id)->exists()) {
                $this->loeschliste->vormerken(Ablageziele::EXPORT, (string) $alt->ordner, "Älter als {$behalten} Exporte (Stand {$alt->stichtag})", vereinsexportId: (int) $alt->id);
            }
        }
    }

    /** @return array{eingerichtet: bool, ziel: ?string, letzter_erfolg: ?\stdClass, letzter_lauf: ?\stdClass, ausstehend: int, status: string, text: string} */
    public function stand(): array
    {
        return $this->laeufe->stand(Ablageziele::EXPORT);
    }
}
