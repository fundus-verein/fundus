<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Kassenbuch;

use App\Filament\Betragsfeld;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Sphaere;
use App\Kassenbuch\Tabellenformat\KassenbuchTabelleLesen;
use App\Projekte\Projekte;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gemeinsame Formularteile der Kassenbuch-Reiter: Betragsfeld (deutsche Schreibweise),
 * Buchungszeilen mit Kategorie und Sphäre, Vorschlag aus der Kategorie (Fachkonzept 10.5).
 */
final class Kassenbuchformular
{
    /** Eingabe wie in der Tabelle: „-22,13“, „1.234,56 €“ oder „12.50“ → "1234.56" */
    public static function betragLesen(mixed $eingabe): string
    {
        $betrag = KassenbuchTabelleLesen::betrag($eingabe);
        if ($betrag === null) {
            throw new \InvalidArgumentException('Bitte einen Betrag angeben.');
        }

        return Betrag::pruefen($betrag);
    }

    public static function betragFeld(string $name = 'betrag', string $label = 'Betrag', bool $nullErlaubt = true): TextInput
    {
        // Wie überall (Betragsfeld), nur mit Vorzeichen: Ausgaben sind negativ. 0 nur, wo es Sinn hat
        // (Anfangsbestand, Saldo), nicht bei Beleg, Umsatz und Buchungszeile (beleg_betrag_check u. a.)
        return Betragsfeld::make($name, $label, mindestens: null, nullErlaubt: $nullErlaubt)->required();
    }

    /**
     * Alle Geldkonten mit ihrer jüngsten Bezeichnung. Nicht nur die heute gültigen: Nacherfasst wird
     * auch für vergangene oder künftige Geschäftsjahre (E-19); ob das Konto am Tag geführt wurde,
     * prüft die Datenbank.
     *
     * @return array<int, string>
     */
    public static function geldkonten(): array
    {
        /** @var array<int, string> $konten */
        $konten = DB::table('geldkonto_zustand as z')
            ->whereRaw('upper_inf(z.gueltig) or upper(z.gueltig) = (select max(upper(y.gueltig)) from geldkonto_zustand y where y.geldkonto_id = z.geldkonto_id)')
            ->orderBy('z.bezeichnung')->pluck('z.bezeichnung', 'z.geldkonto_id')->all();

        return $konten;
    }

    /** @return array<int, string> Kategorien, die am Buchungsdatum gelten (ohne Datum: heute) */
    public static function kategorien(?string $stichtag = null): array
    {
        $auswahl = [];
        foreach (app(Buchungskategorien::class)->gueltigAm($stichtag ?: now()->toDateString()) as $k) {
            $auswahl[(int) $k->id] = $k->bezeichnung;
        }

        return $auswahl;
    }

    /** @return array<string, string> Sphären für Buchungszeilen: alle außer „neutral“ (I17) */
    public static function sphaeren(): array
    {
        /** @var array<string, string> $alle */
        $alle = DB::table('sphaere')->where('schluessel', '<>', Sphaere::Neutral->value)
            ->orderBy('reihenfolge')->pluck('bezeichnung', 'schluessel')->all();

        return $alle;
    }

