<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Dokumente\Eingangsweg;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Kontoumsätze direkt von der Bank abrufen (Fachkonzept 10.7, 8.12.2026). Fundus spricht dafür nicht selbst mit der
 * Bank: Das macht der Container „bank“ (docker/bank, Compose-Profil „bank“) mit AqBanking. AqBanking bringt eine eigene
 * FinTS-Produktregistrierung mit; Fundus selbst ist nicht registriert (8.12.2026). Und die PIN, die bei der Bank auch
 * überweisen dürfte, liegt nur im Volume des Bank-Containers, nie in Fundus.
 *
 * Fundus und der Container teilen nur einen Ordner (Volume „bankabruf“), ohne Datenbank, ohne Netz und ohne Docker-Zugriff,
 * wie beim Herzschlag des Hintergrunddienstes (Hintergrunddienst, 7.12.2026):
 *
 *   - anforderung.json  schreibt Fundus (Knopf „Umsätze abrufen“ oder Zeitplan): bitte so viele Tage abrufen
 *   - status.json       schreibt der Container: läuft, Freigabe in der App nötig, fertig oder Fehler, je Konto
 *   - bank.lebt         berührt der Container alle paar Sekunden (Herzschlag)
 *   - eingang/*.xml     legt der Container ab: die camt-Dateien der Bank, unverändert
 *   - fehler/           dorthin schiebt Fundus Dateien, die es nicht einlesen konnte (zum Nachsehen)
 *   - fundus.json       schreibt Fundus: letzter automatischer Abruf, letztes Abholen und sein Ergebnis
 *
 * Eingelesen wird über denselben Weg wie beim Hochladen (Kontoauszuege): Dublettenschutz über den Importschlüssel, die
 * Datei wird als Dokument „Kontoauszug“ abgelegt. Darum darf sich der Abrufzeitraum mit dem letzten überschneiden.
 */
final class Bankabruf
{
    /** Der Container meldet sich alle 10 Sekunden; nach zwei stillen Minuten gilt er als stehend */
    public const int STILL_NACH_SEKUNDEN = 120;

    /** Eine Anforderung, die der Container so lange nicht abholt, gilt als liegen geblieben */
    public const int ANFORDERUNG_VERFAELLT_NACH_SEKUNDEN = 600;

    public function __construct(
        private readonly Kontoauszuege $kontoauszuege,
    ) {}

    public static function ordner(): string
    {
        return (string) config('fundus.bankabruf_ordner', storage_path('bankabruf'));
    }

    /** Ist der Bank-Container überhaupt eingerichtet? Erkennbar daran, dass er sich schon einmal gemeldet hat. */
    public function eingerichtet(): bool
    {
        return self::geaendert(self::pfad('bank.lebt')) !== null;
    }

    /** Meldet sich der Container gerade? */
    public function lebt(): bool
    {
        $zeit = self::geaendert(self::pfad('bank.lebt'));

        return $zeit !== null && $zeit >= now()->getTimestamp() - self::STILL_NACH_SEKUNDEN;
    }

    /**
     * Was der Container zuletzt gemeldet hat.
     *
     * @return array{zustand: string, meldung: string, beginn: ?string, ende: ?string, konten: list<array{konto: string, ergebnis: string, meldung: string}>}|null
     *
     * @phpstan-impure liest die Datei bei jedem Aufruf neu
     */
    public function status(): ?array
    {
        $daten = self::json('status.json');
        if ($daten === null) {
            return null;
        }
        $konten = [];
        foreach (is_array($daten['konten'] ?? null) ? $daten['konten'] : [] as $k) {
            if (is_array($k)) {
                $konten[] = ['konto' => (string) ($k['konto'] ?? ''), 'ergebnis' => (string) ($k['ergebnis'] ?? ''), 'meldung' => (string) ($k['meldung'] ?? '')];
            }
        }

        return [
            'zustand' => (string) ($daten['zustand'] ?? 'unbekannt'),
            'meldung' => (string) ($daten['meldung'] ?? ''),
            'beginn' => isset($daten['beginn']) ? (string) $daten['beginn'] : null,
            'ende' => isset($daten['ende']) ? (string) $daten['ende'] : null,
            'konten' => $konten,
        ];
    }

    /** Liegt eine Anforderung, die der Container noch nicht abgeholt hat? */
    public function angefordert(): bool
    {
        $zeit = self::json('anforderung.json')['zeit'] ?? null;

        return is_string($zeit) && Carbon::parse($zeit)->greaterThanOrEqualTo(now()->subSeconds(self::ANFORDERUNG_VERFAELLT_NACH_SEKUNDEN));
    }

    /** Läuft gerade ein Abruf (angefordert oder beim Container in Arbeit)? */
    public function laeuft(): bool
    {
        return $this->angefordert() || in_array($this->status()['zustand'] ?? '', ['laeuft', 'freigabe'], true);
    }

