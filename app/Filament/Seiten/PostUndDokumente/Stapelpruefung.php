<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Dokumente\Eingang\Eingangserkennung;
use App\Dokumente\Einordnung;
use App\Dokumente\Sichtbarkeit;
use App\Dokumente\Stapel\Stapelanalyse;
use App\Dokumente\Stapel\Stapelteil;
use App\Dokumente\Stapel\Stapelteilung;
use App\Filament\Bereiche\PostUndDokumente;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Rechtehinweis;
use App\Filament\Tabelle\Blaettern;
use App\Filament\Tabelle\Spalte;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Erkennung\Belegerkennung;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * „Eingang bearbeiten“ (Fachkonzept 11.7 „Mehrteilige Dokumente“, 11.9, 10.6.1; 21.11.2026).
 *
 * Ein Eingang (PDF, Bild, E-Rechnung als XML) wird im Hintergrund gelesen ({@see Eingangserkennung}): leere Seiten, Titel bekannter Vordrucke und, wenn eingeschaltet, Hinweise des lokalen Sprachmodells,
 * wo ein Schriftstück beginnt und welche Art es ist. Hier sieht ein Mensch die Seiten als Vorschaubilder, teilt mit
 * der Schere an jeder Stelle, lässt Seiten weg, wählt die Klasse je Teil und prüft für Rechnungen und Quittungen die
 * vorbelegten Belegfelder. „Ablegen“ legt dann in einem Schritt die Dokumente an, auf Wunsch die Belege und, bei
 * einem einzelnen Schriftstück, die Zuordnung zum passenden Kontoumsatz.
 *
 * Kein eigener Reiter; geöffnet aus Post & Dokumente › Eingang (Knopf „Eingang bearbeiten“).
 * Ein Vorschlag legt nie selbst etwas an (I35): Erst „Ablegen“ tut das, mit den Werten im Formular.
 */
final class Stapelpruefung extends Listenseite
{
    use Blaettern;

    protected static ?string $cluster = PostUndDokumente::class;

    protected static ?string $title = 'Eingang bearbeiten';

    protected static ?string $slug = 'stapel';

    protected static bool $shouldRegisterNavigation = false;

    /** Die Dokumentversion (PDF, Bild, XML), die bearbeitet wird */
    #[Locked]
    #[Url]
    public ?int $version = null;

    protected static array $rechte = [Recht::DokumenteBearbeiten];

    public function mount(): void
    {
        // Nicht vorhanden und nicht sichtbar sehen gleich aus (wie beim Herunterladen)
        abort_if($this->stapel() === null, 404);
        // Kacheln sofort, auch bevor gelesen ist (26.11.2026): Die Seiten werden gleich angelegt, die Vorschläge kommen Seite für Seite
        if ($this->analyse() === null && Gate::allows(Recht::DokumenteBearbeiten->value)) {
            try {
                app(Stapelanalyse::class)->vorbereiten((int) $this->version);
            } catch (\RuntimeException|\DomainException $e) {
                Notification::make()->danger()->title('Der Eingang lässt sich nicht darstellen')->body($e->getMessage())->send();
            }
        }
    }

    public function getSubheading(): string
    {
        $stapel = $this->stapel();
        $analyse = $this->analyse();
        if ($stapel === null) {
            return '';
        }
        $kopf = $stapel->titel.' · '.($stapel->dateiname);
        if ($analyse === null) {
            $stand = app(Eingangserkennung::class)->stand((int) $this->version);

            return $kopf.' · '.match ($stand['status'] ?? null) {
                'in_arbeit' => 'wird gerade gelesen'.(($f = $this->fortschritt()) !== null ? ' ('.$f.')' : '').' …',
                'fehler' => 'Lesen fehlgeschlagen: '.$stand['fehler'],
                default => 'noch nicht gelesen',
            };
        }
        if ($analyse->uebernommen_am !== null) {
            return $kopf.' · aufgeteilt bzw. eingeordnet am '.Anzeige::datum((string) $analyse->uebernommen_am);
        }
        if ($analyse->fertig_am === null) {
            $stand = app(Eingangserkennung::class)->stand((int) $this->version);
            $lesen = ($stand['status'] ?? null) === 'in_arbeit'
                ? 'wird gelesen'.(($f = $this->fortschritt()) !== null ? ' ('.$f.')' : '').' …'
                : (($stand['status'] ?? null) === 'fehler' ? 'Lesen fehlgeschlagen, neuer Versuch folgt: '.$stand['fehler'] : 'wartet auf das Lesen im Hintergrund');

            return $kopf.' · '.$analyse->seitenzahl.' '.($analyse->seitenzahl === 1 ? 'Seite' : 'Seiten').' · '.$lesen;
        }

        return $kopf.' · '.$analyse->seitenzahl.' '.($analyse->seitenzahl === 1 ? 'Seite' : 'Seiten').' · '.count($this->teile()).' '
            .(count($this->teile()) === 1 ? 'Schriftstück' : 'Schriftstücke').' · Erkennung: '.$analyse->verfahren;
    }

