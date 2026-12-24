<?php

declare(strict_types=1);

namespace App\Filament\Seiten;

use App\Berichte\Statistik;
use App\Dokumente\Dokumentstatus;
use App\Filament\Arbeitslisten;
use App\Filament\Concerns\MeldetRegelverstoesse;
use App\Filament\Concerns\RuftBankAb;
use App\Filament\Querverweise;
use App\Filament\Reiterzaehler;
use App\Filament\Seiten\BeitraegeUndLastschrift\Forderungsliste;
use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Mitglieder\Partnerliste;
use App\Filament\Seiten\PostUndDokumente\Maileingang;
use App\Filament\Seiten\Start\Pflichtenkalenderliste;
use App\Filament\Seiten\Start\Wiedervorlagenliste;
use App\Filament\Seiten\Vereinsleben\Kalender;
use App\Filament\Wiedervorlagedialog;
use App\Jobs\PostfachAbrufen as PostfachAbrufenJob;
use App\Kassenbuch\Betrag;
use App\Models\User;
use App\Protokoll\ZuletztBearbeitet;
use App\Support\Anzeige;
use App\Veranstaltungen\Kalendertermine;
use App\Veranstaltungen\Termin;
use App\Wiedervorlagen\Wiedervorlagen;
use App\Zugang\Recht;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Dashboard;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Hauptbereich „Start“ (1.12.2026, Entwurf „ansprechendere Startseite“): Gruß und Schnellknöpfe, eine Zeile
 * Kennzahlen, darunter drei Spalten: meine Wiedervorlagen zum Abhaken, die Arbeitslisten mit Einträgen (die leeren
 * eingeklappt) und nächste Termine mit den zuletzt bearbeiteten Akten. Alles nur mit dem Recht, das die Zielseite
 * verlangt. Zweiter Unterreiter: Start › Wiedervorlagen (die volle Liste).
 *
 * Ladezeit: Die Arbeitslisten zählt die Seite einmal (wie bisher, ~0,9 s); die Kennzahlen sind wenige Summen.
 * Die eigenen Rollen stehen unten in der Seitenleiste (filament.teile.version).
 */
final class Start extends Dashboard
{
    use MeldetRegelverstoesse;
    use RuftBankAb;

    protected static ?string $title = 'Start';

    protected static ?string $navigationLabel = 'Start';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    /** Schnelleingabe in „Meine Wiedervorlagen“ */
    public string $neuTitel = '';

    public string $neuWann = 'woche';

