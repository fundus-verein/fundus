<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Beitraege\Beitragsvereinbarungen;
use App\Filament\Begruendungsfeld;
use App\Filament\Dialogbreite;
use App\Kommunikation\Anlaesse;
use App\Kommunikation\Anlassnachrichten;
use App\Mitglieder\Status;
use App\Partner\Zusammenfuehrung;
use App\Support\Anzeige;
use App\Zugang\Recht;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Dialog „Zusammenführen …“ für zwei Partner einer Zeile (Fachkonzept 6.4): beide Einträge nebeneinander, bleibender Eintrag,
 * Beitrag, Kontaktdaten, Mitteilung. Genutzt von den Dubletten und, bei Gruppen aus zwei Partnern, von den Listen „gleiche
 * E-Mail-Adresse“ und „gleiche IBAN“ der Stammdatenpflege (30.11.2026). Die Zeile ($record) braucht a, b, name_a,
 * name_b und gruende (Vorbelegung des Grunds).
 */
trait Zusammenfuehrungsdialog
{
    protected function zusammenfuehrenAktion(): Action
    {
        return Action::make('zusammenfuehren')->label('Zusammenführen …')->icon('heroicon-o-document-duplicate')->link()->recht(Recht::MitgliedAendern)
            ->modalWidth(Dialogbreite::NORMAL)
            ->schema(fn (array $record): array => [
                // Beide Einträge nebeneinander (26.11.2026): Eintritt, Beitrag und Mandat vor der Entscheidung sehen
                Html::make(fn (): string => $this->vergleich($record))->columnSpanFull(),
                Grid::make(2)->schema([
                    Radio::make('ziel')->label('Welcher Eintrag bleibt?')->required()->live()->options([$record['a'] => $record['name_a'], $record['b'] => $record['name_b']]),
                    Radio::make('beitrag')->label('Welcher Beitrag gilt danach?')->options(Zusammenfuehrung::BEITRAG)->required()
                        ->visible(fn (): bool => $this->beitragsauswahl($record))
                        ->erlaeuterung('Gilt ab dem Tag, ab dem der Beitrag des doppelten Eintrags entfällt (meist Beginn des laufenden Beitragsjahres). Ist der Beitrag dieses Jahres schon gestellt, fordert Fundus den Unterschied nach.'),
                ]),
                Html::make(fn (Get $get): string => $this->folgen($record, (int) $get('ziel')))->columnSpanFull(),
                Grid::make(2)->schema([
                    Toggle::make('kontakt')->label('Fehlende Kontaktdaten dort ergänzen'),
                    // Anlass „zusammenfuehrung“ (Vereinsparameter): aus, anbieten, vorschlagen oder automatisch
                    Checkbox::make('mitteilen')->label('Person benachrichtigen (in den Ausgang)')
                        ->visible(fn (): bool => app(Anlaesse::class)->haekchen('zusammenfuehrung'))
                        ->disabled(fn (): bool => self::mitteilungGrund() !== null)
                        ->erlaeuterung(fn (): string => self::mitteilungGrund() === null
                            ? 'Nennt Mitgliedsnummer, Eintritt, Beitrag und die gespeicherten Kontaktdaten zum Prüfen, nie Name oder Anschrift des anderen Eintrags. Geht erst nach der Freigabe im Ausgang hinaus.'
                            : 'Geht noch nicht: '.self::mitteilungGrund().'.'),
                ]),
                Begruendungsfeld::grund(),
            ])
            ->vorbelegen(fn (array $record): array => ['ziel' => $this->vorschlagZiel($record), 'beitrag' => 'summe', 'kontakt' => true, 'grund' => $record['gruende'],
                'mitteilen' => self::mitteilungGrund() === null && app(Anlaesse::class)->vorbelegt('zusammenfuehrung')])
            ->modalSubmitActionLabel('Zusammenführen')
            ->action(function (array $data, array $record): void {
                $ziel = (int) $data['ziel'];
                $anderer = $ziel === (int) $record['a'] ? (int) $record['b'] : (int) $record['a'];
                $hinweis = null;
                if ($this->regelnBeachten(function () use ($anderer, $ziel, $data, &$hinweis): void {
                    $hinweis = app(Zusammenfuehrung::class)->mitFolgen($anderer, $ziel, (string) $data['grund'], (bool) ($data['kontakt'] ?? false),
                        (string) ($data['beitrag'] ?? 'summe'), app(Anlaesse::class)->gewuenscht('zusammenfuehrung', ($data['mitteilen'] ?? false) === true))['hinweis'];
                })) {
                    Notification::make()->success()->title('Zusammengeführt')->send();
                    if ($hinweis !== null) {
                        Notification::make()->warning()->title($hinweis)->send();
                    }
                    $this->flushCachedTableRecords();
                }
            });
    }

    /**
     * Bleibt der Eintrag, der Mitglied ist; sind es beide oder keiner, der ältere. Nur der übernommene als Mitglied geht
     * nicht (Zusammenfuehrung::hindernisse).
     *
     * @param  array<string, mixed>  $record  Paar aus Dublettensuche::paare
     */
    private function vorschlagZiel(array $record): int
    {
        $heute = now()->toDateString();
        $dienst = app(Zusammenfuehrung::class);

        return $dienst->vergleich((int) $record['b'], $heute)['mitgliedschaft_id'] !== null && $dienst->vergleich((int) $record['a'], $heute)['mitgliedschaft_id'] === null
            ? (int) $record['b'] : (int) $record['a'];
    }

