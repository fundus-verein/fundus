<?php

declare(strict_types=1);

namespace App\Zugang;

use App\Models\User;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Benutzerkonten anlegen und sperren.
 *
 * Ein neues Konto hat keine Rolle und kommt deshalb nirgends hinein; erst eine freigegebene
 * Rollenzuweisung öffnet die Verwaltung. Das Kennwort setzt die Person selbst über einen Link
 * per E-Mail; niemand sonst kennt es. Danach richtet sie bei der ersten Anmeldung den zweiten
 * Faktor ein (Pflicht für Verwaltungskonten).
 */
final class Benutzerkonten
{
    public function __construct(private readonly Berechtigungen $berechtigungen) {}

    /**
     * Jedes Konto gehört zu einer Person (18.11.2026, auch der Administrator): Die Person ist
     * Pflicht und gilt ab heute. Hat die Person schon ein Konto, kann sie ein Zweitkonto nur für die
     * Administration bekommen (E-40, Ein-Personen-Betrieb): ein Login für Fachrollen, eines für die Administration.
     *
     * @return array{0: User, 1: string} das Konto und der Status des Links (Password::RESET_LINK_SENT bei Erfolg)
     */
    public function anlegen(int $durchId, string $name, string $email, int $partnerId, bool $zweitkonto = false): array
    {
        $this->mussVerwaltenDuerfen($durchId);
        $this->kontoFrei(null, $partnerId, $zweitkonto, now()->toDateString());
        $email = mb_strtolower(trim($email));

        $user = DB::transaction(function () use ($name, $email, $partnerId, $zweitkonto): User {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Benutzerkonto anlegen');

            // Zufälliges Kennwort, das niemand kennt; die Person setzt ihr eigenes über den Link.
            $user = User::create(['name' => trim($name), 'email' => $email, 'password' => Str::password(40)]);
            new Zeitreihe('benutzer_partner', ['user_id' => $user->id])->fortschreiben(now()->toDateString(), ['partner_id' => $partnerId, 'zweitkonto' => $zweitkonto]);

            return $user;
        });

        $status = app(KennwortLink::class)->senden($email);

        return [$user, $status];
    }

