<?php

declare(strict_types=1);

namespace App\Wiedervorlagen;

use App\Filament\Seiten\Start\Wiedervorlagenliste;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vorstand\Vorstandsmail;
use App\Zugang\Recht;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Wiedervorlagen für alles (Fachkonzept 6.4, 12.2; 1.12.2026): „bis Datum X erledigt jemand Y“, an einer
 * beliebigen Akte oder ohne Bezug. Die Aufgaben des Vorstands sind Wiedervorlagen mit „nur Vorstand“.
 *
 * Zuständig ist eine Person oder eine Rolle. „Meine“ sind die eigenen und die der Rollen, die man heute aktiv hat.
 *
 * Wer was sieht (sichtbar()): die eigenen immer; fremde nur, wenn man jede verknüpfte Akte sehen darf (Bezug::sehen)
 * und, bei „nur Vorstand“, Vorstandsrechte hat. Anlegen darf, wer eine fachliche Rolle hat, die nicht nur lesend ist.
 */
final class Wiedervorlagen
{
    /** @var array<string, string> */
    public const array WIEDERHOLUNG = ['monatlich' => 'monatlich', 'vierteljaehrlich' => 'vierteljährlich', 'jaehrlich' => 'jährlich'];

    /** @var array<string, string> */
    public const array STATUS = ['offen' => 'offen', 'erledigt' => 'erledigt', 'entfallen' => 'entfallen'];

    public function __construct(private readonly Vorstandsmail $mail) {}

    /**
     * @param  array<string, mixed>  $daten  titel, datum, verantwortlich|rolle, bemerkung, wiederholung, vorstand und je Bezug die Verweisspalte
     */
    public function anlegen(array $daten): int
    {
        self::mussSchreibenDuerfen();
        $werte = self::werte($daten);
        // Aus dem Pflichtenkalender (12.2): der Schlüssel der Pflicht; Ändern lässt ihn unberührt
        if (filled($daten['pflicht'] ?? null)) {
            $werte['pflicht'] = (string) $daten['pflicht'];
        }
        $id = DB::transaction(function () use ($werte): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Wiedervorlage anlegen');

            return (int) DB::table('wiedervorlage')->insertGetId($werte + ['angelegt_von' => Auth::id()]);
        });
        $this->melden($werte, null);

