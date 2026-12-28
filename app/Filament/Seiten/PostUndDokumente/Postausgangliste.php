<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Filament\Ablauf\Ablaufstand;
use App\Filament\Bereiche\PostUndDokumente;
use App\Filament\Concerns\EntscheidetImAusgang;
use App\Filament\Concerns\SchreibtNachrichten;
use App\Filament\Concerns\ZeigtKorrespondenz;
use App\Filament\Concerns\ZeigtMailvorschau;
use App\Filament\Concerns\ZeigtPdf;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Reiterzaehler;
use App\Filament\Tabelle\Blaettern;
use App\Filament\Tabelle\FiltertNachPartner;
use App\Filament\Tabelle\NachPartner;
use App\Filament\Tabelle\Spalte;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Postausgang;
use App\Kommunikation\Vorlagen;
use App\Models\Postausgangeintrag;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Navigation\NavigationItem;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

use function Filament\Support\original_request;

/**
 * Reiter „Postausgang“ (Fachkonzept 11.3; 1.12.2026): alle ausgehende Post über alle Partner, neueste zuerst.
 * Mails und Briefe (Einzelnachrichten, Aussendungen, Mahnungen, Vorabankündigungen, Antworten, Weiterleitungen eingegangener
 * Mails, Antworten auf Kontaktanfragen), dazu Systemmails. Am Partner steht dieselbe Post im Kommunikationsverlauf; hier fehlt sonst die
 * Gesamtansicht.
 *
 * Wartende Nachrichten (Stand „im Ausgang“) lassen sich hier bearbeiten, freigeben und verwerfen wie im Ausgang, bei
 * Briefen lässt sich die Freigabe bis zum Druck zurücknehmen (28.12.2026). Der Ausgang bleibt die Arbeitsliste, die nur
 * Wartendes zeigt, mit Sammelaktionen und Versandweg. Wer die Seite sieht, regeln dieselben Rechte wie beim Ausgang
 * (1.12.2026); eingegangene Mails (Rückläufer, weitergeleitete Mail) zeigt der Dialog weiter nur, wer ihre
 * Dokumentklasse sehen darf.
 */
final class Postausgangliste extends Listenseite implements FiltertNachPartner
{
    use Blaettern;
    use EntscheidetImAusgang {
        ausgangGeaendert as private listeNeuLesen;
    }
    use NachPartner;
    use SchreibtNachrichten;
    use ZeigtKorrespondenz;
    use ZeigtMailvorschau;
    use ZeigtPdf;

    protected static ?string $cluster = PostUndDokumente::class;

    protected static ?string $navigationLabel = 'Postausgang';

    protected static ?string $title = 'Postausgang';

    protected static ?int $navigationSort = 3;

    /**
     * Ausgang, Briefstapel, Aussendungen und Briefempfänger gehören zum Ablauf des Versands und stehen nicht mehr in
     * der Reiterleiste (18.12.2026): Wer dort ist, sieht „Postausgang“ hervorgehoben.
     *
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        $seiten = [self::getRouteName(), Ausgangliste::getRouteName(), Briefstapelliste::getRouteName(),
            Aussendungsliste::getRouteName(), Briefempfaenger::getRouteName()];

        // Die Zahl am Reiter: was im Ausgang auf Freigabe wartet, dazu offene Arbeitslisten von Briefstapel und Aussendungen
        $offen = (int) Ausgangliste::getNavigationBadge()
            + array_sum(array_map(fn (string $url): int => Reiterzaehler::anzahl($url), [Briefstapelliste::getUrl(), Aussendungsliste::getUrl()]));

        return array_map(fn (NavigationItem $eintrag): NavigationItem => $eintrag->activeWhen(fn (): bool => original_request()->routeIs(...$seiten))
            ->badge($offen > 0 ? (string) $offen : null)->badgeTooltip($offen > 0 ? 'Im Ausgang, zu drucken oder freizugeben' : null),
            parent::getNavigationItems());
    }

    protected static ?string $slug = 'postausgang';

    protected static array $rechte = [Recht::MitgliederSehen, Recht::DokumenteBearbeiten, Recht::Rundmail];

    public function getSubheading(): string
    {
        return 'Alles, was Fundus verschickt hat oder verschicken wird: Mails und Briefe an alle Partner, Systemmails, Weiterleitungen und Antworten auf Kontaktanfragen.';
    }

    /** Über der Liste die Schrittleiste des Versands, wie bei Beitrags- und Lastschriftlauf (18.12.2026) */
    public function content(Schema $schema): Schema
    {
        return $schema->components([Html::make(fn (): View => self::gesamtablauf(app(Postausgang::class)->jeSchritt())->ansicht()), EmbeddedTable::make()]);
    }