    /** Ab sofort keine Anmeldung mehr; laufende Sitzungen enden mit der nächsten Anfrage. */
    public function sperren(int $durchId, int $userId, string $grund): void
    {
        $this->mussVerwaltenDuerfen($durchId);
        if ($durchId === $userId) {
            throw new RollenvergabeNichtMoeglich('Das eigene Konto kann man nicht sperren.');
        }

        DB::transaction(function () use ($userId, $grund): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Benutzerkonto sperren', kommentar: $grund);
            DB::update('update users set gesperrt_ab = now(), updated_at = now() where id = ? and gesperrt_ab is null', [$userId]);
        });
    }

    public function entsperren(int $durchId, int $userId, string $grund): void
    {
        $this->mussVerwaltenDuerfen($durchId);
        if ($durchId === $userId) {
            throw new RollenvergabeNichtMoeglich('Das eigene Konto entsperrt eine andere Person.');
        }

        DB::transaction(function () use ($userId, $grund): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Benutzerkonto entsperren', kommentar: $grund);
            DB::update('update users set gesperrt_ab = null, updated_at = now() where id = ?', [$userId]);
        });
    }

    /**
     * Konto einer Person (Partner) zuordnen, ab einem Tag; ohne Partner endet die Zuordnung (12.3:
     * wer abstimmt, stimmt mit dem eigenen Konto ab). Je Tag ein Partner je Konto und ein Konto je
     * Partner, dazu höchstens ein Zweitkonto nur für die Administration (prüft die Datenbank, E-40).
     */
    public function partnerZuordnen(int $durchId, int $userId, ?int $partnerId, string $ab, bool $zweitkonto = false): void
    {
        $this->mussVerwaltenDuerfen($durchId);
        if ($partnerId !== null) {
            $this->kontoFrei($userId, $partnerId, $zweitkonto, $ab);
        }

        DB::transaction(function () use ($userId, $partnerId, $ab, $zweitkonto): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Benutzerkonto einer Person zuordnen');
            $reihe = new Zeitreihe('benutzer_partner', ['user_id' => $userId]);
            if ($partnerId === null) {
                $reihe->beenden($ab);
            } else {
                $reihe->fortschreiben($ab, ['partner_id' => $partnerId, 'zweitkonto' => $zweitkonto], Folgezustaende::Ersetzen);
            }
        });
    }

    /**
     * Konten ohne Person am Stichtag (Startseite „Konten ohne Person“), ohne gesperrte.
     *
     * @return list<int> User-IDs
     */
    public function ohnePerson(string $stichtag): array
    {
        return array_values(User::query()->whereNull('gesperrt_ab')
            ->whereNotExists(fn ($query) => $query->from('benutzer_partner as k')->whereColumn('k.user_id', 'users.id')
                ->whereRaw('k.gueltig @> ?::date', [$stichtag]))
            ->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    /**
     * Vor- und Nachname aus einem Kontonamen: das letzte Wort ist der Nachname (für die Person, die
     * die Ersteinrichtung anlegt).
     *
     * @return array{vorname: ?string, nachname: string}
     */
    public static function namensteile(string $name): array
    {
        $teile = preg_split('/\s+/', trim($name)) ?: [];
        $nachname = (string) array_pop($teile);

        return ['vorname' => $teile === [] ? null : implode(' ', $teile), 'nachname' => $nachname];
    }

    /**
     * Konten, die am Stichtag Administration und Fachrolle zugleich haben (E-40). Neue Kombinationen lehnt die
     * Datenbank ab; ältere aus der Zeit vor der Regel bleiben, bis sie enden, und erscheinen hier (Startseite,
     * Abnahme-Übersicht).
     *
     * @return list<string> Kontonamen
     */
    public function mitAdministrationUndFachrolle(string $stichtag): array
    {
        return array_values(array_map(fn (\stdClass $z): string => (string) $z->name, DB::select(
            "select distinct u.name from rolle_zuweisung a join rolle ra on ra.schluessel = a.rolle
               join rolle_zuweisung f on f.user_id = a.user_id and f.status = 'aktiv' and f.gueltig @> ?::date
               join rolle rf on rf.schluessel = f.rolle and rf.fachdaten
               join users u on u.id = a.user_id
              where a.status = 'aktiv' and a.gueltig @> ?::date and not ra.fachdaten and u.gesperrt_ab is null
              order by u.name",
            [$stichtag, $stichtag],
        )));
    }

    /** Ist das Konto am Stichtag ein Zweitkonto nur für die Administration (E-40)? */
    public function istZweitkonto(int $userId, string $stichtag): bool
    {
        return (bool) DB::table('benutzer_partner')->where('user_id', $userId)->whereRaw('gueltig @> ?::date', [$stichtag])->value('zweitkonto');
    }

    /** Der Partner hinter einem Konto am Stichtag, oder null */
    public function partnerVon(int $userId, string $stichtag): ?int
    {
        $id = DB::table('benutzer_partner')->where('user_id', $userId)->whereRaw('gueltig @> ?::date', [$stichtag])->value('partner_id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Je Person höchstens ein gewöhnliches Konto und ein Zweitkonto (die Datenbank prüft das auch); hier mit
     * einer Meldung, die sagt, was zu tun ist.
     */
    private function kontoFrei(?int $userId, int $partnerId, bool $zweitkonto, string $ab): void
    {
        $belegt = DB::table('benutzer_partner')->where('partner_id', $partnerId)->where('zweitkonto', $zweitkonto)
            ->when($userId !== null, fn ($query) => $query->where('user_id', '<>', $userId))
            ->whereRaw('gueltig && daterange(?::date, null)', [$ab])->exists();
        if ($belegt) {
            throw new RollenvergabeNichtMoeglich($zweitkonto
                ? 'Diese Person hat schon ein Zweitkonto für die Administration.'
                : 'Diese Person hat schon ein Konto. Ein zweites Login geht nur als „Zweitkonto nur für die Administration“.');
        }
    }

    private function mussVerwaltenDuerfen(int $userId): void
    {
        if (! $this->berechtigungen->darf($userId, Recht::BenutzerVerwalten, now()->toDateString())) {
            throw new RollenvergabeNichtMoeglich('Benutzerkonten verwalten darf nur, wer das Recht dazu hat.');
        }
    }
}
