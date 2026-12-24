<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Filament\Auswahlfeld;
use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\PostUndDokumente;
use App\Filament\Concerns\SchreibtNachrichten;
use App\Filament\Concerns\ZeigtEingangsmail;
use App\Filament\Concerns\ZeigtMailvorschau;
use App\Filament\Concerns\ZeigtPdf;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Querverweise;
use App\Filament\Seiten\Mitglieder\PartnerAnlegen;
use App\Filament\Tabelle\Blaettern;
use App\Filament\Tabelle\Sammelaktion;
use App\Filament\Tabelle\Spalte;
use App\Jobs\PostfachAbrufen as PostfachAbrufenJob;
use App\Kommunikation\Ausgang;
use App\Models\Eingangsmail;
use App\Models\Partner;
use App\Models\User;
use App\Postfach\Antworten;
use App\Postfach\Eingangsmails;
use App\Postfach\Postfachabruf;
use App\Postfach\Postfachtreiber;
use App\Postfach\Ursprungsabsender;
use App\Postfach\Weiterleitungen;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Reiter „E-Mails“ (Fachkonzept 11.6): die aus dem Vereinspostfach übernommenen Mails mit Absender,
 * Betreff, Anlagen und dem Partner, den Fundus nach der Absenderadresse vorschlägt. Der Vorschlag gilt
 * als ungeprüft, bis jemand ihn bestätigt oder einen anderen Partner wählt. Die Mail selbst und jede
 * Anlage sind Dokumente (Reiter „Dokumente“); hier steht, was nur Mails haben. „Ansehen“ zeigt die Mail
 * gesichert in Fundus (ZeigtEingangsmail), auch den Zustellbericht und das Original eines Rückläufers.
 */
final class Maileingang extends Listenseite
{
    use Blaettern;
    use SchreibtNachrichten;
    use ZeigtEingangsmail;
    use ZeigtMailvorschau;
    use ZeigtPdf;

    protected static ?string $cluster = PostUndDokumente::class;

    protected static ?string $navigationLabel = 'E-Mails';

    protected static ?string $title = 'E-Mails aus dem Vereinspostfach';

    protected static ?int $navigationSort = 3;

    /** Nicht mehr in der Reiterleiste (18.12.2026: Eingang · Ablage · Postausgang); erreichbar über „Eingang“ */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'e-mails';

    protected static array $rechte = [Recht::DokumenteBearbeiten];

    public function getSubheading(): string
    {
        if (! (is_string(config('postfach.host')) && config('postfach.host') !== '')) {
            return 'Das Vereinspostfach ist nicht angebunden (POSTFACH_HOST in der .env).';
        }

        $laeufe = DB::table('postfach_lauf')->where('postfach', config('postfach.name'))->orderByDesc('id')->limit(3)->get();
        if ($laeufe->isEmpty()) {
            return 'Noch kein Abruf.';
        }
        $letzter = $laeufe->first();
        $stand = 'Letzter Abruf '.date('d.m.Y H:i', (int) strtotime((string) $letzter->beendet_am)).': '
            .($letzter->fehler === null
                ? "{$letzter->neu} neu, {$letzter->doppelt} schon bekannt"
                .($letzter->fehlgeschlagen > 0 ? ", {$letzter->fehlgeschlagen} nicht übernommen" : '')
                : 'Fehler. '.$letzter->fehler);

        // Fachkonzept 11.6: Schlägt der Abruf mehrfach fehl, soll es jemand merken
        if ($laeufe->count() === 3 && $laeufe->every(fn (\stdClass $l): bool => $l->fehler !== null)) {
            $stand .= ' · Die letzten drei Abrufe sind fehlgeschlagen: Zugangsdaten und Server des Postfachs prüfen.';
        }

        return $stand;
    }

    /**
     * Knopf „E-Mails abrufen“ (Fachkonzept 11.6, 24.11.2026): derselbe Abruf wie alle fünf Minuten im
     * Hintergrund, aber sofort und mit Ergebnis. Die Sperre im Abruf (Advisory-Lock) verhindert, dass er
     * neben dem geplanten Lauf ein zweites Mal läuft; dann meldet der Knopf das nur.
     */
    protected function getHeaderActions(): array
    {
        return [self::abrufenAktion()];
    }

