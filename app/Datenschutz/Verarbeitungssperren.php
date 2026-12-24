<?php

declare(strict_types=1);

namespace App\Datenschutz;

use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Recht;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Verarbeitungssperre (Fachkonzept 17.3, Art. 18 und 21 DSGVO). Gesperrte Personen sehen in Listen, Suche und
 * Partneransicht nur noch Kasse (gesetzliche Pflichten) und Datenschutz. Geschützt ist die Anzeige; was die Kasse
 * rechnet (Beiträge, Lastschrift, Kassenbuch), läuft weiter.
 */
final class Verarbeitungssperren
{
    /** @var array<string, string> */
    public const array UMFANG = ['alles' => 'alle Daten (nicht in Listen und Aussendungen)', 'kommunikation' => 'nur Kommunikation (keine freiwilligen Aussendungen)'];

    /** @var array<string, string> */
    public const array GRUENDE = ['einschraenkung' => 'Einschränkung (Art. 18)', 'widerspruch' => 'Widerspruch (Art. 21)', 'aufbewahrung' => 'Aufbewahrung statt Löschung'];

    public function sperren(int $partnerId, string $ab, string $umfang, string $grund, ?int $anfrageId = null): void
    {
        $this->vorgang('Verarbeitung sperren', fn () => $this->reihe($partnerId)->fortschreiben($ab, ['umfang' => $umfang, 'grund' => $grund, 'betroffenenanfrage_id' => $anfrageId],
            // Eine schon eingetragene spätere Sperre (anderer Umfang) bleibt; der Dialog fragt nicht nach (8.12.2026)
            Folgezustaende::Erhalten));
    }

    public function aufheben(int $partnerId, string $ab): void
    {
        if ($this->reihe($partnerId)->am($ab) === null) {
            throw new \DomainException('Am '.Anzeige::datum($ab).' gilt keine Sperre.');
        }
        $this->vorgang('Verarbeitungssperre aufheben', fn () => $this->reihe($partnerId)->beenden($ab));
    }

    public function umfang(int $partnerId, string $tag): ?string
    {
        return $this->reihe($partnerId)->am($tag)?->umfang;
    }

    /** Darf die angemeldete Person gesperrte Daten sehen? Ohne Anmeldung (Hintergrundläufe der Kasse) wird nichts ausgeblendet. */
    public static function sichtbar(): bool
    {
        return ! auth()->check() || Gate::any([Recht::KassenbuchBuchen->value, Recht::DatenschutzanfrageBearbeiten->value]);
    }

    /**
     * Gesperrte Personen aus einer Liste nehmen; maßgeblich ist heute, nicht der Stichtag der Liste.
     *
     * @template T of Builder
     *
     * @param  T  $abfrage
     * @param  literal-string  $spalte  Spalte mit der Partner-ID
     * @return T
     */
    public static function ausblenden(Builder $abfrage, string $spalte): Builder
    {
        if (! self::sichtbar()) {
            $abfrage->whereRaw("not exists (select 1 from partner_verarbeitungssperre vs where vs.partner_id = {$spalte} and vs.umfang = 'alles' and vs.gueltig @> ?::date)", [now()->toDateString()]);
        }

        return $abfrage;
    }

    private function reihe(int $partnerId): Zeitreihe
    {
        return new Zeitreihe('partner_verarbeitungssperre', ['partner_id' => $partnerId]);
    }

    private function vorgang(string $vorgang, \Closure $tun): void
    {
        DB::transaction(function () use ($vorgang, $tun): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $vorgang);
            $tun();
        });
        app(GesperrtePersonen::class)->vergessen();
    }
}
