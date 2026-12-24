<?php

declare(strict_types=1);

namespace App\Portal;

use App\Betrieb\Betriebshinweise;
use App\Kommunikation\Systemnachricht;
use App\Models\User;
use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Zugang zum Mitgliederportal (Fachkonzept 15.2; Entscheidung 18.11.2026, E-36):
 *
 *   - Selbst registrieren mit der E-Mail-Adresse, die beim Verein hinterlegt ist. Wer sie eingibt, bekommt
 *     einen Link an genau diese Adresse und setzt damit sein Kennwort. Die Adresse beweist die Person, eine
 *     Mitgliedsnummer braucht es nicht.
 *   - Anmeldelink per E-Mail, gleichberechtigt zum Kennwort: einmal verwendbar und kurz gültig. Er geht auch ohne
 *     vorherige Registrierung (25.11.2026): Das Konto entsteht dann erst beim Einlösen, mit einem Kennwort,
 *     das niemand kennt. Wer später eins möchte, setzt es über einen Link an die eigene Adresse.
 *
 * Beide Anfragen antworten immer gleich, ob die Adresse bekannt ist oder nicht; sonst könnte man ausprobieren,
 * wer im Verein ist (Datenschutz). Aus demselben Grund laufen beide Anfragen in der Warteschlange
 * (`App\Jobs\PortalanfrageBearbeiten`), sonst verriete die längere Antwortzeit den Mailversand (N1). Die Gültigkeit der Links ist eine Schutzregel und darum fest (5.12).
 */
final class Portalzugang
{
    /** Minuten, die ein Registrierungslink gilt */
    public const REGISTRIERUNG_MINUTEN = 60 * 24;

    /** Minuten, die ein Anmeldelink gilt */
    public const ANMELDELINK_MINUTEN = 15;

    /** Minuten, die ein Link zum Setzen des Kennworts gilt */
    public const KENNWORTLINK_MINUTEN = 60;

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * Eingeschaltet und, im Echtbetrieb, mit eingerichteter E-Mail: Ohne Mail kommen weder Registrierungs- noch
     * Anmeldelinks an, und mit MAIL_MAILER=log stünden sie im Log (Audit B-09, App\Betrieb\Betriebshinweise).
     */
    public function aktiv(): bool
    {
        return (bool) $this->parameter->wert('portal.aktiv', now()->toDateString())
            && (! Betriebshinweise::echtbetrieb() || Betriebshinweise::mailEingerichtet());
    }

    /**
     * Schickt einen Registrierungslink, wenn die Adresse heute genau einer Person gehört, die noch kein Konto
     * hat. Hat sie schon eines, kommt stattdessen ein Anmeldelink. Gehört die Adresse mehreren Personen (etwa
     * einer Familie), kommt ein Hinweis, dass jede Person für das Portal eine eigene Adresse braucht (N2); bisher
     * brach das still ab. Der Hinweis geht nur an die Adresse selbst und nennt keine Namen. Sonst geht nichts raus.
     */
    public function registrierungAnfordern(string $email): void
    {
        $email = self::normalisieren($email);
        $personen = $this->personenZurAdresse($email);
        if (count($personen) > 1) {
            $this->senden($email, 'Ihre Anfrage zum Mitgliederportal', 'portal.mail.mehrdeutig', []);

            return;
        }
        $partner = $personen[0] ?? null;
        if ($partner === null) {
            return;
        }
        $konto = $this->kontoDesPartners($partner);
        if ($konto !== null) {
            // Wer schon ein Konto hat, kommt per Anmeldelink hinein. Ist der Anmeldelink abgeschaltet („nur Kennwort“,
            // 15.2), ist die Registrierung zugleich „Kennwort vergessen“: Es kommt ein Link zum Neusetzen.
            // Der Link geht immer an die Adresse des Kontos, nie an die eingegebene: Eine weitere Adresse der Person
            // kann über den Code auf einem abgefangenen Brief dazugekommen sein (22.12.2026, N-02).
            $user = User::query()->find($konto);
            if (! $user instanceof User) {
                return;
            }
            if (app(Portalfunktionen::class)->an(Portalfunktionen::ANMELDELINK)) {
                $this->anmeldelinkSenden($konto, self::normalisieren($user->email));
            } elseif (! app(EigeneEmail::class)->istVerwaltungskonto($user)) {
                $this->kennwortlinkSenden($user);
            }

            return;
        }

        $link = URL::temporarySignedRoute('portal.registrieren.abschliessen', now()->addMinutes(self::REGISTRIERUNG_MINUTEN),
            ['partner' => $partner, 'email' => $email]);
        $this->senden($email, 'Ihr Zugang zum Mitgliederportal', 'portal.mail.registrieren',
            ['link' => $link, 'stunden' => intdiv(self::REGISTRIERUNG_MINUTEN, 60)], $partner);
    }

