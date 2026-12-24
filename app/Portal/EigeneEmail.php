<?php

declare(strict_types=1);

namespace App\Portal;

use App\Kommunikation\Systemnachricht;
use App\Models\User;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * E-Mail-Adresse im Mitgliederportal selbst ändern (Fachkonzept 15.2): Die neue Adresse gilt erst, wenn ihr
 * Besitzer den Link in einer Mail an genau diese Adresse bestätigt hat; die alte Adresse bekommt sofort eine
 * Benachrichtigung über die Anfrage und später über die Änderung (so merkt ein Mitglied, wenn jemand anderes
 * sein Konto übernehmen will).
 *
 *   anfordern()    schickt den Link an die neue Adresse und die Benachrichtigung an die alte. Nichts ändert sich.
 *   bestaetigen()  setzt die neue Adresse ab heute und ändert den Anmeldenamen des Kontos (users.email) mit.
 *
 * Es gibt keine Tabelle für offene Anfragen: Der Link ist signiert, kurz gültig und kann nur einmal benutzt
 * werden, und er nennt das Konto, die bisherige und die neue Adresse. Hat sich die Adresse inzwischen anders
 * geändert, gilt er nicht mehr. Wer den Link öffnet, muss im Portal mit demselben Konto angemeldet sein.
 *
 * Wie bei Anmeldelink und Registrierung antwortet das Portal immer gleich, ob die neue Adresse schon zu einem
 * anderen Zugang gehört oder nicht; im zweiten Fall geht nur keine Mail raus.
 *
 * Konten mit einer Rolle in der Verwaltung ändern ihre Adresse nicht im Portal (Sicherheitsprüfung 19.11.2026,
 * M1): An diese Adresse gehen Kennwort-Reset, Prüfwert und Nachkontrollen, im Portal fehlt aber der zweite
 * Faktor. Für sie ändert die Verwaltung die Adresse (mit Zwei-Faktor-Anmeldung).
 */
final class EigeneEmail
{
    /** Stunden, die der Bestätigungslink gilt: Schutzregel, darum fest (5.12) */
    public const int LINK_STUNDEN = 24;

    public function __construct(
        private readonly Partnerverwaltung $partner,
        private readonly Aenderungsmeldungen $meldungen,
        private readonly Systemnachricht $nachricht,
    ) {}

    /** Die E-Mail-Adresse, die heute für die Person gilt (die ihres Anmeldenamens, sonst die Versandadresse, partner_email). */
    public function aktuelle(int $partnerId, ?string $anmeldename = null): ?string
    {
        $adressen = array_column(DB::select('select e.adresse from partner_email(?, ?::date) e order by e.rang', [$partnerId, now()->toDateString()]), 'adresse');
        foreach ($adressen as $adresse) {
            if ($anmeldename !== null && Str::lower((string) $adresse) === Str::lower($anmeldename)) {
                return (string) $adresse;
            }
        }

        return $adressen === [] ? null : (string) $adressen[0];
    }

    /** Hat das Konto heute oder künftig eine Rolle in der Verwaltung? Dann ändert es die Adresse nicht im Portal (M1). */
    public function istVerwaltungskonto(User $user): bool
    {
        return DB::table('rolle_zuweisung')->where('user_id', $user->id)->where('status', 'aktiv')
            ->whereRaw('(upper_inf(gueltig) or upper(gueltig) > current_date)')->exists();
    }

    /**
     * Schickt den Bestätigungslink an die neue Adresse, sofern sie nicht schon zu einem anderen Zugang gehört.
     *
     * @throws \DomainException bei einem Konto mit Rolle in der Verwaltung (M1)
     */
    public function anfordern(User $user, int $partnerId, string $neu): void
    {
        $this->nurOhneRolle($user);
        $neu = Str::lower(trim($neu));
        $alt = Str::lower((string) ($this->aktuelle($partnerId, $user->email) ?? $user->email));
        if ($neu === $alt || User::query()->whereRaw('lower(email) = ?', [$neu])->where('id', '<>', $user->id)->exists()) {
            return;
        }

        $link = URL::temporarySignedRoute('portal.kontaktdaten.email.bestaetigen', now()->addHours(self::LINK_STUNDEN),
            ['konto' => $user->id, 'von' => $alt, 'neu' => $neu]);
        $this->nachricht->eilig($neu, 'Bitte bestätigen Sie Ihre neue E-Mail-Adresse', 'portal.mail.email-bestaetigen',
            ['link' => $link, 'stunden' => self::LINK_STUNDEN], $partnerId);
        $this->senden($alt, 'Anfrage: neue E-Mail-Adresse im Mitgliederportal', 'portal.mail.email-anfrage', ['neu' => $neu], $partnerId);
    }