    public function table(Table $table): Table
    {
        $bearbeiten = Recht::DokumenteBearbeiten;
        $offen = fn (): bool => ($analyse = $this->analyse()) !== null && $analyse->uebernommen_am === null;
        $fertig = fn (): bool => $offen() && $this->analyse()?->fertig_am !== null;

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => $this->zeilen())
            ->paginated(false)
            // Wie weit der ganze Stapel gelesen ist, neben den ausgegrauten Sammelknöpfen (26.11.2026)
            ->description(fn (): ?HtmlString => $this->lesebalken())
            // Solange gelesen wird, alle 2 Sekunden: Die Vorschläge kommen Seite für Seite (26.11.2026). Danach, solange
            // noch Belegfelder gelesen werden, alle 5 Sekunden
            ->poll(fn (): ?string => $this->liestNoch() ? '2s' : ($this->wartet() ? '5s' : null))
            // Kacheln statt Zeilen (24.11.2026, Entscheidung „Kacheln ersetzen die Tabelle“): wer teilt, muss die
            // Seiten nebeneinander sehen. Seit 26.11.2026 größer („wenn du die Seiten nur etwas größer darstellst,
            // kann ich sie viel besser optisch erkennen“): vier Seiten je Reihe auf 1280 px statt sechs, drei bei 1024 px.
            ->contentGrid(['default' => 1, 'sm' => 2, 'lg' => 3, 'xl' => 4])
            ->recordClasses(fn (array $record): string => match (true) {
                $record['teil'] === null => 'opacity-50',
                // Schon eingeordnet (Haken = fertig, 26.11.2026): grau, das Schriftstück hat den Eingang verlassen
                $record['eingeordnet'] => 'opacity-60 grayscale ring-2 ring-gray-300',
                $record['teil'] % 2 === 1 => 'ring-2 ring-primary-500',
                default => 'ring-2 ring-info-500',
            })
            ->columns([
                Stack::make([
                    ImageColumn::make('vorschau')->label('')->imageHeight('auto')
                        // Ein Klick aufs Bild zeigt die Seite groß. Nicht als Klick auf die ganze Kachel (recordAction): Dann steckt
                        // die Kachel in einem <button>, und die Knöpfe der Klasse darin wären verschachtelte Knöpfe. Die zerlegt
                        // der Browser beim Nachladen, und es fehlten Kacheln (26.11.2026)
                        ->extraImgAttributes(fn (array $record): array => [
                            'loading' => 'lazy', 'class' => 'mx-auto border border-gray-200 bg-white shadow-sm', 'alt' => 'Vorschau der Seite',
                            // Höchstens 19 rem hoch wie bisher, aber nie breiter als die Kachel (bei 1024 px liefen die Bilder sonst
                            // über den Rand); das Seitenverhältnis A4 hält den Platz frei, bis das Bild geladen ist
                            'style' => 'cursor:zoom-in;width:min(100%, 13.4rem);height:auto;aspect-ratio:210/297;object-fit:contain',
                            'title' => 'Seite groß ansehen',
                            'wire:click' => "mountAction('ansehen', {}, { table: true, recordKey: '".(int) $record['seite']."' })",
                        ]),
                    Spalte::status('wird', 'Wird')
                        ->color(fn (array $record): string => $record['teil'] === null ? 'gray' : ($record['teil'] % 2 === 1 ? 'primary' : 'info'))
                        ->icon(fn (array $record): ?string => $record['beginnt_hier'] && (int) $record['seite'] > 1 ? 'heroicon-m-scissors' : null),
                    TextColumn::make('erkannt')->label('Erkannt')->size('xs')->color('gray')
                        ->description(fn (array $record): ?string => $record['erkannt_zusatz']),
                    // Wie weit diese Seite gelesen ist: Bild, Text, Klasse (26.11.2026)
                    ViewColumn::make('lesestand')->label('Gelesen')->view('filament.teile.stapel-lesestand'),
                    // Klasse direkt an der ersten Kachel eines Schriftstücks (26.11.2026). Ein Vorschlag steht mit grünem Haken (stimmt) und rotem Kreuz (falsch);
                    // erst das Kreuz öffnet das Auswahlfeld. Sofort gespeichert; nach dem Anlegen ordnet es den Teil direkt ein
                    ViewColumn::make('art')->label('Klasse')->view('filament.teile.stapel-klasse')
                        ->viewData(['arten' => $this->arten(), 'darf' => Rechtehinweis::fehlt($bearbeiten)() === false]),
                    TextColumn::make('beleg')->label('Belegfelder')->placeholder('')->size('xs')->wrap()->color(fn (array $record): string => $record['beleg_wartet'] ? 'gray' : 'success'),
                ])->space(1),
            ])
            ->recordActions([
                $this->mitBlaettern(Action::make('ansehen')->iconButton()->label('Seite groß ansehen')->icon('heroicon-o-magnifying-glass-plus')
                    ->visible(fn (): bool => $this->hatVorschau())
                    ->modalHeading(fn (array $record): string => 'Seite '.$record['seite'].' · '.$record['wird'])
                    ->modalWidth(Dialogbreite::NORMAL)
                    ->modalContent(fn (array $record): HtmlString => new HtmlString('<img src="'.e($record['vorschau_gross']).'" alt="Seite '
                        .(int) $record['seite'].' groß" class="mx-auto max-h-[70vh] border border-gray-200 bg-white">'
                        .'<p class="mt-2 text-center text-sm"><a class="text-primary-600 underline" target="_blank" href="'.e($record['pdf']).'">In der PDF ansehen</a></p>'))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Schließen')),
                // Die erste Seite beginnt immer ein Dokument; dort gibt es nichts zu verbinden
                Action::make('beginn')->iconButton()->visible(fn (array $record): bool => $offen() && (int) $record['seite'] > 1 && ! $record['ausgeschlossen'] && ! $record['fest'])
                    ->label(fn (array $record): string => $record['beginnt'] ? 'Mit der Seite davor verbinden' : 'Vor dieser Seite trennen')
                    ->icon(fn (array $record): string => $record['beginnt'] ? 'heroicon-o-arrow-uturn-up' : 'heroicon-o-scissors')
                    ->tooltip(fn (array $record): string => Rechtehinweis::hinweis($bearbeiten)() ?? ($record['beginnt'] ? 'Mit der Seite davor verbinden: gehört zum vorigen Schriftstück' : 'Vor dieser Seite trennen: hier beginnt ein neues Schriftstück'))
                    ->disabled(Rechtehinweis::fehlt($bearbeiten))
                    ->action(fn (array $record) => $this->stapelSpeichern(
                        fn () => app(Stapelteilung::class)->beginnSetzen((int) $this->version, (int) $record['seite'], ! $record['beginnt']),
                    )),
                // Seiten eines schon eingeordneten Schriftstücks und seine Trennstelle stehen fest
                Action::make('weglassen')->iconButton()->visible(fn (array $record): bool => $offen() && ! $record['fest'])
                    ->label(fn (array $record): string => $record['ausgeschlossen'] ? 'Seite wieder einbeziehen' : 'Seite weglassen')
                    ->icon(fn (array $record): string => $record['ausgeschlossen'] ? 'heroicon-o-eye' : 'heroicon-o-eye-slash')
                    ->tooltip(fn (array $record): string => Rechtehinweis::hinweis($bearbeiten)() ?? ($record['ausgeschlossen'] ? 'Seite einbeziehen' : 'Seite weglassen (kommt in kein Schriftstück)'))
                    ->disabled(Rechtehinweis::fehlt($bearbeiten))
                    ->action(fn (array $record) => $this->stapelSpeichern(
                        fn () => app(Stapelteilung::class)->ausschlussSetzen((int) $this->version, (int) $record['seite'], ! $record['ausgeschlossen']),
                    )),
            ])
            ->headerActions([
                // Wer nicht auf den Hintergrund warten will, liest sofort selbst, ohne Sprachmodell (26.11.2026). Die
                // Kacheln stehen schon da; ohne Rückfrage, denn es legt nichts an
                Action::make('erkennen')->label('Jetzt ohne KI lesen')
                    ->icon('heroicon-o-magnifying-glass')->color('gray')
                    ->visible(fn (): bool => ($this->analyse() === null && ! $this->hatVorschau()) || ($offen() && $this->analyse()?->fertig_am === null))
                    ->tooltip('Sofort lesen, ohne Sprachmodell und Bildmodell: leere Seiten, Titel bekannter Vordrucke, gelernte Klassen. Bei einem großen Stapel dauert es eine Weile.')
                    ->recht($bearbeiten)
                    ->action(function (): void {
                        $this->stapelSpeichern(fn () => app(Stapelanalyse::class)->analysieren((int) $this->version), 'Seiten gelesen');
                        $this->flushCachedTableRecords();
                    }),
                // Sammelknöpfe über den Kacheln (26.11.2026): Während des Lesens schon zu sehen, aber ausgegraut, denn bis
                // dahin können sich die Vorschläge noch ändern; daneben der Lesebalken
                Action::make('alleUebernehmen')->label('Alle Vorschläge übernehmen')->icon('heroicon-o-check')->color('success')->outlined()
                    ->visible(fn (): bool => $this->analyse() !== null && ! $this->einSchriftstueck() && $this->restMitVorschlag() > 0)
                    ->disabled(fn (): bool => $this->analyse()?->fertig_am === null || Rechtehinweis::fehlt($bearbeiten)())
                    ->tooltip(fn (): string => Rechtehinweis::hinweis($bearbeiten)() ?? ($this->analyse()?->fertig_am !== null
                        ? 'Jedes Schriftstück mit Vorschlag anlegen und einordnen; die ohne Vorschlag bleiben hier'
                        : 'Erst wenn alle Seiten gelesen sind; bis dahin können sich die Vorschläge noch ändern'))
                    ->requiresConfirmation()
                    ->modalHeading(fn (): string => $this->restMitVorschlag() === 1 ? 'Ein Schriftstück einordnen?' : $this->restMitVorschlag().' Schriftstücke einordnen?')
                    ->modalDescription('Jedes Schriftstück mit Vorschlag wird mit dieser Klasse eingeordnet und verlässt den Eingang. '
                        .'Belege und Aufnahmen legst du danach unter „Offen“ im jeweiligen Bereich an. Schriftstücke ohne Vorschlag bleiben hier.')
                    ->modalSubmitActionLabel('Einordnen')
                    ->action(function (): void {
                        $ids = [];
                        if ($this->regelnBeachten(function () use (&$ids): void {
                            $ids = app(Stapelteilung::class)->alleVorschlaegeUebernehmen((int) $this->version);
                        })) {
                            Notification::make()->success()->title(count($ids).' '.(count($ids) === 1 ? 'Schriftstück' : 'Schriftstücke').' eingeordnet')->send();
                            $this->flushCachedTableRecords();
                        }
                    }),
                // Öffnet an jeder Kachel die Auswahl, ordnet aber nichts ein (26.11.2026)
                Action::make('alleVerwerfen')->label('Alle Vorschläge verwerfen')->icon('heroicon-o-x-mark')->color('danger')->outlined()
                    ->visible(fn (): bool => $this->analyse() !== null && ! $this->einSchriftstueck() && $this->restMitVorschlag() > 0)
                    ->disabled(fn (): bool => $this->analyse()?->fertig_am === null || Rechtehinweis::fehlt($bearbeiten)())
                    ->tooltip(fn (): string => Rechtehinweis::hinweis($bearbeiten)() ?? ($this->analyse()?->fertig_am !== null
                        ? 'An jeder Kachel die Auswahl öffnen; eingeordnet wird erst, was du dort wählst'
                        : 'Erst wenn alle Seiten gelesen sind; bis dahin können sich die Vorschläge noch ändern'))
                    ->action(fn () => $this->js("window.dispatchEvent(new CustomEvent('fu-alle-verwerfen'))")),
                // Aufteilen ohne Einordnen (26.11.2026, Entscheidung „Teile bleiben im Eingang“): Die Teile entstehen
                // als neue Dokumente im Eingang; eingeordnet wird jedes einzeln im Einordnen-Dialog, mit Vorschau und
                // Belegfeldern. Die Klasse von hier steht dort als Vorschlag.
                // Nur noch der Rest: Was schon mit „Stimmt“ eingeordnet ist, bleibt (26.11.2026)
                Action::make('aufteilen')->label(fn (): string => count($this->rest()) === 1 ? '1 Schriftstück anlegen' : count($this->rest()).' Schriftstücke anlegen')->icon('heroicon-o-scissors')
                    // Erst wenn alle Seiten gelesen sind; bis dahin können sich Vorschläge noch ändern
                    ->visible(fn (): bool => $fertig() && ! $this->einSchriftstueck() && $this->rest() !== [])
                    ->recht($bearbeiten)
                    ->requiresConfirmation()->modalHeading(fn (): string => count($this->rest()) === 1 ? 'Schriftstück anlegen?' : count($this->rest()).' Schriftstücke anlegen?')
                    ->modalDescription('Je übriges Schriftstück entsteht ein eigenes Dokument ohne Klasse im Eingang. Einordnen kannst du danach hier an der '
                        .'Kachel („Stimmt“ oder Klasse wählen) oder im Einordnen-Dialog, dort mit Belegfeldern. '
                        .'Der Scan selbst bleibt im Eingang, bis alle Teile eingeordnet sind.')
                    ->modalSubmitActionLabel('Anlegen')
                    ->action(function (): void {
                        $ids = [];
                        if ($this->regelnBeachten(function () use (&$ids): void {
                            $ids = app(Stapelteilung::class)->aufteilen((int) $this->version);
                        })) {
                            // Hier bleiben: Die Klassen lassen sich jetzt an den Kacheln bestätigen (26.11.2026, Entscheidung)
                            Notification::make()->success()->title(count($ids).' '.(count($ids) === 1 ? 'Dokument' : 'Dokumente').' im Eingang angelegt')
                                ->body('Jetzt hier an den Kacheln einordnen („Stimmt“ oder Klasse wählen) oder im Eingang mit Belegfeldern.')->send();
                            $this->flushCachedTableRecords();
                        }
                    }),
                // Ein einziges Schriftstück mit allen Seiten: nichts zu teilen, gleich im Einordnen-Dialog weiter
                Action::make('einordnen')->label('Einordnen')->icon('heroicon-o-tag')
                    ->visible(fn (): bool => $offen() && $this->einSchriftstueck())
                    ->recht($bearbeiten)
                    ->url(fn (): string => Dokumentliste::getUrl(['reiter' => 'eingang', 'tableAction' => 'ansehen', 'tableActionRecord' => $this->stapel()?->dokument_id])),
                // Seltener gebraucht: den ganzen Stapel neu schneiden
                Action::make('einzeln')->label('In Einzelseiten auftrennen')->icon('heroicon-o-squares-2x2')->color('gray')
                    ->visible(fn (): bool => $offen() && $this->seitenzahl() > 1)
                    ->recht($bearbeiten)
                    ->requiresConfirmation()->modalHeading('In Einzelseiten auftrennen?')
                    ->modalDescription('Jede Seite wird ein eigenes Schriftstück, zum Beispiel bei einem Stapel eingescannter Quittungen. '
                        .'Weggelassene Seiten bleiben weggelassen. Danach lässt sich mit der Schere wieder verbinden.')
                    ->modalSubmitActionLabel('Auftrennen')
                    ->action(fn () => $this->stapelSpeichern(fn () => app(Stapelteilung::class)->alleSeitenTrennen((int) $this->version, true))),
                Action::make('zusammen')->label('Alles ein Schriftstück')->icon('heroicon-o-document')->color('gray')
                    ->visible(fn (): bool => $offen() && count($this->teile()) > 1)
                    ->recht($bearbeiten)
                    ->requiresConfirmation()->modalHeading('Alles ein Schriftstück?')
                    ->modalDescription('Alle Trennstellen werden aufgehoben; die Seiten werden ein einziges Schriftstück. Weggelassene Seiten bleiben weggelassen.')
                    ->modalSubmitActionLabel('Verbinden')
                    ->action(fn () => $this->stapelSpeichern(fn () => app(Stapelteilung::class)->alleSeitenTrennen((int) $this->version, false))),
                Action::make('zurueck')->label('Zu den Dokumenten')->color('gray')->icon('heroicon-o-arrow-left')
                    ->url(Dokumentliste::getUrl(['reiter' => 'eingang'])),
            ])
            ->emptyStateHeading(fn (): string => ($this->wartet() ? 'Wird im Hintergrund gelesen …' : 'Noch nicht gelesen'))
            ->emptyStateDescription('Fundus liest jeden Eingang kurz nach dem Eintreffen. „Jetzt ohne KI lesen“ tut es sofort: leere Seiten und Titel bekannter Vordrucke.'));
    }

    /** @return \stdClass|null Dokumentversion mit Dokument, wenn es sie gibt, lesbar ist und die Person sie sehen darf */
    private function stapel(): ?\stdClass
    {
        $userId = Auth::id();
        if ($this->version === null || ! is_int($userId)) {
            return null;
        }
        $eintrag = DB::table('dokument_version as v')->join('dokument as d', 'd.id', '=', 'v.dokument_id')
            ->where('v.id', $this->version)->whereIn('v.mime', Stapelanalyse::LESBAR)
            ->select('v.id', 'v.dateiname', 'v.mime', 'd.id as dokument_id', 'd.titel', 'd.dokumentklasse', 'd.eingangsdatum')
            ->first();

        return $eintrag instanceof \stdClass && app(Sichtbarkeit::class)->darfDokumentSehen($userId, (int) $eintrag->dokument_id) ? $eintrag : null;
    }

    private function analyse(): ?\stdClass
    {
        $analyse = DB::table('stapelanalyse')->where('dokument_version_id', $this->version)->first();

        return $analyse instanceof \stdClass ? $analyse : null;
    }

    /** @return list<Stapelteil> */
    private function teile(): array
    {
        return app(Stapelteilung::class)->teile((int) $this->version);
    }

    /**
     * Schriftstücke, die noch nicht angelegt sind
     *
     * @return list<Stapelteil>
     */
    private function rest(): array
    {
        $angelegt = app(Stapelteilung::class)->angelegt((int) $this->version);

        return array_values(array_filter($this->teile(), fn (Stapelteil $t): bool => ! isset($angelegt[$t->seiten[0]])));
    }

    /**
     * Wie viele Schriftstücke „Alle Vorschläge übernehmen“ einordnen würde: im offenen Stapel die noch nicht angelegten mit
     * Vorschlag, nach dem Aufteilen die Teile, die noch ohne Klasse im Eingang liegen
     */
    private function restMitVorschlag(): int
    {
        if ($this->analyse()?->uebernommen_am !== null) {
            return count(app(Stapelteilung::class)->offeneTeildokumente((int) $this->version));
        }

        return count(array_filter($this->rest(), fn (Stapelteil $t): bool => $t->dokumentklasse !== null));
    }

    /** Lesebalken für den ganzen Stapel, solange gelesen wird (26.11.2026) */
    private function lesebalken(): ?HtmlString
    {
        if (! $this->liestNoch()) {
            return null;
        }
        $gesamt = max(1, $this->seitenzahl());
        $gelesen = DB::table('stapelanalyse_seite')->where('dokument_version_id', $this->version)->where('lesestand', 'fertig')->count();
        $prozent = (int) round(100 * $gelesen / $gesamt);

        return new HtmlString('<div style="display:flex;align-items:center;gap:.6rem;max-width:28rem">'
            .'<div role="progressbar" aria-label="Gelesene Seiten" aria-valuemin="0" aria-valuemax="'.$gesamt.'" aria-valuenow="'.$gelesen.'" '
            .'style="flex:1;height:.45rem;border-radius:.25rem;background:rgb(0 0 0 / .1);overflow:hidden">'
            .'<div style="height:100%;width:'.$prozent.'%;background:var(--color-primary-500, #14b8a6)"></div></div>'
            .'<span style="font-size:.8125rem;white-space:nowrap">Gelesen: '.$gelesen.' von '.$gesamt.' Seiten</span></div>');
    }

    /** @return Collection<int, array<string, mixed>> */
    private function zeilen(): Collection
    {
        $analyse = $this->analyse();
        if ($analyse === null) {
            return collect();
        }
        $teilung = app(Stapelteilung::class);
        $teile = $teilung->teile((int) $this->version);
        $nummern = [];
        $artJe = [];
        $belegJe = [];
        $erkennung = app(Belegerkennung::class);
        foreach ($teile as $teil) {
            foreach ($teil->seiten as $seite) {
                $nummern[$seite] = $teil->nummer;
            }
            $artJe[$teil->seiten[0]] = $teil;
            if (in_array($teil->dokumentklasse, Belegerkennung::DOKUMENTKLASSEN, true)) {
                $belegJe[$teil->seiten[0]] = $erkennung->zumTeil((int) $this->version, $teil->seiten);
            }
        }
        $arten = DB::table('dokumentklasse')->pluck('bezeichnung', 'schluessel')->all();
        $seiten = $teilung->seiten((int) $this->version);
        // Seiten eines schon angelegten Schriftstücks und seine Trennstelle stehen fest (Haken = fertig, 26.11.2026)
        $fest = array_flip($teilung->festeSeiten((int) $this->version));
        $ersteJe = [];
        foreach ($teile as $teil) {
            foreach ($teil->seiten as $seite) {
                $ersteJe[$seite] = $teil->seiten[0];
            }
        }
        // Nach dem Anlegen: die Teildokumente, je erster Seite
        $dokumentJe = [];
        foreach (DB::table('dokument_teil as t')->join('dokument as d', 'd.id', '=', 't.dokument_id')
            ->where('t.quelle_version_id', $this->version)->get(['d.id', 'd.status', 'd.dokumentklasse', 't.seiten']) as $t) {
            $erste = (int) explode(',', trim((string) $t->seiten, '{}'))[0];
            $dokumentJe[$erste] = ['id' => (int) $t->id, 'eingeordnet' => $t->status !== 'neu' || $t->dokumentklasse !== null,
                'klasse' => $t->dokumentklasse !== null ? ($arten[$t->dokumentklasse] ?? $t->dokumentklasse) : null];
        }
        $liest = $analyse->fertig_am === null;
        $offen = $analyse->uebernommen_am === null;
        $pdf = route('filament.verwaltung.dokument.herunterladen', ['version' => $this->version]);

        $zeilen = collect();
        foreach ($seiten as $s) {
            [$erkannt, $zusatz] = match ($s->rolle) {
                // Lesungen vor dem 24.11.2026 konnten noch Trennblätter und QR-Codes liefern
                'Trenner' => ['Trennblatt', 'aus einer früheren Lesung'],
                'Leer' => ['leer', 'praktisch weiß'],
                'Ohne Kennung' => [null, match ($s->ki_beginnt) {
                    true => 'KI: neues Schriftstück'.($s->ki_dokumentklasse !== null ? ' ('.($arten[$s->ki_dokumentklasse] ?? $s->ki_dokumentklasse).')' : ''),
                    false => 'KI: gehört zur vorigen Seite',
                    // Ohne KI-Hinweis: was die lernende Erkennung meint (26.11.2026)
                    null => $s->gelernt_dokumentklasse !== null
                        ? 'gelernt: '.($arten[$s->gelernt_dokumentklasse] ?? $s->gelernt_dokumentklasse).' ('.$s->gelernt_sicherheit.' %)'
                        : ($s->gelernt_beginnt === true ? 'gelernt: neues Schriftstück' : null),
                }],
                default => $s->erkannt_stichwort !== null ? [
                    ($s->dokumentklasse !== null ? $arten[$s->dokumentklasse] : 'Vordruck').' (am Text)',
                    '„'.$s->erkannt_stichwort.'“ gelesen',
                ] : ['QR-Code', 'aus einer früheren Lesung'],
            };
            $nummer = $nummern[$s->seite] ?? null;
            $teil = $artJe[$s->seite] ?? null;
            $zeilen->put($s->seite, [
                'erste_seite' => $teil !== null,
                'art' => $teil?->dokumentklasse !== null ? ($arten[$teil->dokumentklasse] ?? $teil->dokumentklasse) : ($teil !== null ? 'Klasse fehlt' : null),
                'art_quelle' => $teil !== null ? self::QUELLEN[$teil->artQuelle ?? ''] ?? null : null,
                // Was „Stimmt“ einordnet: die Klasse des Schriftstücks (auch eine früher von Hand gewählte)
                'vorschlag' => $teil?->dokumentklasse,
                'vorschlag_text' => $teil?->dokumentklasse !== null ? ($arten[$teil->dokumentklasse] ?? $teil->dokumentklasse) : null,
                'vorschlag_quelle' => $teil !== null ? (self::QUELLEN[$teil->artQuelle ?? ''] ?? null) : null,
                'eingeordnet' => isset($ersteJe[$s->seite]) && ($dokumentJe[$ersteJe[$s->seite]]['eingeordnet'] ?? false),
                'fest' => isset($fest[$s->seite]),
                // Offen: Klasse für den Teil im Stapel; nach dem Anlegen: das Teildokument (einordnen oder schon eingeordnet)
                'offen' => $offen,
                'teil_dokument' => $dokumentJe[$s->seite] ?? null,
                'lesestand' => $s->lesestand,
                'liest' => $liest,
                'beleg' => array_key_exists($s->seite, $belegJe) ? self::belegText($belegJe[$s->seite]) : null,
                'beleg_wartet' => array_key_exists($s->seite, $belegJe) && ($belegJe[$s->seite]['status'] ?? 'in_arbeit') === 'in_arbeit',
                'seite' => $s->seite,
                'vorschau' => $this->hatVorschau() ? route('filament.verwaltung.stapel.seite', ['version' => $this->version, 'seite' => $s->seite]) : null,
                'vorschau_gross' => $this->hatVorschau() ? route('filament.verwaltung.stapel.seite', ['version' => $this->version, 'seite' => $s->seite, 'gross' => 1]) : null,
                'pdf' => $pdf.'#page='.$s->seite,
                'erkannt' => 'Seite '.$s->seite.($erkannt !== null ? ' · '.$erkannt : ''),
                'erkannt_zusatz' => $zusatz,
                'teil' => $nummer,
                'wird' => $nummer === null ? 'weggelassen' : 'Schriftstück '.$nummer,
                // Erste Seite eines Schriftstücks: Die Kachel zeigt die Schere, wenn davor getrennt wird
                'beginnt_hier' => $teil !== null,
                'beginnt' => $s->beginnt_dokument,
                'ausgeschlossen' => $s->ausgeschlossen,
            ]);
        }

        return $zeilen;
    }

    /** @return array<string, string> */
    private function arten(): array
    {
        $sichtbar = app(Sichtbarkeit::class)->arten((int) Auth::id());

        return DB::table('dokumentklasse')->whereIn('schluessel', $sichtbar === [] ? [''] : $sichtbar)->where('aktiv', true)
            ->orderBy('reihenfolge')->pluck('bezeichnung', 'schluessel')
            ->mapWithKeys(fn (mixed $bezeichnung, mixed $schluessel): array => [(string) $schluessel => (string) $bezeichnung])->all();
    }

    /** Woher die Art eines Teils kommt (Stapelteil::$artQuelle), für die Anzeige */
    public const array QUELLEN = ['gewaehlt' => 'von Hand gewählt', 'regel' => 'am Titel erkannt', 'ki' => 'KI-Vorschlag', 'gelernt' => 'gelernt aus Einordnungen'];

    /** Werden die Seiten noch gelesen (Analyse angelegt, aber nicht fertig)? */
    private function liestNoch(): bool
    {
        $analyse = $this->analyse();

        return $analyse !== null && $analyse->uebernommen_am === null && $analyse->fertig_am === null;
    }

    /** Gemeldeter Fortschritt des laufenden Hintergrundlaufs, z. B. „Texterkennung: 12 von 23“, sonst null */
    private function fortschritt(): ?string
    {
        $dokumentId = $this->stapel()?->dokument_id;
        if ($dokumentId === null) {
            return null;
        }
        $auftrag = DB::table('ki_auftrag')->where('dokument_id', $dokumentId)->where('status', 'laeuft')->orderByDesc('id')
            ->first(['fortschritt_fertig', 'fortschritt_gesamt', 'fortschritt_schritt']);

        return $auftrag instanceof \stdClass && $auftrag->fortschritt_gesamt !== null
            ? $auftrag->fortschritt_schritt.': '.(int) $auftrag->fortschritt_fertig.' von '.(int) $auftrag->fortschritt_gesamt
            : null;
    }

    /** Ein Schriftstück mit allen Seiten: Einordnen statt Aufteilen */
    private function einSchriftstueck(): bool
    {
        $teile = $this->teile();

        return count($teile) === 1 && $teile[0]->seiten === range(1, max(1, $this->seitenzahl()));
    }

    /**
     * Haken = fertig (26.11.2026): „Stimmt“ oder die Auswahl an der ersten Kachel eines Schriftstücks legt es sofort
     * als eigenes Dokument an und ordnet es mit der Klasse ein; es verlässt den Eingang.
     */
    public function einordnenAnKachel(int $seite, string $dokumentklasse): void
    {
        if (! Gate::allows(Recht::DokumenteBearbeiten->value)) {
            Notification::make()->danger()->title(Rechtehinweis::hinweis(Recht::DokumenteBearbeiten)() ?? 'Dazu fehlt das Recht.')->send();

            return;
        }
        if (! isset($this->arten()[$dokumentklasse])) {
            return;
        }
        $this->stapelSpeichern(fn () => app(Stapelteilung::class)->teilEinordnen((int) $this->version, $seite, $dokumentklasse),
            'Eingeordnet als '.$this->arten()[$dokumentklasse]);
    }

    /**
     * Nach dem Anlegen: das Teildokument ab dieser Seite direkt einordnen, ohne Beleg (26.11.2026, Entscheidung „Ja,
     * ordnet den Teil direkt ein“). Belege legt weiter der Einordnen-Dialog an.
     */
    public function teilEinordnen(int $seite, string $dokumentklasse): void
    {
        if (! Gate::allows(Recht::DokumenteBearbeiten->value)) {
            Notification::make()->danger()->title(Rechtehinweis::hinweis(Recht::DokumenteBearbeiten)() ?? 'Dazu fehlt das Recht.')->send();

            return;
        }
        if (! isset($this->arten()[$dokumentklasse])) {
            return;
        }
        $dokumentId = DB::table('dokument_teil as t')->join('dokument as d', 'd.id', '=', 't.dokument_id')
            ->where('t.quelle_version_id', $this->version)->whereRaw('t.seiten[1] = ?', [$seite])
            ->where('d.status', 'neu')->whereNull('d.dokumentklasse')->value('d.id');
        if ($dokumentId === null) {
            return;
        }
        $this->stapelSpeichern(fn () => app(Einordnung::class)->einordnen((int) $dokumentId, $dokumentklasse), 'Eingeordnet');
    }

    /** Liest der Hintergrund gerade noch (Seiten oder Belegfelder)? Dann schaut die Seite regelmäßig nach. */
    private function wartet(): bool
    {
        $analyse = $this->analyse();
        if ($analyse === null) {
            $stand = app(Eingangserkennung::class)->stand((int) $this->version);

            return $stand === null ? $this->stapel()?->dokumentklasse === null : $stand['status'] === 'in_arbeit';
        }
        if ($analyse->uebernommen_am !== null) {
            return false;
        }
        foreach ($this->teile() as $teil) {
            if (in_array($teil->dokumentklasse, Belegerkennung::DOKUMENTKLASSEN, true)) {
                $vorschlag = app(Belegerkennung::class)->zumTeil((int) $this->version, $teil->seiten);
                if ($vorschlag === null || $vorschlag['status'] === 'in_arbeit') {
                    return true;
                }
            }
        }

        return false;
    }

    private function seitenzahl(): int
    {
        return (int) ($this->analyse()->seitenzahl ?? 0);
    }

    /** Vorschaubild nur für PDF und Bilder; eine XML-Datei hat keins */
    private function hatVorschau(): bool
    {
        return in_array($this->stapel()?->mime, ['application/pdf', 'image/png', 'image/jpeg'], true);
    }

    /** @param  array{status: string, felder: array<string, string>}|null  $vorschlag */
    private static function belegText(?array $vorschlag): string
    {
        if ($vorschlag === null || $vorschlag['status'] === 'in_arbeit') {
            return 'werden gelesen …';
        }
        if ($vorschlag['status'] === 'fehler') {
            return 'nicht lesbar, bitte von Hand';
        }
        $f = $vorschlag['felder'];
        $teile = array_filter([
            isset($f['betrag']) ? Anzeige::euro($f['betrag']) : null,
            $f['aussteller'] ?? null,
            isset($f['belegdatum']) ? Anzeige::datum($f['belegdatum']) : null,
        ]);

        return $teile === [] ? 'keine Angaben gefunden' : implode(' · ', $teile);
    }

    /** Wie speichern(), fängt aber auch Lesefehler des Stapels ab und meldet nur auf Wunsch einen Erfolg */
    private function stapelSpeichern(callable $schritt, ?string $erfolg = null): void
    {
        try {
            $geklappt = $this->regelnBeachten($schritt);
        } catch (\RuntimeException $e) {
            // z. B. beschädigte PDF oder fehlende Poppler-Programme; die Meldung enthält keinen Dokumentinhalt
            Notification::make()->danger()->title('Der Stapel lässt sich nicht lesen')->body($e->getMessage())->send();
            $geklappt = false;
        }
        if ($geklappt && $erfolg !== null) {
            Notification::make()->success()->title($erfolg)->send();
        }
        $this->flushCachedTableRecords();
    }
}
