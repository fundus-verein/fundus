<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Filament\Begruendungsfeld;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\PdfKontoauszuege;
use App\Support\Anzeige;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;

/**
 * Die Angaben eines PDF-Kontoauszugs zum Prüfen (Fachkonzept 10.7): dieselben Felder nach dem Hochladen unter
 * Kontoumsätze und beim Einordnen unter Dokumente. Vorbelegt mit dem, was Fundus im PDF erkannt hat; gespeichert wird
 * erst, was ein Mensch daneben in der Vorschau geprüft hat, denn ein Kontoauszug ist danach unveränderlich.
 */
final class Auszugsfelder
{
    /** @return list<Component|Field> */
    public static function felder(): array
    {
        $abgleich = fn (Get $get): bool => (bool) $get('auszug_abgleich');

        return [
            Hidden::make('auszug_hinweis'),
            Text::make(fn (Get $get): string => (string) $get('auszug_hinweis'))->color('warning')->columnSpanFull()
                ->visible(fn (Get $get): bool => filled($get('auszug_hinweis'))),
            Select::make('auszug_konto')->label('Konto')->options(self::konten(...))->required()->live()->columnSpanFull(),
            Grid::make(4)->columnSpanFull()->schema([
                TextInput::make('auszug_nummer')->label('Auszug Nr.')->required()->integer()->minValue(1)->maxValue(9999),
                TextInput::make('auszug_jahr')->label('Jahr')->required()->integer()->minValue(2000)->maxValue(2100)
                    ->erlaeuterung('Das Jahr zur Auszugsnummer, wie es auf dem Auszug steht, z. B. 2027 bei „3/2027“.'),
                DatePicker::make('auszug_von')->label('Von')->required()->maxDate(now()),
                DatePicker::make('auszug_bis')->label('Bis')->required()->live()->maxDate(now())
                    ->erlaeuterung('Der Auszug zeigt danach alle Kontoumsätze dieses Zeitraums.'),
            ]),
            Kassenbuchformular::betragFeld('auszug_endsaldo', 'Endsaldo')->live(onBlur: true),
            Toggle::make('auszug_abgleich')->label('Als Kontoabgleich erfassen')->live()->inline(false)
                ->erlaeuterung('Vergleicht den Endsaldo mit dem Bestand in Fundus am letzten Tag des Auszugs. Sind die Umsätze des '
                    .'Zeitraums noch nicht eingelesen, den Haken herausnehmen und den Abgleich später unter Kontoabgleich erfassen.'),
            Html::make(fn (Get $get): string => self::vergleich($get))->columnSpanFull()->visible($abgleich),
            Begruendungsfeld::kommentar(name: 'auszug_erklaerung', label: 'Erklärung der Differenz')->columnSpanFull()
                ->visible(fn (Get $get): bool => $abgleich($get) && (self::differenz($get) ?? 0) !== 0)
                ->required(fn (Get $get): bool => $abgleich($get) && (self::differenz($get) ?? 0) !== 0),
        ];
    }

    /**
     * Vorbelegung aus dem PDF. Was nicht sicher erkannt ist, bleibt leer und steht im Hinweis.
     *
     * @return array<string, mixed>
     */
    public static function werte(int $dokumentId): array
    {
        $a = app(PdfKontoauszuege::class)->angaben($dokumentId);
        $konto = $a->iban === null ? null : PdfKontoauszuege::konto($a->iban, $a->bis);
        $fehlt = array_keys(array_filter([
            'Konto' => $a->iban === null, 'Auszugsnummer' => $a->nummer === null, 'Jahr' => $a->jahr === null,
            'Beginn' => $a->von === null, 'Ende' => $a->bis === null, 'Endsaldo' => $a->endsaldo === null,
        ]));

        return [
            'auszug_hinweis' => match (true) {
                $a->iban !== null && $konto === null => "Zur IBAN {$a->iban} gibt es kein Geldkonto. Bitte zuerst die IBAN beim Geldkonto eintragen.",
                count($fehlt) === 6 => 'Im PDF ist kein lesbarer Text. Bitte die Angaben vom Auszug abschreiben.',
                $fehlt !== [] => 'Nicht sicher erkannt: '.implode(', ', $fehlt).'. Bitte vom Auszug abschreiben.',
                default => null,
            },
            'auszug_konto' => $konto['id'] ?? null,
            'auszug_nummer' => $a->nummer,
            'auszug_jahr' => $a->jahr,
            'auszug_von' => $a->von,
            'auszug_bis' => $a->bis,
            'auszug_endsaldo' => $a->endsaldo === null ? null : number_format((float) $a->endsaldo, 2, ',', '.'),
            // Schon ein Abgleich an dem Tag (etwa von Hand): kein zweiter, außer jemand will ihn
            'auszug_abgleich' => $konto === null || $a->bis === null
                || ! DB::table('kontoabgleich')->where('geldkonto_id', $konto['id'])->where('stichtag', $a->bis)->exists(),
        ];
    }

