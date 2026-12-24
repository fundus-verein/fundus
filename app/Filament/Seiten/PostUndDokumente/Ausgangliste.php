<?php

declare(strict_types=1);

namespace App\Filament\Seiten\PostUndDokumente;

use App\Filament\Bereiche\PostUndDokumente;
use App\Filament\Concerns\SchreibtNachrichten;
use App\Filament\Concerns\ZeigtMailvorschau;
use App\Filament\Concerns\ZeigtPdf;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Tabelle\Blaettern;
use App\Filament\Tabelle\FiltertNachPartner;
use App\Filament\Tabelle\NachPartner;
use App\Filament\Tabelle\Spalte;
use App\Filament\Tastatur;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Korrespondenz;
use App\Kommunikation\Mailanhaenge;
use App\Kommunikation\Nachrichtbearbeitung;
use App\Kommunikation\Versandwegwechsel;
use App\Kommunikation\Vorlagen;
use App\Postfach\Mailansicht;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Reiter „Ausgang“ (Fachkonzept 11.3; 21.11.2026): Einzelnachrichten, auch Weiterleitungen und Antworten auf
 * Kontaktanfragen, die auf die Freigabe warten. Je Zeile
 * „Ansehen“, „Bearbeiten“, „Freigeben“ und „Verwerfen“, für markierte Zeilen beides auch gesammelt. „Freigeben“ und
 * „Verwerfen“ stehen auch unten im Fenster „Ansehen“ (28.11.2026). Wer was darf, entscheidet
 * App\Kommunikation\Ausgang::hindernis (eigene Nachrichten, zweite Person, Rechte); der Knopf ist dann ausgegraut
 * und sagt im Tooltip, warum.
 */
final class Ausgangliste extends Listenseite implements FiltertNachPartner
{
    use Blaettern;
    use NachPartner;
    use SchreibtNachrichten;
    use ZeigtMailvorschau;
    use ZeigtPdf;

    protected static ?string $cluster = PostUndDokumente::class;

    protected static ?string $navigationLabel = 'Ausgang';

    protected static ?string $title = 'Ausgang';

    protected static ?int $navigationSort = 6;

    /** Nicht mehr in der Reiterleiste (18.12.2026: Eingang · Ablage · Postausgang); erreichbar über „Postausgang“ */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'ausgang';

    protected static array $rechte = [Recht::MitgliederSehen, Recht::DokumenteBearbeiten, Recht::Rundmail];

    public static function getNavigationBadge(): ?string
    {
        $offen = app(Ausgang::class)->anzahlOffen();

        return $offen === 0 ? null : (string) $offen;
    }

    public function getSubheading(): string
    {
        $ausgang = app(Ausgang::class);

        return 'Persönliche Mails und Briefe, Antworten, Begrüßungen, Mahnungen, Vorabankündigungen und Mitteilungen aus dem Import gehen erst nach der Freigabe hinaus. '
            .'Ebenso Weiterleitungen eingegangener Mails und Antworten auf Kontaktanfragen. '
            .($ausgang->zweitePersonNoetig() ? 'Eigene Nachrichten gibt eine zweite Person frei.' : 'Eigene Nachrichten gibst du selbst frei.');
    }