    /**
     * Versand als linearer Ablauf über alle offene Post: Freigeben › Versenden › Zur Post › Zugestellt. Jeder Schritt
     * nennt, wie viel dort liegt, und führt dorthin, wo man ihn erledigt (Ausgang, Briefstapel, gefilterte Liste).
     *
     * @param  array<string, array{email: int, brief: int}>  $je
     */
    public static function gesamtablauf(array $je): Ablaufstand
    {
        $summe = fn (string $schritt): int => $je[$schritt]['email'] + $je[$schritt]['brief'];
        $filter = fn (string $schritt): string => self::getUrl(['tableFilters' => ['schritt' => ['value' => $schritt]]]);
        $versenden = array_filter([
            match ($je['versenden']['email']) {
                0 => null, 1 => '1 Mail wartet', default => $je['versenden']['email'].' Mails warten'
            },
            match ($je['versenden']['brief']) {
                0 => null, 1 => '1 Brief drucken', default => $je['versenden']['brief'].' Briefe drucken'
            },
        ]);
        $aktuell = match (true) {
            $summe('freigeben') > 0 => 0,
            $summe('versenden') > 0 => 1,
            $summe('zur_post') > 0 => 2,
            default => 4,
        };
        $naechster = match ($aktuell) {
            0 => $summe('freigeben').' im Ausgang ansehen und freigeben oder verwerfen.',
            1 => $je['versenden']['brief'] > 0 ? 'Briefstapel erstellen und drucken.' : 'Nichts zu tun: Mails gehen im Hintergrund hinaus.',
            2 => 'Gedruckte Briefe zur Post bringen und im Briefstapel „Zur Post“ vermerken.',
            default => null,
        };

        return Ablaufstand::linear(['Freigeben', 'Versenden', 'Zur Post', 'Zugestellt'], $aktuell, $naechster,
            hinweis: match ($summe('fehler')) {
                0 => null,
                1 => 'Eine Nachricht kam nicht an oder ließ sich nicht senden: Filter „Schritt: Fehler“.',
                default => $summe('fehler').' Nachrichten kamen nicht an oder ließen sich nicht senden: Filter „Schritt: Fehler“.',
            },
            extras: [
                0 => ['zusatz' => $summe('freigeben') > 0 ? '('.$summe('freigeben').')' : null, 'url' => Ausgangliste::canAccess() ? Ausgangliste::getUrl() : null],
                1 => ['zusatz' => $versenden !== [] ? '('.implode(', ', $versenden).')' : null,
                    'url' => $je['versenden']['brief'] > 0 && Briefstapelliste::canAccess() ? Briefstapelliste::getUrl() : $filter('versenden')],
                2 => ['zusatz' => $summe('zur_post') > 0 ? '('.$summe('zur_post').')' : null, 'url' => Briefstapelliste::canAccess() ? Briefstapelliste::getUrl() : null],
                3 => $summe('fehler') > 0 ? ['zusatz' => '('.$summe('fehler').' Fehler)', 'ton' => 'gefahr', 'url' => $filter('fehler')] : [],
            ]);
    }

