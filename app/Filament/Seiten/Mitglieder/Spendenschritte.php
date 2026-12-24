<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Seiten\Spenden\Spendenliste;
use App\Kassenbuch\Betrag;
use App\Projekte\Projekte;
use App\Spenden\Dauerspenden;
use App\Spenden\Spenden;
use App\Spenden\Zuwendungsbestaetigungen;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

/**
 * Gruppe „Spenden“ in der Übersicht der Partneransicht (Abkürzung A7, 28.11.2026; Fachkonzept 9.1, 9.2): Summe je Jahr,
 * die letzten Spenden und die Zuwendungsbestätigungen der Person, dazu „Spende erfassen“, „Bestätigung ausstellen“ und
 * „Danken“ in der Gruppenzeile. Bisher ging das nur über den Bereich Spenden, wo man die Person erst wieder suchen muss.
 *
 * Sehen wie die Spendenliste mit „Kassenbuch einzeln sehen“ (Einzelbeträge einer Person), die Knöpfe mit
 * „Kassenbuch buchen“; ohne das Recht ausgegraut (UI-Leitbild). Die Arbeit tun dieselben Dienste wie in der Spendenliste.
 */
trait Spendenschritte
{
    /** So viele Spenden stehen in der Übersicht; alle übrigen in Spenden › Spenden */
    public const int SPENDEN_ZEILEN = 5;

    /**
     * Daten der Gruppe; null ohne das Recht, Einzelbeträge zu sehen (dann keine Gruppe und keine Abfrage).
     *
     * @return array{jahre: array<string, array{summe: string, anzahl: int}>, spenden: list<\stdClass>, anzahl: int, bestaetigungen: list<\stdClass>, ohneDank: ?int}|null
     */
    protected function spendenDaten(): ?array
    {
        if (! Spendenliste::canAccess()) {
            return null;
        }
        $spenden = app(Spenden::class)->liste((int) $this->partner);
        $jahre = [];
        foreach ($spenden as $s) {
            if ($s->storniert_am !== null) {
                continue;
            }
            $jahr = substr((string) $s->datum, 0, 4);
            $jahre[$jahr] ??= ['summe' => '0.00', 'anzahl' => 0];
            $jahre[$jahr]['summe'] = Betrag::euro(Betrag::cent($jahre[$jahr]['summe']) + Betrag::cent((string) $s->betrag));
            $jahre[$jahr]['anzahl']++;
        }
        // Gedankt wird je Person mit einem Schreiben; Anlass ist die neueste Spende ohne Dank
        $ohneDank = collect($spenden)->first(fn (\stdClass $s): bool => $s->storniert_am === null && ! $s->gedankt);

        return [
            'jahre' => $jahre,
            'spenden' => array_slice($spenden, 0, self::SPENDEN_ZEILEN),
            'anzahl' => count($spenden),
            'bestaetigungen' => app(Zuwendungsbestaetigungen::class)->liste((int) $this->partner),
            'ohneDank' => $ohneDank === null ? null : (int) $ohneDank->id,
        ];
    }

