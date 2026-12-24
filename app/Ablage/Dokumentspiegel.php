<?php

declare(strict_types=1);

namespace App\Ablage;

use App\Dokumente\Dokumente;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Dokumentablage (Fachkonzept 18.5 Aufgabe 1): Jede Version eines klassifizierten Dokuments kommt einmal in die
 * externe Ablage, mit Namen nach dem Ablageplan. Fundus liest dort nie zurück, benennt nicht um, überschreibt und
 * löscht nicht (21.11.2026). Ausgenommen sind Dokumentklassen mit „extern ausgeschlossen“ (Bankunterlagen).
 *
 * Erst klassifizierte Dokumente: Ohne Art gibt es keinen Bereich, ohne Bezug keinen Namen, und ein geschriebener
 * Name bleibt. Die Wartezeit (ablage.wartezeit_stunden) lässt Zeit, Art und Bezug nach der Ablage zu
 * setzen. Der Zeitplan ruft das alle 15 Minuten auf; ist das Ziel nicht erreichbar, holt der nächste Lauf nach.
 */
final class Dokumentspiegel
{
    /** Höchstens so viele Dateien je Lauf, damit ein Lauf die 15 Minuten nicht überschreitet */
    private const int JE_LAUF = 500;

    public function __construct(
        private readonly Ablageziele $ziele,
        private readonly Ablageplan $plan,
        private readonly Ablagelaeufe $laeufe,
        private readonly Vereinsparameter $parameter,
    ) {}

    /** @return int Zahl der geschriebenen Dateien; -1, wenn das Ziel nicht eingerichtet ist */
    public function spiegeln(): int
    {
        $treiber = $this->ziele->treiber(Ablageziele::DOKUMENTE);
        if ($treiber === null) {
            return -1;
        }
        $versionen = $this->ausstehend(self::JE_LAUF);
        if ($versionen === []) {
            return 0;
        }

        $beginn = now();
        $geschrieben = 0;
        $fehler = [];
        foreach ($versionen as $version) {
            try {
                $this->schreiben($treiber, $version);
                $geschrieben++;
            } catch (AblageNichtErreichbar $e) {
                // Ziel weg: abbrechen, der nächste Lauf macht weiter
                $this->laeufe->eintragen(Ablageziele::DOKUMENTE, $beginn, false, $geschrieben, $e->getMessage());

                return $geschrieben;
            } catch (\Throwable $e) {
                report($e);
                $fehler[] = 'Dokument '.$version->dokument_id.': '.$e->getMessage();
            }
        }
        $this->laeufe->eintragen(Ablageziele::DOKUMENTE, $beginn, $fehler === [], $geschrieben, $fehler === [] ? null : implode(' · ', array_slice($fehler, 0, 5)));

        return $geschrieben;
    }

    /**
     * Versionen, die in die Ablage gehören und noch nicht dort sind, älteste zuerst.
     *
     * @return list<\stdClass>
     */
    public function ausstehend(?int $hoechstens = null): array
    {
        return array_values(DB::select(
            'select v.id, v.dokument_id, v.nummer, v.mime, v.sha256, v.groesse, v.hochgeladen_am, d.titel,
                    d.eingangsdatum::text as eingangsdatum, a.bezeichnung as art, a.bereich
               from dokument_version v
               join dokument d on d.id = v.dokument_id
               join dokumentklasse a on a.schluessel = d.dokumentklasse
              where not a.extern_ausgeschlossen
                -- eine weitere Klasse, die nicht auf die externe Ablage darf, schließt das Dokument aus (strengste gilt)
                and not exists (select 1 from dokument_klasse x join dokumentklasse y on y.schluessel = x.dokumentklasse
                                 where x.dokument_id = d.id and y.extern_ausgeschlossen)
                and v.hochgeladen_am <= ?
                and not exists (select 1 from ablage_datei f where f.dokument_version_id = v.id)
              order by v.hochgeladen_am, v.id'.($hoechstens === null ? '' : ' limit '.(int) $hoechstens),
            [now()->subHours($this->wartezeit())],
        ));
    }

    /**
     * Stand für die Anzeige: Wie viele warten, und seit wann ist die älteste fällig?
     *
     * @return array{eingerichtet: bool, ziel: ?string, letzter_erfolg: ?\stdClass, letzter_lauf: ?\stdClass, ausstehend: int, status: string, text: string}
     */
    public function stand(): array
    {
        $wartezeit = $this->wartezeit();
        $offen = DB::selectOne(
            'select count(*) as anzahl, min(v.hochgeladen_am) as aelteste
               from dokument_version v join dokument d on d.id = v.dokument_id join dokumentklasse a on a.schluessel = d.dokumentklasse
              where not a.extern_ausgeschlossen and v.hochgeladen_am <= ?
                and not exists (select 1 from dokument_klasse x join dokumentklasse y on y.schluessel = x.dokumentklasse
                                 where x.dokument_id = d.id and y.extern_ausgeschlossen)
                and not exists (select 1 from ablage_datei f where f.dokument_version_id = v.id)',
            [now()->subHours($wartezeit)],
        );
        $faellig = $offen?->aelteste === null ? null : Carbon::parse((string) $offen->aelteste)->addHours($wartezeit)->toIso8601String();

        return $this->laeufe->stand(Ablageziele::DOKUMENTE, (int) ($offen->anzahl ?? 0), $faellig);
    }

    private function schreiben(Ablagetreiber $treiber, \stdClass $version): void
    {
        $lokal = Dokumente::ablage()->path(Dokumente::ablagepfad((string) $version->sha256));
        if (! is_file($lokal)) {
            throw new \RuntimeException('Die Datei fehlt im Dokumentenspeicher.');
        }

        $wunsch = $this->plan->pfad($version);
        // Frei ist ein Name, den weder Fundus schon vergeben hat noch jemand anderes auf dem Ziel angelegt hat
        $pfad = Ablageplan::frei($wunsch, fn (string $p): bool => DB::table('ablage_datei')->where(['ziel' => Ablageziele::DOKUMENTE, 'pfad' => $p])->exists()
            || $treiber->existiert($p));
        $treiber->schreiben($lokal, $pfad);

        DB::table('ablage_datei')->insert([
            'ziel' => Ablageziele::DOKUMENTE, 'pfad' => $pfad, 'dokument_version_id' => (int) $version->id,
            'sha256' => $version->sha256, 'groesse' => (int) $version->groesse, 'uebertragen_am' => now(),
        ]);
    }

    private function wartezeit(): int
    {
        return (int) $this->parameter->wert('ablage.wartezeit_stunden', now()->toDateString());
    }
}