    /**
     * Die kleine Schrittleiste einer Zeile: Mail Freigeben › Versenden › Zugestellt, Brief Freigeben › Drucken › Zur Post.
     */
    public static function ablauf(string $kanal, string $stand): Ablaufstand
    {
        $brief = $kanal === 'brief';
        $schritte = $brief ? ['Freigeben', 'Drucken', 'Zur Post'] : ['Freigeben', 'Versenden', 'Zugestellt'];

        return match ($stand) {
            'verworfen' => Ablaufstand::linear($schritte, 0, ende: 'Verworfen'),
            'ausgang', 'aussendung_offen' => Ablaufstand::linear($schritte, 0),
            // Gescheitert: der Schritt fällt weg (durchgestrichen), der rote Stand darüber sagt, warum
            'fehlgeschlagen' => Ablaufstand::linear($schritte, 1, ende: 'Versand fehlgeschlagen'),
            'unzustellbar' => Ablaufstand::linear($schritte, 2, ende: 'unzustellbar'),
            'gedruckt' => Ablaufstand::linear($schritte, 2),
            'versendet', 'zur_post' => Ablaufstand::linear($schritte, 3),
            default => Ablaufstand::linear($schritte, 1),
        };
    }

    /** Ohne festen Partner: Jede Zeile nennt ihren eigenen (nachrichtPartner) */
    protected function korrespondenzPartner(): int
    {
        return 0;
    }

    /** Der Postausgang zeigt Nachrichten aller Partner: Die Nachricht gehört zu ihrem eigenen Partner. */
    protected function nachrichtPartner(int $nachrichtId): ?int
    {
        $partner = DB::table('nachricht')->where('id', $nachrichtId)->value('partner_id');

        return $partner === null ? null : (int) $partner;
    }