    /**
     * Die Formularwerte für PdfKontoauszuege::speichern().
     *
     * @param  array<string, mixed>  $data
     * @return array{geldkontoId: int, nummer: string, jahr: int, von: string, bis: string, endsaldo: string, abgleich: bool, erklaerung: ?string}
     */
    public static function angaben(array $data): array
    {
        return [
            'geldkontoId' => (int) $data['auszug_konto'],
            'nummer' => (string) $data['auszug_nummer'],
            'jahr' => (int) $data['auszug_jahr'],
            'von' => (string) $data['auszug_von'],
            'bis' => (string) $data['auszug_bis'],
            'endsaldo' => Kassenbuchformular::betragLesen($data['auszug_endsaldo']),
            'abgleich' => (bool) ($data['auszug_abgleich'] ?? false),
            'erklaerung' => ($data['auszug_erklaerung'] ?? null) ?: null,
        ];
    }

    /**
     * Rückmeldung nach dem Speichern, mit Hinweis auf Auszüge, die dazwischen fehlen.
     *
     * @param  array{geldkontoId: int, nummer: string, jahr: int, abgleich: bool, ...}  $angaben
     */
    public static function melden(array $angaben): void
    {
        Notification::make()->success()->title('Kontoauszug Nr. '.$angaben['nummer'].'/'.$angaben['jahr'].' erfasst')
            ->body($angaben['abgleich'] ? 'Der Endsaldo ist als Kontoabgleich gespeichert.' : null)->send();
        $fehlend = PdfKontoauszuege::fehlendeNummern($angaben['geldkontoId'], $angaben['jahr']);
        if ($fehlend !== []) {
            Notification::make()->warning()->persistent()
                ->title(count($fehlend) === 1 ? 'Ein Kontoauszug fehlt dazwischen' : count($fehlend).' Kontoauszüge fehlen dazwischen')
                ->body('Noch nicht erfasst: Nr. '.implode(', ', $fehlend).' aus '.$angaben['jahr'].'.')->send();
        }
    }

    /** @return array<int, string> Geldkonten ohne die Barkassen: Zu ihnen gibt es keinen Auszug */
    private static function konten(): array
    {
        $kassen = DB::table('geldkonto')->where('kontoart', Kontoart::Barkasse->value)->pluck('id')->flip()->all();

        return array_diff_key(Kassenbuchformular::geldkonten(), $kassen);
    }

    private static function vergleich(Get $get): string
    {
        $tag = Kassenbuchformular::datum($get('auszug_bis'));
        if (blank($get('auszug_konto')) || $tag === null) {
            return '';
        }

        return Kontoabgleichliste::vergleichszeile(app(Kontoumsaetze::class)->bestand((int) $get('auszug_konto'), $tag), self::endsaldo($get),
            'laut Auszug', 'laut Fundus am '.Anzeige::datum($tag));
    }

    /** Differenz in Cent (Endsaldo minus Bestand in Fundus), null solange etwas fehlt */
    private static function differenz(Get $get): ?int
    {
        $tag = Kassenbuchformular::datum($get('auszug_bis'));
        $ist = self::endsaldo($get);

        return blank($get('auszug_konto')) || $tag === null || $ist === null ? null
            : Betrag::cent($ist) - Betrag::cent(app(Kontoumsaetze::class)->bestand((int) $get('auszug_konto'), $tag));
    }

    private static function endsaldo(Get $get): ?string
    {
        try {
            return Kassenbuchformular::betragLesen($get('auszug_endsaldo'));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
