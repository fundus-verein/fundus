<?php

declare(strict_types=1);

namespace App\Veranstaltungen;

use App\Models\User;
use App\Portal\EigeneMerkmale;
use App\Portal\EigeneVeranstaltungen;
use App\Portal\Portalzugang;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Kalender-Abo (Fachkonzept 14.2; 25.11.2026): Ein Konto holt seine Termine über einen geheimen Link in Handy oder
 * Outlook. Der Link ersetzt die Anmeldung, darum:
 *
 *   - Der Schlüssel (48 Zeichen) steht nur im Link, gespeichert ist sein Hash. Ein neuer Link macht den alten ungültig.
 *   - Jeder Abruf prüft neu, was das Konto heute sehen darf; gesperrte Konten bekommen nichts.
 *   - Der Kalender nennt nur Titel, Zeit, Ort und Absage, keine Namen, Anmeldungen oder Notizen. Abrufe werden nicht gespeichert.
 */
final class Kalenderabos
{
    /** Wie weit der Kalender zurück- und vorausreicht */
    private const int TAGE_ZURUECK = 60;

    private const int TAGE_VORAUS = 550;

    public function __construct(private readonly Vereinsparameter $parameter, private readonly Kalendertermine $termine) {}

    public function eingeschaltet(): bool
    {
        return $this->parameter->wert('veranstaltungen.kalender_abo', now()->toDateString()) === true;
    }

    public function aktiv(int $userId, string $umfang): bool
    {
        return DB::table('kalender_abo')->where(['user_id' => $userId, 'umfang' => $umfang])->whereNull('beendet_am')->exists();
    }

    /**
     * Neuer Link; ein bisheriger gilt ab sofort nicht mehr.
     *
     * @param  'portal'|'verwaltung'  $umfang
     */
    public function neu(int $userId, string $umfang): string
    {
        if (! $this->eingeschaltet()) {
            throw new \DomainException('Der Verein bietet zurzeit kein Kalender-Abo an.');
        }
        $token = Str::random(48);
        DB::transaction(function () use ($userId, $umfang, $token): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?), ?)', ['kalender_abo', $userId]);
            Kontext::vorgang(Aenderungsart::Ersterfassung, $umfang === 'portal' ? Quelle::Portal : Quelle::Verwaltung, 'Kalender-Abo anlegen');
            DB::table('kalender_abo')->where(['user_id' => $userId, 'umfang' => $umfang])->whereNull('beendet_am')->update(['beendet_am' => now()]);
            DB::table('kalender_abo')->insert(['user_id' => $userId, 'umfang' => $umfang, 'token_hash' => hash('sha256', $token)]);
        });

        return route('kalender.abo', ['token' => $token]);
    }

    public function beenden(int $userId, string $umfang): void
    {
        DB::transaction(function () use ($userId, $umfang): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, $umfang === 'portal' ? Quelle::Portal : Quelle::Verwaltung, 'Kalender-Abo beenden');
            DB::table('kalender_abo')->where(['user_id' => $userId, 'umfang' => $umfang])->whereNull('beendet_am')->update(['beendet_am' => now()]);
        });
    }

    /** Der Kalender zum Schlüssel, oder null: unbekannt, beendet, Konto gesperrt, Portal oder Abo ausgeschaltet */
    public function kalender(string $token): ?string
    {
        $abo = DB::table('kalender_abo')->where('token_hash', hash('sha256', $token))->whereNull('beendet_am')->first();
        $user = $abo === null ? null : User::query()->find($abo->user_id);
        if ($abo === null || ! $user instanceof User || ! $this->eingeschaltet()) {
            return null;
        }
        $ab = now()->subDays(self::TAGE_ZURUECK)->toImmutable();
        $bis = now()->addDays(self::TAGE_VORAUS)->toImmutable();

        if ($abo->umfang === 'portal') {
            $zugang = app(Portalzugang::class);
            $partner = $zugang->aktiv() && $zugang->darfInsPortal($user) ? app(EigeneMerkmale::class)->partnerDesKontos((int) $user->id) : null;
            if ($partner === null) {
                return null;
            }
            $termine = app(EigeneVeranstaltungen::class)->termine($partner, $ab, $bis);
        } else {
            if ($user->istGesperrt() || ! Auth::guard('web')->onceUsingId($user->id) || ! Kalenderzugang::darf()) {
                return null;
            }
            $termine = $this->termine->verwaltung($ab, $bis);
        }

        return Ics::kalender((string) $this->parameter->wert('verein.name', now()->toDateString()), $termine);
    }
}
