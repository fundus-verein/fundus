<?php

declare(strict_types=1);

namespace App\Wiedervorlagen;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Pflichtenkalender (Fachkonzept 12.2; 3.12.2026): Abgabe-, Melde- und Zahlungspflichten eines Vereins (GEMA,
 * Künstlersozialkasse, Steuererklärung …) als mitgelieferter Katalog. Der Verein übernimmt, was für ihn gilt; daraus
 * wird eine gewöhnliche Wiedervorlage mit dem Schlüssel der Pflicht (Spalte wiedervorlage.pflicht). Danach gelten
 * ihre Regeln: Startseite, Später, Erledigt → nächste Wiederholung, Entfällt.
 *
 * Der Katalog ist eine Datei der Plattform (resources/katalog/pflichten.json), keine Tabelle: Er enthält nur Texte und
 * Vorschläge, und eine neue Fassung von Fundus soll ihn ohne Migration ergänzen können. Fristen und Beträge stehen
 * nicht im Code; der Terminvorschlag ist nur die Vorbelegung des Dialogs.
 */
final class Pflichtenkalender
{
    public const string DATEI = 'katalog/pflichten.json';

    /** @var array<string, array{schluessel: string, bereich: string, titel: string, erklaerung: string, link: ?string, termin: ?string, wiederholung: ?string, rolle: ?string}>|null */
    private static ?array $katalog = null;

    public function __construct(private readonly Wiedervorlagen $wiedervorlagen) {}

    /** @return array<string, array{schluessel: string, bereich: string, titel: string, erklaerung: string, link: ?string, termin: ?string, wiederholung: ?string, rolle: ?string}> nach Schlüssel */
    public static function katalog(): array
    {
        if (self::$katalog === null) {
            /** @var array{pflichten: list<array{schluessel: string, bereich: string, titel: string, erklaerung: string, link: ?string, termin: ?string, wiederholung: ?string, rolle: ?string}>} $daten */
            $daten = json_decode((string) file_get_contents(resource_path(self::DATEI)), true, flags: JSON_THROW_ON_ERROR);
            self::$katalog = array_column($daten['pflichten'], null, 'schluessel');
        }

        return self::$katalog;
    }

    /**
     * Für die Seite: jede Pflicht mit ihrer offenen Wiedervorlage (falls übernommen) und dem letzten Erledigen.
     *
     * @return list<array<string, mixed>> Katalogfelder und wiedervorlage_id, datum, wer, erledigt_am
     */
    public function liste(): array
    {
        $offen = collect(DB::select("select w.pflicht, w.id, w.datum::text as datum, coalesce(u.name, r.bezeichnung) as wer
              from wiedervorlage w left join users u on u.id = w.verantwortlich left join rolle r on r.schluessel = w.rolle
             where w.pflicht is not null and w.status = 'offen'"))->keyBy('pflicht');
        $erledigt = collect(DB::select("select pflicht, max(abgeschlossen_am)::date::text as am from wiedervorlage
             where pflicht is not null and status = 'erledigt' group by pflicht"))->pluck('am', 'pflicht');

        $zeilen = [];
        foreach (self::katalog() as $schluessel => $p) {
            $w = $offen->get($schluessel);
            $zeilen[] = $p + [
                'wiedervorlage_id' => $w?->id, 'datum' => $w?->datum, 'wer' => $w?->wer, 'erledigt_am' => $erledigt->get($schluessel),
            ];
        }

        return $zeilen;
    }

    /**
     * Vorbelegung des Dialogs „Übernehmen“: Titel, nächster Termin (oder in einer Woche), Wiederholung, die vorgeschlagene
     * Rolle (wenn es sie als fachliche Rolle gibt, sonst man selbst) und die Erklärung mit Link als Bemerkung.
     *
     * @return array<string, ?string>
     */
    public function vorschlag(string $schluessel, string $heute): array
    {
        $p = self::pflicht($schluessel);
        $rolle = $p['rolle'] !== null && array_key_exists($p['rolle'], Wiedervorlagen::rollen()) ? 'r:'.$p['rolle'] : 'u:'.Auth::id();

        return [
            'titel' => $p['titel'],
            'datum' => $p['termin'] !== null ? self::naechsterTermin($p['termin'], $heute) : CarbonImmutable::parse($heute)->addWeek()->toDateString(),
            'wiederholung' => $p['wiederholung'],
            'zustaendig' => $rolle,
            'bemerkung' => $p['erklaerung'].($p['link'] !== null ? "\n".$p['link'] : ''),
        ];
    }

    /**
     * Pflicht übernehmen: legt die Wiedervorlage an (Rechte und Prüfungen wie beim Anlegen).
     *
     * @param  array<string, mixed>  $daten  Felder des Wiedervorlage-Dialogs
     */
    public function uebernehmen(string $schluessel, array $daten): int
    {
        self::pflicht($schluessel);
        if (DB::table('wiedervorlage')->where('pflicht', $schluessel)->where('status', 'offen')->exists()) {
            throw new \DomainException('Diese Pflicht ist schon übernommen.');
        }

        return $this->wiedervorlagen->anlegen(['pflicht' => $schluessel] + $daten);
    }

    /** Der nächste Tag MM-TT, der nach $heute liegt (heute selbst zählt nicht, die Erinnerung käme zu spät) */
    public static function naechsterTermin(string $termin, string $heute): string
    {
        $tag = CarbonImmutable::parse($heute);
        $kandidat = CarbonImmutable::parse($tag->year.'-'.$termin);

        return ($kandidat->lessThanOrEqualTo($tag) ? $kandidat->addYear() : $kandidat)->toDateString();
    }

    /** @return array{schluessel: string, bereich: string, titel: string, erklaerung: string, link: ?string, termin: ?string, wiederholung: ?string, rolle: ?string} */
    private static function pflicht(string $schluessel): array
    {
        return self::katalog()[$schluessel] ?? throw new \DomainException('Diese Pflicht gibt es im Katalog nicht.');
    }
}
