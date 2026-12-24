<?php

declare(strict_types=1);

namespace App\Ablage;

use App\Dokumente\Dokumente;
use App\Jobs\VereinsexportErstellen;
use App\Protokoll\Zugriffe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Vereins-Export auf Anforderung (Fachkonzept 18.4 a): Auswahl nach Bereichen und Geschäftsjahren, ZIP mit Kennwort
 * (AES-256), befristeter Download nur für die Person, die ihn angefordert hat. Ohne zweite Person (25.11.2026);
 * jede Anforderung und jeder Download steht im Änderungs- und im Zugriffsprotokoll.
 */
final class Exportanforderungen
{
    /** Kürzestes Kennwort des Archivs: Schutzregel, darum fest (5.12) */
    public const int KENNWORT_ZEICHEN = 12;

    public function __construct(
        private readonly Vereinsexport $export,
        private readonly Vereinsparameter $parameter,
        private readonly Berechtigungen $berechtigungen,
    ) {}

    /** @return array<string, string> */
    public function bereichsauswahl(): array
    {
        $bereiche = array_values(array_unique(array_values($this->export->bereiche())));
        sort($bereiche);

        return array_combine($bereiche, $bereiche);
    }

    /** @return array<string, string> */
    public function jahresauswahl(): array
    {
        $jahre = DB::table('geschaeftsjahr')->orderBy('zeitraum')->pluck('bezeichnung')->map(fn (mixed $j): string => (string) $j)->all();

        return array_combine($jahre, $jahre);
    }

    /**
     * @param  list<string>  $bereiche  leer = alle
     * @param  list<string>  $jahre  leer = alle Geschäftsjahre
     */
    public function anfordern(int $userId, array $bereiche, array $jahre, bool $mitDokumenten, string $zweck, #[\SensitiveParameter] string $kennwort): int
    {
        if (! $this->berechtigungen->darf($userId, Recht::KomplettExport, now()->toDateString())) {
            throw new \DomainException('Dafür fehlt das Recht „Komplett-Export des Vereins“.');
        }
        if (mb_strlen($kennwort) < self::KENNWORT_ZEICHEN) {
            throw new \DomainException('Das Kennwort braucht mindestens '.self::KENNWORT_ZEICHEN.' Zeichen.');
        }
        if (array_diff($bereiche, $this->bereichsauswahl()) !== [] || array_diff($jahre, $this->jahresauswahl()) !== []) {
            throw new \DomainException('Diese Auswahl gibt es nicht.');
        }

        return DB::transaction(function () use ($userId, $bereiche, $jahre, $mitDokumenten, $zweck, $kennwort): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Vereins-Export anfordern');
            $id = (int) DB::table('vereinsexport_anforderung')->insertGetId([
                'angefordert_von' => $userId, 'bereiche' => json_encode($bereiche, JSON_THROW_ON_ERROR), 'jahre' => json_encode($jahre, JSON_THROW_ON_ERROR),
                'mit_dokumenten' => $mitDokumenten, 'zweck' => trim($zweck),
            ]);
            Zugriffe::export($userId, 'Vereins-Export '.$id.' angefordert: '.self::auswahl($bereiche, $jahre, $mitDokumenten), null, null, $zweck);
            VereinsexportErstellen::dispatch($id, $kennwort)->afterCommit();

            return $id;
        });
    }

    /**
     * @param  list<string>  $bereiche
     * @param  list<string>  $jahre
     */
    public static function auswahl(array $bereiche, array $jahre, bool $mitDokumenten): string
    {
        return ($bereiche === [] ? 'alle Bereiche' : implode(', ', $bereiche)).'; '.($jahre === [] ? 'alle Jahre' : implode(', ', $jahre)).'; '.($mitDokumenten ? 'mit Dokumenten' : 'ohne Dokumente');
    }