    /** Der Knopf selbst; die Dokumentliste zeigt ihn im Reiter „Eingang“ (8.12.2026) */
    public static function abrufenAktion(): Action
    {
        return Action::make('abrufen')->label('E-Mails abrufen')->icon('heroicon-o-arrow-path')->color('gray')
            ->disabled(fn (): bool => ! PostfachAbrufenJob::eingerichtet() || ! Gate::allows(Recht::DokumenteBearbeiten->value))
            ->tooltip(fn (): string => match (true) {
                ! PostfachAbrufenJob::eingerichtet() => 'Das Vereinspostfach ist nicht angebunden (POSTFACH_HOST in der .env).',
                ! Gate::allows(Recht::DokumenteBearbeiten->value) => 'Dafür fehlt dir das Recht „Dokumente bearbeiten“.',
                default => 'Jetzt im Vereinspostfach nach neuen Mails sehen, ohne auf den nächsten Abruf (alle fünf Minuten) zu warten.',
            })
            ->action(fn () => self::abrufen());
    }

    /** Den Abruf ausführen und das Ergebnis als Meldung zeigen; öffentlich für den Test */
    public static function abrufen(): void
    {
        if (! PostfachAbrufenJob::eingerichtet()) {
            return;
        }
        $ergebnis = app(Postfachabruf::class)->abrufen(app(Postfachtreiber::class), (string) config('postfach.name'));
        if ($ergebnis === null) {
            Notification::make()->info()->title('Ein Abruf läuft gerade')->body('Die neuen Mails erscheinen gleich in der Liste.')->send();

            return;
        }
        if ($ergebnis->fehler !== null) {
            Notification::make()->danger()->title('Abruf fehlgeschlagen')->body($ergebnis->fehler)->persistent()->send();

            return;
        }
        $text = $ergebnis->neu === 0 ? 'Keine neuen Mails' : ($ergebnis->neu === 1 ? '1 neue Mail' : "{$ergebnis->neu} neue Mails");
        $zusatz = array_filter([
            $ergebnis->doppelt > 0 ? "{$ergebnis->doppelt} schon bekannt" : null,
            $ergebnis->fehlgeschlagen > 0 ? "{$ergebnis->fehlgeschlagen} nicht übernommen (Grund im Anwendungsprotokoll)" : null,
        ]);
        Notification::make()->{$ergebnis->fehlgeschlagen > 0 ? 'warning' : 'success'}()->title($text)->body($zusatz === [] ? null : implode(', ', $zusatz))->send();
    }

