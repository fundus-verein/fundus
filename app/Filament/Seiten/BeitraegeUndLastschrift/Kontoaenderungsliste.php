<?php

declare(strict_types=1);

namespace App\Filament\Seiten\BeitraegeUndLastschrift;

use App\Filament\Begruendungsfeld;
use App\Filament\Bereiche\BeitraegeUndLastschrift;
use App\Filament\Concerns\ZeigtZaehler;
use App\Filament\Dialogbreite;
use App\Filament\Listenseite;
use App\Filament\Rechtehinweis;
use App\Filament\Tabelle\Blaettern;
use App\Filament\Tabelle\Spalte;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Kontoaenderungen;
use App\Protokoll\Erfassung;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;

/**
 * Reiter „Kontoänderungen“ im Bereich Beiträge & Lastschrift (Fachkonzept 15.2, 8.2): neue Bankverbindungen,
 * die Mitglieder im Portal mit einem neuen Online-Mandat beantragt haben und die der Verein vor der Übernahme
 * prüfen will (Vereinsparameter freigabe.portal_bankverbindung), dazu Mandate aus Online-Mitgliedsanträgen, die jemand
 * ohne Recht auf Bankdaten übernommen hat (Audit 22.12.2026, N2). Übernehmen legt Bankverbindung und Mandat an,
 * stellt die Beitragsvereinbarungen um und beendet das alte Mandat; Ablehnen verlangt einen Grund, das Mitglied
 * erfährt ihn. Die Regeln stehen in App\Lastschrift\Kontoaenderungen.
 */
final class Kontoaenderungsliste extends Listenseite
{
    use Blaettern;
    use ZeigtZaehler;

    protected static ?string $cluster = BeitraegeUndLastschrift::class;

    protected static ?string $navigationLabel = 'Kontoänderungen';

    protected static ?string $title = 'Neue Bankverbindungen mit Online-Mandat';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'kontoaenderungen';

    /** Erledigte Anträge mit Ergebnis und Ablehnungsgrund statt der offenen (Abgleich „Daten ohne Anzeige“) */
    #[Url]
    public bool $erledigte = false;

    protected static array $rechte = [Recht::BankverbindungMitgliedAendern];