    /** Geldspende aus einer Einnahme im Kassenbuch, Spender ist diese Person (wie Spenden › „Geldspende erfassen“) */
    public function spendeErfassenAction(): Action
    {
        return Action::make('spendeErfassen')->label('Spende erfassen')->icon('heroicon-o-plus')->color('gray')->size('sm')
            ->visible(fn (): bool => Spendenliste::canAccess())
            ->recht(Recht::KassenbuchBuchen)
            ->modalHeading('Geldspende erfassen')
            ->modalDescription('Aus einer Einnahme im Kassenbuch; Spender ist diese Person. Sachspenden und Aufwandsspenden unter Spenden › Spenden › Weitere.')
            ->schema([
                Select::make('zeile')->label('Einnahme im Kassenbuch')->required()->searchable()
                    ->options(fn (): array => app(Spenden::class)->buchungszeilen())
                    ->getSearchResultsUsing(fn (string $search): array => app(Spenden::class)->buchungszeilen($search))
                    ->getOptionLabelUsing(fn (mixed $value): string => app(Spenden::class)->buchungszeilen()[(int) $value] ?? 'Buchungszeile '.$value),
                Select::make('projekt')->label('Zweckbindung (Projekt)')->searchable()->options(fn (): array => app(Projekte::class)->auswahl()),
                // Nur die Dauerspenden dieser Person; eine fremde lehnt der Dienst ohnehin ab
                Select::make('vereinbarung')->label('Rate einer Dauerspende')
                    ->visible(fn (): bool => $this->dauerspenden() !== [])
                    ->options(fn (): array => $this->dauerspenden()),
            ])
            ->action(fn (array $data) => $this->speichern(fn () => app(Spenden::class)->ausBuchung((int) $data['zeile'], (int) $this->partner,
                filled($data['projekt'] ?? null) ? (int) $data['projekt'] : null, filled($data['vereinbarung'] ?? null) ? (int) $data['vereinbarung'] : null)));
    }

    /** Sammelbestätigung eines Kalenderjahres für diese Person (wie Zuwendungsbestätigungen › „Sammelbestätigung“) */
    public function bestaetigungAusstellenAction(): Action
    {
        return Action::make('bestaetigungAusstellen')->label('Bestätigung ausstellen')->icon('heroicon-o-document-check')->color('gray')->size('sm')
            ->visible(fn (): bool => Spendenliste::canAccess())
            ->recht(Recht::KassenbuchBuchen, hindernis: fn (): ?string => app(Zuwendungsbestaetigungen::class)->gesperrt(now()->toDateString()))
            ->modalHeading('Sammelbestätigung ausstellen')
            ->modalDescription('Für alle noch nicht bestätigten Geldzuwendungen eines abgeschlossenen Kalenderjahres. Einzelbestätigungen und Sachspenden über Spenden › Spenden › „Bestätigen“.')
            ->schema([
                TextInput::make('jahr')->label('Kalenderjahr')->integer()->required(),
                Textarea::make('entscheidung')->label('Bei abweichendem Kontoinhaber: warum an diese Person')->rows(2),
            ])
            ->vorbelegen(fn (): array => ['jahr' => (int) now()->format('Y') - 1])
            ->action(fn (array $data) => $this->speichern(fn () => app(Zuwendungsbestaetigungen::class)->sammeln((int) $this->partner, (int) $data['jahr'], $data['entscheidung'] ?? null), 'Ausgestellt'));
    }

    /** Dank nach der Vorlage „Spendendank“ in den Ausgang; nur, solange einer Spende der Dank fehlt */
    public function spendeDankenAction(): Action
    {
        return Action::make('spendeDanken')->label('Danken')->modalSubmitActionLabel('Dank in den Ausgang legen')->icon('heroicon-o-heart')->color('gray')->size('sm')
            ->visible(fn (): bool => Spendenliste::canAccess() && ($this->spendenDaten()['ohneDank'] ?? null) !== null)
            ->recht(Recht::KassenbuchBuchen)
            ->requiresConfirmation()->modalHeading('Für die Spende danken')
            ->modalDescription('Legt den Dank nach der Vorlage „Spendendank“ in den Ausgang. Er geht erst nach der Freigabe hinaus.')
            ->action(function (): void {
                $spende = $this->spendenDaten()['ohneDank'] ?? null;
                if ($spende !== null) {
                    $this->speichern(fn () => app(Spenden::class)->danken($spende), 'Dank im Ausgang');
                }
            });
    }

    /** @return array<int, string> laufende Dauerspenden dieser Person */
    private function dauerspenden(): array
    {
        return collect(app(Dauerspenden::class)->liste(now()->toDateString()))
            ->filter(fn (\stdClass $v): bool => (int) $v->partner_id === (int) $this->partner)
            ->mapWithKeys(fn (\stdClass $v): array => [(int) $v->id => Anzeige::euro($v->betrag).' '.Dauerspenden::RHYTHMEN[$v->rhythmus]])->all();
    }
}
