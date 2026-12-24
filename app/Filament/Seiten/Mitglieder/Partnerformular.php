<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Adressen\Abgleichergebnis;
use App\Adressen\Adressabgleich;
use App\Adressen\Adressverzeichnis;
use App\Adressen\Pruefergebnis;
use App\Filament\Adresssuche;
use App\Filament\Gueltigkeitsfelder;
use App\Partner\Darstellung;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerauskunft;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Formularfelder je Merkmalsgruppe, einmal gebaut und von Liste und Ansicht genutzt.
 * Die Feldnamen sind die Spaltennamen der Zustandstabellen, damit die Formulardaten direkt an
 * App\Partner\Partnerverwaltung gehen können.
 */
final class Partnerformular
{
    /** @return list<Field> */
    public static function felder(Merkmalsgruppe $gruppe): array
    {
        return match ($gruppe) {
            Merkmalsgruppe::Personenname => [
                Select::make('anrede')->label('Anrede')->options(['Frau' => 'Frau', 'Herr' => 'Herr', 'Person' => 'Person'])->placeholder('keine'),
                TextInput::make('titel')->label('Titel')->maxLength(50),
                TextInput::make('vorname')->label('Vorname')->required()->maxLength(100),
                TextInput::make('nachname')->label('Nachname')->required()->maxLength(100),
                TextInput::make('namenszusatz')->label('Namenszusatz')->maxLength(50)->erlaeuterung('z. B. „von“, „jun.“'),
                TextInput::make('briefanrede')->label('Briefanrede (abweichend)')->maxLength(200)
                    ->erlaeuterung('Nur, wenn sie anders sein soll als „Sehr geehrte Frau …“, z. B. „Liebe Familie Weber“.'),
            ],
            Merkmalsgruppe::Personendaten => [
                DatePicker::make('geburtsdatum')->label('Geburtsdatum'),
                DatePicker::make('sterbedatum')->label('Sterbedatum')
                    ->erlaeuterung('Sperrt später Nachrichten und Lastschriften; die Geschichte bleibt erhalten.'),
            ],
            Merkmalsgruppe::Organisationsname => [
                TextInput::make('name')->label('Name')->required()->maxLength(200),
                TextInput::make('namenszusatz')->label('Namenszusatz')->maxLength(200),
                TextInput::make('rechtsform')->label('Rechtsform')->maxLength(100)->erlaeuterung('z. B. GmbH, e. V., öffentliche Schule'),
                TextInput::make('registernummer')->label('Registernummer')->maxLength(100),
                TextInput::make('briefanrede')->label('Briefanrede (abweichend)')->maxLength(200)
                    ->erlaeuterung('Leer: Organisationen „Sehr geehrte Damen und Herren“, Familien „Sehr geehrte Familie …“ mit dem letzten Wort des Namens.'),
            ],
            Merkmalsgruppe::Anschrift => [
                self::adresssuche(),
                ...self::adresswahl(),
                TextInput::make('c_o')->label('c/o')->maxLength(200),
                // live: Die Prüfung gegen die Kartendaten (adresspruefung()) läuft nach jedem Feld neu.
                self::uebernehmbar(TextInput::make('strasse')->label('Straße')->maxLength(200))->erlaeuterung('Mannheimer Quadrate: „Q 7“ als Straße'),
                self::uebernehmbar(TextInput::make('hausnummer')->label('Hausnummer')->maxLength(20)),
                TextInput::make('adresszusatz')->label('Adresszusatz')->maxLength(200),
                self::uebernehmbar(TextInput::make('plz')->label('PLZ')->maxLength(10)),
                self::uebernehmbar(TextInput::make('ort')->label('Ort')->required()->maxLength(100)),
                TextInput::make('land')->label('Land (ISO-Kennung)')->default('DE')->maxLength(2)->required()->live(onBlur: true)
                    ->erlaeuterung('DE, AT, CH …'),
                self::adresspruefung(),
            ],
            Merkmalsgruppe::Email => [
                TextInput::make('adresse')->label('E-Mail-Adresse')->email()->required()->maxLength(320),
                DatePicker::make('bestaetigt_am')->label('Bestätigt am'),
                DatePicker::make('unzustellbar_seit')->label('Unzustellbar seit'),
            ],
            Merkmalsgruppe::Telefon => [
                TextInput::make('nummer')->label('Nummer')->tel()->required()->maxLength(50),
                Select::make('art')->label('Art')->options(['mobil' => 'mobil', 'fest' => 'Festnetz'])->placeholder('–'),
            ],
        };
    }