    public function table(Table $table): Table
    {
        $recht = Recht::BankverbindungMitgliedAendern;

        return $this->mitSpaltenfiltern($table
            ->records(fn (): Collection => collect(app(Kontoaenderungen::class)->liste($this->erledigte))->mapWithKeys(fn (array $e): array => [(string) $e['id'] => $e]))
            ->columns([
                TextColumn::make('eingegangen_am')->label('Eingang')
                    ->formatStateUsing(fn (string $state): string => date('d.m.Y H:i', (int) strtotime($state))),
                Spalte::partner('name', 'Mitglied'),
                TextColumn::make('weg')->label('Kam über'),
                Spalte::datum('gilt_ab', 'Gilt ab'),
                Spalte::status('status', 'Ergebnis', ['uebernommen' => 'übernommen', 'abgelehnt' => 'abgelehnt'], ['uebernommen' => 'success', 'abgelehnt' => 'danger'])
                    ->visible(fn (): bool => $this->erledigte)
                    ->erlaeuterung(fn (array $record): ?string => Erfassung::vermerk(
                        $record['status'] === 'abgelehnt' ? 'Abgelehnt' : 'Übernommen', $record['erledigt_von'], $record['erledigt_am'], $record['abgelehnt_grund'])),
            ])
            ->recordActions([
                $this->mitBlaettern(Action::make('ansehen')->label('Angaben ansehen')->icon('heroicon-o-eye')->iconButton()
                    ->recht(Recht::BankdatenSehen, sonst: 'Kontoinhaber, IBAN und Wortlaut des Mandats')
                    ->modalWidth(Dialogbreite::SCHMAL)->modalSubmitAction(false)->modalCancelActionLabel('Schließen')
                    ->modalContent(fn (array $record): HtmlString => self::angabenAnzeige((int) $record['id']))),
                Action::make('dokument')->label('Mandat-Dokument herunterladen (XML)')->icon('heroicon-o-arrow-down-tray')->iconButton()
                    ->disabled(Rechtehinweis::fehlt(Recht::BankdatenSehen))
                    ->url(fn (array $record): ?string => $record['version_id'] === null ? null : route('filament.verwaltung.dokument.herunterladen', ['version' => $record['version_id']])),
                Action::make('uebernehmen')->visible(fn (array $record): bool => $record['status'] === 'offen')->label('Übernehmen')->icon('heroicon-o-check')->iconButton()->color('success')
                    ->recht($recht, sonst: 'Bankverbindung und Mandat anlegen; ein bisheriges Mandat endet')
                    ->requiresConfirmation()
                    ->modalContent(fn (array $record): ?HtmlString => Gate::allows(Recht::BankdatenSehen->value) ? self::angabenAnzeige((int) $record['id']) : null)
                    ->modalDescription(fn (array $record): string => self::ausAntrag($record)
                        ? 'Fundus legt Bankverbindung und Mandat mit den Angaben aus dem Mitgliedsantrag an. Beitragsvereinbarungen ohne Mandat, auch solche mit Überweisung oder Barzahlung, stehen danach auf Lastschrift mit diesem Mandat.'
                        : 'Fundus legt Bankverbindung und Mandat an, stellt die Beitragsvereinbarungen um, die das alte Mandat nutzten, und beendet das alte Mandat und die alte Bankverbindung zum Stichtag. Kam der Antrag über den Code im Brief, stellt Fundus die selbst gezahlten Beiträge auf Lastschrift um. Das Mitglied bekommt eine Bestätigung.')
                    ->action(function (array $record): void {
                        $this->speichern(fn () => app(Kontoaenderungen::class)->uebernehmen((int) $record['id'], (int) Auth::id()), 'Übernommen');
                    }),
                Action::make('ablehnen')->visible(fn (array $record): bool => $record['status'] === 'offen')->label('Ablehnen')->icon('heroicon-o-x-mark')->iconButton()->color('danger')
                    ->recht($recht, sonst: 'Mit Grund ablehnen; die bisherige Bankverbindung gilt weiter')
                    ->schema(fn (array $record): array => [
                        Begruendungsfeld::grund(self::ausAntrag($record)
                            ? 'Der Grund steht im Änderungsprotokoll. Das Mitglied bekommt keine Nachricht; bitte kläre mit ihm, wie es zahlt. Das Mandat-Dokument bleibt erhalten; die Kopie der Angaben in dieser Liste wird gelöscht.'
                            : 'Das Mitglied bekommt den Grund per E-Mail. Er steht auch im Änderungsprotokoll. Das Mandat-Dokument bleibt erhalten; die Kopie der Angaben in dieser Liste wird gelöscht.'),
                    ])
                    ->modalSubmitActionLabel('Ablehnen')
                    ->action(function (array $data, array $record): void {
                        $this->speichern(fn () => app(Kontoaenderungen::class)->ablehnen((int) $record['id'], (string) $data['grund'], (int) Auth::id()), 'Abgelehnt');
                    }),
            ])
            ->headerActions([
                Action::make('ansicht')->label(fn (): string => $this->erledigte ? 'Offene zeigen' : 'Erledigte zeigen')
                    ->icon('heroicon-o-funnel')->color('gray')
                    ->action(function (): void {
                        $this->erledigte = ! $this->erledigte;
                        $this->flushCachedTableRecords();
                    }),
            ])
            ->emptyStateHeading(fn (): string => $this->erledigte ? 'Keine erledigten Anträge' : 'Keine offenen Anträge')
            ->emptyStateDescription('Hier erscheinen neue Bankverbindungen, die Mitglieder im Portal beantragt haben, wenn der Verein sie vor der Übernahme prüfen will, und Lastschriftmandate aus Online-Mitgliedsanträgen, die noch anzulegen sind.'));
    }

    /** @param  array<string, mixed>  $record */
    private static function ausAntrag(array $record): bool
    {
        return $record['weg'] === 'Online-Antrag';
    }

    private static function angabenAnzeige(int $id): HtmlString
    {
        $a = app(Kontoaenderungen::class)->angaben($id);
        if ($a === null) {
            return new HtmlString('<p class="text-sm">Dieser Antrag ist schon erledigt.</p>');
        }
        $zeilen = [
            'Kontoinhaber, falls abweichend' => $a['kontoinhaber'] !== '' ? $a['kontoinhaber'] : '– (das Mitglied selbst)',
            'IBAN' => Bankverbindungen::ibanAnzeigen($a['iban']),
            'BIC' => $a['bic'] !== '' ? $a['bic'] : '–',
            'Gläubiger-ID' => $a['glaeubiger_id'],
            'Fassung' => $a['mandatstext_fassung'],
        ];
        $html = '<dl class="grid grid-cols-[12rem_1fr] gap-x-3 gap-y-1 text-sm">';
        foreach ($zeilen as $name => $wert) {
            $html .= '<dt class="font-medium">'.e($name).'</dt><dd>'.e($wert).'</dd>';
        }

        return new HtmlString($html.'</dl><p class="mt-3 text-sm font-medium">Wortlaut, den das Mitglied bestätigt hat</p><div class="mt-1 rounded border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm whitespace-pre-line">'.e($a['mandatstext']).'</div>');
    }
}