        return $id;
    }

    /** @param  array<string, mixed>  $daten  wie anlegen(); der Bezug bleibt, wie er ist */
    public function aendern(int $id, array $daten): void
    {
        $alt = $this->holen($id);
        $werte = self::werte($daten + self::bezuege($alt) + ['vorstand' => $alt->vorstand]);
        DB::transaction(function () use ($id, $werte): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Wiedervorlage ändern');
            DB::table('wiedervorlage')->where('id', $id)->update($werte);
        });
        $this->melden($werte, $alt);
    }

    /** „Später“: nur das Datum einer offenen Wiedervorlage verschieben */
    public function verschieben(int $id, string $datum): void
    {
        $w = $this->holen($id);
        if ($w->status !== 'offen') {
            throw new \DomainException('Nur offene Wiedervorlagen lassen sich verschieben.');
        }
        DB::transaction(function () use ($id, $datum): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Wiedervorlage verschieben');
            DB::table('wiedervorlage')->where('id', $id)->update(['datum' => substr($datum, 0, 10)]);
        });
    }

    /**
     * Erledigt. Mit Wiederholung entsteht im selben Vorgang die nächste (gleiche Angaben, Datum um den Takt weiter, bis
     * es nach heute liegt); ihre Nummer kommt zurück.
     */
    public function erledigen(int $id): ?int
    {
        $w = $this->holen($id);

        return DB::transaction(function () use ($w): ?int {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Wiedervorlage erledigt', kommentar: 'erledigt');
            $this->abschliessen($w, 'erledigt', null);
            if ($w->wiederholung === null) {
                return null;
            }
            $naechste = self::naechstesDatum((string) $w->datum, (string) $w->wiederholung, now()->toDateString());

            return (int) DB::table('wiedervorlage')->insertGetId(array_intersect_key((array) $w, array_flip([
                'titel', 'bemerkung', 'verantwortlich', 'rolle', 'wiederholung', 'vorstand', 'pflicht', ...array_column(Bezug::cases(), 'value'),
            ])) + ['datum' => $naechste, 'angelegt_von' => Auth::id()]);
        });
    }

    /** Entfällt, mit Grund. Eine Wiederholung endet damit. */
    public function entfaellt(int $id, string $grund): void
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        $w = $this->holen($id);
        DB::transaction(function () use ($w, $grund): void {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Wiedervorlage entfällt', kommentar: trim($grund));
            $this->abschliessen($w, 'entfallen', trim($grund));
        });
    }

    public function wiederOeffnen(int $id): void
    {
        $w = $this->holen($id);
        if ($w->status === 'offen') {
            return;
        }
        // Je Pflicht höchstens eine offene (Teilindex wiedervorlage_pflicht_offen): hier verständlich statt Datenbankfehler
        if ($w->pflicht !== null && DB::table('wiedervorlage')->where('pflicht', $w->pflicht)->where('status', 'offen')->exists()) {
            throw new \DomainException('Zu dieser Pflicht ist schon eine Wiedervorlage offen.');
        }
        DB::transaction(function () use ($id): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Wiedervorlage wieder offen');
            DB::table('wiedervorlage')->where('id', $id)->update(['status' => 'offen', 'abgeschlossen_am' => null, 'abgeschlossen_von' => null, 'grund' => null]);
        });
    }

    /**
     * Für die Listen: alle sichtbaren Wiedervorlagen mit Namen der Zuständigen und der Akten.
     *
     * @param  string  $auswahl  meine, alle: offene; erledigt: abgeschlossene; jede: beides (Akten). Unbekanntes gilt als „meine“.
     * @return list<\stdClass> mit id, titel, bemerkung, datum (Text), status, wiederholung, vorstand, wer, meine (bool), faellig (bool), bezuege (list<array{art: string, name: string, url: ?string}>)
     */
    public function liste(string $auswahl = 'meine', ?bool $vorstand = null, ?Bezug $bezug = null, ?int $bezugId = null): array
    {
        $ich = (int) Auth::id();
        $namen = implode(', ', array_map(fn (Bezug $b): string => $b->nameSql().' as '.$b->nameSpalte(), Bezug::cases()));
        $bedingung = match ($auswahl) {
            'erledigt' => "w.status <> 'offen'",
            'jede' => 'true',
            default => "w.status = 'offen'",
        };
        $parameter = [$ich, $ich, now()->toDateString(), now()->toDateString()];
        if ($vorstand !== null) {
            $bedingung .= ' and w.vorstand = '.($vorstand ? 'true' : 'false');
        }
        if ($bezug !== null) {
            $bedingung .= ' and w.'.$bezug->value.' = ?';
            $parameter[] = $bezugId;
        }
        $zeilen = DB::select("select w.*, w.datum::text as datum, coalesce(u.name, r.bezeichnung) as wer, w.rolle is not null as ist_rolle,
                (w.verantwortlich = ? or w.rolle in (select z.rolle from rolle_zuweisung z where z.user_id = ? and z.status = 'aktiv' and z.gueltig @> ?::date)) as meine,
                w.status = 'offen' and w.datum <= ?::date as faellig, {$namen}
           from wiedervorlage w left join users u on u.id = w.verantwortlich left join rolle r on r.schluessel = w.rolle
          where {$bedingung}
          order by w.status <> 'offen', w.abgeschlossen_am desc nulls first, w.datum nulls last, w.id", $parameter);
        $ergebnis = [];
        foreach ($zeilen as $w) {
            $w->meine = (bool) $w->meine;
            $w->faellig = (bool) $w->faellig;
            $w->vorstand = (bool) $w->vorstand;
            if (! self::sichtbar($w) || ($auswahl === 'meine' && ! $w->meine)) {
                continue;
            }
            $w->bezuege = [];
            foreach (Bezug::cases() as $b) {
                if ($w->{$b->value} !== null) {
                    $w->bezuege[] = ['art' => $b->bezeichnung(), 'name' => (string) ($w->{$b->nameSpalte()} ?? '#'.$w->{$b->value}), 'url' => $b->url((int) $w->{$b->value})];
                }
            }
            $ergebnis[] = $w;
        }

        return $ergebnis;
    }

    /** Offene eigene Wiedervorlagen (auch über die Rolle), die heute oder früher fällig sind (Arbeitsliste) */
    public function faellige(int $userId): int
    {
        return (int) DB::scalar("select count(*) from wiedervorlage w where w.status = 'offen' and w.datum <= ?::date
              and (w.verantwortlich = ? or w.rolle in (select z.rolle from rolle_zuweisung z where z.user_id = ? and z.status = 'aktiv' and z.gueltig @> ?::date))",
            [now()->toDateString(), $userId, $userId, now()->toDateString()]);
    }

    /** Wer die Wiedervorlage sehen darf: die eigenen immer, sonst nur mit Recht auf jede verknüpfte Akte */
    public static function sichtbar(\stdClass $w): bool
    {
        if ((bool) $w->meine) {
            return true;
        }
        if ((bool) $w->vorstand && ! Vorstandsmail::darf()) {
            return false;
        }
        foreach (Bezug::cases() as $b) {
            if (($w->{$b->value} ?? null) !== null && ! $b->sehen()) {
                return false;
            }
        }

        return true;
    }

    /** Anlegen und bearbeiten: wer heute eine fachliche Rolle hat, die nicht nur lesend ist (also keine Prüfrolle) */
    public static function darfSchreiben(): bool
    {
        $ich = Auth::id();
        if ($ich === null) {
            return false;
        }
        // je Anfrage und Konto einmal fragen: die Tabelle ruft es je Zeile und Aktion
        $schluessel = 'wiedervorlagen.schreiben.'.$ich;
        if (app()->has($schluessel)) {
            return (bool) app($schluessel);
        }
        $darf = DB::table('rolle_zuweisung as z')->join('rolle as r', 'r.schluessel', '=', 'z.rolle')
            ->where('z.user_id', $ich)->where('z.status', 'aktiv')->whereRaw('z.gueltig @> ?::date', [now()->toDateString()])
            ->where('r.fachdaten', true)->where('r.nur_lesend', false)->exists();
        app()->instance($schluessel, $darf);

        return $darf;
    }

    /** @return array<int, string> Personen mit fachlicher Rolle (bei „nur Vorstand“: Vorstandskonten) */
    public static function personen(bool $vorstand = false): array
    {
        if ($vorstand) {
            return Vorstandsmail::konten();
        }

        return DB::table('users as u')->whereExists(fn ($q) => $q->selectRaw('1')->from('rolle_zuweisung as z')->join('rolle as r', 'r.schluessel', '=', 'z.rolle')
            ->whereColumn('z.user_id', 'u.id')->where('z.status', 'aktiv')->where('r.fachdaten', true)->whereRaw('z.gueltig @> ?::date', [now()->toDateString()]))
            ->where(fn ($q) => $q->whereNull('u.gesperrt_ab')->orWhere('u.gesperrt_ab', '>', now()))
            ->orderBy('u.name')->pluck('u.name', 'u.id')->all();
    }

    /** @return array<string, string> fachliche Rollen (bei „nur Vorstand“: Rollen mit Vorstandsrechten) */
    public static function rollen(bool $vorstand = false): array
    {
        $abfrage = DB::table('rolle as r')->where('r.fachdaten', true)->orderBy('r.reihenfolge');
        if ($vorstand) {
            $abfrage->whereExists(fn ($q) => $q->selectRaw('1')->from('rolle_recht as rr')->whereColumn('rr.rolle', 'r.schluessel')
                ->whereIn('rr.recht', [Recht::Abstimmen->value, Recht::GremienPflegen->value])->whereRaw('rr.gueltig @> ?::date', [now()->toDateString()]));
        }

        return $abfrage->pluck('r.bezeichnung', 'r.schluessel')->all();
    }

    /** Das nächste Datum einer Wiederholung, das nach $heute liegt (Monatsende bleibt Monatsende: 31.01. → 28.02.) */
    public static function naechstesDatum(string $datum, string $wiederholung, string $heute): string
    {
        $monate = ['monatlich' => 1, 'vierteljaehrlich' => 3, 'jaehrlich' => 12][$wiederholung]
            ?? throw new \InvalidArgumentException($wiederholung);
        $start = CarbonImmutable::parse($datum);
        $n = 1;
        do {
            $naechstes = $start->addMonthsNoOverflow($monate * $n++);
        } while ($naechstes->toDateString() <= $heute);

        return $naechstes->toDateString();
    }

    private function abschliessen(\stdClass $w, string $status, ?string $grund): void
    {
        if (DB::table('wiedervorlage')->where('id', $w->id)->where('status', 'offen')
            ->update(['status' => $status, 'grund' => $grund, 'abgeschlossen_am' => now(), 'abgeschlossen_von' => Auth::id()]) === 0) {
            throw new \DomainException('Diese Wiedervorlage ist schon abgeschlossen.');
        }
    }

    /** Lesen und prüfen, ob die Person sie bearbeiten darf */
    private function holen(int $id): \stdClass
    {
        self::mussSchreibenDuerfen();
        $w = DB::selectOne("select w.*, w.datum::text as datum, (w.verantwortlich = ? or w.rolle in (select z.rolle from rolle_zuweisung z
                where z.user_id = ? and z.status = 'aktiv' and z.gueltig @> ?::date)) as meine from wiedervorlage w where w.id = ?",
            [Auth::id(), Auth::id(), now()->toDateString(), $id]) ?? throw new \DomainException('Diese Wiedervorlage gibt es nicht.');
        if (! self::sichtbar($w)) {
            throw new \DomainException('Diese Wiedervorlage darfst du nicht bearbeiten.');
        }

        return $w;
    }

    private static function mussSchreibenDuerfen(): void
    {
        if (! self::darfSchreiben()) {
            throw new \DomainException('Wiedervorlagen anlegen und bearbeiten darf nur, wer eine fachliche Rolle hat.');
        }
    }

    /** @return array<string, mixed> die Bezüge einer Zeile */
    private static function bezuege(\stdClass $w): array
    {
        $werte = [];
        foreach (Bezug::cases() as $b) {
            $werte[$b->value] = $w->{$b->value};
        }

        return $werte;
    }

    /**
     * @param  array<string, mixed>  $daten
     * @return array<string, mixed>
     */
    private static function werte(array $daten): array
    {
        $zahl = fn (string $feld): ?int => filled($daten[$feld] ?? null) ? (int) $daten[$feld] : null;
        $werte = [
            'titel' => trim((string) ($daten['titel'] ?? '')),
            'bemerkung' => filled($daten['bemerkung'] ?? null) ? trim((string) $daten['bemerkung']) : null,
            'datum' => filled($daten['datum'] ?? null) ? substr((string) $daten['datum'], 0, 10) : null,
            'wiederholung' => filled($daten['wiederholung'] ?? null) ? (string) $daten['wiederholung'] : null,
            'verantwortlich' => null, 'rolle' => null,
        ];
        if ($werte['titel'] === '') {
            throw new \DomainException('Bitte angeben, was zu tun ist.');
        }
        if ($werte['wiederholung'] !== null && ! isset(self::WIEDERHOLUNG[$werte['wiederholung']])) {
            throw new \InvalidArgumentException((string) $werte['wiederholung']);
        }
        if ($werte['wiederholung'] !== null && $werte['datum'] === null) {
            throw new \DomainException('Eine Wiederholung braucht ein Datum.');
        }
        $vorstand = (bool) ($daten['vorstand'] ?? false);
        foreach (Bezug::cases() as $b) {
            $werte[$b->value] = $zahl($b->value);
            if ($werte[$b->value] !== null) {
                if (! $b->sehen()) {
                    throw new \DomainException('Diesen Bezug ('.$b->bezeichnung().') darfst du nicht sehen.');
                }
                $vorstand = $vorstand || $b->nurVorstand();
            }
        }
        if ($vorstand) {
            Vorstandsmail::pruefen();
        }
        $werte['vorstand'] = $vorstand;

        // Zuständig: genau eine Person oder eine Rolle (zustaendig = „u:12“ oder „r:kasse“ aus dem Dialog, sonst die Einzelfelder)
        $zustaendig = (string) ($daten['zustaendig'] ?? '');
        if (str_starts_with($zustaendig, 'u:')) {
            $werte['verantwortlich'] = (int) substr($zustaendig, 2);
        } elseif (str_starts_with($zustaendig, 'r:')) {
            $werte['rolle'] = substr($zustaendig, 2);
        } else {
            $werte['verantwortlich'] = $zahl('verantwortlich');
            $werte['rolle'] = filled($daten['rolle'] ?? null) ? (string) $daten['rolle'] : null;
        }
        if (($werte['verantwortlich'] === null) === ($werte['rolle'] === null)) {
            throw new \DomainException('Zuständig ist genau eine Person oder eine Rolle.');
        }
        if ($werte['verantwortlich'] !== null && ! array_key_exists($werte['verantwortlich'], self::personen($vorstand))) {
            throw new \DomainException($vorstand ? 'Zuständig ist jemand aus dem Vorstand.' : 'Zuständig ist jemand mit einer fachlichen Rolle.');
        }
        if ($werte['rolle'] !== null && ! array_key_exists($werte['rolle'], self::rollen($vorstand))) {
            throw new \DomainException($vorstand ? 'Zuständig ist eine Rolle mit Vorstandsrechten.' : 'Zuständig ist eine fachliche Rolle.');
        }

        return $werte;
    }

    /**
     * Vorstand (12.2): Wer eine Vorstandssache zugeteilt bekommt, erfährt es per Mail (nur Link, kein Inhalt), wie
     * bisher bei den Aufgaben. Nicht, wenn man sie sich selbst zuteilt oder sich nichts geändert hat.
     *
     * @param  array<string, mixed>  $werte
     */
    private function melden(array $werte, ?\stdClass $alt): void
    {
        if (! $werte['vorstand'] || $werte['verantwortlich'] === null || $werte['verantwortlich'] === Auth::id()
            || ($alt !== null && (int) $alt->verantwortlich === $werte['verantwortlich'])) {
            return;
        }
        $this->mail->hinweis([(int) $werte['verantwortlich']], 'Vorstand: Neue Aufgabe für dich', 'Im Vorstand ist dir eine Aufgabe zugeteilt worden.',
            Wiedervorlagenliste::getUrl(panel: 'verwaltung'));
    }
}
