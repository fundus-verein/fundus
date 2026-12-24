<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Filament\Dialogbreite;
use App\Filament\Zwischenablage;
use App\Kassenbuch\Nacherfassung;
use App\Kassenbuch\Nacherfassungsergebnis;
use App\Kassenbuch\Tabellenformat\Einlesepruefung;
use App\Kassenbuch\Tabellenformat\GeleseneTabelle;
use App\Kassenbuch\Tabellenformat\KassenbuchTabelleLesen;
use App\Kassenbuch\Tabellenformat\Pruefprotokoll;
use App\Kassenbuch\Tabellenformat\TabelleUngueltig;
use App\Kassenbuch\Tabellenformat\Zuordnungen;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Dialog „Excel nacherfassen“ im Kassenbuch (Fachkonzept 10.8 Schritt 3, E-19): die ausgefüllte
 * Excel-Vorlage der Übergangszeit hochladen, Prüfprotokoll und Probelauf ansehen, buchen.
 * Dieselbe Datei darf wieder hochgeladen werden; schon nacherfasste Belege werden übersprungen.
 *
 * Unbekannte Werte (umbenanntes Konto, frei eingetippte Kategorie …) bekommen im Dialog je eine
 * Auswahl „alt → neu“ (Fachkonzept 18.3). Die Vorschau rechnet mit der Auswahl, ohne sie zu
 * speichern; gespeichert wird sie mit „Buchen“ und gilt dann für jedes weitere Einlesen.
 */
final class Nacherfassungsdialog
{
    /** Mehr Klärungszeilen zeigt die Vorschau nicht; die Zahl darüber nennt alle. */
    private const int HOECHSTENS_ZEILEN = 12;

    private const array ARTEN = ['geldkonto' => 'Geldkonto', 'kategorie' => 'Kategorie', 'aufteilungsschluessel' => 'Aufteilungsschlüssel', 'sphaere' => 'Sphäre'];

    /**
     * Gelesene Tabelle und Prüfprotokoll ohne Auswahl, je Datei einmal pro Anfrage: Felder und
     * Vorschau brauchen beide das Protokoll.
     *
     * @var array<string, array{0: GeleseneTabelle, 1: Pruefprotokoll}>
     */
    private static array $gelesen = [];

    public static function aktion(): Action
    {
        $buchen = Recht::KassenbuchBuchen;

        return Action::make('nacherfassen')->label('Excel nacherfassen')->icon('heroicon-o-table-cells')->color('gray')
            ->recht($buchen)
            ->modalWidth(Dialogbreite::BREIT)->modalSubmitActionLabel('Buchen')
            ->modalDescription('Excel-Kassenbuch der Übergangszeit im Kassenbuch-Tabellenformat. Zeilen zu Bankkonten gehen an die eingelesenen '
                .'Kontoumsätze (vorher Kontoauszüge einlesen), Barkasse und Konten ohne Auszug werden als Umsatz erfasst. Je Belegnummer '
                .'entsteht eine Buchung, die sich die Nummer merkt; die Belege verknüpfst du später. Schon nacherfasste Belege werden übersprungen.')
            ->schema([
                Zwischenablage::feld()->label('Kassenbuch-Tabelle')->required()->live()
                    ->acceptedFileTypes([
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'application/vnd.oasis.opendocument.spreadsheet',
                    ])
                    ->erlaeuterung('XLSX oder ODS, so wie Fundus die Vorlage exportiert hat.'),
                Grid::make(3)->schema(fn (Get $get): array => self::zuordnungsfelder($get('datei'))),
                Html::make(fn (Get $get): string => self::vorschau($get('datei'), $get('zuordnung'))),
            ])
            ->action(fn (array $data) => Zwischenablage::mitDatei($data,
                fn (string $pfad, string $name) => self::buchen($pfad, $name, $data['zuordnung'] ?? [])));
    }