    /** Läuft im Hintergrund (VereinsexportErstellen) */
    public function erstellen(int $id, #[\SensitiveParameter] string $kennwort): void
    {
        $a = DB::table('vereinsexport_anforderung')->where('id', $id)->where('status', 'laeuft')->first();
        if ($a === null) {
            return;
        }
        $arbeit = sys_get_temp_dir().'/fundus-takeout-'.bin2hex(random_bytes(6));
        $name = 'vereins-export-'.now()->format('Y-m-d').'-'.$id.'.zip';
        $ziel = self::pfad($id);
        try {
            /** @var list<string> $bereiche */
            $bereiche = json_decode((string) $a->bereiche, true, 512, JSON_THROW_ON_ERROR);
            /** @var list<string> $jahre */
            $jahre = json_decode((string) $a->jahre, true, 512, JSON_THROW_ON_ERROR);
            $this->export->erstellen($arbeit, now()->toDateString(), $bereiche, $jahre);
            if ($a->mit_dokumenten) {
                $this->dokumente($arbeit, $jahre);
            }
            File::ensureDirectoryExists(dirname($ziel), 0700);
            $this->packen($arbeit, $ziel, $kennwort);
            $tage = (int) $this->parameter->wert('export.link_tage', now()->toDateString());
            $this->setzen($id, 'Vereins-Export fertig', ['status' => 'fertig', 'dateiname' => $name, 'groesse' => (int) filesize($ziel),
                'sha256' => (string) hash_file('sha256', $ziel), 'gueltig_bis' => now()->addDays($tage)]);
        } catch (\Throwable $e) {
            File::delete($ziel);
            report($e);
            $this->setzen($id, 'Vereins-Export fehlgeschlagen', ['status' => 'fehlgeschlagen', 'fehler' => mb_substr($e->getMessage(), 0, 500)]);
        } finally {
            File::deleteDirectory($arbeit);
        }
    }

    /** @return string Pfad der Datei; prüft Person, Recht und Frist und hält den Download fest */
    public function laden(int $id, int $userId): string
    {
        $a = DB::table('vereinsexport_anforderung')->where('id', $id)->where('angefordert_von', $userId)->where('status', 'fertig')->where('gueltig_bis', '>', now())->first();
        $pfad = self::pfad($id);
        if ($a === null || ! $this->berechtigungen->darf($userId, Recht::KomplettExport, now()->toDateString()) || ! is_file($pfad) || hash_file('sha256', $pfad) !== $a->sha256) {
            throw new \DomainException('Dieser Export ist nicht (mehr) verfügbar.');
        }
        $this->setzen($id, 'Vereins-Export geladen', ['geladen' => $a->geladen + 1, 'zuletzt_geladen_am' => now()]);
        Zugriffe::export($userId, 'Vereins-Export '.$id.' heruntergeladen', null, null, (string) $a->zweck);

        return $pfad;
    }

    /** Abgelaufene Archive löschen (Zeitplan) */
    public function aufraeumen(): int
    {
        $ids = DB::table('vereinsexport_anforderung')->where('status', 'fertig')->where('gueltig_bis', '<=', now())->pluck('id');
        foreach ($ids as $id) {
            File::delete(self::pfad((int) $id));
            $this->setzen((int) $id, 'Vereins-Export abgelaufen', ['status' => 'abgelaufen'], Quelle::System);
        }

        return $ids->count();
    }

    /** @return list<\stdClass> */
    public function liste(): array
    {
        return array_values(DB::select('select a.*, u.name as wer from vereinsexport_anforderung a join users u on u.id = a.angefordert_von order by a.id desc limit 50'));
    }

    public static function pfad(int $id): string
    {
        return Storage::disk('local')->path('takeout/'.$id.'.zip');
    }

    /**
     * Dokumente und Belege als Originaldateien in sprechenden Ordnern; mit Jahren nur, was in deren Zeitraum eingegangen ist.
     *
     * @param  list<string>  $jahre
     */
    private function dokumente(string $ordner, array $jahre): void
    {
        $zeilen = DB::table('dokument as d')
            ->join('dokument_version as v', 'v.dokument_id', '=', 'd.id')
            ->when($jahre !== [], fn ($query) => $query->whereExists(fn ($q) => $q->selectRaw('1')->from('geschaeftsjahr as g')->whereIn('g.bezeichnung', $jahre)->whereRaw('g.zeitraum @> d.eingangsdatum')))
            ->orderBy('d.id')->orderBy('v.nummer')
            ->cursor();
        foreach ($zeilen as $z) {
            $quelle = Dokumente::ablage()->path(Dokumente::ablagepfad((string) $z->sha256));
            if (! is_file($quelle)) {
                continue;
            }
            $klasse = (string) ($z->dokumentklasse ?? 'eingang');
            $sauber = trim((string) preg_replace('/[^\p{L}\p{N}._-]+/u', '_', (string) $z->dateiname), '._') ?: 'datei';
            $pfad = "{$ordner}/dokumente/".substr((string) $z->eingangsdatum, 0, 4)."/{$klasse}";
            File::ensureDirectoryExists($pfad, 0700);
            copy($quelle, "{$pfad}/{$z->dokument_id}-v{$z->nummer}_{$sauber}");
        }
    }

    private function packen(string $ordner, string $ziel, #[\SensitiveParameter] string $kennwort): void
    {
        $zip = new \ZipArchive;
        if ($zip->open($ziel, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Das Archiv lässt sich nicht anlegen.');
        }
        $zip->setPassword($kennwort);
        foreach (File::allFiles($ordner) as $datei) {
            $name = $datei->getRelativePathname();
            if (! $zip->addFile($datei->getPathname(), $name) || ! $zip->setEncryptionName($name, \ZipArchive::EM_AES_256)) {
                throw new \RuntimeException('Das Archiv lässt sich nicht verschlüsseln.');
            }
        }
        if (! $zip->close()) {
            throw new \RuntimeException('Das Archiv lässt sich nicht schreiben.');
        }
        chmod($ziel, 0600);
    }

    /** @param  array<string, mixed>  $werte */
    private function setzen(int $id, string $vorgang, array $werte, Quelle $quelle = Quelle::Verwaltung): void
    {
        DB::transaction(function () use ($id, $vorgang, $werte, $quelle): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, $quelle, $vorgang);
            DB::table('vereinsexport_anforderung')->where('id', $id)->update($werte);
        });
    }
}