    /** @param  array<string, mixed>  $record  Paar aus Dublettensuche::paare */
    private function beitragsauswahl(array $record): bool
    {
        $heute = now()->toDateString();
        $dienst = app(Zusammenfuehrung::class);
        if (! $dienst->beitragWaehlbar($heute)) {
            return false;
        }
        $mit = fn (int $id): bool => array_filter($dienst->vergleich($id, $heute)['beitraege'], fn (array $b): bool => $b['betrag'] !== null) !== [];

        return $mit((int) $record['a']) && $mit((int) $record['b']);
    }

    /** @param  array<string, mixed>  $record  Paar aus Dublettensuche::paare */
    private function vergleich(array $record): string
    {
        $heute = now()->toDateString();
        $dienst = app(Zusammenfuehrung::class);
        $spalten = [];
        $tabelle = [];
        foreach ([(int) $record['a'] => (string) $record['name_a'], (int) $record['b'] => (string) $record['name_b']] as $id => $name) {
            $v = $dienst->vergleich((int) $id, $heute);
            $zeilen = [
                'Mitgliedschaft' => $v['nummer'] === null ? '–' : $v['nummer'].' ('.(Status::tryFrom((string) $v['status'])?->bezeichnung() ?? $v['status']).')',
                'Eintritt' => $v['eintritt'] === null ? '–' : CarbonImmutable::parse($v['eintritt'])->format('d.m.Y'),
                'Beitrag' => $v['beitraege'] === [] ? '–' : implode('<br>', array_map(fn (array $b): string => e($b['art']).': '.($b['betrag'] === null ? 'beitragsfrei' : e(Anzeige::euro($b['betrag'])))
                    .($b['zahlweise'] === null ? '' : ', '.e(Beitragsvereinbarungen::ZAHLWEISEN[$b['zahlweise']] ?? $b['zahlweise'])), $v['beitraege'])),
                'Mandat' => $v['mandat'] === null ? '–' : e($v['mandat']),
            ];
            $spalten[] = '<th style="text-align: left; padding: .25rem .5rem;">'.e($name).'</th>';
            foreach ($zeilen as $was => $wert) {
                $tabelle[$was][] = '<td style="padding: .25rem .5rem; vertical-align: top;">'.($was === 'Beitrag' || $was === 'Mandat' ? $wert : e($wert)).'</td>';
            }
        }
        $koerper = '';
        foreach ($tabelle as $was => $zellen) {
            $koerper .= '<tr style="border-top: 1px solid var(--gray-200);"><th style="text-align: left; padding: .25rem .5rem; font-weight: 500; opacity: .75;">'.e($was).'</th>'.implode('', $zellen).'</tr>';
        }

        return '<table style="width: 100%; border-collapse: collapse; font-size: .875rem;"><thead><tr><th></th>'.implode('', $spalten).'</tr></thead><tbody>'.$koerper.'</tbody></table>';
    }

    /**
     * Was das Zusammenführen in dieser Richtung auslöst, als Hinweis unter der Auswahl
     *
     * @param  array<string, mixed>  $record  Paar aus Dublettensuche::paare
     */
    private function folgen(array $record, int $ziel): string
    {
        if ($ziel === 0) {
            return '';
        }
        $heute = now()->toDateString();
        $dienst = app(Zusammenfuehrung::class);
        $uebernommen = $dienst->vergleich($ziel === (int) $record['a'] ? (int) $record['b'] : (int) $record['a'], $heute);
        $bleibt = $dienst->vergleich($ziel, $heute);
        if ($uebernommen['mitgliedschaft_id'] === null) {
            return '';
        }
        if ($bleibt['mitgliedschaft_id'] === null) {
            return '<div class="fu-dublette" role="status">Nur der andere Eintrag ist Mitglied. Bitte ihn als bleibenden Eintrag wählen.</div>';
        }
        $saetze = ['Die Mitgliedschaft '.e((string) $uebernommen['nummer']).' endet heute (Grund „Zusammenführung“, kein Austritt), mit ihren Beitragsvereinbarungen und Beitragsmandaten.'];
        if ($uebernommen['eintritt'] !== null && $bleibt['eintritt'] !== null && $uebernommen['eintritt'] < $bleibt['eintritt']) {
            $saetze[] = 'Der frühere Eintritt '.CarbonImmutable::parse($uebernommen['eintritt'])->format('d.m.Y').' gilt dann für die Mitgliedschaft '.e((string) $bleibt['nummer']).' (Korrektur, ohne neue Forderungen).';
        }
        if (! $dienst->beitragWaehlbar($heute)) {
            $saetze[] = 'Beim festen Beitragsmodell gilt weiter der Beitragssatz.';
        }

        return '<div class="fu-dublette" role="status">'.implode(' ', $saetze).'</div>';
    }

    private static function mitteilungGrund(): ?string
    {
        return app(Anlassnachrichten::class)->nichtMoeglich(Anlassnachrichten::ZUSAMMENFUEHRUNG);
    }
}