    /**
     * Die Zeilen einer Buchung. Wählt man in einer Zeile eine Kategorie, schlägt sie ihre
     * Standard-Sphäre vor; änderbar wie jeder Vorschlag.
     *
     * Mit $mitRest steht im Formular ein Feld „summe“ (der Betrag, den die Zeilen ergeben müssen, z. B. der
     * Umsatz). Dann gibt es eine **Restzeile**: Weicht die Summe der Zeilen ab, steht darunter eine Zeile ohne
     * Kategorie mit genau dem noch nicht verteilten Betrag (23.11.2026). Ihr Betrag folgt jeder Eingabe
     * sofort im Browser (REST_JS); ob die Zeile erscheint oder verschwindet, entscheidet der Server beim
     * Verlassen des Feldes (restAbgleichen), weil nur er Zeilen anlegen kann. Wer in der Restzeile eine
     * Kategorie wählt oder den Betrag tippt, macht sie zu einer normalen Zeile.
     *
     * @param  string  $datumFeld  Feld mit dem Buchungsdatum (für den Vorschlag)
     */
    public static function zeilen(string $datumFeld = 'buchungsdatum', bool $mitRest = false): Repeater
    {
        // Eine Restzeile ohne Betrag (Rest 0) ist leer und wird nicht gespeichert; mit Betrag braucht sie eine Kategorie
        $leereRestzeile = fn (Get $get): bool => $get('rest') === true && blank($get('betrag'));
        $betrag = self::betragFeld(nullErlaubt: false)->columnSpan(2)
            ->required(fn (Get $get): bool => $get('rest') !== true);
        if ($mitRest) {
            $betrag->afterStateUpdatedJs(self::REST_JS)
                ->live(onBlur: true)
                ->afterStateUpdated(function (mixed $state, Get $get, Set $set): void {
                    // In der Restzeile: Steht dort nicht der Rest, hat jemand getippt; dann ist sie eine normale
                    // Zeile. Den Rest selbst schreibt der Browser hinein, der kommt mit der nächsten Anfrage hier an.
                    if ($get('rest') === true && self::offen($get, '../../') !== self::cent($state)) {
                        $set('rest', false);
                    }
                    self::restAbgleichen($get, $set, '../../');
                });
        }

        return Repeater::make('zeilen')->label('Buchungszeilen')
            ->schema([
                Hidden::make('rest')->default(false),
                $betrag,
                Select::make('kategorie')->label('Kategorie')
                    ->options(fn (Get $get): array => self::kategorien(self::datum($get('../../'.$datumFeld))))
                    ->required(fn (Get $get): bool => ! $leereRestzeile($get))
                    ->validationMessages(['required' => 'Bitte eine Kategorie wählen (bei einer Restzeile: oder den Rest auf die anderen Zeilen verteilen).'])
                    ->searchable()->live()->columnSpan(3)
                    ->afterStateUpdated(function (mixed $state, Get $get, Set $set) use ($datumFeld, $mitRest): void {
                        if ($mitRest && $state !== null && $get('rest') === true) {
                            // Kategorie in der Restzeile gewählt: Der Rest ist jetzt verteilt
                            $set('rest', false);
                            self::restAbgleichen($get, $set, '../../');
                        }
                        if ($state === null || filled($get('sphaere'))) {
                            return;
                        }
                        $kategorie = app(Buchungskategorien::class)->am((int) $state, self::datum($get('../../'.$datumFeld)) ?? now()->toDateString());
                        if ($kategorie?->standard_sphaere !== null) {
                            $set('sphaere', $kategorie->standard_sphaere);
                        }
                    }),
                Select::make('sphaere')->label('Sphäre')->options(fn (): array => self::sphaeren())
                    ->required(fn (Get $get): bool => ! $leereRestzeile($get))->columnSpan(2),
                // Projekt (10.11): außerhalb der Laufzeit wählbar, aber mit Hinweis (I27); fehlt es, legt das „+“ es an
                Projektliste::mitAnlegen(Select::make('projekt')->label('Projekt')->placeholder('–')->searchable()->columnSpan(2)
                    ->options(fn (Get $get): array => app(Projekte::class)->auswahl(self::datum($get('../../'.$datumFeld))))
                    ->live()
                    ->hint(fn (mixed $state, Get $get): ?string => filled($state) && ($tag = self::datum($get('../../'.$datumFeld))) !== null
                        && app(Projekte::class)->ausserhalbDerLaufzeit((int) $state, $tag) ? 'außerhalb der Laufzeit' : null)
                    ->hintColor('warning'), fn (Get $get): ?string => self::datum($get('../../'.$datumFeld))),
                TextInput::make('text')->label('Text (optional)')->maxLength(200)->columnSpan(3),
            ])
            ->columns(12)->minItems(1)->addActionLabel('Zeile hinzufügen')->reorderable(false)
            ->itemLabel(fn (array $state): ?string => ($state['rest'] ?? false) === true ? 'Rest, noch nicht verteilt: Kategorie wählen' : null)
            // Zeile gelöscht: Rest neu rechnen
            ->live()->afterStateUpdated(function (Get $get, Set $set) use ($mitRest): void {
                if ($mitRest) {
                    self::restAbgleichen($get, $set);
                }
            });
    }

