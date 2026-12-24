<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Start;
use App\Models\User;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Berechtigungen;
use App\Zugang\Rolle;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Zusammenfassung „Zu erledigen“ per E-Mail (Fachkonzept 11.3; 24.11.2026).
 *
 * Inhalt sind genau die Arbeitslisten der Startseite (App\Filament\Arbeitslisten), mit den Rechten des Kontos, das die
 * Mail bekommt. Je Liste stehen Titel, Anzahl, Veränderung seit der letzten Prüfung und ein Link auf die gefilterte
 * Liste, keine Namen oder Beträge (24.11.2026, Entscheidung: „Anzahl, Veränderung und Link“): Die Mail liegt in
 * einem fremden Postfach, die Einträge selbst sieht nur, wer sich anmeldet. Listen mit 0 fallen weg; ist alles 0, geht
 * keine Mail.
 *
 * Wie oft: Die Vereinsparameter kommunikation.zusammenfassung_* geben je Rolle einen Takt vor (Vorgabe Kasse und
 * Mitgliederverwaltung werktags um 7 Uhr). Jede Person kann auf ihrer Profilseite abweichen (users.zusammenfassung_takt;
 * 24.11.2026, Entscheidung: „Vorgabe je Rolle, Person darf ändern“).
 *
 * Versand als Systemmail (Warteschlange, Mail-Rahmen des Vereins), nicht über den Ausgang: Eine Freigabe wäre hier sinnlos,
 * und die Mail geht an ein Verwaltungskonto, nicht an einen Partner, darum auch nicht in den Kommunikationsverlauf.
 */
final class Zusammenfassungen
{
    /** Wahl auf der Profilseite; „leer“ (null) heißt: wie für meine Rollen vorgesehen */
    public const array TAKTE = [
        'aus' => 'keine',
        'werktags' => 'werktags (Montag bis Freitag)',
        'taeglich' => 'täglich',
        'woechentlich' => 'wöchentlich',
    ];

    /** Rollennamen im Vereinsparameter → Rolle (fest wie Rolleninhaber::EMPFAENGER, damit eine Umbenennung nichts bricht) */
    private const array ROLLEN = [
        'Vorsitz' => Rolle::Vorsitz,
        'Stellvertretender Vorsitz' => Rolle::StellvVorsitz,
        'Vorstandsmitglied' => Rolle::Vorstand,
        'Kasse' => Rolle::Kasse,
        'Schriftführung' => Rolle::Schriftfuehrung,
        'Mitgliederverwaltung' => Rolle::Mitgliederverwaltung,
        'Kassenprüfung' => Rolle::Kassenpruefung,
        'Datenschutz' => Rolle::Datenschutz,
        'Betriebsprüfung' => Rolle::Betriebspruefung,
        'Steuerberatung' => Rolle::Steuerberatung,
        'Administrator' => Rolle::Administrator,
        'Betreiber' => Rolle::Betreiber,
    ];

