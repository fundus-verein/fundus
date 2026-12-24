<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Gueltigkeitsfelder;
use App\Gruppen\Gruppen;
use App\Merkmale\Datentyp;
use App\Merkmale\Merkmale;
use App\Merkmale\Merkmalswerte;
use App\Partner\Partnerrollen;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Gruppen und freie Merkmale in der Partneransicht (Fachkonzept 5.4.1): manuelle Gruppen aufnehmen und
 * austragen, Merkmale am Partner oder an seiner Mitgliedschaft setzen und beenden.
 * Aus PartnerAnsicht herausgelöst (Audit B-13), wie Kommunikations- und Mitgliedschaftsschritte.
 */
trait Merkmalsschritte
{
    /**
     * Gepflegte Rolle geben (Lehrer/in, Schüler/in …; 18.12.2026). Organisation, Mitglied und Vorstand ergeben
     * sich aus Partnertyp, Mitgliedschaft und Amt und stehen darum nicht zur Wahl.
     */
    public function rolleGebenAction(): Action
    {
        return Action::make('rolleGeben')->label('Rolle geben …')->icon('heroicon-o-identification')->link()
            ->recht(Recht::MitgliedAendern)
            ->schema([Grid::make(3)->schema([
                Select::make('rolle')->label('Rolle')->required()->options(fn (): array => app(Partnerrollen::class)->auswahl(nurGepflegte: true)),
                Partnerformular::ab(),
                DatePicker::make('bis')->label('Bis einschließlich (optional)')->afterOrEqual('ab'),
            ])])
            ->vorbelegen(fn (): array => ['ab' => $this->tag()])
            ->action(fn (array $data) => $this->speichern(fn () => app(Partnerrollen::class)->geben(
                (int) $this->partner, (string) $data['rolle'], (string) $data['ab'],
                filled($data['bis'] ?? null) ? date('Y-m-d', (int) strtotime($data['bis'].' +1 day')) : null,
            )));
    }