    public function table(Table $table): Table
    {
        $ausgang = app(Ausgang::class);
        $ich = fn (): int => (int) Auth::id();
        $hindernis = fn (array $record, string $ereignis): ?string => self::hindernis($record, $ereignis);
        $bearbeitung = app(Nachrichtbearbeitung::class);
        // Versandweg ändern (4.12.2026): je Nachricht und Kanal einmal je Anfrage nachsehen, wohin sie wechseln würde
        $wechsel = app(Versandwegwechsel::class);
        $wege = [];
        $weg = function (array $record) use (&$wege, $wechsel): array {
            return $wege[$record['nachricht_id'].'-'.$record['kanal']] ??= $wechsel->moeglich((int) $record['nachricht_id']);
        };

        return $this->mitSpaltenfiltern($table
            // Seit 2.12.2026 sind auch Weiterleitungen und Antworten auf Kontaktanfragen Nachrichten (Befund 3 der
            // Datenmodell-Durchsicht): eine Quelle, dieselben Knöpfe
            ->records(fn (): Collection => collect($ausgang->offen())->mapWithKeys(fn (\stdClass $n): array => [(string) $n->nachricht_id => (array) $n]))
            ->columns([
                Spalte::partner('empfaenger', 'Empfänger')->wrap()
                    ->description(fn (array $record): string => (string) $record['ziel']),
                Spalte::status('kanal', 'Kanal', Vorlagen::KANAL),
                Spalte::text('betreff', 'Betreff')
                    ->description(fn (array $record): ?string => implode(' · ', array_filter([
                        $record['bearbeitet'] === null ? null : 'bearbeitet von '.$record['bearbeitet'],
                        $record['frist'] === null ? null : ($record['frist'] < now()->toDateString() ? 'Vorlauf seit '.Anzeige::datum($record['frist']).' vorbei' : 'freigeben bis '.Anzeige::datum($record['frist'])),
                        $record['ueberholt'] === null ? null : 'überholt',
                    ])) ?: null),
                Spalte::text('zweck_bezeichnung', 'Art'),
                Spalte::text('erstellt_von_name', 'Erstellt von')->visibleFrom('xl'),
                Spalte::zeitpunkt('abgelegt_am', 'Seit')->visibleFrom('xl'),
            ])
            ->recordActions([
                $this->mitBlaettern(Action::make('ansehen')->label('Ansehen')->icon('heroicon-o-eye')->iconButton()->tooltip('Ansehen')->color('gray')
                    ->modalHeading(fn (array $record): string => (string) $record['betreff'])
                    ->modalWidth(Dialogbreite::BREIT)
                    ->modalContent(fn (array $record): HtmlString => self::ansicht($record))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Schließen'), fn (): array => $this->fensterKnoepfe()),
                Action::make('bearbeiten')->label('Bearbeiten')->icon('heroicon-o-pencil-square')->iconButton()->color('gray')
                    ->disabled(fn (array $record): bool => $hindernis($record, 'verworfen') !== null)
                    ->tooltip(fn (array $record): string => $hindernis($record, 'verworfen') ?? 'Bearbeiten')
                    ->modalHeading(fn (array $record): string => (Vorlagen::KANAL[$record['kanal']] ?? 'Nachricht').' an '.$record['empfaenger'].' bearbeiten')
                    ->modalWidth(Dialogbreite::BREIT)
                    ->vorbelegen(fn (array $record): array => $bearbeitung->entwurf((int) $record['nachricht_id']))
                    ->schema([
                        Text::make(fn (): string => 'Es ändert sich nur diese eine Nachricht. Empfänger und Anhänge bleiben.'
                            .($ausgang->zweitePersonNoetig() ? ' Wer bearbeitet, gibt danach nicht selbst frei.' : '')),
                        ...self::betreffUndText(),
                        TextInput::make('grund')->label('Grund der Änderung (freiwillig)')->maxLength(200),
                        Hidden::make('stand'),
                    ])
                    ->modalSubmitActionLabel('Speichern')
                    ->extraModalFooterActions(fn (Action $action): array => [self::vorschauKnopf($action)])
                    ->registerModalActions([$this->pdfAnsichtAction(), $this->mailAnsichtAction()])
                    ->action(function (array $data, array $arguments, array $record, Action $action) use ($bearbeitung, $ich): void {
                        $id = (int) $record['nachricht_id'];
                        [$betreff, $text] = [(string) $data['betreff'], (string) $data['text']];
                        $this->vorschauZeigen($arguments, $action, function () use ($bearbeitung, $record, $id, $betreff, $text): array {
                            if ($record['kanal'] === 'brief') {
                                return ['pdf' => $bearbeitung->briefVorschau($id, $betreff, $text)];
                            }
                            $v = $bearbeitung->inhalt($id, $betreff, $text);

                            return ['betreff' => $v['betreff'], 'html' => (string) $v['inhalt_html'], 'text' => $v['inhalt_text']];
                        });
                        $this->speichern(fn () => $bearbeitung->speichern($ich(), $id, $betreff, $text, (string) ($data['stand'] ?? ''), $data['grund'] ?? null));
                    }),
                Action::make('versandweg')->label('Versandweg ändern')->icon('heroicon-o-arrows-right-left')->iconButton()->color('gray')
                    ->disabled(fn (array $record): bool => $hindernis($record, 'verworfen') !== null || $weg($record)['hindernis'] !== null)
                    ->tooltip(fn (array $record): string => $hindernis($record, 'verworfen') ?? $weg($record)['hindernis'] ?? 'Als '.Vorlagen::KANAL[$weg($record)['kanal']].' senden')
                    ->modalHeading(fn (array $record): string => 'Als '.Vorlagen::KANAL[$weg($record)['kanal']].' senden')
                    ->modalDescription(fn (array $record): string => 'Die Nachricht an '.$record['empfaenger'].' geht dann als '.Vorlagen::KANAL[$weg($record)['kanal']].' an: '
                        .str_replace("\n", ', ', (string) $weg($record)['ziel']).'. Fundus setzt sie für den neuen Weg neu; ein bearbeiteter Text bleibt, Anhänge bleiben.')
                    ->schema([TextInput::make('grund')->label('Grund der Änderung (freiwillig)')->maxLength(200)])
                    ->modalSubmitActionLabel('Versandweg ändern')
                    ->action(fn (array $data, array $record) => $this->speichern(fn () => $wechsel->wechseln($ich(), (int) $record['nachricht_id'], $data['grund'] ?? null), 'Versandweg geändert')),
                Action::make('brief')->label('Brief (PDF)')->icon('heroicon-o-document-text')->iconButton()->tooltip('Brief (PDF)')->color('gray')
                    ->visible(fn (array $record): bool => $record['kanal'] === 'brief')
                    ->action(fn (array $record) => $this->pdfZeigen(app(Korrespondenz::class)->briefPdf((int) $record['nachricht_id'], (int) $record['partner_id']),
                        (string) $record['betreff'], 'brief-'.$record['nachricht_id'].'.pdf')),
                Action::make('freigeben')->label('Freigeben')->icon('heroicon-o-paper-airplane')->iconButton()
                    ->disabled(fn (array $record): bool => $hindernis($record, 'freigegeben') !== null)
                    ->tooltip(fn (array $record): string => $hindernis($record, 'freigegeben') ?? 'Freigeben')
                    ->action(fn (array $record) => $this->freigebenZeile($record)),
                Action::make('verwerfen')->label('Verwerfen')->icon('heroicon-o-x-mark')->iconButton()->color('danger')
                    ->disabled(fn (array $record): bool => $hindernis($record, 'verworfen') !== null)
                    ->tooltip(fn (array $record): string => $hindernis($record, 'verworfen') ?? 'Verwerfen')
                    ->requiresConfirmation()->modalHeading('Nachricht verwerfen')
                    ->modalDescription('Die Nachricht geht nie hinaus. Sie bleibt als „verworfen“ im Kommunikationsverlauf der Person.')
                    ->schema([TextInput::make('grund')->label('Grund (freiwillig)')->maxLength(200)])
                    ->action(fn (array $data, array $record) => $this->verwerfenZeile($record, $data['grund'] ?? null)),
            ])
            ->toolbarActions([
                BulkAction::make('alleFreigeben')->label('Freigeben')->icon('heroicon-o-paper-airplane')
                    ->action(fn (Collection $records) => $this->ausfuehren(fn () => $ausgang->freigeben($ich(), self::ids($records)), 'Freigegeben')),
                BulkAction::make('alleVerwerfen')->label('Verwerfen')->icon('heroicon-o-x-mark')->color('danger')
                    ->requiresConfirmation()->modalHeading('Markierte Nachrichten verwerfen')->modalDescription('Die Nachrichten gehen nie hinaus. Sie bleiben als „verworfen“ im Kommunikationsverlauf der Personen.')
                    ->schema([TextInput::make('grund')->label('Grund (freiwillig)')->maxLength(200)])
                    ->action(fn (array $data, Collection $records) => $this->ausfuehren(fn () => $ausgang->verwerfen($ich(), self::ids($records), $data['grund'] ?? null), 'Verworfen')),
            ])
            ->emptyStateHeading('Der Ausgang ist leer')
            ->emptyStateDescription('Hier warten persönliche Mails und Briefe, Antworten und Begrüßungen, bis jemand sie freigibt.'));
    }

    /**
     * @param  Collection<array-key, array<string, mixed>>  $records
     * @return list<int>
     */
    private static function ids(Collection $records): array
    {
        return array_values(array_map(fn (array $r): int => (int) $r['nachricht_id'], $records->all()));
    }

    /** @return bool ob es geklappt hat */
    private function ausfuehren(callable $schritt, string $meldung): bool
    {
        if (! $this->regelnBeachten($schritt)) {
            return false;
        }
        $this->flushCachedTableRecords();
        $this->dispatch('ausgang-geaendert');
        Notification::make()->success()->title($meldung)->send();

        return true;
    }

    /**
     * Warum die Person diese Zeile nicht freigeben bzw. verwerfen darf, oder null. Dieselbe Regel für den Knopf in der
     * Zeile und im Fenster „Ansehen“; der Dienst prüft beim Speichern noch einmal selbst.
     *
     * @param  array<string, mixed>  $record
     */
    private static function hindernis(array $record, string $ereignis): ?string
    {
        return ($ereignis === 'freigegeben' ? $record['ueberholt'] : null)
            ?? app(Ausgang::class)->hindernis((int) Auth::id(), (int) $record['erstellt_von'], $ereignis === 'verworfen' ? 'verworfen' : 'freigegeben',
                bearbeiter: $record['bearbeiter']);
    }

    /** @param  array<string, mixed>  $record */
    private function freigebenZeile(array $record): bool
    {
        return $this->ausfuehren(fn () => app(Ausgang::class)->freigeben((int) Auth::id(), [(int) $record['nachricht_id']]),
            $record['kanal'] === 'brief' ? 'Freigegeben. Drucken unter „Briefstapel“.' : 'Freigegeben');
    }

    /** @param  array<string, mixed>  $record */
    private function verwerfenZeile(array $record, ?string $grund): bool
    {
        return $this->ausfuehren(fn () => app(Ausgang::class)->verwerfen((int) Auth::id(), [(int) $record['nachricht_id']], $grund), 'Verworfen');
    }

    /**
     * Lesen und entscheiden in einem Fenster (28.11.2026, A6): unten in „Ansehen“ „Freigeben“, „Freigeben und
     * nächste“ und „Verwerfen …“, mit denselben Regeln wie die Knöpfe der Zeile (ausgegraut mit dem Grund im Tooltip).
     * Die Zeile kommt aus dem geöffneten Fenster (Blaettern::geoeffneteZeile), damit nach ←/→ die neue gemeint ist.
     * „Freigeben und nächste“ öffnet die nächste Zeile der Liste, wie „Festschreiben und nächste“ im Kassenbuch.
     *
     * @return list<Action>
     */
    private function fensterKnoepfe(): array
    {
        $zeile = function (?array $record = null): ?array {
            $z = $this->geoeffneteZeile('ansehen', $record);

            return is_array($z) ? $z : null;
        };
        $grund = fn (string $ereignis, ?array $record): ?string => ($z = $zeile($record)) === null
            ? 'Die Nachricht ist nicht mehr im Ausgang.' : self::hindernis($z, $ereignis);
        $freigeben = fn (Action $action): Action => $action->icon('heroicon-o-paper-airplane')
            ->disabled(fn (?array $record): bool => $grund('freigegeben', $record) !== null)
            ->tooltip(fn (?array $record): ?string => $grund('freigegeben', $record));

        return [
            $freigeben(Action::make('fensterFreigeben')->label('Freigeben'))
                ->action(function (Action $action) use ($zeile): void {
                    if (($z = $zeile()) !== null && $this->freigebenZeile($z)) {
                        $action->cancelParentActions();
                    }
                }),
            // Strg+Enter im Fenster löst ihn aus (Tastatur)
            Tastatur::markieren($freigeben(Action::make('fensterFreigebenWeiter')->label('Freigeben und nächste')), 'weiter')->icon('heroicon-o-forward')->color('gray')
                ->action(function (Action $action) use ($zeile): void {
                    // Die nächste Zeile vor dem Freigeben merken: danach fehlt die eigene in der Liste
                    $naechste = $this->blaetternNachbar('ansehen', 1);
                    if (($z = $zeile()) === null || ! $this->freigebenZeile($z)) {
                        return;
                    }
                    if ($naechste === null) {
                        Notification::make()->info()->title('Keine weitere Nachricht in dieser Liste')->send();
                        $action->cancelParentActions();

                        return;
                    }
                    $this->blaetternOeffnen('ansehen', $naechste);
                }),
            Action::make('fensterVerwerfen')->label('Verwerfen …')->icon('heroicon-o-x-mark')->color('danger')->outlined()
                ->disabled(fn (?array $record): bool => $grund('verworfen', $record) !== null)
                ->tooltip(fn (?array $record): ?string => $grund('verworfen', $record))
                ->requiresConfirmation()->modalHeading('Nachricht verwerfen')
                ->modalDescription('Die Nachricht geht nie hinaus. Sie bleibt als „verworfen“ im Kommunikationsverlauf der Person.')
                ->schema([TextInput::make('grund')->label('Grund (freiwillig)')->maxLength(200)])
                ->modalSubmitActionLabel('Verwerfen')
                ->action(function (array $data, Action $action) use ($zeile): void {
                    if (($z = $zeile()) !== null && $this->verwerfenZeile($z, $data['grund'] ?? null)) {
                        $action->cancelParentActions();
                    }
                }),
        ];
    }

    /**
     * Inhalt des Fensters „Ansehen“: eine Mail formatiert und mit Logo, wie sie hinausgeht (27.11.2026), sonst der Text
     *
     * @param  array<string, mixed>  $record
     */
    public static function ansicht(array $record): HtmlString
    {
        $kopf = '<p style="opacity:.7;margin-bottom:.5rem;">'.e((Vorlagen::KANAL[$record['kanal']] ?? $record['kanal']).' an '.$record['empfaenger'].' · '.$record['ziel']).'</p>';
        // Eine Mail formatiert und mit Logo, wie sie hinausgeht (27.11.2026); das Logo als data:-Adresse statt cid:
        $html = $record['kanal'] === 'email' ? DB::table('nachricht')->where('id', $record['nachricht_id'])->value('inhalt_html') : null;
        if (is_string($html) && $html !== '') {
            return new HtmlString($kopf.view('filament.teile.mail-rahmen', ['html' => Mailansicht::rahmen(Mailanhaenge::fuerBrowser($html)),
                'text' => (string) $record['inhalt_text'], 'hoehe' => 'calc(100vh - 18rem)'])->render());
        }

        return new HtmlString($kopf.'<div style="white-space:pre-wrap;">'.e((string) $record['inhalt_text']).'</div>');
    }
}