    /**
     * Je unbekanntem Wert eine Auswahl. Der Feldname nimmt die Stelle in der Liste, nicht den
     * Wert selbst: Punkte und Leerzeichen im alten Wert würden den Formularpfad zerlegen.
     *
     * @return list<Select>
     */
    private static function zuordnungsfelder(mixed $datei): array
    {
        $pfad = self::pfad($datei);
        if ($pfad === null) {
            return [];
        }
        try {
            [, $protokoll] = self::lesen($pfad);
            $jahr = self::jahr($protokoll->geschaeftsjahr);
        } catch (TabelleUngueltig|\DomainException|\InvalidArgumentException) {
            return [];
        }
        $felder = [];
        foreach ($protokoll->unbekannt as $art => $werte) {
            $ziele = app(Zuordnungen::class)->ziele($art, $jahr->beginn, $jahr->ende);
            foreach ($werte as $i => $wert) {
                $felder[] = Select::make("zuordnung.{$art}.{$i}")->label((self::ARTEN[$art] ?? $art).' „'.$wert.'“ ist jetzt …')
                    ->options($ziele)->live()->placeholder('noch offen');
            }
        }

        return $felder;
    }

    /** @param  mixed  $zuordnung  Auswahl aus dem Formular: Art => Stelle => Ziel */
    private static function vorschau(mixed $datei, mixed $zuordnung): string
    {
        $hochgeladen = self::hochgeladen($datei);
        $pfad = self::pfad($datei);
        if ($hochgeladen === null || $pfad === null) {
            return '';
        }
        // Mit der Auswahl rechnen, aber nichts davon behalten: alles in einer Transaktion, die
        // am Ende zurückgenommen wird (die Nacherfassung selbst ist ohnehin nur ein Probelauf).
        DB::beginTransaction();
        try {
            [$tabelle, $ohne] = self::lesen($pfad);
            self::zuordnen($ohne, $zuordnung);
            $protokoll = app(Einlesepruefung::class)->pruefen($tabelle);
            $ergebnis = app(Nacherfassung::class)->probelauf($protokoll, $hochgeladen->getClientOriginalName());
        } catch (TabelleUngueltig|\DomainException|\InvalidArgumentException $e) {
            return Auszugsvorschau::meldung($e->getMessage());
        } finally {
            DB::rollBack();
        }

        return self::html($protokoll, $ergebnis);
    }

    /** @param  mixed  $zuordnung  Art => Stelle => Ziel */
    private static function buchen(string $pfad, string $name, mixed $zuordnung): void
    {
        try {
            $ergebnis = DB::transaction(function () use ($pfad, $name, $zuordnung): Nacherfassungsergebnis {
                [$tabelle, $ohne] = self::lesen($pfad);
                self::zuordnen($ohne, $zuordnung);

                return app(Nacherfassung::class)->buchen(app(Einlesepruefung::class)->pruefen($tabelle), $name);
            });
        } catch (TabelleUngueltig|\DomainException|\InvalidArgumentException $e) {
            Notification::make()->danger()->title('Nicht möglich')->body($e->getMessage())->send();

            return;
        }
        Notification::make()->success()
            ->title($ergebnis->gebucht === 1 ? '1 Beleg nacherfasst' : $ergebnis->gebucht.' Belege nacherfasst')
            ->body(implode(' ', array_filter([
                $ergebnis->schonNacherfasst === [] ? null : count($ergebnis->schonNacherfasst).' schon vorhanden.',
                $ergebnis->klaerung === [] ? null : count($ergebnis->klaerung).' zur Klärung, nicht gebucht.',
            ])) ?: null)
            ->send();
    }

    /** Die gewählten Zuordnungen speichern (in der Vorschau innerhalb der zurückgenommenen Transaktion). */
    private static function zuordnen(Pruefprotokoll $ohne, mixed $zuordnung): void
    {
        if (! is_array($zuordnung)) {
            return;
        }
        foreach ($ohne->unbekannt as $art => $werte) {
            foreach ($werte as $i => $wert) {
                $ziel = $zuordnung[$art][$i] ?? null;
                if ($ziel !== null && $ziel !== '') {
                    app(Zuordnungen::class)->festlegenAuf($art, $wert, is_numeric($ziel) ? (int) $ziel : (string) $ziel);
                }
            }
        }
    }

    /** @return array{0: GeleseneTabelle, 1: Pruefprotokoll} */
    private static function lesen(string $pfad): array
    {
        $schluessel = $pfad.'@'.(int) @filemtime($pfad);
        if (! isset(self::$gelesen[$schluessel])) {
            $tabelle = app(KassenbuchTabelleLesen::class)->lesen($pfad);
            self::$gelesen[$schluessel] = [$tabelle, app(Einlesepruefung::class)->pruefen($tabelle)];
        }

        return self::$gelesen[$schluessel];
    }

