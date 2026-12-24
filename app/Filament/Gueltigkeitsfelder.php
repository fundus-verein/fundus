<?php

declare(strict_types=1);

namespace App\Filament;

use App\Partner\Darstellung;
use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\Rueckwirkung;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Die Felder, die jeder Dialog an einer Zeitreihe braucht (Gültigkeitszeit, E-01), einmal gebaut:
 *
 *  - ab():         erster Tag des neuen Zustands („Ändern ab …“)
 *  - letzterTag(): beim Beenden der letzte Tag MIT Gültigkeit (Entscheidung 20.11.2026). Gespeichert wird halboffen
 *                  der erste Tag ohne, deshalb steht in den Formulardaten unter „ab“ der Folgetag. So rufen die Dialoge
 *                  den Dienst wie bisher mit $data['ab'] auf.
 *  - anlass():     Kommentar, der zur Pflicht wird, sobald das Datum weiter als die Schwelle zurückliegt (Fachkonzept 3.8)
 *  - folge():      Frage nach schon erfassten späteren Zuständen (Fachkonzept 5.3), nur wenn es sie gibt
 *
 * Vorher baute jede Seite diese Felder selbst; zehn von elf Katalogdialogen fragten nie nach späteren Zuständen und
 * scheiterten dann mit „Bitte unter ‚Spätere Einträge‘ auswählen“, ohne dass es das Feld gab.
 */
final class Gueltigkeitsfelder
{
    public static function ab(string $label = 'Gilt ab'): DatePicker
    {
        // live: Pflicht des Anlasses und Frage nach späteren Einträgen hängen vom Datum ab
        return DatePicker::make('ab')->label($label)->required()->live(onBlur: true);
    }

    /**
     * Beenden: Eingabe ist der letzte Tag mit Gültigkeit, in den Formulardaten steht der erste Tag ohne.
     * vorbelegen(['ab' => heute]) zeigt also „gestern“ an und beendet wie bisher ab heute.
     */
    public static function letzterTag(string $label = 'Gültig bis einschließlich', string $name = 'ab'): DatePicker
    {
        return DatePicker::make($name)->label($label)->required()->live(onBlur: true)
            ->formatStateUsing(fn (mixed $state): ?string => self::verschoben($state, -1))
            ->dehydrateStateUsing(fn (mixed $state): ?string => self::verschoben($state, 1))
            ->erlaeuterung('Der letzte Tag, an dem der Eintrag noch gilt. Ab dem Folgetag gilt er nicht mehr.');
    }

    /**
     * Anlass der Änderung. Pflicht, wenn sie weiter als die Schwelle des Vereins zurückwirkt (Vereinsparameter
     * aenderung.rueckwirkung_begruendung_ab_tagen); der Dienst prüft dasselbe noch einmal (Rueckwirkung).
     *
     * @param  bool  $beenden  true, wenn das Datumsfeld letzterTag() ist (dann zählt der Folgetag)
     * @param  string  $feld  Name des Datumsfelds im selben Formular
     * @param  bool  $neu  Ersterfassung (anlegen, vereinbaren): wirkt auf nichts Bestehendes, also nie Pflicht
     */
    public static function anlass(bool $beenden = false, string $platzhalter = 'z. B. Brief vom …, Beschluss vom …', string $feld = 'ab', bool $neu = false): Textarea
    {
        $noetig = fn (Get $get): bool => ! $neu && Rueckwirkung::begruendungNoetig(self::erstesDatum($get($feld), $beenden));

        return Textarea::make('kommentar')->rows(2)->placeholder($platzhalter)
            ->required($noetig)
            ->label(fn (Get $get): string => $noetig($get)
                ? 'Begründung (Pflicht, die Änderung wirkt weit zurück)'
                : 'Anlass (optional)');
    }

