<?php

declare(strict_types=1);

namespace App\Formulare;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Kommunikation\Systemnachricht;
use App\Regelwerke\Formularfassungen;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Entwurf und Anlagen des öffentlichen Förderantrags (Fachkonzept 13.3, 15.4).
 *
 * Der Weg, jeder Schritt mit eigener Transaktion und Eintrag im Änderungsprotokoll:
 *
 *   anlegen()           Die Person speichert ihre Angaben als Entwurf und bekommt einen persönlichen Link per
 *                       E-Mail. Nur der Hash des Links steht in der Datenbank.
 *   aendern(), anlage…  Mit dem Link ändert sie den Entwurf beliebig oft und lädt Anlagen hoch. Die Dateien
 *                       liegen bis zum Einreichen in der löschbaren Ablage „formularanlagen“, nicht im DMS.
 *   einreichen()        Wer den Link aus der E-Mail hat, hat die Adresse bestätigt. Darum entsteht beim Einreichen
 *                       sofort ein bestätigter Eingang (ohne zweiten Link); die Anlagen gehen als Dokumente in den
 *                       DMS-Kern, der Entwurf verschwindet.
 *   aufraeumen()        Abgelaufene Entwürfe werden mit ihren Dateien gelöscht (Datensparsamkeit).
 *
 * Dateien ungeprüfter Absender kommen nie in den DMS: Der Link beweist die Adresse, der Typ wird am Inhalt erkannt
 * (nicht an der Endung), und Anzahl und Größe sind begrenzt. Die Grenzen je Adresse und für den ganzen Verein
 * entsprechen denen der Bestätigungslinks ({@see Formulareingaenge}), damit niemand Postfächer oder Platte füllt.
 */
final class Foerderantragsentwuerfe
{
    public const int HOECHSTENS_JE_ADRESSE = 3;

    public const int GESAMT = 200;

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * Entwurf anlegen und den Link schicken.
     *
     * @param  array<string, string>  $angaben
     * @return bool ob ein Entwurf angelegt und eine Mail verschickt wurde (false bei überschrittener Grenze)
     */
    public function anlegen(string $email, array $angaben): bool
    {
        $email = Str::lower(trim($email));
        $token = Str::random(48);
        $tage = $this->tage();

        $angelegt = DB::transaction(function () use ($email, $angaben, $token, $tage): bool {
            // Die Grenzen zählen unter einer Sperre, sonst schlüpfen gleichzeitige Anfragen durch
            DB::select("select pg_advisory_xact_lock(hashtext('formularentwurf_anlegen'))");
            $offen = DB::table('formularentwurf')->where('gueltig_bis', '>', now());
            if ((clone $offen)->count() >= self::GESAMT || (clone $offen)->where('email', $email)->count() >= self::HOECHSTENS_JE_ADRESSE) {
                return false;
            }

            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Formular, 'Förderantrag als Entwurf gespeichert');
            DB::table('formularentwurf')->insert([
                'art' => Foerderantragsformular::ART,
                'email' => $email,
                'formularfassung' => Foerderantragsformular::FASSUNG,
                'angaben' => $this->json([...$angaben, 'email' => $email]),
                'zugang_hash' => hash('sha256', $token),
                'gueltig_bis' => now()->addDays($tage),
            ]);

            return true;
        });
        if (! $angelegt) {
            return false;
        }

        app(Systemnachricht::class)->eilig($email, 'Ihr Entwurf für den Förderantrag', 'formulare.mail.entwurf', [
            'link' => route('formulare.entwurf', ['token' => $token]),
            'tage' => $tage,
        ]);