    /** Auch auf Start › Wiedervorlagen bleibt „Start“ in der Seitenleiste markiert */
    /** @return list<string> */
    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [self::getRouteName(), Wiedervorlagenliste::getRouteName()];
    }

    public function getHeading(): string
    {
        $stunde = (int) now()->timezone(config('app.timezone'))->format('G');
        $gruss = match (true) {
            $stunde < 11 => 'Guten Morgen',
            $stunde < 18 => 'Guten Tag',
            default => 'Guten Abend',
        };
        $vorname = explode(' ', trim((string) Auth::user()?->name))[0];

        return $gruss.($vorname !== '' ? ', '.$vorname : '');
    }

    public function getSubheading(): string
    {
        return CarbonImmutable::now(config('app.timezone'))->translatedFormat('l, j. F Y');
    }

    /** Unterreiter „Übersicht | Wiedervorlagen | Pflichtenkalender“ über den drei Seiten (Muster Stammdatenpflege::unterreiter) */
    public static function unterreiter(string $aktiv): string
    {
        $faellig = Auth::id() === null ? 0 : app(Wiedervorlagen::class)->faellige((int) Auth::id());

        return view('filament.teile.unterreiter', ['beschriftung' => 'Start', 'reiter' => [
            ['titel' => 'Übersicht', 'url' => self::getUrl(), 'aktiv' => $aktiv === self::class, 'anzahl' => null],
            ['titel' => 'Wiedervorlagen', 'url' => Wiedervorlagenliste::getUrl(), 'aktiv' => $aktiv === Wiedervorlagenliste::class, 'anzahl' => $faellig > 0 ? (string) $faellig : null],
            ['titel' => 'Pflichtenkalender', 'url' => Pflichtenkalenderliste::getUrl(), 'aktiv' => $aktiv === Pflichtenkalenderliste::class, 'anzahl' => null],
        ]])->render();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('mitgliederliste')->label('Zur Mitgliederliste')->icon(Heroicon::OutlinedUsers)
                ->url(fn (): string => Mitgliederliste::getUrl())->visible(fn (): bool => Gate::allows(Recht::MitgliederSehen->value)),
            Action::make('wiedervorlage')->label('Wiedervorlage')->icon(Heroicon::OutlinedPlus)->color('gray')
                ->visible(fn (): bool => Wiedervorlagen::darfSchreiben())
                ->modalHeading('Wiedervorlage anlegen')->schema(Wiedervorlagedialog::felder())
                ->vorbelegen(fn (): array => Wiedervorlagedialog::vorbelegung())->modalSubmitActionLabel('Anlegen')
                ->action(fn (array $data) => $this->speichern(fn () => app(Wiedervorlagen::class)->anlegen($data), 'Wiedervorlage angelegt')),
            Action::make('person')->label('Person')->icon(Heroicon::OutlinedUserPlus)->color('gray')
                ->url(fn (): string => Partnerliste::getUrl(['tableAction' => 'personAnlegen']))
                ->visible(fn (): bool => Gate::allows(Recht::MitgliedAendern->value)),
        ];
    }

    /**
     * Abruf von Postfach und Bank sitzt im Kopf der Kacheln „Posteingang“ und „Kontenstände“ (11.12.2026).
     * Als eigene Aktionen der Seite, damit Filament Recht und Sichtbarkeit beim Auslösen prüft (mountAction).
     * In der Hauptfarbe, damit sie in den Kacheln auffallen (11.12.2026); in Maileingang und Kontoumsätzen bleiben sie grau.
     */
    public function abrufenAction(): Action
    {
        return Maileingang::abrufenAktion()->color('primary')->size('xs')->visible(fn (): bool => PostfachAbrufenJob::eingerichtet());
    }

    public function umsaetzeAbrufenAction(): Action
    {
        return $this->bankabrufAktion()->color('primary')->size('xs');
    }

    /** Knopf als HTML für die Kachel; leer, wenn er hier nicht erscheint (ein Knopf im Blade fragt visible() nicht ab) */
    private function knopf(string $name): string
    {
        $aktion = $this->getAction($name);

        return $aktion !== null && $aktion->isVisible() ? $aktion->toHtml() : '';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Html::make(fn (): string => self::unterreiter(self::class).$this->uebersicht())]);
    }

    /** Haken in „Meine Wiedervorlagen“ */
    public function erledigen(int $id): void
    {
        $this->speichern(fn () => app(Wiedervorlagen::class)->erledigen($id), 'Erledigt');
    }

    /** „später“: morgen, in einer Woche, in einem Monat */
    public function verschieben(int $id, string $wann): void
    {
        $this->speichern(fn () => app(Wiedervorlagen::class)->verschieben($id, self::datum($wann)), 'Verschoben');
    }

    /** Schnelleingabe: nur Titel und Termin, zuständig bin ich selbst */
    public function schnellAnlegen(): void
    {
        if (trim($this->neuTitel) === '') {
            return;
        }
        if ($this->speichern(fn () => app(Wiedervorlagen::class)->anlegen(['titel' => $this->neuTitel, 'datum' => self::datum($this->neuWann),
            'zustaendig' => 'u:'.Auth::id()]), 'Wiedervorlage angelegt')) {
            $this->neuTitel = '';
        }
    }

    /** @var array<string, string> Termine der Schnelleingabe und von „später“ */
    public const array WANN = ['morgen' => 'morgen', 'woche' => 'in 1 Woche', 'monat' => 'in 1 Monat'];

    private static function datum(string $wann): string
    {
        return match ($wann) {
            'morgen' => now()->addDay()->toDateString(),
            'monat' => now()->addMonthNoOverflow()->toDateString(),
            default => now()->addWeek()->toDateString(),
        };
    }

    private function uebersicht(): string
    {
        /** @var User $ich */
        $ich = Auth::user();
        $alle = Arbeitslisten::fuer((int) $ich->id);
        Reiterzaehler::erneuern((int) $ich->id, $alle);
        // „Meine fälligen Wiedervorlagen“ hat links eine eigene Karte
        $listen = array_values(array_filter($alle, fn (array $l): bool => $l['url'] !== Wiedervorlagenliste::getUrl()));
        $mitEintraegen = array_values(array_filter($listen, fn (array $l): bool => $l['anzahl'] > 0));
        $leer = array_values(array_filter($listen, fn (array $l): bool => $l['anzahl'] === 0));

        $meine = app(Wiedervorlagen::class)->liste('meine');

        return view('filament.seiten.start', [
            'posteingang' => $this->posteingang($alle),
            'mailKnopf' => $this->knopf('abrufen'),
            'konten' => $this->kontenstaende(),
            'bankKnopf' => $this->knopf('umsaetzeAbrufen'),
            'bankStand' => $this->bankabrufStand(),
            'mitglieder' => $this->mitglieder(),
            'ueberfaellig' => $this->ueberfaellig(),
            'wiedervorlagen' => self::gruppiert($meine),
            'anzahlMeine' => count($meine),
            'faellig' => app(Wiedervorlagen::class)->faellige((int) $ich->id),
            'darfSchreiben' => Wiedervorlagen::darfSchreiben(),
            'listen' => Arbeitslisten::nachBereich($mitEintraegen),
            'anzahlListen' => count($mitEintraegen),
            'leer' => Arbeitslisten::nachBereich($leer),
            'anzahlLeer' => count($leer),
            'termine' => $this->termine(),
            'kalender' => Kalender::canAccess() ? Kalender::getUrl() : null,
            'zuletzt' => app(ZuletztBearbeitet::class)->fuer((int) $ich->id),
            'alleUrl' => Wiedervorlagenliste::getUrl(),
            'wann' => self::WANN,
        ])->render();
    }

    /**
     * Kachel „Posteingang“: Zahl der neuen Dokumente (aus den schon gezählten Arbeitslisten, keine zweite Zählung)
     * und die fünf neuesten mit Link in die Vorschau. Nur mit dem Recht der Dokumentliste.
     *
     * @param  list<array{titel: string, anzahl: int, url: string}>  $listen
     * @return array{anzahl: int, url: string, dokumente: list<array{titel: string, datum: string, weg: string, url: ?string}>}|null
     */
    private function posteingang(array $listen): ?array
    {
        $neu = array_values(array_filter($listen, fn (array $l): bool => $l['titel'] === 'Neue Dokumente'))[0] ?? null;
        if ($neu === null) {
            return null;
        }
        $dokumente = DB::table('dokument')->where('status', Dokumentstatus::Neu->value)
            ->orderByDesc('eingangsdatum')->orderByDesc('id')->limit(5)->get(['id', 'titel', 'eingangsdatum', 'eingangsweg']);

        return ['anzahl' => $neu['anzahl'], 'url' => $neu['url'], 'dokumente' => array_values(array_map(fn (\stdClass $d): array => [
            'titel' => (string) $d->titel, 'datum' => CarbonImmutable::parse($d->eingangsdatum)->format('d.m.'),
            'weg' => (string) $d->eingangsweg, 'url' => Querverweise::dokument((int) $d->id),
        ], $dokumente->all()))];
    }

    /**
     * Kachel „Kontenstände“ (11.12.2026): Bestand je Geldkonto heute und die Summe. Ein aufgelöstes Konto
     * erscheint nur, solange noch Geld darauf liegt, damit die Summe stimmt. Bezeichnung aus dem heute geltenden bzw.
     * letzten Zustand; beginnt ein Konto erst später, aus seinem ersten.
     *
     * @return array{konten: list<array{bezeichnung: string, art: string, bestand: string}>, summe: string}|null
     */
    private function kontenstaende(): ?array
    {
        if (! Gate::allows(Recht::FinanzenSummenSehen->value)) {
            return null;
        }
        $heute = now()->toDateString();
        $zeilen = DB::select(<<<'SQL'
            select z.bezeichnung, g.kontoart, geldkonto_bestand(g.id, ?::date)::text as bestand,
                   (upper_inf(z.gueltig) or upper(z.gueltig) > ?::date) as laeuft
              from geldkonto g
             cross join lateral (select bezeichnung, gueltig from geldkonto_zustand z
                                  where z.geldkonto_id = g.id
                                  order by lower(z.gueltig) > ?::date, case when lower(z.gueltig) <= ?::date then lower(z.gueltig) end desc nulls last,
                                           lower(z.gueltig) limit 1) z
             order by g.kontoart = 'Barkasse', z.bezeichnung
        SQL, [$heute, $heute, $heute, $heute]);
        $konten = [];
        $cent = 0;
        foreach ($zeilen as $z) {
            $betrag = Betrag::cent((string) $z->bestand);
            if (! $z->laeuft && $betrag === 0) {
                continue;
            }
            $cent += $betrag;
            $konten[] = ['bezeichnung' => (string) $z->bezeichnung, 'art' => (string) $z->kontoart, 'bestand' => Anzeige::euro((string) $z->bestand)];
        }

        return ['konten' => $konten, 'summe' => Anzeige::euro(Betrag::euro($cent))];
    }

    /** @return array{wert: string, zusatz: ?string, url: string}|null Mitglieder heute und Veränderung seit 1.1. */
    private function mitglieder(): ?array
    {
        if (! Gate::allows(Recht::MitgliederSehen->value)) {
            return null;
        }
        $statistik = app(Statistik::class);
        $jetzt = $statistik->bestand(now()->toDateString());
        $diff = $jetzt - $statistik->bestand(now()->subYear()->endOfYear()->toDateString());

        return ['wert' => number_format($jetzt, 0, ',', '.'), 'url' => Mitgliederliste::getUrl(),
            'zusatz' => $diff === 0 ? null : ($diff > 0 ? '+' : '−').abs($diff).' seit 1.1.'];
    }

    /** @return array{wert: string, personen: int, url: ?string}|null Summe der überfälligen offenen Forderungen */
    private function ueberfaellig(): ?array
    {
        if (! Gate::allows(Recht::FinanzenSummenSehen->value)) {
            return null;
        }
        $offen = DB::selectOne(<<<'SQL'
            select count(distinct f.schuldner_partner_id) as personen, coalesce(sum(o.offen), 0) as summe
              from forderung f
              join forderung_stand o on o.forderung_id = f.id
             where o.offen > 0 and f.faellig_am < ?::date and o.ausbuchung is null
        SQL, [now()->toDateString()]);

        return ['wert' => Anzeige::euro((string) $offen->summe), 'personen' => (int) $offen->personen,
            'url' => Forderungsliste::canAccess() ? Forderungsliste::getUrl() : null];
    }

    /** @return list<array{tag: string, wochentag: string, titel: string, zusatz: string, url: string}> die nächsten 14 Tage, höchstens fünf */
    private function termine(): array
    {
        if (! Kalender::canAccess()) {
            return [];
        }
        $ab = CarbonImmutable::today();
        $termine = array_filter(app(Kalendertermine::class)->verwaltung($ab, $ab->addDays(14)), fn (Termin $t): bool => ! $t->abgesagt && $t->beginn >= $ab->toDateString());
        usort($termine, fn (Termin $a, Termin $b): int => $a->beginn <=> $b->beginn);

        return array_map(function (Termin $t): array {
            $beginn = CarbonImmutable::parse($t->beginn);

            return ['tag' => $beginn->format('d'), 'wochentag' => $beginn->translatedFormat('D'), 'titel' => $t->titel,
                'zusatz' => implode(' · ', array_filter([strlen($t->beginn) > 10 && $beginn->format('H:i') !== '00:00' ? $beginn->format('H:i') : null, $t->ort])),
                'url' => $t->url];
        }, array_slice($termine, 0, 5));
    }

    /**
     * Meine offenen Wiedervorlagen nach Fälligkeit: überfällig, heute, diese Woche (bis Sonntag), später, ohne Datum.
     *
     * @param  list<\stdClass>  $liste
     * @return array<string, list<\stdClass>>
     */
    private static function gruppiert(array $liste): array
    {
        $heute = now()->toDateString();
        $sonntag = now()->endOfWeek()->toDateString();
        $gruppen = ['Überfällig' => [], 'Heute' => [], 'Diese Woche' => [], 'Später' => [], 'Ohne Datum' => []];
        foreach ($liste as $w) {
            $gruppe = match (true) {
                $w->datum === null => 'Ohne Datum',
                $w->datum < $heute => 'Überfällig',
                $w->datum === $heute => 'Heute',
                $w->datum <= $sonntag => 'Diese Woche',
                default => 'Später',
            };
            $gruppen[$gruppe][] = $w;
        }

        return array_filter($gruppen);
    }
}