    /**
     * Frage, was mit schon erfassten späteren Einträgen passiert (Fachkonzept 5.3, Folgezustaende).
     * Sie erscheint nur, wenn es nach dem gewählten Datum „ab“ wirklich einen gibt, und nennt ihn
     * mit Datum und Wert, statt abstrakt nach „erhalten oder ersetzen“ zu fragen.
     *
     * @param  \Closure(string, Get): list<array{ab: string, text: string}>  $spaetere  Einträge, die nach dem Datum beginnen, aufsteigend
     */
    public static function folge(\Closure $spaetere): Radio
    {
        $liste = fn (Get $get): array => is_string($ab = $get('ab')) && $ab !== '' ? $spaetere($ab, $get) : [];

        return Radio::make('folge')
            ->visible(fn (Get $get): bool => $liste($get) !== [])
            ->required(fn (Get $get): bool => $liste($get) !== [])
            ->label(function (Get $get) use ($liste): string {
                $l = $liste($get);
                if ($l === []) {
                    return '';
                }
                $ab = Darstellung::datum($l[0]['ab']);
                $wert = '„'.$l[0]['text'].'“';

                return count($l) === 1
                    ? "Ab {$ab} ist schon {$wert} eingetragen. Was soll damit passieren?"
                    : "Ab {$ab} sind schon ".count($l)." spätere Änderungen eingetragen (zuerst {$wert}). Was soll damit passieren?";
            })
            ->options(function (Get $get) use ($liste): array {
                $l = $liste($get);
                $vortag = $l === [] ? '' : Darstellung::datum((string) self::verschoben($l[0]['ab'], -1));

                return count($l) > 1
                    ? ['erhalten' => "Behalten: meine Änderung gilt nur bis {$vortag}",
                        'ersetzen' => 'Verwerfen: meine Änderung gilt dauerhaft, die späteren Einträge entfallen']
                    : ['erhalten' => "Behalten: meine Änderung gilt nur bis {$vortag}, danach wieder der spätere Eintrag",
                        'ersetzen' => 'Verwerfen: meine Änderung gilt dauerhaft, der spätere Eintrag entfällt'];
            });
    }

    /**
     * folge() für einen Katalog auf AnkerMitZustand: die späteren Zustände kommen aus dessen Verlauf.
     *
     * @param  int|(\Closure(Get): ?int)|null  $id  der Anker, oder wie er sich aus dem Formular ergibt (Auswahlfeld)
     * @param  \Closure(\stdClass): string  $text  wie ein Zustand in der Frage heißt, meist die Bezeichnung
     */
    public static function folgeImVerlauf(AnkerMitZustand $dienst, int|\Closure|null $id, ?\Closure $text = null): Radio
    {
        $text ??= fn (\stdClass $z): string => (string) ($z->bezeichnung ?? 'Eintrag');

        return self::folge(function (string $ab, Get $get) use ($dienst, $id, $text): array {
            $anker = $id instanceof \Closure ? $id($get) : $id;

            return $anker === null ? [] : array_values(array_map(
                fn (\stdClass $z): array => ['ab' => (string) $z->ab, 'text' => $text($z)],
                array_filter($dienst->verlauf($anker), fn (\stdClass $z): bool => $z->ab > $ab),
            ));
        });
    }

    /** @param  array<string, mixed>|string|null  $data  Formulardaten oder der Wert des Feldes „folge“ */
    public static function folgeAus(array|string|null $data): ?Folgezustaende
    {
        $wert = is_array($data) ? ($data['folge'] ?? null) : $data;

        return match ($wert) {
            'erhalten' => Folgezustaende::Erhalten,
            'ersetzen' => Folgezustaende::Ersetzen,
            default => null,
        };
    }

    private static function erstesDatum(mixed $eingabe, bool $beenden): ?string
    {
        return $beenden ? self::verschoben($eingabe, 1) : (is_string($eingabe) ? $eingabe : null);
    }

    /** Tag davor oder danach als Y-m-d, z. B. „Mitglied bis einschließlich“ zum ersten Tag ohne (-1) */
    public static function verschoben(mixed $tag, int $tage): ?string
    {
        if (! is_string($tag) || $tag === '' || strtotime($tag) === false) {
            return null;
        }

        return CarbonImmutable::parse($tag)->addDays($tage)->toDateString();
    }
}