    private static function jahr(string $bezeichnung): \stdClass
    {
        return DB::selectOne('select lower(zeitraum)::text as beginn, upper(zeitraum)::text as ende from geschaeftsjahr where bezeichnung = ?', [$bezeichnung])
            ?? throw new \DomainException("Geschäftsjahr „{$bezeichnung}“ ist in Fundus nicht angelegt.");
    }

    private static function hochgeladen(mixed $datei): ?TemporaryUploadedFile
    {
        $hochgeladen = collect(is_array($datei) ? $datei : [$datei])->first(fn (mixed $d): bool => $d instanceof TemporaryUploadedFile);

        return $hochgeladen instanceof TemporaryUploadedFile ? $hochgeladen : null;
    }

    private static function pfad(mixed $datei): ?string
    {
        $pfad = self::hochgeladen($datei)?->getRealPath();

        return is_string($pfad) && $pfad !== '' ? $pfad : null;
    }

    private static function html(Pruefprotokoll $p, Nacherfassungsergebnis $e): string
    {
        $anzahl = $p->anzahl();
        $html = '<div style="font-size: 0.875rem;">'
            .'<div style="font-weight: 600;">Kassenbuch '.e($p->geschaeftsjahr).': <span style="color: var(--success-600);">'.$e->gebucht.' Belege würden gebucht</span>'
            .' · '.count($e->schonNacherfasst).' schon nacherfasst · '.count($e->klaerung).' zur Klärung</div>'
            .'<div style="color: var(--gray-500);">Zeilen: '.$anzahl['bereit'].' bereit, '.$anzahl['klaerung'].' zur Klärung, '.$anzahl['fehler'].' fehlerhaft. '
            .'Kontoumsätze aus Auszügen ohne passende Zeile danach: '.$e->offeneUmsaetze.'.</div>';

        foreach ($p->unbekannt as $art => $werte) {
            $html .= Auszugsvorschau::meldung((self::ARTEN[$art] ?? $art).' unbekannt: '.implode(', ', $werte).'. Oben „ist jetzt …“ wählen (wird mit „Buchen“ gespeichert) oder die Tabelle korrigieren.');
        }
        if ($p->fehlendeBelegnummern !== []) {
            $html .= Auszugsvorschau::meldung('Fehlende Belegnummern: '.implode(', ', array_slice($p->fehlendeBelegnummern, 0, 20)), false);
        }
        if ($e->klaerung !== []) {
            $zeilen = array_map(fn (array $k): string => '<tr><td style="white-space: nowrap; padding-right: 0.5rem;">'.e($k['beleg']).'</td>'
                .'<td style="white-space: nowrap; padding-right: 0.5rem;">'.e(implode(', ', $k['zeilen'])).'</td><td>'.e(self::kurz($k['meldung'], $p, $k['zeilen'])).'</td></tr>',
                array_slice($e->klaerung, 0, self::HOECHSTENS_ZEILEN));
            $html .= '<table style="width: 100%; font-size: 0.8125rem; margin-top: 0.5rem;"><thead><tr style="text-align: left; color: var(--gray-500);">'
                .'<th style="padding-right: 0.5rem;">Beleg</th><th style="padding-right: 0.5rem;">Zeile</th><th>Klärung</th></tr></thead>'
                .'<tbody>'.implode('', $zeilen).'</tbody></table>';
            if (count($e->klaerung) > self::HOECHSTENS_ZEILEN) {
                $html .= Auszugsvorschau::meldung('… und '.(count($e->klaerung) - self::HOECHSTENS_ZEILEN).' weitere.', false);
            }
        }

        return $html.'</div>';
    }

    /**
     * Bei „noch nicht bereit“ gleich die Meldungen aus dem Prüfprotokoll dazu.
     *
     * @param  list<int>  $nummern
     */
    private static function kurz(string $meldung, Pruefprotokoll $p, array $nummern): string
    {
        if (! str_contains($meldung, 'noch nicht bereit')) {
            return $meldung;
        }
        $gruende = [];
        foreach ($p->zeilen as $z) {
            if (in_array($z['zeile'], $nummern, true) && $z['status'] !== 'bereit') {
                $gruende = [...$gruende, ...$z['meldungen']];
            }
        }

        return implode('; ', array_unique($gruende));
    }
}