    /**
     * Um einen Abruf bitten. Der Container holt die Anforderung innerhalb weniger Sekunden ab.
     *
     * @param  string  $anlass  „Knopf“ (mit Name) oder „Zeitplan“; steht im Status des Containers und im Log
     */
    public function anfordern(string $anlass, ?int $tage = null): void
    {
        $tage ??= (int) app(Vereinsparameter::class)->wert('kassenbuch.bankabruf_tage', now()->toDateString());
        // Nur IBANs von Geldkonten in Fundus: Weitere Konten im selben Bankzugang (etwa ein privates) ruft der Container nicht
        // ab (8.12.2026). Dazu zählen auch Konten, die erst später beginnen (Einrichtung vor dem Start des Kassenbuchs)
        // oder im abgerufenen Zeitraum endeten; den Rest prüft der Import.
        $ibans = DB::table('geldkonto_zustand')->whereNotNull('iban')
            ->whereRaw('(upper_inf(gueltig) or upper(gueltig) > ?::date)', [now()->subDays($tage)->toDateString()])
            ->orderBy('iban')->pluck('iban')->map(fn ($i): string => (string) $i)->unique()->values()->all();
        self::schreiben('anforderung.json', ['tage' => $tage, 'anlass' => $anlass, 'zeit' => now()->toIso8601String(), 'ibans' => $ibans]);
    }

    /**
     * Fertige Dateien aus eingang/ einlesen, älteste zuerst. Jede Datei für sich: Scheitert eine (etwa ein Konto, das in
     * Fundus fehlt), kommen die anderen trotzdem an; die gescheiterte liegt danach in fehler/.
     *
     * @return array{dateien: int, neu: int, doppelt: int, fehler: list<string>}
     */
    public function abholen(): array
    {
        $ergebnis = ['dateien' => 0, 'neu' => 0, 'doppelt' => 0, 'fehler' => []];
        $dateien = glob(self::pfad('eingang').'/*.xml') ?: [];
        sort($dateien);
        foreach ($dateien as $datei) {
            $name = basename($datei);
            try {
                $eingelesen = $this->kontoauszuege->einlesen($datei, $name, Eingangsweg::System, 'Kontoauszug vom Bankabruf');
                $ergebnis['neu'] += $eingelesen['neu'];
                $ergebnis['doppelt'] += $eingelesen['doppelt'];
                @unlink($datei);
            } catch (\Throwable $e) {
                $ergebnis['fehler'][] = $name.': '.$e->getMessage();
                self::ordnerAnlegen('fehler');
                @rename($datei, self::pfad('fehler/'.$name));
                Log::warning('Bankabruf: Datei nicht eingelesen', ['datei' => $name, 'fehler' => $e->getMessage()]);
            }
            $ergebnis['dateien']++;
        }
        if ($ergebnis['dateien'] > 0) {
            $this->merken(['abgeholt' => now()->toIso8601String(), 'ergebnis' => $ergebnis]);
        }

        return $ergebnis;
    }

    /**
     * Zeitplan (jede Minute): fertige Dateien abholen und, wenn eine der eingestellten Uhrzeiten erreicht ist, einen Abruf
     * anfordern. Ohne Container tut das nichts.
     *
     * @return array{dateien: int, neu: int, doppelt: int, fehler: list<string>}|null null ohne Bank-Container
     */
    public function zeitplan(): ?array
    {
        if (! $this->eingerichtet()) {
            return null;
        }
        $ergebnis = $this->abholen();
        $faellig = $this->faelligSeit();
        if ($faellig !== null && $this->lebt() && ! $this->laeuft()) {
            $this->anfordern('Zeitplan');
            $this->merken(['automatisch' => $faellig->toIso8601String()]);
        }

        return $ergebnis;
    }

    /**
     * Die zuletzt erreichte Uhrzeit aus „Bankabruf: Uhrzeiten“, wenn für sie noch kein automatischer Abruf lief.
     * Nur heute: Ein Ausfall über Nacht holt den Abruf von gestern nicht doppelt nach, der nächste deckt ihn ab.
     */
    public function faelligSeit(): ?Carbon
    {
        $jetzt = now();
        $letzte = null;
        foreach (self::uhrzeiten((string) app(Vereinsparameter::class)->wert('kassenbuch.bankabruf_uhrzeiten', $jetzt->toDateString())) as [$stunde, $minute]) {
            $zeit = $jetzt->copy()->setTime($stunde, $minute);
            if ($zeit->lessThanOrEqualTo($jetzt) && ($letzte === null || $zeit->greaterThan($letzte))) {
                $letzte = $zeit;
            }
        }
        if ($letzte === null) {
            return null;
        }
        $schon = self::json('fundus.json')['automatisch'] ?? null;

        return is_string($schon) && Carbon::parse($schon)->greaterThanOrEqualTo($letzte) ? null : $letzte;
    }