    private const array WOCHENTAGE = ['Montag' => 1, 'Dienstag' => 2, 'Mittwoch' => 3, 'Donnerstag' => 4, 'Freitag' => 5, 'Samstag' => 6, 'Sonntag' => 7];

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Berechtigungen $berechtigungen,
    ) {}

    /** Takt, den der Verein für die Rollen des Kontos vorsieht: werktags vor wöchentlich vor aus */
    public function taktDerRollen(int $userId, string $datum): string
    {
        $rollen = $this->berechtigungen->rollenAm($userId, $datum);
        // Schlüssel ausgeschrieben, damit die Prüfung „jeder Parameter wird gelesen“ (KatalogWirkungTest) sie findet
        foreach (['werktags' => 'kommunikation.zusammenfassung_werktags', 'woechentlich' => 'kommunikation.zusammenfassung_woechentlich'] as $takt => $schluessel) {
            $gewaehlt = array_map(fn (string $name): ?Rolle => self::ROLLEN[$name] ?? null,
                (array) $this->parameter->wert($schluessel, $datum));
            if (array_intersect($rollen,
                array_map(fn (?Rolle $r): ?string => $r?->value, $gewaehlt)) !== []) {
                return $takt;
            }
        }

        return 'aus';
    }

    /** Was für das Konto gilt: die eigene Wahl, sonst die Vorgabe der Rollen. Ohne Rolle (kein Verwaltungskonto) nie. */
    public function takt(User $konto, string $datum): string
    {
        if (! $this->berechtigungen->istVerwaltungskonto($konto->id, $datum)) {
            return 'aus';
        }

        return $konto->zusammenfassung_takt ?? $this->taktDerRollen($konto->id, $datum);
    }

    /**
     * Ist das Konto jetzt dran? An einem Tag des Takts ab der eingestellten Stunde, wenn heute ab dieser Stunde noch nicht
     * geprüft wurde. Lief der Server zur vollen Stunde nicht, holt der nächste Lauf am selben Tag es nach.
     */
    public function istDran(string $takt, CarbonImmutable $jetzt, ?CarbonImmutable $geprueftAm): bool
    {
        $tag = $jetzt->toDateString();
        $ab = $jetzt->startOfDay()->setHour((int) $this->parameter->wert('kommunikation.zusammenfassung_stunde', $tag));
        $tagPasst = match ($takt) {
            'taeglich' => true,
            'werktags' => $jetzt->isoWeekday() <= 5,
            'woechentlich' => $jetzt->isoWeekday() === (self::WOCHENTAGE[(string) $this->parameter->wert('kommunikation.zusammenfassung_wochentag', $tag)] ?? 1),
            default => false,
        };

        return $tagPasst && $jetzt->greaterThanOrEqualTo($ab) && ($geprueftAm === null || $geprueftAm->lessThan($ab));
    }

    /**
     * Die Arbeitslisten so, wie das Konto sie auf seiner Startseite sähe. Die Listen prüfen die Rechte über die angemeldete
     * Person (Gate, canAccess); darum hier für die Dauer der Auswertung als dieses Konto, danach wieder wie vorher.
     *
     * @return list<array{titel: string, anzahl: int, url: string}>
     */
    public function arbeitslistenFuer(User $konto): array
    {
        $waechter = Auth::guard(Filament::getDefaultPanel()->getAuthGuard());
        $vorher = $waechter->user();
        $waechter->setUser($konto);
        try {
            return Arbeitslisten::fuer($konto->id);
        } finally {
            if ($vorher !== null) {
                $waechter->setUser($vorher);
            } elseif ($waechter instanceof SessionGuard) {
                // nur vergessen, nicht abmelden: Abmelden würde Sitzung und „angemeldet bleiben“ anfassen
                $waechter->forgetUser();
            }
        }
    }

    /**
     * Alle Konten prüfen, die jetzt dran sind, und denen mit offenen Listen die Mail schicken.
     *
     * @return int Zahl der verschickten Mails
     */
    public function versenden(?CarbonImmutable $jetzt = null): int
    {
        $jetzt ??= CarbonImmutable::now();
        $tag = $jetzt->toDateString();
        $staende = DB::table('benutzer_zusammenfassung')->get()->keyBy('user_id');
        $gesendet = 0;

        $konten = User::query()
            ->where(fn ($query) => $query->whereNull('gesperrt_ab')->orWhere('gesperrt_ab', '>', $jetzt))
            ->whereNotNull('email')->where('email', '<>', '')
            ->orderBy('id')->get();
        foreach ($konten as $konto) {
            $stand = $staende->get($konto->id);
            $geprueftAm = $stand !== null ? CarbonImmutable::parse((string) $stand->geprueft_am) : null;
            if (! $this->istDran($this->takt($konto, $tag), $jetzt, $geprueftAm)) {
                continue;
            }

            $listen = $this->arbeitslistenFuer($konto);
            /** @var array<string, int> $vorher */
            $vorher = $stand !== null ? (array) json_decode((string) $stand->zaehler, true) : [];
            $offen = [];
            foreach ($listen as $l) {
                if ($l['anzahl'] > 0) {
                    $offen[] = [...$l, 'veraenderung' => $stand !== null ? $l['anzahl'] - (int) ($vorher[$l['titel']] ?? 0) : null];
                }
            }

            DB::transaction(function () use ($konto, $stand, $jetzt, $listen, $offen, $geprueftAm, &$gesendet): void {
                DB::table('benutzer_zusammenfassung')->upsert([[
                    'user_id' => $konto->id,
                    'geprueft_am' => $jetzt,
                    'gesendet_am' => $offen !== [] ? $jetzt : $stand?->gesendet_am,
                    'zaehler' => json_encode(array_column($listen, 'anzahl', 'titel'), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ]], ['user_id'], ['geprueft_am', 'gesendet_am', 'zaehler']);

                if ($offen === []) {
                    return;
                }
                // Geht erst nach dem Commit in die Warteschlange: Der Stand ist dann sicher gespeichert, und eine Störung
                // des Mailservers wiederholt die Warteschlange, ohne dass dieser Lauf die Mail ein zweites Mal baut
                app(Systemnachricht::class)->senden((string) $konto->email, self::betreff($offen), 'mail.zusammenfassung', [
                    'name' => (string) $konto->name,
                    'bereiche' => Arbeitslisten::nachBereich($offen),
                    'seit' => $geprueftAm?->timezone(config('app.timezone'))->format('d.m.Y'),
                    'start' => Start::getUrl(panel: 'verwaltung'),
                    'profil' => Filament::getDefaultPanel()->getProfileUrl() ?? Start::getUrl(panel: 'verwaltung'),
                ]);
                $gesendet++;
            });
        }

        return $gesendet;
    }

    /** @param non-empty-list<array{titel: string, anzahl: int, url: string, veraenderung: ?int}> $offen */
    private static function betreff(array $offen): string
    {
        $summe = array_sum(array_column($offen, 'anzahl'));

        return 'Zu erledigen: '.$summe.' '.($summe === 1 ? 'offener Punkt' : 'offene Punkte');
    }
}
