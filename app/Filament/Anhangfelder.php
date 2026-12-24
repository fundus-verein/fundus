<?php

declare(strict_types=1);

namespace App\Filament;

use App\Dokumente\Dokumente;
use App\Dokumente\Hochladegrenzen;
use App\Dokumente\Sichtbarkeit;
use App\Kommunikation\Anhaenge;
use App\Support\Suche\Suchmuster;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Feld „Anhänge“ in den Dialogen Mail/Brief an eine Person, Aussendung vorbereiten und Vorlage (Fachkonzept 11.3;
 * 20.11.2026: hochladen und aus den Dokumenten wählen).
 *
 *   anhaenge         vorhandene Dokumente, mit Suche über die Dokumente, die man sehen darf; vorbelegt mit den festen
 *                    Anhängen der Vorlage, die man hier abwählen kann
 *   anhang_dateien   neue Dateien vom Rechner; sie werden beim Speichern Dokumente („Allgemeiner Schriftverkehr“)
 *
 * Die Dateien liegen bis zum Speichern in der Zwischenablage (wie beim Dokument ablegen) und werden danach gelöscht.
 * Lehnt der Dienst ab und der Dialog bleibt offen, bleiben sie liegen, damit man nicht neu hochladen muss.
 */
final class Anhangfelder
{
    /** Wie viele Treffer die Suche zeigt */
    private const int TREFFER = 30;

    /** @param  bool  $nurPdf  Briefe: nur PDF-Dateien hochladen */
    public static function felder(bool $nurPdf = false): Grid
    {
        $hinweis = $nurPdf
            ? 'Nur PDF-Dateien: Sie werden hinter den Brief gedruckt.'
            : 'Briefempfänger bekommen nur die PDF-Dateien, hinter den Brief gedruckt.';

        return Grid::make(2)->columnSpanFull()->schema([
            Select::make('anhaenge')->label('Anhänge aus Dokumenten')->multiple()->searchable()
                ->getSearchResultsUsing(fn (string $search): array => self::suche($search, $nurPdf))
                ->getOptionLabelsUsing(fn (array $values): array => self::bezeichnungen($values))
                ->erlaeuterung('Dokumente der Ablage, z. B. Satzung oder Tagesordnung. Feste Anhänge der Vorlage stehen schon da und lassen sich abwählen. '.$hinweis),
            FileUpload::make('anhang_dateien')->label('Neue Dateien anhängen')->multiple()
                ->disk('local')->directory(Zwischenablage::ORDNER)->visibility('private')
                ->storeFileNamesIn('anhang_dateinamen')
                ->acceptedFileTypes($nurPdf ? [Anhaenge::PDF] : Dokumente::ERLAUBTE_TYPEN)
                ->maxSize(intdiv(Hochladegrenzen::dokument(), 1024))
                ->erlaeuterung('Die Dateien werden beim Senden als Dokumente abgelegt (Allgemeiner Schriftverkehr). '.$hinweis),
        ]);
    }

    /**
     * Hochgeladene Dateien als Dokumente ablegen und den Schritt mit allen Anhängen aufrufen, in einer Transaktion:
     * Scheitert der Schritt, gibt es auch die neuen Dokumente nicht.
     *
     * @param  array<string, mixed>  $data  Formulardaten mit anhaenge, anhang_dateien, anhang_dateinamen
     * @param  callable(list<int>, list<int>): mixed  $schritt  bekommt alle Dokument-IDs (gewählte zuerst) und die hochgeladenen
     */
    public static function mitAnhaengen(array $data, ?int $partnerId, callable $schritt): mixed
    {
        $dateien = self::dateien($data);
        $zwischen = Storage::disk('local');
        Zwischenablage::aufraeumen(array_column($dateien, 'pfad'));

        // Scheitert etwas (auch ein Halt, der den Dialog offen hält), bleiben die Dateien für den nächsten Versuch liegen
        $ergebnis = DB::transaction(function () use ($data, $dateien, $zwischen, $partnerId, $schritt): mixed {
            $neu = app(Anhaenge::class)->ablegen(array_map(fn (array $d): array => ['pfad' => $zwischen->path($d['pfad']), 'name' => $d['name']], $dateien), $partnerId);

            return $schritt([...self::gewaehlt($data), ...$neu], $neu);
        });
        foreach ($dateien as $d) {
            $zwischen->delete($d['pfad']);
        }

        return $ergebnis;
    }

