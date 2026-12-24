<?php

declare(strict_types=1);

namespace App\Formulare;

use App\Antraege\Antragsarten;
use Illuminate\Validation\Rule;

/**
 * Das öffentliche Formular „Förderantrag“ (Fachkonzept 13.3, 15.1): welche Angaben es verlangt und wie
 * sie geprüft werden. Antragsteller müssen keine Mitglieder sein.
 *
 * Datensparsam (15.4): Die Bankverbindung wird nicht abgefragt, sondern erst nach der Bewilligung (13.7).
 * Das Formular rät ausdrücklich davon ab, Gesundheitsdaten oder andere besonders geschützte Angaben zu
 * machen; Rechtsgrundlage der Bearbeitung ist der Antrag selbst (17.1), keine Einwilligung.
 *
 * Die Fassung gehört zum Eingang: Ändert der Verein das Formular, bleibt erkennbar, welches der Absender
 * vor sich hatte (12.5).
 */
final class Foerderantragsformular
{
    public const string ART = 'foerderantrag';

    public const string FASSUNG = '1';

    public const array ANTRAGSTELLER = ['organisation' => 'Organisation (Schule, Kita, Verein, Initiative …)', 'person' => 'Einzelperson'];

    /** @return array<string, mixed> Laravel-Regeln für die Eingaben */
    public static function regeln(string $stichtag): array
    {
        return [
            'antragsteller_art' => ['required', Rule::in(array_keys(self::ANTRAGSTELLER))],
            'organisation' => ['required_if:antragsteller_art,organisation', 'nullable', 'string', 'max:200'],
            'vorname' => ['required', 'string', 'max:100'],
            'nachname' => ['required', 'string', 'max:100'],
            'strasse' => ['nullable', 'string', 'max:120'],
            'hausnummer' => ['nullable', 'string', 'max:20'],
            'plz' => ['nullable', 'string', 'max:10'],
            'ort' => ['nullable', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:254'],
            'telefon' => ['nullable', 'string', 'max:40'],
            'antragsart_id' => ['required', Rule::in(array_keys(app(Antragsarten::class)->auswahl($stichtag)))],
            'titel' => ['required', 'string', 'max:200'],
            'beschreibung' => ['required', 'string', 'max:5000'],
            'zielgruppe' => ['nullable', 'string', 'max:200'],
            'zeitraum_ab' => ['nullable', 'date_format:Y-m-d'],
            'zeitraum_bis' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:zeitraum_ab'],
            'betrag' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'gt:0'],
            'finanzierungsplan' => ['nullable', 'string', 'max:3000'],
            'datenschutz' => ['accepted'],
        ];
    }

    /**
     * Regeln für einen Entwurf (13.3): Zwischenspeichern geht auch unvollständig, nur die E-Mail-Adresse ist Pflicht,
     * denn an sie geht der Link. Was angegeben ist, muss aber die Form der Regeln haben.
     *
     * @return array<string, mixed>
     */
    public static function entwurfRegeln(string $stichtag): array
    {
        $regeln = [];
        foreach (self::regeln($stichtag) as $feld => $regel) {
            if ($feld === 'datenschutz') {
                continue;
            }
            if ($feld !== 'email') {
                $regel = array_values(array_filter($regel, fn (mixed $r): bool => ! (is_string($r) && str_starts_with($r, 'required'))));
                if (! in_array('nullable', $regel, true)) {
                    array_unshift($regel, 'nullable');
                }
            }
            $regeln[$feld] = $regel;
        }

        return $regeln;
    }

    /** @return array<string, string> */
    public static function meldungen(): array
    {
        return [
            'organisation.required_if' => 'Bitte den Namen der Organisation angeben.',
            'vorname.required' => 'Bitte den Vornamen der Ansprechperson angeben.',
            'nachname.required' => 'Bitte den Nachnamen der Ansprechperson angeben.',
            'email.required' => 'Bitte eine E-Mail-Adresse angeben; dorthin schicken wir den Bestätigungslink.',
            'email.email' => 'Das ist keine gültige E-Mail-Adresse.',
            'antragsart_id.*' => 'Bitte die Art der Förderung wählen.',
            'titel.required' => 'Bitte einen Titel für das Vorhaben angeben.',
            'beschreibung.required' => 'Bitte das Vorhaben beschreiben.',
            'zeitraum_bis.after_or_equal' => 'Das Ende des Vorhabens liegt vor dem Beginn.',
            'betrag.regex' => 'Bitte den Betrag als Zahl angeben, zum Beispiel 450,50.',
            'betrag.gt' => 'Der Betrag muss größer als null sein.',
            'anlagen.*' => 'Eine Anlage ließ sich nicht hochladen.',
            'datenschutz.accepted' => 'Bitte bestätigen Sie, dass Sie die Datenschutzhinweise gelesen haben.',
        ];
    }

    /**
     * Beträge schreibt man mit Komma („1.234,50“): in die Form der Regeln bringen („1234.50“).
     *
     * @param  array<string, mixed>  $eingabe
     * @return array<string, mixed>
     */
    public static function vorbereiten(array $eingabe): array
    {
        if (isset($eingabe['betrag']) && is_string($eingabe['betrag'])) {
            $betrag = trim(str_replace([' ', '€'], '', $eingabe['betrag']));
            $betrag = str_contains($betrag, ',') ? str_replace(',', '.', str_replace('.', '', $betrag)) : $betrag;
            $eingabe['betrag'] = $betrag;
        }

        return $eingabe;
    }

    /**
     * Die geprüften Eingaben als Angaben des Eingangs: nur die Felder des Formulars, ohne Leeres, Text getrimmt.
     *
     * @param  array<string, mixed>  $geprueft
     * @return array<string, string>
     */
    public static function angaben(array $geprueft): array
    {
        $felder = ['antragsteller_art', 'organisation', 'vorname', 'nachname', 'strasse', 'hausnummer', 'plz', 'ort', 'email', 'telefon',
            'antragsart_id', 'titel', 'beschreibung', 'zielgruppe', 'zeitraum_ab', 'zeitraum_bis', 'betrag', 'finanzierungsplan'];
        $angaben = [];
        foreach ($felder as $feld) {
            $wert = trim((string) ($geprueft[$feld] ?? ''));
            if ($wert !== '') {
                $angaben[$feld] = $wert;
            }
        }
        // Eine Einzelperson hat keine Organisation, auch wenn das Feld noch gefüllt war
        if (($angaben['antragsteller_art'] ?? '') === 'person') {
            unset($angaben['organisation']);
        }

        return $angaben;
    }
}
