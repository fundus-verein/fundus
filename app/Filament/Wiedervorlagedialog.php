<?php

declare(strict_types=1);

namespace App\Filament;

use App\Filament\Seiten\Start\Wiedervorlagenliste;
use App\Filament\Tabelle\Sammelaktion;
use App\Support\Anzeige;
use App\Vorstand\Beschluesse;
use App\Vorstand\Themen;
use App\Vorstand\Vorstandsmail;
use App\Wiedervorlagen\Bezug;
use App\Wiedervorlagen\Wiedervorlagen;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Ein Dialog „Wiedervorlage“ für jede Akte und jede Liste (1.12.2026: einfach und flexibel). Felder: Was, Am,
 * Zuständig (Person oder Rolle), Wiederholung, Bemerkung; ohne festen Bezug dazu „Woran“ (Partner, Antrag, Thema,
 * Beschluss). Aus einer Akte heraus ist der Bezug gesetzt und erscheint nicht als Feld.
 */
final class Wiedervorlagedialog
{
    /**
     * Felder. $bezug: fest gesetzter Bezug (aus einer Akte); $vorstand: nur Vorstandskonten und -rollen zur Wahl.
     *
     * @return list<Grid>
     */
    public static function felder(?Bezug $bezug = null, bool $vorstand = false, bool $bearbeiten = false): array
    {
        $nurVorstand = fn (Get $get): bool => $vorstand || ($bezug?->nurVorstand() ?? false) || (bool) $get('vorstand')
            || in_array($get('woran'), [Bezug::Thema->value, Bezug::Beschluss->value], true);

        return [Grid::make(2)->schema([
            TextInput::make('titel')->label('Was')->required()->maxLength(200)->placeholder('z. B. Nachweis Studium läuft ab')->columnSpanFull(),
            DatePicker::make('datum')->label('Am')->required(fn (Get $get): bool => filled($get('wiederholung'))),
            Select::make('zustaendig')->label('Zuständig')->required()->searchable()
                ->options(fn (Get $get): array => self::zustaendige($nurVorstand($get)))
                ->erlaeuterung('Eine Person oder eine Rolle. Bei einer Rolle sehen alle, die sie haben, die Wiedervorlage unter „Meine“.'),
            Select::make('wiederholung')->label('Wiederholen')->placeholder('nein')->options(Wiedervorlagen::WIEDERHOLUNG)->live()
                ->erlaeuterung('Beim Erledigen entsteht die nächste Wiedervorlage mit dem Datum einen Takt weiter.'),
            Toggle::make('vorstand')->label('Nur Vorstand')->inline(false)->live()
                ->visible(fn (): bool => ! $vorstand && $bezug === null && ! $bearbeiten && Vorstandsmail::darf())
                ->erlaeuterung('Dann sehen sie nur Personen mit Vorstandsrechten, wie die Aufgaben des Vorstands.'),
            ...($bezug === null && ! $bearbeiten ? self::woran($vorstand) : []),
            Textarea::make('bemerkung')->label('Bemerkung')->rows(2)->maxLength(5000)->columnSpanFull(),
        ])];
    }

    /**
     * Vorbelegung: in einer Woche, selbst zuständig
     *
     * @return array<string, string>
     */
    public static function vorbelegung(): array
    {
        return ['datum' => now()->addWeek()->toDateString(), 'zustaendig' => 'u:'.Auth::id()];
    }

    /**
     * Vorbelegung aus einer Zeile der Liste
     *
     * @param  array<string, mixed>  $zeile
     * @return array<string, mixed>
     */
    public static function ausZeile(array $zeile): array
    {
        return array_intersect_key($zeile, array_flip(['titel', 'datum', 'wiederholung', 'bemerkung']))
            + ['zustaendig' => $zeile['rolle'] !== null ? 'r:'.$zeile['rolle'] : 'u:'.$zeile['verantwortlich']];
    }