    /**
     * Anhänge für eine Testmail, ohne etwas abzulegen: die gewählten Dokumente (geprüft wie beim echten Versand)
     * und die hochgeladenen Dateien direkt aus der Zwischenablage.
     *
     * @param  array<string, mixed>  $data
     * @param  callable(list<int>): list<\stdClass>  $pruefen  prüft die gewählten Dokumente und gibt ihre Versionen
     * @return list<array{name: string, mime: string, inhalt: string}>
     */
    public static function fuerTestmail(array $data, callable $pruefen): array
    {
        $dienst = app(Anhaenge::class);
        $teile = $dienst->dateien(array_map(fn (\stdClass $v): int => $v->id, $pruefen(self::gewaehlt($data))));
        foreach (self::dateien($data) as $d) {
            $zwischen = Storage::disk('local');
            $teile[] = ['name' => $d['name'], 'mime' => (string) ($zwischen->mimeType($d['pfad']) ?: 'application/octet-stream'), 'inhalt' => (string) $zwischen->get($d['pfad'])];
        }

        return $teile;
    }

    /**
     * Hochgeladene PDF-Dateien für eine Briefvorschau, ohne etwas abzulegen (absolute Pfade)
     *
     * @param  array<string, mixed>  $data
     * @return list<array{pfad: string, name: string}>
     */
    public static function fuerBriefvorschau(array $data): array
    {
        $zwischen = Storage::disk('local');

        return array_values(array_map(fn (array $d): array => ['pfad' => $zwischen->path($d['pfad']), 'name' => $d['name']],
            array_filter(self::dateien($data), fn (array $d): bool => $zwischen->mimeType($d['pfad']) === Anhaenge::PDF)));
    }

    /**
     * Gewählte Dokumente (IDs)
     *
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    public static function gewaehlt(array $data): array
    {
        return array_values(array_map(intval(...), array_filter((array) ($data['anhaenge'] ?? []), is_numeric(...))));
    }

    /**
     * Hochgeladene Dateien aus den Formulardaten: Pfad in der Zwischenablage und ursprünglicher Name
     *
     * @param  array<string, mixed>  $data
     * @return list<array{pfad: string, name: string}>
     */
    private static function dateien(array $data): array
    {
        $namen = (array) ($data['anhang_dateinamen'] ?? []);
        $dateien = [];
        foreach ((array) ($data['anhang_dateien'] ?? []) as $pfad) {
            if (is_string($pfad) && $pfad !== '') {
                $dateien[] = ['pfad' => $pfad, 'name' => (string) ($namen[$pfad] ?? basename($pfad))];
            }
        }

        return $dateien;
    }

    /** @return array<int, string> Dokument-ID => Anzeige */
    private static function suche(string $search, bool $nurPdf): array
    {
        $abfrage = DB::table('dokument')
            ->join('dokument_version as v', fn ($join) => $join->on('v.dokument_id', '=', 'dokument.id')
                ->whereRaw('v.nummer = (select max(nummer) from dokument_version x where x.dokument_id = dokument.id)'))
            // Suchsprache (V14) über Titel und Dateiname
            ->whereRaw(...(new Suchmuster($search))->sql(['dokument.titel', 'v.dateiname']))
            ->when($nurPdf, fn ($query) => $query->where('v.mime', Anhaenge::PDF))
            ->orderByDesc('dokument.id')->limit(self::TREFFER);
        app(Sichtbarkeit::class)->einschraenken((int) Auth::id(), $abfrage);

        $treffer = [];
        foreach ($abfrage->get(['dokument.id', 'dokument.titel', 'v.dateiname', 'v.groesse']) as $d) {
            $treffer[(int) $d->id] = self::anzeige($d);
        }

        return $treffer;
    }

    /**
     * Anzeige der gewählten Dokumente, auch der festen Anhänge einer Vorlage, die man selbst nicht suchen könnte
     *
     * @param  array<int|string, mixed>  $ids
     * @return array<int, string>
     */
    private static function bezeichnungen(array $ids): array
    {
        $ids = array_values(array_map(intval(...), array_filter($ids, is_numeric(...))));
        $namen = [];
        foreach (DB::table('dokument')
            ->join('dokument_version as v', fn ($join) => $join->on('v.dokument_id', '=', 'dokument.id')
                ->whereRaw('v.nummer = (select max(nummer) from dokument_version x where x.dokument_id = dokument.id)'))
            ->whereIn('dokument.id', $ids)->get(['dokument.id', 'dokument.titel', 'v.dateiname', 'v.groesse']) as $d) {
            $namen[(int) $d->id] = self::anzeige($d);
        }

        return $namen;
    }

    private static function anzeige(\stdClass $d): string
    {
        return $d->titel.' · '.$d->dateiname.' · '.Anhaenge::groesse((int) $d->groesse);
    }
}
