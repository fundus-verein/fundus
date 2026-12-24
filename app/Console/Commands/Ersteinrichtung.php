<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Zugang\Ersteinrichtung as Dienst;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;

/**
 * Ersteinrichtung bei der Installation (Fachkonzept 4.2, I65, E-38): der Administrator allein.
 *
 *     php artisan fundus:ersteinrichtung [--mit-vorsitz]
 *
 * Fragt nacheinander ab, das Kennwort verdeckt. Danach ist der Verein „in Einrichtung“: Der Administrator meldet
 * sich unter /verwaltung an, richtet den zweiten Faktor ein, stellt alles ein und legt den Vorsitz an. Der
 * Vorsitz nimmt die Einrichtung ab (Verwaltung › Abnahme). Mit --mit-vorsitz entsteht der Vorsitz schon hier und
 * bekommt einen Link per E-Mail. Geht nur, solange es keine Rolle gibt.
 */
#[Signature('fundus:ersteinrichtung {--mit-vorsitz : Den Vorsitz gleich mit anlegen (sonst später in der Oberfläche)}')]
#[Description('Administrator bei der Installation anlegen; der Verein ist dann „in Einrichtung“ (nur solange es keine Rolle gibt)')]
final class Ersteinrichtung extends Command
{
    public function handle(Dienst $ersteinrichtung): int
    {
        if (! $ersteinrichtung->moeglich()) {
            $this->error('Es gibt bereits Rollen. Weitere vergibt man in der Oberfläche, mit Freigabe durch eine zweite Person.');

            return self::FAILURE;
        }

        $mitVorsitz = (bool) $this->option('mit-vorsitz');
        $this->info($mitVorsitz
            ? 'Ersteinrichtung: Administrator und Vorsitz (zwei verschiedene Personen). Der Verein ist danach „in Einrichtung“.'
            : 'Ersteinrichtung: nur der Administrator. Der Vorsitz kommt danach in der Oberfläche dazu und nimmt die Einrichtung ab.');
        // Jede Eingabe gleich prüfen und bei einem Fehler noch einmal fragen, statt am Ende abzubrechen (21.11.2026:
        // ein halber Umlaut nach der Rücktaste endete vorher mit SQLSTATE 22021 und alles war neu einzugeben)
        $werte = [];
        $werte['admin_name'] = $this->frage('Administrator: Name', 'required|max:200');
        $werte['admin_email'] = $this->frage('Administrator: E-Mail', 'required|email|max:320|unique:users,email');
        while (true) {
            $werte['kennwort'] = $this->frage('Administrator: Kennwort (mindestens 12 Zeichen)', 'required|min:12', geheim: true);
            $werte['wiederholung'] = $this->frage('Kennwort wiederholen', 'required', geheim: true);
            if ($werte['kennwort'] === $werte['wiederholung']) {
                break;
            }
            $this->error('Die beiden Kennwörter stimmen nicht überein. Bitte noch einmal.');
        }
        $werte['grundlage'] = $this->frage('Grundlage der Einrichtung, z. B. „Vorstandsbeschluss vom …“ (leer lassen geht)', 'nullable|max:500', '');
        if ($mitVorsitz) {
            $werte['vorsitz_name'] = $this->frage('Vorsitz: Name', 'required|max:200');
            $werte['vorsitz_email'] = $this->frage('Vorsitz: E-Mail (bekommt einen Link zum Kennwort)', 'required|email|max:320|unique:users,email|different:admin_email', andere: $werte);
            $werte['vorsitz_ab'] = $this->frage('Vorsitz: im Amt seit (JJJJ-MM-TT)', 'required|date_format:Y-m-d', now()->toDateString());
        }

        $ergebnis = $ersteinrichtung->einrichten(
            $werte['admin_name'], $werte['admin_email'], $werte['kennwort'],
            $werte['vorsitz_name'] ?? null, $werte['vorsitz_email'] ?? null, $werte['vorsitz_ab'] ?? null,
            $werte['grundlage'] === '' ? null : $werte['grundlage'],
        );

        $this->info('Angelegt: Administrator (Konto '.$ergebnis['administrator']->id.')'
            .($ergebnis['vorsitz'] === null ? '.' : ' und Vorsitz (Konto '.$ergebnis['vorsitz']->id.').'));
        if ($ergebnis['link'] !== null) {
            $this->line($ergebnis['link'] === Password::RESET_LINK_SENT
                ? 'Der Vorsitz hat einen Link zum Setzen des Kennworts bekommen.'
                : 'Der Link an den Vorsitz ging nicht raus ('.__($ergebnis['link']).'). Später über „Kennwort vergessen“ auf der Anmeldeseite.');
        }
        $this->line('Anmeldung unter '.url('/verwaltung').'; dort zuerst den zweiten Faktor einrichten.');
        $this->line('Der Verein ist jetzt „in Einrichtung“: Zweitfreigaben ruhen, bis der Vorstand unter Verwaltung › Abnahme abnimmt.');

        return self::SUCCESS;
    }

    /**
     * Fragt, bis die Eingabe die Regel erfüllt. Ungültiges UTF-8 (etwa ein halbes „ü“ nach der Rücktaste in einem
     * Terminal ohne UTF-8) kommt gar nicht erst in die Datenbank.
     *
     * @param  array<string, string>  $andere  bisherige Eingaben, für Regeln wie „different:admin_email“
     */
    private function frage(string $frage, string $regel, ?string $vorgabe = null, bool $geheim = false, array $andere = []): string
    {
        while (true) {
            // Kennwörter nicht kürzen: Leerzeichen am Rand gehören dazu
            $wert = $geheim ? (string) $this->secret($frage) : trim((string) $this->ask($frage, $vorgabe));
            if (! mb_check_encoding($wert, 'UTF-8')) {
                $this->error('Die Eingabe enthält ein ungültiges Zeichen. Bitte ohne Korrektur neu eingeben oder vorher „export LANG=C.UTF-8“ setzen.');

                continue;
            }
            $pruefung = Validator::make([...$andere, 'wert' => $wert], ['wert' => $regel]);
            if ($pruefung->fails()) {
                $this->error($pruefung->errors()->first('wert'));

                continue;
            }

            return $wert;
        }
    }
}