    /**
     * Löst den Link ein. Der Aufrufer hat Signatur und Ablauf schon geprüft (Middleware „signed“).
     *
     * @throws \DomainException wenn der Link schon benutzt, überholt oder nicht für dieses Konto ist
     */
    public function bestaetigen(User $user, int $partnerId, string $signatur, string $von, string $neu): void
    {
        $this->nurOhneRolle($user);
        $neu = Str::lower(trim($neu));
        $von = Str::lower(trim($von));
        $aktuell = $this->aktuelle($partnerId, $user->email);
        if ($aktuell === null || Str::lower($aktuell) !== $von) {
            throw new \DomainException('Dieser Link gilt nicht mehr: Ihre E-Mail-Adresse hat sich inzwischen geändert. Bitte fordern Sie die Änderung noch einmal an.');
        }
        if (User::query()->whereRaw('lower(email) = ?', [$neu])->where('id', '<>', $user->id)->exists()) {
            throw new \DomainException('Diese E-Mail-Adresse gehört schon zu einem anderen Zugang. Bitte wählen Sie eine andere.');
        }
        // Einmal verwendbar: Der erste Aufruf merkt sich die Signatur bis zum Ablauf des Links
        if (! Cache::add('portal-email-link:'.hash('sha256', $signatur), true, now()->addHours(self::LINK_STUNDEN + 1))) {
            throw new \DomainException('Dieser Link wurde schon benutzt.');
        }

        $heute = now()->toDateString();
        $bisherige = $this->meldungen->bisherigeAdressen($partnerId);
        DB::transaction(function () use ($user, $partnerId, $von, $neu, $heute): void {
            Kontext::vorrang(Aenderungsart::Fortschreibung, Quelle::Portal, 'E-Mail-Adresse im Portal geändert', null, function () use ($user, $partnerId, $von, $neu, $heute): void {
                $anker = (int) DB::scalar('select email_adresse_id from partner_zur_email(?, ?::date) where partner_id = ?', [$von, $heute, $partnerId]);
                $this->partner->fortschreiben(Merkmalsgruppe::Email, $anker, $heute,
                    ['adresse' => $neu, 'bestaetigt_am' => now()->toDateTimeString(), 'unzustellbar_seit' => null],
                    Folgezustaende::Erhalten, 'E-Mail-Adresse im Portal geändert; neue Adresse per Link bestätigt');
                // Die Adresse ist der Anmeldename: Anmeldelinks gehen künftig an die neue Adresse
                $user->forceFill(['email' => $neu])->save();
            });
        });

        $this->meldungen->melden($partnerId, 'Ihre E-Mail-Adresse', [
            "Neue Adresse: {$neu}",
            "Bisherige Adresse: {$von}",
            'Mit der neuen Adresse melden Sie sich künftig im Portal an; das Kennwort bleibt.',
        ], [$von, ...$bisherige]);
    }

    private function nurOhneRolle(User $user): void
    {
        if ($this->istVerwaltungskonto($user)) {
            throw new \DomainException('Ihr Zugang hat eine Aufgabe in der Verwaltung. Die E-Mail-Adresse ändert deshalb die Mitgliederverwaltung, nicht das Portal.');
        }
    }

    /**
     * @param  view-string  $ansicht
     * @param  array<string, mixed>  $daten
     */
    private function senden(string $an, string $betreff, string $ansicht, array $daten, ?int $partnerId = null): void
    {
        $this->nachricht->senden($an, $betreff, $ansicht, $daten, $partnerId);
    }
}