    /**
     * Knopf „Wiedervorlage“ im Kopf einer Akte, mit Zahl der offenen Wiedervorlagen dieser Akte. Im Dialog stehen die
     * offenen schon darüber, mit Link auf die Liste.
     *
     * @param  \Closure(): ?int  $id
     * @param  \Closure(callable, string): bool  $speichern  speichern() der Seite (MeldetRegelverstoesse)
     */
    public static function aktion(Bezug $bezug, \Closure $id, \Closure $speichern, string $name = 'wiedervorlage'): Action
    {
        $offen = fn (): array => ($i = $id()) === null ? [] : app(Wiedervorlagen::class)->liste('alle', bezug: $bezug, bezugId: $i);

        return Action::make($name)->label('Wiedervorlage')->icon('heroicon-o-clock')->color('gray')
            ->badge(fn (): ?string => ($n = count($offen())) > 0 ? (string) $n : null)
            ->disabled(fn (): bool => ! Wiedervorlagen::darfSchreiben())
            ->modalHeading('Wiedervorlage anlegen')
            ->modalDescription(fn () => ($liste = $offen()) === [] ? null : new HtmlString(
                'Offen: '.implode(' · ', array_map(fn (\stdClass $w): string => e($w->titel).($w->datum !== null ? ' ('.Anzeige::datum($w->datum).')' : ''), $liste))
                .' · <a class="underline" href="'.e(Wiedervorlagenliste::getUrl(['tableFilters' => ['auswahl' => ['value' => 'alle']], 'bezug' => $bezug->value, 'bezugId' => $id()])).'">in der Liste</a>'))
            ->schema(self::felder($bezug))
            ->vorbelegen(fn (): array => self::vorbelegung())
            ->modalSubmitActionLabel('Anlegen')
            ->action(fn (array $data) => $speichern(fn () => app(Wiedervorlagen::class)->anlegen([$bezug->value => $id()] + $data), 'Wiedervorlage angelegt'));
    }

    /**
     * „Wiedervorlage …“ für alle markierten Zeilen einer Liste (8.12.2026): je Zeile eine eigene Wiedervorlage mit
     * denselben Angaben, jede am eigenen Bezug, damit jede für sich erledigt werden kann.
     *
     * @param  \Closure(mixed): int  $id  der Bezug einer Zeile, z. B. die Partner-ID
     */
    public static function sammelaktion(Bezug $bezug, \Closure $id, string $name = 'wiedervorlageMarkierte'): BulkAction
    {
        return Sammelaktion::jeZeile($name, 'Wiedervorlage …', ['Wiedervorlage', 'Wiedervorlagen'], 'angelegt',
            fn (mixed $zeile, array $data): int => app(Wiedervorlagen::class)->anlegen([$bezug->value => $id($zeile)] + $data))
            ->icon('heroicon-o-clock')->color('gray')
            ->disabled(fn (): bool => ! Wiedervorlagen::darfSchreiben())
            ->modalHeading('Wiedervorlage für jede markierte Zeile')
            ->modalDescription('Jede markierte Zeile bekommt eine eigene Wiedervorlage mit diesen Angaben.')
            ->schema(self::felder($bezug))
            ->vorbelegen(fn (): array => self::vorbelegung())
            ->modalSubmitActionLabel('Anlegen');
    }

    /** @return array<string, array<string, string>> Personen und Rollen, gruppiert */
    public static function zustaendige(bool $vorstand): array
    {
        $personen = [];
        foreach (Wiedervorlagen::personen($vorstand) as $id => $name) {
            $personen['u:'.$id] = (string) $name;
        }
        $rollen = [];
        foreach (Wiedervorlagen::rollen($vorstand) as $schluessel => $name) {
            $rollen['r:'.$schluessel] = 'Rolle '.$name;
        }

        return array_filter(['Personen' => $personen, 'Rollen' => $rollen]);
    }

    /**
     * „Woran“ ohne festen Bezug: Auswahl der Art, dann das passende Suchfeld
     *
     * @return list<Select>
     */
    private static function woran(bool $vorstand): array
    {
        $arten = array_filter([
            Bezug::Partner->value => ! $vorstand && Bezug::Partner->sehen() ? 'Partner' : null,
            Bezug::Antrag->value => Bezug::Antrag->sehen() ? 'Antrag' : null,
            Bezug::Thema->value => Bezug::Thema->sehen() ? 'Thema (Vorstand)' : null,
            Bezug::Beschluss->value => Vorstandsmail::darf() ? 'Beschluss (Vorstand)' : null,
        ]);
        $sichtbar = fn (Bezug $b): \Closure => fn (Get $get): bool => $get('woran') === $b->value;

        return [
            Select::make('woran')->label('Woran')->placeholder('an nichts Bestimmtem')->options($arten)->live(),
            Auswahlfeld::partner(Bezug::Partner->value, 'Partner')->required()->visible($sichtbar(Bezug::Partner)),
            Select::make(Bezug::Antrag->value)->label('Antrag')->required()->searchable()->visible($sichtbar(Bezug::Antrag))
                ->options(fn (): array => DB::table('antrag')->orderByDesc('id')->limit(200)->pluck('nummer', 'id')->all()),
            Select::make(Bezug::Thema->value)->label('Thema')->required()->searchable()->visible($sichtbar(Bezug::Thema))
                ->options(fn (): array => app(Themen::class)->auswahl()),
            Select::make(Bezug::Beschluss->value)->label('Beschluss')->required()->searchable()->visible($sichtbar(Bezug::Beschluss))
                ->options(fn (): array => app(Beschluesse::class)->auswahl()),
        ];
    }
}