    public function table(Table $table): Table
    {
        $bearbeiten = Recht::DokumenteBearbeiten;

        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Eingangsmail::liste())
            ->defaultSort('id', 'desc')
            ->columns([
                // Zweizeilig, damit die Liste mit allen Knöpfen auf 1280 px passt (24.11.2026)
                ...Spalte::zweizeilig(
                    Spalte::zeitpunkt('empfangen_am', 'Eingang')->sortable(),
                    Spalte::status('art', 'Art')
                        ->formatStateUsing(fn (string $state): string => match ($state) {
                            'zustellfehler' => 'Rückläufer', 'abwesenheit' => 'Abwesenheit', 'automatisch' => 'Automatisch', default => 'Mail',
                        })
                        ->color(fn (string $state): string => match ($state) {
                            'zustellfehler' => 'danger', 'normal' => 'gray', default => 'info',
                        })
                        ->tooltip('Rückläufer und automatische Antworten erkennt Fundus an den Kopfzeilen. Sie liegen als „Sonstiges“ im Dokumentenmanagement, nicht im Posteingang.'),
                ),
                ...Spalte::zweizeilig(
                    Spalte::kurz('betreff', 'Betreff', '20rem')->searchable()->placeholder('(ohne Betreff)'),
                    Spalte::kurz('absender_adresse', 'Absender')->searchable(['absender_adresse', 'absender_name'])
                        ->state(fn (Eingangsmail $record): string => $record->absender_name !== null
                            ? $record->absender_name.' <'.$record->absender_adresse.'>' : (string) $record->absender_adresse),
                ),
                ...Spalte::zweizeilig(
                    Spalte::partner('partner_name', 'Partner')->placeholder('unbekannt'),
                    Spalte::status('zuordnung', 'Zuordnung')
                        ->state(fn (Eingangsmail $record): string => match (true) {
                            $record->partner_id === null => 'offen',
                            $record->partner_geprueft_am !== null => 'bestätigt',
                            default => 'Vorschlag, ungeprüft',
                        })
                        ->color(fn (string $state): string => match ($state) {
                            'bestätigt' => 'success', 'offen' => 'gray', default => 'warning',
                        })
                        ->tooltip('Absender lassen sich fälschen: Ein Vorschlag nach der Absenderadresse gilt als ungeprüft, bis jemand die Mail angesehen hat.'),
                ),
                TextColumn::make('anhaenge')->label('Anlagen')->alignEnd()
                    ->state(fn (Eingangsmail $record): string => $record->anhaenge === 0 ? '–'
                        : $record->anhaenge_abgelegt.' von '.$record->anhaenge)
                    ->tooltip('Wie viele Anlagen als eigenes Dokument abgelegt sind. Die übrigen (z. B. Word) bleiben in der Mail erhalten.'),
            ])
            ->filters([
                SelectFilter::make('art')->label('Art')
                    ->options(['normal' => 'Mails von Menschen', 'zustellfehler' => 'Rückläufer', 'abwesenheit' => 'Abwesenheit', 'automatisch' => 'Automatisch']),
                SelectFilter::make('zuordnung')->label('Zuordnung')
                    ->options(['offen' => 'ohne Partner', 'ungeprueft' => 'Vorschlag, ungeprüft'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'offen' => $query->whereNull('partner_id'),
                        'ungeprueft' => $query->whereNotNull('partner_id')->whereNull('partner_geprueft_am'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                // Die Mail in Fundus lesen statt die .eml herunterzuladen (21.11.2026), mit ‹ › bzw. ←/→ durch die
                // Liste (28.11.2026); darum das Fenster der Zeile selbst statt „eingangsmailAnsehen“
                $this->mitBlaettern($this->mitPartnerfeld($this->eingangsmailFenster(Action::make('ansehen'), fn (Eingangsmail $record): int => $record->id))),
                // Mail mit genau einem PDF-Anhang, meist eine Rechnung: gleich dessen Einordnen-Fenster statt Mail ansehen ›
                // „(Dokument 123)“ › Einordnen (28.11.2026, A13). Ist der Anhang schon erledigt, zeigt es ihn nur an
                Action::make('anhangEinordnen')->icon('heroicon-o-document-magnifying-glass')->iconButton()->color('gray')
                    ->label(fn (Eingangsmail $record): string => $record->pdf_anhang_offen ? 'Anhang einordnen' : 'Anhang ansehen')
                    ->tooltip(fn (Eingangsmail $record): string => $record->pdf_anhang_offen ? 'PDF-Anhang ansehen und einordnen' : 'PDF-Anhang ansehen')
                    ->visible(fn (Eingangsmail $record): bool => $record->pdf_anhang_id !== null && Querverweise::dokument($record->pdf_anhang_id) !== null)
                    ->url(fn (Eingangsmail $record): ?string => $record->pdf_anhang_id === null ? null : Querverweise::dokument($record->pdf_anhang_id)),
                Action::make('herunterladen')->label('Mail herunterladen (.eml)')->icon('heroicon-o-arrow-down-tray')->iconButton()
                    ->url(fn (Eingangsmail $record): string => route('filament.verwaltung.dokument.herunterladen', ['version' => $record->version_id])),
                Action::make('bestaetigen')->label('Zuordnung bestätigen')->icon('heroicon-o-check')->iconButton()->color('success')
                    ->visible(fn (Eingangsmail $record): bool => $record->partner_id !== null && $record->partner_geprueft_am === null)
                    ->recht($bearbeiten, sonst: 'Der Partner stimmt: Ich habe die Mail angesehen')
                    ->requiresConfirmation()->modalHeading('Zuordnung bestätigen?')
                    ->modalDescription('Damit ist die Mail geprüft und dem Partner zugeordnet.')
                    ->action(fn (Eingangsmail $record) => $this->speichern(fn () => app(Eingangsmails::class)->partnerBestaetigen($record->id), 'Bestätigt')),
                // Antworten wie eine Mail am Partner (1.12.2026): Vorlage, Anrede und Gruß im Text, Platzhalter, Vorschau
                $this->nachrichtendialog('antworten', 'email',
                    fn (array $arguments, Eingangsmail $record): int => (int) $record->partner_id,
                    antwortAuf: fn (Eingangsmail $record): int => (int) $record->id)
                    ->label('Antworten')->icon('heroicon-o-arrow-uturn-left')->iconButton()
                    ->visible(fn (Eingangsmail $record): bool => $record->art === 'normal' && $record->partner_id !== null && $record->partner_geprueft_am !== null)
                    ->recht($bearbeiten, sonst: 'Per E-Mail antworten (an die Adresse des Partners, im selben Faden)')
                    ->modalHeading(fn (Eingangsmail $record): string => 'Antwort an '.$record->partner_name),
                // Antworten ohne Partner (18.12.2026): an die Absenderadresse, ohne Vorlage und
                // Platzhalter, damit ein gefälschter Absender nichts aus Fundus erfährt; Freigabe im Ausgang wie jede Nachricht
                Action::make('antwortenOhnePartner')->label('Antworten')->icon('heroicon-o-arrow-uturn-left')->iconButton()
                    ->visible(fn (Eingangsmail $record): bool => $record->art === 'normal' && ! Antworten::mitPartner($record))
                    ->recht($bearbeiten, sonst: 'Per E-Mail an die Absenderadresse antworten, ohne Partner und ohne Platzhalter')
                    ->modalHeading(fn (Eingangsmail $record): string => 'Antwort an '.$record->absender_adresse)->modalWidth(Dialogbreite::NORMAL)
                    ->modalSubmitActionLabel('Antwort erstellen')
                    ->vorbelegen(fn (Eingangsmail $record): array => app(Antworten::class)->ohnePartnerEntwurf((int) $record->id))
                    ->schema([
                        Text::make('Die Mail hat keinen bestätigten Partner. Die Antwort geht an die Absenderadresse, ohne Platzhalter mit Daten aus Fundus. Wird die Mail später einem Partner zugeordnet, steht die Antwort in seinem Verlauf.'),
                        ...self::betreffUndText(11),
                        Checkbox::make('sofort')->label('Sofort versenden')
                            ->disabled(fn (): bool => ! app(Ausgang::class)->sofortMoeglich())
                            ->erlaeuterung(app(Ausgang::class)->sofortMoeglich()
                                ? 'Ohne Haken liegt die Antwort im Postausgang und geht erst nach der Freigabe hinaus.'
                                : 'Eine zweite Person gibt Nachrichten im Postausgang frei (Vereinsparameter „Ausgang: Freigabe durch eine zweite Person“).'),
                    ])
                    ->extraModalFooterActions(fn (Action $action): array => [self::vorschauKnopf($action)])
                    ->registerModalActions([$this->mailAnsichtAction()])
                    ->action(function (array $data, array $arguments, Eingangsmail $record, Action $action): void {
                        $antworten = app(Antworten::class);
                        [$id, $betreff, $text] = [(int) $record->id, (string) $data['betreff'], (string) $data['text']];
                        $this->vorschauZeigen($arguments, $action, fn (): array => $antworten->ohnePartnerVorschau($id, $betreff, $text));
                        $sofort = (bool) ($data['sofort'] ?? false);
                        $this->speichern(fn () => $antworten->ohnePartnerSenden($id, $betreff, $text, $sofort),
                            $sofort ? 'Antwort wird gesendet' : 'Antwort liegt im Postausgang und wartet auf die Freigabe');
                    }),
                // Weiterleiten an Benutzer, Partner oder freie Adresse, über den Ausgang (11.6, 24.11.2026)
                Action::make('weiterleiten')->label('Weiterleiten')->icon('heroicon-o-arrow-uturn-right')->iconButton()
                    ->recht($bearbeiten, sonst: 'Weiterleiten (die Mail hängt vollständig als .eml an)')
                    ->modalHeading(fn (Eingangsmail $record): string => Weiterleitungen::betreff((string) $record->betreff))
                    ->schema([
                        Radio::make('an')->label('An')->required()->inline()->live()
                            ->options(['benutzer' => 'Benutzer von Fundus', 'partner' => 'Partner', 'adresse' => 'andere Adresse']),
                        Select::make('benutzer_id')->label('Benutzer')->required()->searchable()
                            ->options(fn (): array => User::query()->whereNotNull('email')->orderBy('name')->get(['id', 'name', 'email'])
                                ->mapWithKeys(fn (User $u): array => [$u->id => $u->name.' <'.$u->email.'>'])->all())
                            ->visible(fn (Get $get): bool => $get('an') === 'benutzer'),
                        Auswahlfeld::partner('partner_id', 'Partner')->required()
                            ->erlaeuterung('Fundus nimmt die heute gültige E-Mail-Adresse des Partners.')
                            ->visible(fn (Get $get): bool => $get('an') === 'partner'),
                        TextInput::make('adresse')->label('E-Mail-Adresse')->required()->email()->maxLength(250)
                            ->erlaeuterung('Zum Beispiel der Steuerberater. Die Mail enthält oft personenbezogene Daten: Adresse bitte genau prüfen.')
                            ->visible(fn (Get $get): bool => $get('an') === 'adresse'),
                        Textarea::make('begleittext')->label('Begleittext (optional)')->rows(4)->maxLength(5000),
                        Checkbox::make('sofort')->label('Sofort versenden')
                            ->disabled(fn (): bool => ! app(Ausgang::class)->sofortMoeglich())
                            ->erlaeuterung(app(Ausgang::class)->sofortMoeglich()
                                ? 'Ohne Haken wartet die Weiterleitung im Ausgang auf die Freigabe.'
                                : 'Eine zweite Person gibt die Weiterleitung im Ausgang frei (Vereinsparameter).'),
                    ])
                    ->vorbelegen(['an' => 'benutzer'])
                    ->modalSubmitActionLabel('Weiterleiten')
                    ->action(fn (array $data, Eingangsmail $record) => $this->speichern(function () use ($data, $record): void {
                        $partner = $data['an'] === 'partner' ? (int) $data['partner_id'] : null;
                        $benutzer = $data['an'] === 'benutzer' ? (int) $data['benutzer_id'] : null;
                        app(Weiterleitungen::class)->anlegen($record->id, Weiterleitungen::ziel($partner, $benutzer, $data['adresse'] ?? null),
                            $partner, $benutzer, $data['begleittext'] ?? null, (int) Auth::id(), (bool) ($data['sofort'] ?? false));
                    }, ($data['sofort'] ?? false) ? 'Weitergeleitet' : 'Weiterleitung liegt im Ausgang und wartet auf die Freigabe')),
                Action::make('zuordnen')->label('Partner zuordnen')->icon('heroicon-o-user-plus')->iconButton()
                    ->recht($bearbeiten, sonst: 'Einem Partner zuordnen')
                    ->schema(fn (Eingangsmail $record): array => [
                        // Vorbelegt mit Name und Adresse des Absenders
                        PartnerAnlegen::an(Auswahlfeld::partner('partner_id', 'Partner')->required(), $bearbeiten,
                            fn (): array => ['name' => $record->absender_name, 'email' => $record->absender_adresse]),
                        ...($record->partner_id === null ? [] : [
                            Begruendungsfeld::korrektur('Pflicht, wenn ein anderer Partner gewählt wird als der bisherige. Sie steht im Änderungsprotokoll.'),
                        ]),
                    ])
                    ->modalSubmitActionLabel('Zuordnen')
                    ->action(fn (array $data, Eingangsmail $record) => $this->speichern(fn () => app(Eingangsmails::class)->partnerZuordnen(
                        $record->id, (int) $data['partner_id'], $data['begruendung'] ?? null,
                    ), 'Zugeordnet')),
            ])
            // Mehrere Vorschläge auf einmal bestätigen bzw. mehrere Mails demselben Partner zuordnen (8.12.2026)
            ->toolbarActions([
                Sammelaktion::jeZeile('alleBestaetigen', 'Zuordnung bestätigen', ['Mail', 'Mails'], 'bestätigt', fn (Eingangsmail $m) => match (true) {
                    $m->partner_id === null => Sammelaktion::ueberspringen('noch keinem Partner zugeordnet'),
                    $m->partner_geprueft_am !== null => Sammelaktion::ueberspringen('schon bestätigt'),
                    default => app(Eingangsmails::class)->partnerBestaetigen($m->id),
                })->icon('heroicon-o-check')->color('success')->recht($bearbeiten)
                    ->requiresConfirmation()->modalHeading('Zuordnungen bestätigen?')
                    ->modalDescription('Nur für Vorschläge, die du geprüft hast: Damit gelten die markierten Mails als geprüft und dem vorgeschlagenen Partner zugeordnet.'),
                Sammelaktion::jeZeile('alleZuordnen', 'Partner zuordnen …', ['Mail', 'Mails'], 'zugeordnet', fn (Eingangsmail $m, array $data) => $m->art !== 'normal'
                    ? Sammelaktion::ueberspringen('Rückläufer werden nicht zugeordnet')
                    : app(Eingangsmails::class)->partnerZuordnen($m->id, (int) $data['partner_id'],
                        $m->partner_id !== null && (int) $m->partner_id !== (int) $data['partner_id'] ? ($data['begruendung'] ?? null) : null))
                    ->icon('heroicon-o-user-plus')->recht($bearbeiten)
                    ->modalDescription('Alle markierten Mails gehören zu diesem Partner, z. B. mehrere Mails desselben Absenders.')
                    ->schema([
                        Auswahlfeld::partner('partner_id', 'Partner')->required(),
                        Begruendungsfeld::korrektur('Nötig für Mails, die bisher einem anderen Partner zugeordnet waren; sonst werden sie übersprungen.')->required(false),
                    ])
                    ->modalSubmitActionLabel('Zuordnen'),
            ]));
    }

    /**
     * Partner direkt im Fenster der Mail zuordnen oder bestätigen (5.12.2026). Oben das
     * Partnerfeld mit dem Vorschlag und dem Hinweis, ob die (ursprüngliche) Absenderadresse zum Partner passt, darunter die
     * Mail. „Speichern“ ordnet zu bzw. bestätigt; ohne Recht oder bei Rückläufern bleibt es beim Ansehen.
     */
    private function mitPartnerfeld(Action $fenster): Action
    {
        $darf = fn (?Eingangsmail $record): bool => $record !== null && $record->art === 'normal' && Gate::allows(Recht::DokumenteBearbeiten->value);

        return $fenster
            ->modalContent(null)
            ->modalContentFooter(fn (Eingangsmail $record) => view('filament.teile.eingangsmail-ansicht', [
                'daten' => $this->eingangsmailDaten(['id' => $record->id]), 'id' => $record->id]))
            ->schema(fn (?Eingangsmail $record): array => ! $darf($record) ? [] : [Grid::make(3)->schema([
                Auswahlfeld::partner('partner_id', $record?->partner_geprueft_am === null ? 'Partner (Vorschlag, bitte prüfen)' : 'Partner')->columnSpan(1),
                Text::make(fn (Get $get): string => (string) ($record === null ? null
                    : app(Ursprungsabsender::class)->hinweis($record->id, filled($get('partner_id')) ? (int) $get('partner_id') : null, (int) Auth::id())))
                    ->columnSpan(2),
                Begruendungsfeld::korrektur('Pflicht, wenn ein anderer Partner gewählt wird als der bisherige.')->columnSpanFull()
                    ->visible(fn (Get $get): bool => $record?->partner_id !== null && filled($get('partner_id')) && (int) $get('partner_id') !== (int) $record->partner_id),
            ])])
            ->vorbelegen(fn (?Eingangsmail $record): array => ['partner_id' => $record?->partner_id])
            ->modalSubmitAction(fn (?Eingangsmail $record): ?bool => $darf($record) ? null : false)->modalSubmitActionLabel('Speichern')
            ->action(function (array $data, Eingangsmail $record): void {
                if (blank($data['partner_id'] ?? null)) {
                    return;
                }
                $neu = (int) $data['partner_id'];
                $this->speichern(fn () => $record->partner_id !== null && (int) $record->partner_id === $neu
                    ? ($record->partner_geprueft_am === null ? app(Eingangsmails::class)->partnerBestaetigen($record->id) : null)
                    : app(Eingangsmails::class)->partnerZuordnen($record->id, $neu, $data['begruendung'] ?? null), 'Zugeordnet');
            });
    }
}