    /**
     * Suche im eigenen Adressverzeichnis (Fachkonzept 18.7, „Vorschläge beim Eingeben“, E-55).
     * Vorschläge erscheinen beim Tippen direkt unter dem Feld (App\Filament\Adresssuche). Wer
     * einen wählt, bekommt Straße, PLZ und Ort in amtlicher Schreibweise; die Hausnummer nur,
     * wenn das Verzeichnis eine kennt, sonst bleibt die eingegebene. Der gewählte Text bleibt
     * im Suchfeld stehen (18.11.2026); gespeichert wird das Suchfeld selbst nie.
     */
    private static function adresssuche(): Adresssuche
    {
        return Adresssuche::make('adresssuche')->label('Anschrift suchen')
            ->visible(fn (): bool => app(Adressverzeichnis::class)->bereit(now()->toDateString()))
            ->dehydrated(false)->columnSpanFull()
            ->placeholder('Straße, Hausnummer und Ort eintippen …')
            ->hint(Adressverzeichnis::QUELLE)
            ->erlaeuterung('Vorschläge aus dem Adressverzeichnis (OpenStreetMap). Es wird nichts geändert, bis du einen Vorschlag wählst.');
    }

    /**
     * Zwei unsichtbare Hilfsfelder, beide nie gespeichert:
     *  - adresswahl nimmt den gewählten Vorschlag als JSON entgegen und verteilt ihn auf die
     *    Anschriftfelder;
     *  - adresse_uebernommen merkt sich, welche Felder ein Vorschlag gefüllt hat. Sie sind farbig
     *    markiert, bis man sie selbst ändert (18.11.2026), damit man sieht, was von der
     *    Karte kommt und was eingetippt ist.
     *
     * @return list<Hidden>
     */
    private static function adresswahl(): array
    {
        return [
            Hidden::make('adresswahl')->dehydrated(false)
                ->afterStateUpdated(function (?string $state, Set $set): void {
                    $wahl = is_string($state) ? json_decode($state, true) : null;
                    $felder = is_array($wahl) && is_array($wahl['felder'] ?? null) ? $wahl['felder'] : [];
                    $gesetzt = [];
                    foreach (array_intersect_key($felder, array_flip(['strasse', 'hausnummer', 'plz', 'ort', 'land'])) as $feld => $wert) {
                        if (is_string($wert) && $wert !== '') {
                            $set($feld, $wert);
                            $gesetzt[] = $feld;
                        }
                    }
                    if (is_string($wahl['text'] ?? null)) {
                        $set('adresssuche', $wahl['text']);
                    }
                    $set('adresse_uebernommen', $gesetzt);
                    $set('adresswahl', null);
                }),
            Hidden::make('adresse_uebernommen')->dehydrated(false)->default([]),
        ];
    }

    /**
     * Anschriftfeld, das ein Vorschlag füllen kann. adresse_uebernommen merkt sich, welche Felder
     * noch unverändert von der Karte stammen; eigenes Ändern nimmt das Feld heraus. Farbig markiert
     * wird es wie jedes geänderte Feld (App\Filament\Aenderungsmarkierung). live(onBlur): Die Schreibweisenprüfung läuft nach
     * jedem Feld neu.
     */
    private static function uebernehmbar(TextInput $feld): TextInput
    {
        $name = $feld->getName();

        return $feld->live(onBlur: true)
            ->afterStateUpdated(function (Get $get, Set $set) use ($name): void {
                $set('adresse_uebernommen', array_values(array_diff((array) $get('adresse_uebernommen'), [$name])));
            });
    }