    public function table(Table $table): Table
    {
        return $this->mitSpaltenfiltern($table
            ->query(fn (): Builder => Postausgangeintrag::liste())
            ->defaultSort('zeitpunkt', 'desc')
            ->defaultPaginationPageOption(50)
            ->recordAction('ansehen')
            ->columns([
                // Zweizeilig, damit die Liste auf 1280 px passt (UI-Leitbild)
                ...Spalte::zweizeilig(
                    Spalte::zeitpunkt('zeitpunkt', 'Erstellt')->sortable(),
                    Spalte::kurz('erstellt_von_name', 'Von')->placeholder('System'),
                ),
                ...Spalte::zweizeilig(
                    Spalte::partner('empfaenger', 'Empfänger')->searchable()->sortable(),
                    Spalte::kurz('ziel', 'Adresse')->searchable(),
                ),
                ...Spalte::zweizeilig(
                    Spalte::kurz('betreff', 'Betreff', '10.5rem')->searchable(),
                    Spalte::kurz('art', 'Art'),
                ),
                ...Spalte::zweizeilig(
                    Spalte::status('kanal', 'Kanal', Vorlagen::KANAL),
                    Spalte::kurz('aussendung', 'Aussendung', '9rem'),
                ),
                // Stand mit „seit“ im Tooltip, darunter dieselbe Schrittleiste wie bei allen Abläufen, klein (Baukasten
                // „Ablauf“, 18.12.2026); zweizeilig, damit die Liste auf 1280 px passt
                ...Spalte::zweizeilig(
                    Spalte::status('stand', 'Stand', Postausgang::STAND, Postausgang::FARBE)->sortable()
                        ->tooltip(fn (Postausgangeintrag $record): ?string => $record->stand_am === null ? null : 'seit '.Anzeige::zeitpunkt($record->stand_am)),
                    TextColumn::make('schritte')->label('Ablauf')
                        ->state(fn (Postausgangeintrag $record): HtmlString => self::ablauf($record->kanal, $record->stand)->kurz()),
                ),
            ])
            ->filters([
                // Schritt des Ablaufs; die Schrittleiste oben verlinkt hierher
                SelectFilter::make('schritt')->label('Schritt')->options(Postausgang::SCHRITTE)
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null) ? $query
                        : $query->whereIn('postausgang.stand', array_keys(array_filter(Postausgang::SCHRITT, fn (string $s): bool => $s === $data['value'])))),
                Filter::make('zeitraum')
                    ->schema([
                        DatePicker::make('von')->label('Erstellt von'),
                        DatePicker::make('bis')->label('Erstellt bis'),
                    ])->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['von'] ?? null, fn (Builder $query, mixed $von): Builder => $query->whereRaw('postausgang.zeitpunkt >= ?::date', [$von]))
                        ->when($data['bis'] ?? null, fn (Builder $query, mixed $bis): Builder => $query->whereRaw('postausgang.zeitpunkt < ?::date + 1', [$bis])))
                    ->indicateUsing(fn (array $data): ?string => match (true) {
                        filled($data['von'] ?? null) && filled($data['bis'] ?? null) => 'erstellt '.Anzeige::datum($data['von']).'–'.Anzeige::datum($data['bis']),
                        filled($data['von'] ?? null) => 'erstellt ab '.Anzeige::datum($data['von']),
                        filled($data['bis'] ?? null) => 'erstellt bis '.Anzeige::datum($data['bis']),
                        default => null,
                    }),
            ])
            ->recordActions([
                $this->mitBlaettern(Action::make('ansehen')->label('Ansehen')->icon('heroicon-o-eye')->iconButton()->tooltip('Ansehen')->color('gray')
                    ->modalHeading(fn (Postausgangeintrag $record): string => $record->betreff)
                    ->modalWidth(Dialogbreite::BREIT)
                    ->modalContent(fn (Postausgangeintrag $record): View => $this->ansicht($record))
                    // Anhänge öffnen über dem Fenster (ZeigtDokument); Filament braucht das Fenster als Aktion dieses Fensters
                    ->registerModalActions([$this->dokumentFensterAction()])
                    ->modalSubmitAction(false)->modalCancelActionLabel('Schließen'), fn (mixed $record): array => $this->fensterKnoepfe($record instanceof Postausgangeintrag ? $record : null)),
                // Wie im Ausgang, ohne Umweg dorthin (28.12.2026)
                ...array_map(fn (Action $a): Action => $a->visible(fn (Postausgangeintrag $record): bool => $record->stand === 'ausgang'),
                    [$this->bearbeitenKnopf(), $this->freigebenKnopf(), $this->verwerfenKnopf()]),
                $this->zuruecknehmenDialog(Action::make('zuruecknehmen'), fn (mixed $record): ?int => $record instanceof Postausgangeintrag ? $record->nachricht_id : null)->iconButton()
                    ->visible(fn (Postausgangeintrag $record): bool => self::mitRuecknahme($record)),
            ])
            // Ausgang, Briefstapel, Aussendungen und Briefempfänger haben keinen eigenen Reiter mehr (18.12.2026)
            ->headerActions([
                Action::make('ausgang')->label('Ausgang')->icon('heroicon-o-inbox-stack')->color('gray')
                    ->visible(fn (): bool => Ausgangliste::canAccess())->url(fn (): string => Ausgangliste::getUrl()),
                Action::make('briefstapel')->label('Briefstapel')->icon('heroicon-o-printer')->color('gray')
                    ->visible(fn (): bool => Briefstapelliste::canAccess())->url(fn (): string => Briefstapelliste::getUrl()),
                Action::make('briefempfaenger')->label('Briefempfänger')->icon('heroicon-o-envelope')->color('gray')
                    ->visible(fn (): bool => Briefempfaenger::canAccess())->url(fn (): string => Briefempfaenger::getUrl()),
                Action::make('aussendungen')->label('Aussendungen')->icon('heroicon-o-megaphone')
                    ->visible(fn (): bool => Aussendungsliste::canAccess())->url(fn (): string => Aussendungsliste::getUrl()),
            ])
            ->emptyStateHeading('Noch keine ausgehende Post')
            ->emptyStateDescription('Hier steht jede Mail und jeder Brief, sobald Fundus sie erzeugt hat, mit dem Stand des Versands.'));
    }

    /**
     * Wartende Nachrichten, einmal je Anfrage gelesen: Jede Zeile fragt mehrmals (Knöpfe, Tooltips).
     *
     * @var array<int, array<string, mixed>>|null
     */
    private ?array $wartende = null;

    protected function wartendeNachricht(mixed $zeile): ?array
    {
        if (! $zeile instanceof Postausgangeintrag || $zeile->nachricht_id === null) {
            return null;
        }
        $this->wartende ??= collect(app(Ausgang::class)->offen())->mapWithKeys(fn (\stdClass $n): array => [(int) $n->nachricht_id => (array) $n])->all();

        return $this->wartende[(int) $zeile->nachricht_id] ?? null;
    }

    protected function ausgangGeaendert(): void
    {
        $this->wartende = null;
        $this->nachrichtGelesen = [];
        $this->listeNeuLesen();
    }

    /** Freigegebener Einzelbrief vor dem Druck; Briefe einer Aussendung haben deren Freigabe */
    private static function mitRuecknahme(Postausgangeintrag $zeile): bool
    {
        return in_array($zeile->stand, ['brief_offen', 'im_stapel'], true) && $zeile->aussendung_id === null;
    }

    /** Inhalt des Fensters „Ansehen“ je Quelle; die Nachricht im selben Dialog wie am Partner */
    private function ansicht(Postausgangeintrag $record): View
    {
        return $record->quelle === 'systemmail'
            ? view('filament.teile.systemmail-ansicht', ['daten' => app(Postausgang::class)->systemmail((int) $record->systemmail_id)])
            : view('filament.teile.nachricht-ansicht', ['daten' => $this->nachrichtDaten((int) $record->nachricht_id)]);
    }

    /**
     * Knöpfe unten im Fenster der gerade gezeigten Zeile (nach ←/→ die neue, Blaettern::geoeffneteZeile): bei einer
     * wartenden Nachricht Freigeben, Bearbeiten und Verwerfen, bei einem freigegebenen Brief „Freigabe zurücknehmen“,
     * dazu Brief als PDF und Rückläufer wie am Partner, bei einer Weiterleitung die weitergeleitete Mail.
     *
     * @return list<Action>
     */
    private function fensterKnoepfe(?Postausgangeintrag $sonst = null): array
    {
        $zeile = $this->geoeffneteZeile('ansehen', $sonst);
        if (! $zeile instanceof Postausgangeintrag) {
            return [];
        }

        if ($zeile->quelle !== 'nachricht') {
            return [];
        }
        $knoepfe = match (true) {
            $zeile->stand === 'ausgang' => array_values($this->fensterImAusgang()),
            self::mitRuecknahme($zeile) => [$this->zuruecknehmenDialog(Action::make('fensterZuruecknehmen'),
                fn (): int => (int) $zeile->nachricht_id, fn () => $this->fensterNeuZeigen())],
            default => [],
        };
        array_push($knoepfe, ...$this->nachrichtKnoepfe($this->nachrichtDaten((int) $zeile->nachricht_id)));
        // Bei einer Weiterleitung die Mail, die weitergeleitet wurde (nur wer ihre Dokumentklasse sehen darf, ZeigtEingangsmail)
        if ($zeile->eingangsmail_id !== null) {
            $knoepfe[] = Action::make('weitergeleiteteMail')->label('Weitergeleitete Mail ansehen')->icon('heroicon-o-envelope-open')->color('gray')
                ->action(fn () => $this->replaceMountedAction('eingangsmailAnsehen', ['id' => (int) $zeile->eingangsmail_id]));
        }

        return $knoepfe;
    }
}