    /** Gepflegte Rolle beenden. Argument: rolle */
    public function rolleBeendenAction(): Action
    {
        return Action::make('rolleBeenden')->label('Beenden …')->icon('heroicon-o-stop')->link()->color('danger')
            ->recht(Recht::MitgliedAendern)
            ->modalDescription('Letzter Tag mit dieser Rolle. Der bisherige Zeitraum bleibt sichtbar.')
            ->schema([Gueltigkeitsfelder::letzterTag(), Gueltigkeitsfelder::anlass(beenden: true)])
            ->vorbelegen(fn (): array => ['ab' => $this->tag()])
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => app(Partnerrollen::class)->beenden(
                (int) $this->partner, (string) $arguments['rolle'], (string) $data['ab'], $data['kommentar'] ?? null,
            )));
    }

    /** In eine manuelle Gruppe aufnehmen (5.4.1); regelbasierte berechnen ihre Mitglieder selbst. */
    public function gruppeAufnehmenAction(): Action
    {
        return Action::make('gruppeAufnehmen')->label('In Gruppe aufnehmen …')->icon('heroicon-o-user-plus')->link()
            ->recht(Recht::MitgliedAendern)
            ->schema([Grid::make(3)->schema([
                Select::make('gruppe')->label('Gruppe')->required()->options(fn (): array => app(Gruppen::class)->auswahl($this->tag(), nurManuelle: true)),
                Partnerformular::ab(),
                TextInput::make('rolle')->label('Rolle (optional)')->maxLength(100),
            ])])
            ->vorbelegen(fn (): array => ['ab' => $this->tag()])
            ->action(fn (array $data) => $this->speichern(fn () => app(Gruppen::class)->aufnehmen(
                (int) $data['gruppe'], [(int) $this->partner], (string) $data['ab'], $data['rolle'] ?? null,
            )));
    }

    /** Aus einer manuellen Gruppe austragen. Argument: gruppe */
    public function gruppeAustragenAction(): Action
    {
        return Action::make('gruppeAustragen')->label('Austragen …')->icon('heroicon-o-user-minus')->link()->color('danger')
            ->recht(Recht::MitgliedAendern)
            ->modalDescription('Letzter Tag, an dem der Partner noch zur Gruppe gehört. Die bisherige Zugehörigkeit bleibt sichtbar.')
            ->schema([Gueltigkeitsfelder::letzterTag(), Gueltigkeitsfelder::anlass(beenden: true)])
            ->vorbelegen(fn (): array => ['ab' => $this->tag()])
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => app(Gruppen::class)->austragen(
                (int) $arguments['gruppe'], (int) $this->partner, (string) $data['ab'], $data['kommentar'] ?? null,
            )));
    }

    /** Freies Merkmal ab einem Datum setzen oder ändern (5.4.1). Argumente: definition, mitgliedschaft (optional) */
    public function merkmalSetzenAction(): Action
    {
        return Action::make('merkmalSetzen')->label('Setzen ab …')->icon('heroicon-o-pencil')->link()
            ->recht(Recht::MitgliedAendern)
            ->modalHeading(fn (array $arguments): string => $this->merkmal((int) $arguments['definition'])->bezeichnung.' setzen ab …')
            ->modalDescription('Ein bisheriger Wert bleibt bis zum Vortag gültig und im Verlauf sichtbar.')
            ->schema(fn (array $arguments): array => [Grid::make(2)->schema([
                Partnerformular::ab(),
                $this->merkmalsfeld($this->merkmal((int) $arguments['definition'])),
                // Schon eingetragener späterer Wert: fragen statt in eine Fehlermeldung laufen (8.12.2026)
                Gueltigkeitsfelder::folge(fn (string $ab): array => app(Merkmalswerte::class)
                    ->spaetere((int) $this->partner, $this->eigeneMitgliedschaft($arguments), (int) $arguments['definition'], $ab))->columnSpanFull(),
                Gueltigkeitsfelder::anlass(neu: $this->merkmalswert((int) $arguments['definition'], $this->eigeneMitgliedschaft($arguments)) === null)->columnSpanFull(),
            ])])
            ->vorbelegen(fn (array $arguments): array => ['ab' => $this->tag(), 'wert' => $this->merkmalswert((int) $arguments['definition'], $this->eigeneMitgliedschaft($arguments))])
            ->action(function (array $data, array $arguments): void {
                $werte = app(Merkmalswerte::class);
                $mitgliedschaft = $this->eigeneMitgliedschaft($arguments);
                $this->speichern(fn () => $mitgliedschaft === null
                    ? $werte->setzen((int) $this->partner, (int) $arguments['definition'], (string) $data['ab'], $data['wert'] ?? null, Gueltigkeitsfelder::folgeAus($data), $data['kommentar'] ?? null)
                    : $werte->setzenAnMitgliedschaft($mitgliedschaft, (int) $arguments['definition'], (string) $data['ab'], $data['wert'] ?? null, Gueltigkeitsfelder::folgeAus($data), $data['kommentar'] ?? null));
            });
    }

    /** Wert eines freien Merkmals ab einem Datum entfernen. Argumente: definition, mitgliedschaft (optional) */
    public function merkmalBeendenAction(): Action
    {
        return Action::make('merkmalBeenden')->label('Beenden …')->icon('heroicon-o-stop')->link()->color('danger')
            ->recht(Recht::MitgliedAendern)
            ->modalHeading(fn (array $arguments): string => $this->merkmal((int) $arguments['definition'])->bezeichnung.' beenden')
            ->schema([Gueltigkeitsfelder::letzterTag(), Gueltigkeitsfelder::anlass(beenden: true)])
            ->vorbelegen(fn (): array => ['ab' => $this->tag()])
            ->action(function (array $data, array $arguments): void {
                $werte = app(Merkmalswerte::class);
                $mitgliedschaft = $this->eigeneMitgliedschaft($arguments);
                $this->speichern(fn () => $mitgliedschaft === null
                    ? $werte->beenden((int) $this->partner, (int) $arguments['definition'], (string) $data['ab'], $data['kommentar'] ?? null)
                    : $werte->beendenAnMitgliedschaft($mitgliedschaft, (int) $arguments['definition'], (string) $data['ab'], $data['kommentar'] ?? null));
            });
    }

    /**
     * Mitgliedschaft aus den Argumenten, nur wenn sie zu diesem Partner gehört (sonst 404).
     *
     * @param  array<string, mixed>  $arguments
     */
    private function eigeneMitgliedschaft(array $arguments): ?int
    {
        if (blank($arguments['mitgliedschaft'] ?? null)) {
            return null;
        }
        $id = (int) $arguments['mitgliedschaft'];
        abort_unless(DB::table('mitgliedschaft')->where(['id' => $id, 'partner_id' => $this->partner])->exists(), 404);

        return $id;
    }

    private function merkmal(int $definitionId): \stdClass
    {
        $d = app(Merkmale::class)->am($definitionId, $this->tag());
        abort_if($d === null || ! Gate::allows((string) $d->recht_sehen), 404);

        return Merkmale::auspacken($d);
    }

    private function merkmalswert(int $definitionId, ?int $mitgliedschaftId = null): ?string
    {
        $werte = app(Merkmalswerte::class);
        $liste = $mitgliedschaftId === null
            ? $werte->fuerPartner((int) $this->partner, $this->anker()->typ, $this->tag())
            : $werte->fuerMitgliedschaft($mitgliedschaftId, $this->tag());
        foreach ($liste as $m) {
            if ((int) $m['definition']->id === $definitionId) {
                return $m['wert'];
            }
        }

        return null;
    }

    /** Eingabefeld passend zum Datentyp des Merkmals */
    private function merkmalsfeld(\stdClass $definition): DatePicker|Select|TextInput
    {
        return match (Datentyp::from((string) DB::table('merkmalsdefinition')->where('id', $definition->id)->value('datentyp'))) {
            Datentyp::Text => TextInput::make('wert')->label('Wert')->required()->maxLength(500),
            Datentyp::Zahl => TextInput::make('wert')->label('Wert (Zahl)')->required()->regex('/^-?\d+([.,]\d+)?$/'),
            Datentyp::Datum => DatePicker::make('wert')->label('Datum')->required(),
            Datentyp::JaNein => Select::make('wert')->label('Wert')->required()->options(['ja' => 'ja', 'nein' => 'nein']),
            Datentyp::Auswahl => Select::make('wert')->label('Wert')->required()
                ->options(array_combine($definition->auswahlwerte ?? [], $definition->auswahlwerte ?? [])),
        };
    }
}