    /**
     * „06:30, 18:30“ → [[6, 30], [18, 30]]. Unlesbares wird übergangen, leer heißt: nur über den Knopf.
     *
     * @return list<array{int, int}>
     */
    public static function uhrzeiten(string $wert): array
    {
        $zeiten = [];
        foreach (preg_split('/[\s,;]+/', trim($wert)) ?: [] as $teil) {
            if (preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/', $teil, $m) === 1) {
                $zeiten[] = [(int) $m[1], (int) $m[2]];
            }
        }

        return $zeiten;
    }

    /**
     * Letztes Abholen mit Ergebnis, für die Anzeige über der Umsatzliste.
     *
     * @return array{abgeholt: string, ergebnis: array{dateien: int, neu: int, doppelt: int, fehler: list<string>}}|null
     */
    public function letztesAbholen(): ?array
    {
        $daten = self::json('fundus.json');
        if (! is_string($daten['abgeholt'] ?? null) || ! is_array($daten['ergebnis'] ?? null)) {
            return null;
        }
        $e = $daten['ergebnis'];

        return ['abgeholt' => $daten['abgeholt'], 'ergebnis' => [
            'dateien' => (int) ($e['dateien'] ?? 0), 'neu' => (int) ($e['neu'] ?? 0), 'doppelt' => (int) ($e['doppelt'] ?? 0),
            'fehler' => array_values(array_map('strval', is_array($e['fehler'] ?? null) ? $e['fehler'] : [])),
        ]];
    }

    /**
     * Was nicht läuft, als ein Satz für den Streifen über jeder Seite (Betriebshinweise). Nur, wenn der Verein automatisch
     * abruft: Wer den Bank-Container nur gelegentlich über den Knopf nutzt, bekommt den Hinweis auf der Umsatzliste.
     *
     * @return array{text: string, abhilfe: string}|null
     *
     * @phpstan-impure liest die Dateien bei jedem Aufruf neu
     */
    public function stoerung(): ?array
    {
        if (! $this->eingerichtet() || $this->lebt()
            || self::uhrzeiten((string) app(Vereinsparameter::class)->wert('kassenbuch.bankabruf_uhrzeiten', now()->toDateString())) === []) {
            return null;
        }
        $seit = self::geaendert(self::pfad('bank.lebt'));

        return [
            'text' => 'Der Bankabruf meldet sich seit '.self::uhrzeit((int) $seit).' nicht. Kontoumsätze kommen nicht automatisch an.',
            'abhilfe' => 'Auf dem Server mit „docker compose --profile bank up -d bank“ starten; die Ursache steht in „docker compose logs bank“. '
                .'Wer den Bankabruf nicht mehr nutzt, leert den Vereinsparameter „Bankabruf: Uhrzeiten“.',
        ];
    }

    public static function uhrzeit(int $zeit): string
    {
        $wann = Carbon::createFromTimestamp($zeit, config('app.timezone'));

        return $wann->isToday() ? $wann->format('H:i').' Uhr' : $wann->format('d.m.Y H:i').' Uhr';
    }

    /** @param  array<string, mixed>  $werte */
    private function merken(array $werte): void
    {
        self::schreiben('fundus.json', $werte + (self::json('fundus.json') ?? []));
    }

    private static function pfad(string $name): string
    {
        return self::ordner().'/'.$name;
    }

    /** @return array<string, mixed>|null */
    private static function json(string $name): ?array
    {
        $roh = @file_get_contents(self::pfad($name));
        $daten = is_string($roh) ? json_decode($roh, true) : null;

        return is_array($daten) ? $daten : null;
    }

    /** @param  array<string, mixed>  $daten */
    private static function schreiben(string $name, array $daten): void
    {
        self::ordnerAnlegen();
        // Erst in eine Nebendatei, dann umbenennen: Der Container liest nie eine halb geschriebene Datei
        $neu = self::pfad($name.'.neu');
        if (file_put_contents($neu, json_encode($daten, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) === false || ! rename($neu, self::pfad($name))) {
            throw new \RuntimeException('Der Austauschordner des Bankabrufs ist nicht beschreibbar ('.self::ordner().').');
        }
    }

    private static function ordnerAnlegen(string $unterordner = ''): void
    {
        $pfad = rtrim(self::ordner().'/'.$unterordner, '/');
        if (! is_dir($pfad)) {
            @mkdir($pfad, 0755, true);
        }
    }

    /** Änderungszeit ohne den Stat-Zwischenspeicher von PHP (langlebige Prozesse) */
    private static function geaendert(string $datei): ?int
    {
        clearstatcache(true, $datei);
        $zeit = @filemtime($datei);

        return is_int($zeit) ? $zeit : null;
    }
}