    /**
     * Legt das Konto an, nachdem die Person dem Link gefolgt ist. Prüft noch einmal, ob die Adresse heute
     * noch zu ihr gehört und ob sie inzwischen schon ein Konto hat.
     */
    public function registrieren(int $partnerId, string $email, #[\SensitiveParameter] string $kennwort): User
    {
        return $this->kontoAnlegen($partnerId, $email, $kennwort, 'Im Portal registriert');
    }

    /** @throws \DomainException wenn die Adresse der Person nicht mehr gehört oder es schon einen Zugang gibt */
    private function kontoAnlegen(int $partnerId, string $email, #[\SensitiveParameter] string $kennwort, string $kommentar): User
    {
        $email = self::normalisieren($email);
        if ($this->personZurAdresse($email) !== $partnerId) {
            throw new \DomainException('Diese E-Mail-Adresse ist bei der Person nicht mehr hinterlegt. Bitte neu anfordern.');
        }
        if ($this->kontoDesPartners($partnerId) !== null) {
            throw new \DomainException('Für diese Person gibt es schon einen Zugang. Bitte anmelden oder einen Anmeldelink anfordern.');
        }
        if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
            throw new \DomainException('Mit dieser E-Mail-Adresse gibt es schon einen Zugang.');
        }

        return DB::transaction(function () use ($partnerId, $email, $kennwort, $kommentar): User {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Portal, $kommentar);
            $user = User::create(['name' => $this->name($partnerId), 'email' => $email, 'password' => Hash::make($kennwort)]);
            new Zeitreihe('benutzer_partner', ['user_id' => $user->id])->fortschreiben(now()->toDateString(), ['partner_id' => $partnerId]);

            return $user;
        });
    }

    /**
     * Schickt einen Anmeldelink, wenn es ein Portalkonto mit dieser Adresse gibt, sonst auch, wenn die Adresse heute
     * genau einer Person ohne Konto gehört (E-36: gleichberechtigt zur Registrierung, also ohne sie). Ein gesperrtes
     * oder nicht zugeordnetes Konto mit dieser Adresse bekommt nichts, auch kein zweites Konto.
     */
    public function anmeldelinkAnfordern(string $email): void
    {
        $email = self::normalisieren($email);
        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();
        if ($user instanceof User && $this->darfInsPortal($user)) {
            $this->anmeldelinkSenden((int) $user->id, $email);
        }
        if ($user instanceof User) {
            return;
        }

        $personen = $this->personenZurAdresse($email);
        if (count($personen) > 1) {
            $this->senden($email, 'Ihre Anfrage zum Mitgliederportal', 'portal.mail.mehrdeutig', []);

            return;
        }
        $partner = $personen[0] ?? null;
        if ($partner === null || $this->kontoDesPartners($partner) !== null) {
            return;
        }
        $link = URL::temporarySignedRoute('portal.anmeldelink.person', now()->addMinutes(self::ANMELDELINK_MINUTEN),
            ['partner' => $partner, 'email' => $email]);
        $this->senden($email, 'Ihr Anmeldelink für das Mitgliederportal', 'portal.mail.anmeldelink',
            ['link' => $link, 'minuten' => self::ANMELDELINK_MINUTEN], $partner);
    }