    /**
     * Hinweis, wenn die eingegebene Anschrift nicht zu den Kartendaten passt (Fachkonzept 18.7):
     * Fundus zeigt den Vorschlag und speichert trotzdem, wenn man bestätigt. Erscheint nur bei
     * eingeschalteter Adressprüfung und nur, wenn der Dienst antwortet; ein Ausfall blockiert nie.
     */
    private static function adresspruefung(): Radio
    {
        // Stammen Straße, PLZ und Ort unverändert aus einem Vorschlag, passen sie per Definition
        // zum Verzeichnis: keine zweite Prüfung (schneller, 18.11.2026).
        $ergebnis = fn (Get $get): ?Pruefergebnis => array_diff(['strasse', 'plz', 'ort'], (array) $get('adresse_uebernommen')) === []
            ? null
            : self::pruefen([
                'strasse' => $get('strasse'), 'hausnummer' => $get('hausnummer'), 'plz' => $get('plz'), 'ort' => $get('ort'), 'land' => $get('land'),
            ]);
        $sichtbar = fn (Get $get): bool => in_array($ergebnis($get)?->ergebnis,
            [Abgleichergebnis::SicherAbweichend, Abgleichergebnis::Unsicher, Abgleichergebnis::NichtGefunden], true);

        return Radio::make('adresspruefung')->dehydrated(false)->live()->columnSpanFull()
            ->visible($sichtbar)
            ->required($sichtbar)
            ->label(function (Get $get) use ($ergebnis): string {
                $pruefung = $ergebnis($get);
                $quelle = Adressverzeichnis::QUELLE;

                return match ($pruefung?->ergebnis) {
                    Abgleichergebnis::NichtGefunden => "Diese Anschrift steht nicht im Adressverzeichnis ({$quelle})"
                        .($pruefung->grund !== null ? ': '.$pruefung->grund->bezeichnung($get('ort')) : '').'. Bitte prüfen.',
                    Abgleichergebnis::Unsicher => "Die Anschrift passt nicht eindeutig zum Adressverzeichnis ({$quelle}). Meintest du …",
                    default => "Laut Adressverzeichnis ({$quelle}) ist die Schreibweise anders:",
                };
            })
            ->options(function (Get $get) use ($ergebnis): array {
                $optionen = [];
                // „Nicht gefunden“ hat nichts zum Übernehmen, auch wenn die Straße stimmt und nur das Haus fehlt
                $pruefung = $ergebnis($get);
                foreach ($pruefung === null || $pruefung->ergebnis === Abgleichergebnis::NichtGefunden ? [] : $pruefung->vorschlaege as $i => $karte) {
                    // Nur Straße, PLZ und Ort: die Hausnummer bleibt, wie sie eingegeben ist.
                    $optionen["vorschlag:{$i}"] = 'Übernehmen: '.trim(($karte->strasse ?? '').' '.($get('hausnummer') ?? '')).', '.trim(($karte->plz ?? '').' '.$karte->ort);
                }

                return $optionen + ['so_lassen' => 'So speichern, wie eingegeben'];
            })
            ->afterStateUpdated(function (?string $state, Get $get, Set $set) use ($ergebnis): void {
                if (! is_string($state) || ! str_starts_with($state, 'vorschlag:')) {
                    return;
                }
                $karte = $ergebnis($get)->vorschlaege[(int) substr($state, 10)] ?? null;
                if ($karte !== null) {
                    $set('strasse', $karte->strasse);
                    $set('plz', $karte->plz);
                    $set('ort', $karte->ort);
                    $set('adresse_uebernommen', ['strasse', 'plz', 'ort']);
                }
                $set('adresspruefung', null);
            });
    }

    /**
     * Sichtbarkeit, Text und Optionen fragen dieselbe Anschrift: once() merkt sich das Ergebnis
     * je Anfrage und Anschrift, damit das Verzeichnis nur einmal gefragt wird.
     *
     * @param  array<string, mixed>  $anschrift
     */
    private static function pruefen(array $anschrift): ?Pruefergebnis
    {
        return once(function () use ($anschrift): ?Pruefergebnis {
            $heute = now()->toDateString();
            if (blank($anschrift['strasse']) || blank($anschrift['ort']) || ! app(Adressverzeichnis::class)->bereit($heute)) {
                return null;
            }

            return app(Adressabgleich::class)->pruefen($anschrift, $heute);
        });
    }

    public static function ab(string $label = 'Gilt ab'): DatePicker
    {
        // live: die Frage nach späteren Einträgen hängt vom Datum ab (folge())
        return Gueltigkeitsfelder::ab($label)->default(now()->toDateString())
            ->erlaeuterung('Erster Tag, an dem das in der Wirklichkeit gilt. Auch rückwirkend oder in der Zukunft.');
    }

    /**
     * Frage, was mit schon erfassten späteren Einträgen einer Partner-Zeitreihe passiert.
     *
     * @param  \Closure(): ?int  $schluessel  Schlüssel der Zeitreihe (Partner oder Anker); null = keine
     */
    public static function folge(Merkmalsgruppe $gruppe, \Closure $schluessel): Radio
    {
        return Gueltigkeitsfelder::folge(function (string $ab) use ($gruppe, $schluessel): array {
            $id = $schluessel();
            $liste = $id === null ? [] : app(Partnerauskunft::class)->verlauf($gruppe, $id);

            return array_values(array_map(
                fn (\stdClass $z): array => ['ab' => $z->ab, 'text' => Darstellung::text($gruppe, $z)],
                array_filter($liste, fn (\stdClass $z): bool => $z->ab > $ab),
            ));
        });
    }

    /**
     * Nur die Felder der Gruppe aus den Formulardaten, Datumswerte als Text.
     *
     * @param  array<string, mixed>  $daten
     * @return array<string, mixed>
     */
    public static function werte(Merkmalsgruppe $gruppe, array $daten): array
    {
        return array_intersect_key($daten, array_flip($gruppe->spalten()));
    }
}