    /**
     * Restzeile anlegen, nachführen oder entfernen (siehe zeilen()). Es gibt höchstens eine; ist nichts mehr
     * zu verteilen, verschwindet sie.
     *
     * @param  string  $pfad  Weg vom aufrufenden Feld zum Formular: '../../' aus einer Zeile, '' vom Repeater
     */
    public static function restAbgleichen(Get $get, Set $set, string $pfad = ''): void
    {
        $rest = self::offen($get, $pfad);
        if ($rest === null) {
            return;
        }
        $zeilen = is_array($zeilen = $get($pfad.'zeilen')) ? $zeilen : [];
        $restzeile = null;
        foreach ($zeilen as $schluessel => $zeile) {
            if (($zeile['rest'] ?? false) === true) {
                if ($restzeile !== null) {
                    unset($zeilen[$schluessel]);   // nie zwei Restzeilen
                }
                $restzeile ??= $schluessel;
            }
        }

        if ($rest === 0) {
            if ($restzeile !== null) {
                unset($zeilen[$restzeile]);
            }
        } elseif ($restzeile !== null) {
            $zeilen[$restzeile]['betrag'] = self::betragText($rest);
        } else {
            $zeilen[(string) Str::uuid()] = ['rest' => true, 'betrag' => self::betragText($rest), 'kategorie' => null,
                'sphaere' => null, 'projekt' => null, 'text' => null];
        }
        $set($pfad.'zeilen', $zeilen);
    }

    /**
     * Noch nicht verteilter Betrag in Cent: „summe“ minus alle Zeilen außer der Restzeile. null, wenn es keine
     * Summe gibt oder ein Betrag noch halb eingegeben ist (dann erst später rechnen).
     */
    private static function offen(Get $get, string $pfad): ?int
    {
        $summe = blank($get($pfad.'summe')) ? null : self::cent($get($pfad.'summe'));
        if ($summe === null) {
            return null;
        }
        $ist = 0;
        foreach ((array) ($get($pfad.'zeilen') ?? []) as $zeile) {
            if (! is_array($zeile) || ($zeile['rest'] ?? false) === true) {
                continue;
            }
            $cent = self::cent($zeile['betrag'] ?? null);
            if ($cent === null) {
                return null;
            }
            $ist += $cent;
        }

        return $summe - $ist;
    }

    /** Betrag aus dem Formular in Cent; leer = 0, kein Betrag = null */
    private static function cent(mixed $eingabe): ?int
    {
        if (blank($eingabe)) {
            return 0;
        }
        $betrag = Betragsfeld::lesen($eingabe);

        return $betrag === null ? null : Betrag::cent($betrag);
    }

    /** Cent als „1.234,50“, wie das Betragsfeld ihn anzeigt */
    private static function betragText(int $cent): string
    {
        return number_format($cent / 100, 2, ',', '.');
    }