    /**
     * Löst den Anmeldelink einer Person ohne Konto ein: legt das Konto an und gibt es zurück, oder null, wenn der
     * Link schon benutzt ist. Das Konto entsteht erst hier und nicht beim Anfordern, sonst könnte jeder mit einer
     * fremden Adresse Konten anlegen lassen. Signatur und Ablauf prüft die Route.
     *
     * @throws \DomainException wenn die Adresse der Person nicht mehr gehört oder es inzwischen einen Zugang gibt
     */
    public function anmeldelinkOhneKontoEinloesen(int $partnerId, string $email, string $signatur): ?User
    {
        if (! $this->einmalig('portal-anmeldelink:', $signatur, self::ANMELDELINK_MINUTEN)) {
            return null;
        }

        // Zufälliges Kennwort, das niemand kennt (wie in Benutzerkonten::anlegen)
        return $this->kontoAnlegen($partnerId, $email, Str::password(40), 'Im Portal mit Anmeldelink angemeldet');
    }

    /**
     * Schickt dem Konto einen Link, mit dem es sein Kennwort setzt. Über die Mail und nicht direkt in der Sitzung:
     * So kann niemand an einem offen gelassenen Gerät das Kennwort ändern. Konten mit einer Rolle in der Verwaltung
     * setzen es dort, sonst ginge es ohne zweiten Faktor (wie bei der E-Mail-Adresse, M1).
     *
     * @throws \DomainException bei einem Konto mit Rolle in der Verwaltung
     */
    public function kennwortlinkSenden(User $user): void
    {
        $this->nurOhneRolle($user);
        $partner = DB::table('benutzer_partner')->where('user_id', $user->id)->where('zweitkonto', false)->whereRaw('gueltig @> current_date')->value('partner_id');
        $link = URL::temporarySignedRoute('portal.kennwort.setzen', now()->addMinutes(self::KENNWORTLINK_MINUTEN), ['user' => $user->id, 'email' => $user->email]);
        $this->senden($user->email, 'Ihr Kennwort für das Mitgliederportal', 'portal.mail.kennwort',
            ['link' => $link, 'minuten' => self::KENNWORTLINK_MINUTEN], $partner === null ? null : (int) $partner);
    }

    /**
     * Setzt das Kennwort über den Link aus kennwortlinkSenden().
     *
     * @throws \DomainException wenn der Link schon benutzt oder überholt ist oder das Konto nicht (mehr) darf
     */
    public function kennwortSetzen(int $userId, string $email, string $signatur, #[\SensitiveParameter] string $kennwort): User
    {
        $user = User::query()->find($userId);
        if (! $user instanceof User || ! $this->darfInsPortal($user) || $user->email !== $email) {
            throw new \DomainException('Dieser Link gilt nicht mehr. Bitte fordern Sie einen neuen an.');
        }
        $this->nurOhneRolle($user);
        if (! $this->einmalig('portal-kennwortlink:', $signatur, self::KENNWORTLINK_MINUTEN)) {
            throw new \DomainException('Dieser Link wurde schon benutzt. Bitte fordern Sie einen neuen an.');
        }
        DB::transaction(function () use ($user, $kennwort): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Portal, 'Kennwort im Portal gesetzt');
            $user->forceFill(['password' => Hash::make($kennwort), 'remember_token' => Str::random(60)])->save();
        });
        Event::dispatch(new PasswordReset($user));
        // Andere Geräte meldet die nächste Anfrage ab (Kennwortstand). Die Mail zeigt, wenn das jemand anderes war.
        $partner = DB::table('benutzer_partner')->where('user_id', $user->id)->where('zweitkonto', false)->whereRaw('gueltig @> current_date')->value('partner_id');
        app(Aenderungsmeldungen::class)->melden((int) $partner, 'Ihr Kennwort', [
            'Es gibt ein neues Kennwort für Ihren Zugang.',
            'Alle anderen Geräte sind abgemeldet.',
        ], [$user->email], verwaltung: false);

