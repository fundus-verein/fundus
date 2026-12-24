<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Einrichtung\Betriebsphase;
use App\Einrichtung\EinrichtungNichtMoeglich;
use App\Einrichtung\Zuruecksetzen as Dienst;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Einrichtung zurücksetzen in der Konsole (E-38), etwa nach einem missglückten Altdatenimport:
 *
 *     php artisan fundus:zuruecksetzen --konto=admin@example.org                 # Mitgliederdaten, fragt nach
 *     php artisan fundus:zuruecksetzen alles --konto=admin@example.org
 *     php artisan fundus:zuruecksetzen --konto=admin@example.org --vorschau      # zeigt nur, was gelöscht würde
 *
 * Derselbe Dienst wie der Knopf unter Verwaltung › Abnahme, mit denselben Sperren: nur in der Einrichtung, nur
 * mit einem Konto, das Vereinsparameter ändern oder Benutzer verwalten darf, und nur mit dem Sicherheitswort.
 * Das Wort wird abgefragt; für Skripte geht --bestaetigung=ZURÜCKSETZEN. Ein Konto ist Pflicht, weil im Vermerk
 * der Betriebsphase steht, wer zurückgesetzt hat; die Konsole allein ist niemand.
 */
#[Signature('fundus:zuruecksetzen {umfang=mitgliederdaten : mitgliederdaten (Personen und alles, was daran hängt) oder alles (Daten und Einstellungen)} {--konto= : E-Mail des Benutzerkontos, das zurücksetzt (braucht das Recht „Vereinsparameter ändern“ oder „Benutzer verwalten“)} {--vorschau : nur anzeigen, was gelöscht würde} {--bestaetigung= : das Sicherheitswort ZURÜCKSETZEN, sonst wird gefragt}')]
#[Description('Einrichtung zurücksetzen (nur vor der Abnahme): Mitgliederdaten oder alles löschen, auch das Änderungsprotokoll')]
final class Zuruecksetzen extends Command
{
    public function handle(Dienst $dienst, Betriebsphase $phase): int
    {
        $umfang = (string) $this->argument('umfang');
        if (! in_array($umfang, [Dienst::MITGLIEDERDATEN, Dienst::ALLES], true)) {
            $this->error('Umfang „'.$umfang.'“ gibt es nicht. Bitte mitgliederdaten oder alles.');

            return self::FAILURE;
        }
        // Vor jeder Frage prüfen, damit niemand erst das Wort tippt und dann an der Abnahme scheitert
        if (! $phase->inEinrichtung()) {
            $this->error('Der Verein ist nicht in Einrichtung. Nach der Abnahme lässt sich nichts mehr zurücksetzen.');

            return self::FAILURE;
        }

        $zeilen = $dienst->vorschau($umfang);
        if ($zeilen === []) {
            $this->info('Es gibt nichts zu löschen.');

            return self::SUCCESS;
        }
        $this->line($umfang === Dienst::ALLES
            ? 'Gelöscht werden alle Daten und Einstellungen. Konten, Rollen und Kataloge bleiben.'
            : 'Gelöscht werden die Personen und alles, was daran hängt. Einstellungen, Konten und Rollen bleiben.');
        $this->table(['Tabelle', 'Zeilen'], array_map(fn (array $z): array => [$z['tabelle'], $z['zeilen']], $zeilen));
        $this->line('Dazu das ganze Änderungsprotokoll samt Prüfkette. Danach bekommt jedes Konto wieder eine eigene Person.');
        if ((bool) $this->option('vorschau')) {
            return self::SUCCESS;
        }

        $email = (string) $this->option('konto');
        if ($email === '') {
            $this->error('Bitte mit --konto=<E-Mail> angeben, wer zurücksetzt.');

            return self::FAILURE;
        }
        $konto = DB::table('users')->where('email', $email)->value('id');
        if ($konto === null) {
            $this->error('--konto: Es gibt kein Benutzerkonto mit der E-Mail „'.$email.'“.');

            return self::FAILURE;
        }

        $bestaetigung = $this->option('bestaetigung');
        if ($bestaetigung === null) {
            $bestaetigung = (string) $this->ask('Unwiderruflich löschen? Zur Sicherheit „'.Dienst::BESTAETIGUNG.'“ eintippen');
        }

        try {
            Kontext::benutzer((int) $konto);
            $dienst->ausfuehren((int) $konto, $umfang, (string) $bestaetigung, Quelle::Konsole);
        } catch (EinrichtungNichtMoeglich $fehler) {
            $this->error($fehler->getMessage());

            return self::FAILURE;
        } finally {
            Kontext::benutzer(null);
        }

        $this->info('Zurückgesetzt. Der Altdatenimport kann neu laufen.');

        return self::SUCCESS;
    }
}