    /**
     * Rechnet den Rest bei jeder Eingabe im Browser nach und schreibt ihn in die Restzeile, ohne den Server zu
     * fragen. Läuft im Betragsfeld jeder Zeile (Filament afterStateUpdatedJs: $get, $set, $state). Liest
     * Beträge wie KassenbuchTabelleLesen::betrag: „1.234,50“, „24“, „12.50“, „-22,13“.
     */
    private const REST_JS = <<<'JS'
        (() => {
            const cent = (wert) => {
                let text = String(wert ?? '').replace(/[€\s\u00a0]/g, '');
                if (text === '') return 0;
                if (/^-?\d{1,3}(\.\d{3})*(,\d{1,2})?$|^-?\d+(,\d{1,2})?$/.test(text)) {
                    text = text.replace(/\./g, '').replace(',', '.');
                } else if (! /^-?\d+(\.\d{1,2})?$/.test(text)) {
                    return null;
                }
                return Math.round(parseFloat(text) * 100);
            };
            const alsText = (c) => c === 0 ? ''
                : (c < 0 ? '-' : '') + String(Math.floor(Math.abs(c) / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, '.')
                    + ',' + String(Math.abs(c) % 100).padStart(2, '0');

            const soll = cent($get('../../summe'));
            if (soll === null) return;
            let ist = 0;
            let restzeile = null;
            for (const [schluessel, zeile] of Object.entries($get('../../zeilen') ?? {})) {
                if (zeile.rest === true) { restzeile = schluessel; continue; }
                const c = cent(zeile.betrag);
                if (c === null) return;   // halbe Eingabe wie „12,“: abwarten
                ist += c;
            }
            const rest = alsText(soll - ist);
            if ($get('rest') === true) {
                // Die Restzeile selbst hat sich geändert: Steht dort nicht der Rest, hat jemand getippt.
                // Dann ist sie eine normale Zeile; der Server legt beim Verlassen des Feldes eine neue Restzeile an.
                if ($state !== rest) $set('rest', false);
                return;
            }
            if (restzeile !== null) $set('../../zeilen.' + restzeile + '.betrag', rest);
        })()
        JS;

    /** Datum aus einem Formularfeld, leer = null */
    public static function datum(mixed $wert): ?string
    {
        return is_string($wert) && $wert !== '' ? substr($wert, 0, 10) : null;
    }

    /**
     * Vorschlag aus einer Kategorie in die Zeilen schreiben (mit Aufteilungsschlüssel auf den
     * Cent genau verteilt).
     */
    public static function vorschlagUebernehmen(int $kategorie, string $betrag, string $datum, Set $set): void
    {
        $set('zeilen', self::fuerFormular(app(Buchungen::class)->vorschlag($kategorie, $betrag, $datum)));
    }

    /**
     * @param  list<Buchungszeile|\stdClass>  $zeilen
     * @return list<array<string, mixed>>
     */
    public static function fuerFormular(array $zeilen): array
    {
        return array_map(fn (Buchungszeile|\stdClass $z): array => $z instanceof Buchungszeile
            ? ['betrag' => str_replace('.', ',', $z->betrag), 'kategorie' => $z->kategorie, 'sphaere' => $z->sphaere->value,
                'text' => $z->text, 'aufteilungsschluessel' => $z->aufteilungsschluessel, 'projekt' => $z->projekt]
            : ['betrag' => str_replace('.', ',', (string) $z->betrag), 'kategorie' => (int) $z->buchungskategorie_id, 'sphaere' => $z->sphaere,
                'text' => $z->text, 'aufteilungsschluessel' => $z->aufteilungsschluessel_id, 'projekt' => $z->projekt_id ?? null], $zeilen);
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $eingabe  Zustand des Repeaters
     * @return list<Buchungszeile>
     */
    public static function ausFormular(array $eingabe): array
    {
        $zeilen = [];
        foreach ($eingabe as $z) {
            if (($z['rest'] ?? false) === true && blank($z['betrag'] ?? null)) {
                continue;   // leere Restzeile: nichts mehr zu verteilen
            }
            $zeilen[] = new Buchungszeile(
                self::betragLesen($z['betrag'] ?? null),
                (int) $z['kategorie'],
                Sphaere::from((string) $z['sphaere']),
                isset($z['aufteilungsschluessel']) ? (int) $z['aufteilungsschluessel'] : null,
                text: isset($z['text']) ? (string) $z['text'] : null,
                projekt: isset($z['projekt']) && $z['projekt'] !== '' ? (int) $z['projekt'] : null,
            );
        }

        return $zeilen;
    }
}