        return true;
    }

    /**
     * Den Entwurf zu einem Link holen, samt Angaben und Anlagen.
     *
     * @return array{id: int, email: string, angaben: array<string, string>, gueltig_bis: string, anlagen: list<array{id: int, dateiname: string, mime: string, groesse: int}>}|null null, wenn der Link unbekannt oder abgelaufen ist
     */
    public function laden(string $token): ?array
    {
        $entwurf = $this->finden($token);
        if ($entwurf === null) {
            return null;
        }

        return [
            'id' => (int) $entwurf->id,
            'email' => (string) $entwurf->email,
            'angaben' => $this->angaben($entwurf),
            'gueltig_bis' => (string) $entwurf->gueltig_bis,
            'anlagen' => array_values(array_map(fn (\stdClass $a): array => [
                'id' => (int) $a->id, 'dateiname' => (string) $a->dateiname, 'mime' => (string) $a->mime, 'groesse' => (int) $a->groesse,
            ], DB::table('formulareingang_anlage')->where('entwurf_id', $entwurf->id)->orderBy('id')->get()->all())),
        ];
    }

    /**
     * Angaben des Entwurfs speichern; die Frist beginnt neu.
     *
     * @param  array<string, string>  $angaben
     */
    public function aendern(string $token, array $angaben): void
    {
        $tage = $this->tage();
        DB::transaction(function () use ($token, $angaben, $tage): void {
            $entwurf = $this->sperren($token);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Formular, 'Entwurf des Förderantrags geändert');
            DB::table('formularentwurf')->where('id', $entwurf->id)->update([
                // Die bestätigte Adresse bleibt, was immer das Formular schickt
                'angaben' => $this->json([...$angaben, 'email' => $entwurf->email]),
                'geaendert_am' => now(),
                'gueltig_bis' => now()->addDays($tage),
            ]);
        });
    }

    /**
     * Eine Datei an den Entwurf hängen.
     *
     * @param  string  $pfad  lokale Datei (der Zwischenspeicher des Hochladens)
     * @return int die ID der Anlage
     */
    public function anlageHinzufuegen(string $token, string $pfad, string $dateiname): int
    {
        ['groesse' => $groesse, 'mime' => $mime] = Anlagen::pruefen($pfad, $dateiname);

        return DB::transaction(function () use ($token, $pfad, $dateiname, $groesse, $mime): int {
            $entwurf = $this->sperren($token);
            $bisher = DB::table('formulareingang_anlage')->where('entwurf_id', $entwurf->id);
            if ((clone $bisher)->count() >= Anlagen::MAX_ANLAGEN) {
                throw new \DomainException('Es sind höchstens '.Anlagen::MAX_ANLAGEN.' Anlagen möglich.');
            }
            if ((int) (clone $bisher)->sum('groesse') + $groesse > Anlagen::MAX_BYTE_GESAMT) {
                throw new \DomainException('Alle Anlagen zusammen dürfen höchstens '.intdiv(Anlagen::MAX_BYTE_GESAMT, 1024 * 1024).' MB groß sein.');
            }

            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Formular, 'Anlage zum Entwurf des Förderantrags hochgeladen');
            $id = (int) DB::table('formulareingang_anlage')->insertGetId([
                'entwurf_id' => $entwurf->id,
                'dateiname' => Anlagen::dateiname($dateiname),
                'mime' => $mime,
                'groesse' => $groesse,
            ]);
            $strom = fopen($pfad, 'rb');
            if ($strom === false) {
                throw new \RuntimeException('Die Datei lässt sich nicht öffnen.');
            }
            try {
                // Scheitert das Schreiben, rollt die Transaktion die Zeile zurück
                self::ablage()->writeStream((string) $id, $strom);
            } finally {
                fclose($strom);
            }

            return $id;
        });
    }

    /** Eine Anlage wieder vom Entwurf nehmen; die Datei wird gelöscht. */
    public function anlageEntfernen(string $token, int $anlageId): void
    {
        DB::transaction(function () use ($token, $anlageId): void {
            $entwurf = $this->sperren($token);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Formular, 'Anlage vom Entwurf des Förderantrags entfernt');
            if (DB::table('formulareingang_anlage')->where('id', $anlageId)->where('entwurf_id', $entwurf->id)->delete() === 0) {
                throw new \DomainException('Diese Anlage gibt es nicht.');
            }
            self::ablage()->delete((string) $anlageId);
        });
    }

    /**
     * Den Entwurf einreichen: Der Link hat die Adresse bestätigt, also entsteht sofort ein bestätigter Eingang. Die
     * Anlagen werden Dokumente (Art „Förderantrag“, Eingangsweg „Portal“), der Entwurf und seine Dateien verschwinden.
     * Der Aufrufer hat die Angaben vorher vollständig geprüft und mit aendern() gespeichert.
     *
     * @return int die ID des Eingangs
     */
    public function einreichen(string $token): int
    {
        $dateien = [];
        $eingangId = DB::transaction(function () use ($token, &$dateien): int {
            $entwurf = $this->sperren($token);
            $dokumente = app(Dokumente::class);

            // Zuerst der Eingang mit einem Link, den nie jemand sieht, und gleich bestätigt: derselbe Weg wie
            // sonst, nur dass die Bestätigung hier der Link des Entwurfs ist
            $geheim = Str::random(48);
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Formular, 'Förderantrag aus Entwurf eingereicht');
            DB::table('formulareingang')->insert([
                'art' => $entwurf->art,
                'email' => $entwurf->email,
                'formularfassung' => app(Formularfassungen::class)->kennung((string) $entwurf->art, (string) $entwurf->formularfassung, now()->toDateString()),
                'angaben' => json_encode(json_decode((string) $entwurf->angaben, true, 512, JSON_THROW_ON_ERROR) + array_filter(['erklaerung' => app(Formularfassungen::class)->am((string) $entwurf->art, now()->toDateString())?->erklaerung]), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'bestaetigung_hash' => hash('sha256', $geheim),
                'gueltig_bis' => now()->addHour(),
            ]);
            $eingangId = app(Formulareingaenge::class)->bestaetigen($geheim);
            if ($eingangId === null) {
                throw new \RuntimeException('Der Eingang ließ sich nicht bestätigen.');
            }

            foreach (DB::table('formulareingang_anlage')->where('entwurf_id', $entwurf->id)->orderBy('id')->get() as $anlage) {
                $dokumentId = $dokumente->ablegen(
                    self::ablage()->path((string) $anlage->id), (string) $anlage->dateiname,
                    'Anlage zum Förderantrag: '.$anlage->dateiname, Eingangsweg::Portal, now()->toDateString(), 'foerderantrag', quelle: Quelle::Formular,
                );
                Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Formular, 'Anlage mit dem Förderantrag eingereicht');
                DB::table('formulareingang_anlage')->where('id', $anlage->id)->update(['entwurf_id' => null, 'eingang_id' => $eingangId, 'dokument_id' => $dokumentId]);
                $dateien[] = (string) $anlage->id;
            }

            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Formular, 'Entwurf nach dem Einreichen gelöscht');
            DB::table('formularentwurf')->where('id', $entwurf->id)->delete();

            return $eingangId;
        });

        // Erst nach dem Festschreiben: Scheitert die Transaktion, bleiben die Dateien für einen neuen Versuch
        foreach ($dateien as $datei) {
            self::ablage()->delete($datei);
        }

        return $eingangId;
    }

    /**
     * Abgelaufene Entwürfe samt Dateien löschen (Datensparsamkeit, 15.4).
     *
     * @return int Anzahl gelöschter Entwürfe
     */
    public function aufraeumen(): int
    {
        $dateien = [];
        $anzahl = DB::transaction(function () use (&$dateien): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Abgelaufene Entwürfe der öffentlichen Formulare löschen');
            $abgelaufen = DB::table('formularentwurf')->where('gueltig_bis', '<', now())->pluck('id')->all();
            if ($abgelaufen === []) {
                return 0;
            }
            $dateien = DB::table('formulareingang_anlage')->whereIn('entwurf_id', $abgelaufen)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();

            return DB::table('formularentwurf')->whereIn('id', $abgelaufen)->delete();
        });
        foreach ($dateien as $datei) {
            self::ablage()->delete($datei);
        }

        return $anzahl;
    }

    public static function ablage(): Filesystem
    {
        return Storage::disk('formularanlagen');
    }

    private function tage(): int
    {
        return (int) ($this->parameter->wert('formulare.entwurf_tage', now()->toDateString()) ?? 14);
    }

    private function finden(string $token): ?\stdClass
    {
        $entwurf = DB::table('formularentwurf')->where('zugang_hash', hash('sha256', $token))->where('gueltig_bis', '>', now())->first();

        return $entwurf instanceof \stdClass ? $entwurf : null;
    }

    /** Entwurf für die Dauer der Transaktion sperren; abgelaufene und unbekannte sind „nicht gültig“. */
    private function sperren(string $token): \stdClass
    {
        $entwurf = DB::table('formularentwurf')->where('zugang_hash', hash('sha256', $token))->where('gueltig_bis', '>', now())->lockForUpdate()->first();
        if (! $entwurf instanceof \stdClass) {
            throw new \DomainException('Dieser Link gilt nicht mehr.');
        }

        return $entwurf;
    }

    /** @return array<string, string> */
    private function angaben(\stdClass $entwurf): array
    {
        /** @var array<string, string> $angaben */
        $angaben = json_decode((string) $entwurf->angaben, true, 512, JSON_THROW_ON_ERROR);

        return $angaben;
    }

    /** @param  array<string, string>  $angaben */
    private function json(array $angaben): string
    {
        return json_encode($angaben, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