        return $user;
    }

    private function nurOhneRolle(User $user): void
    {
        if (app(EigeneEmail::class)->istVerwaltungskonto($user)) {
            throw new \DomainException('Ihr Zugang hat eine Aufgabe in der Verwaltung. Das Kennwort setzen Sie deshalb dort („Kennwort vergessen“).');
        }
    }

    /** Einmal verwendbar: Der erste Aufruf merkt sich die Signatur bis zum Ablauf des Links. */
    private function einmalig(string $art, string $signatur, int $minuten): bool
    {
        return Cache::add($art.hash('sha256', $signatur), true, now()->addMinutes($minuten + 1));
    }

    /**
     * Löst einen Anmeldelink ein: gibt das Konto zurück, wenn der Link noch nicht benutzt wurde.
     * Die Signatur und das Ablaufdatum prüft die Route (Middleware „signed“).
     */
    public function anmeldelinkEinloesen(int $userId, string $signatur): ?User
    {
        if (! $this->einmalig('portal-anmeldelink:', $signatur, self::ANMELDELINK_MINUTEN)) {
            return null;
        }
        $user = User::query()->find($userId);

        return $user instanceof User && $this->darfInsPortal($user) ? $user : null;
    }

    /**
     * Ein Konto darf ins Portal, wenn es nicht gesperrt und heute einer Person zugeordnet ist. Ein Zweitkonto nur für
     * die Administration (E-40) nicht: Die Person nutzt das Portal mit ihrem gewöhnlichen Konto.
     */
    public function darfInsPortal(User $user): bool
    {
        return ! $user->istGesperrt()
            && DB::table('benutzer_partner')->where('user_id', $user->id)->where('zweitkonto', false)->whereRaw('gueltig @> current_date')->exists();
    }

    private function anmeldelinkSenden(int $userId, string $email): void
    {
        $link = URL::temporarySignedRoute('portal.anmeldelink', now()->addMinutes(self::ANMELDELINK_MINUTEN), ['user' => $userId]);
        // Im Verlauf der Person, der das Konto heute zugeordnet ist (23.11.2026, Backlog 17)
        $partner = DB::table('benutzer_partner')->where('user_id', $userId)->where('zweitkonto', false)->whereRaw('gueltig @> current_date')->value('partner_id');
        $this->senden($email, 'Ihr Anmeldelink für das Mitgliederportal', 'portal.mail.anmeldelink',
            ['link' => $link, 'minuten' => self::ANMELDELINK_MINUTEN], $partner === null ? null : (int) $partner);
    }

    /** Die Person, der die Adresse heute gehört, wenn es genau eine ist (sonst ist der Fall nicht eindeutig). */
    private function personZurAdresse(string $email): ?int
    {
        $personen = $this->personenZurAdresse($email);

        return count($personen) === 1 ? $personen[0] : null;
    }

    /** @return list<int> alle Personen, denen die Adresse heute gehört */
    private function personenZurAdresse(string $email): array
    {
        $treffer = collect(DB::select("select distinct e.partner_id from partner_zur_email(?, ?::date) e
                                         join partner p on p.id = e.partner_id where p.typ = 'person'", [$email, now()->toDateString()]))
            ->pluck('partner_id');

        return array_values($treffer->map(fn (mixed $id): int => (int) $id)->all());
    }

    private function kontoDesPartners(int $partnerId): ?int
    {
        $id = DB::table('benutzer_partner')->where('partner_id', $partnerId)->where('zweitkonto', false)->whereRaw('gueltig @> current_date')->value('user_id');

        return $id === null ? null : (int) $id;
    }

    private function name(int $partnerId): string
    {
        // Auch Familien und Organisationen haben einen Namen (E-39), nicht nur Personen
        $name = DB::scalar('select anzeigename from partner_name_am(?, current_date)', [$partnerId]);

        return is_string($name) ? $name : 'Mitglied';
    }

    /**
     * @param  view-string  $ansicht
     * @param  array<string, mixed>  $daten
     */
    private function senden(string $email, string $betreff, string $ansicht, array $daten, ?int $partnerId = null): void
    {
        // Anmeldelink, Registrierung, Kennwort: Die Person wartet darauf, der Link gilt nur kurz
        app(Systemnachricht::class)->eilig($email, $betreff, $ansicht, $daten, $partnerId);
    }

    private static function normalisieren(string $email): string
    {
        return Str::lower(trim($email));
    }
}
