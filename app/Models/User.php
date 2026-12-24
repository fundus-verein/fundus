<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Zugang\Berechtigungen;
use App\Zugang\Kontoanbieter;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Benutzerkonto für die Anmeldung.
 *
 * Rollen hängen nicht am Konto, sondern stehen zeitabhängig in `rolle_zuweisung`
 * (App\Zugang\Berechtigungen). Ein Konto kommt in die Verwaltung, wenn es heute
 * mindestens eine Rolle hat und nicht gesperrt ist; dann ist der zweite Faktor Pflicht.
 *
 * Zweiter Faktor: App-Code (TOTP) mit Wiederherstellungscodes. Das Geheimnis liegt
 * verschlüsselt in der Datenbank, die Wiederherstellungscodes einzeln gehasht und
 * zusätzlich verschlüsselt. Ins Änderungsprotokoll gelangt beides nie (nur "(geändert)").
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $gesperrt_ab
 * @property string|null $app_authentication_secret
 * @property array<string>|null $app_authentication_recovery_codes
 * @property string|null $zusammenfassung_takt eigene Wahl für die Zusammenfassung per E-Mail; null = Vorgabe der Rollen (11.3)
 */
#[Fillable(['name', 'email', 'password', 'zusammenfassung_takt'])]
#[Hidden(['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Typumwandlungen: Kennwort wird beim Setzen gehasht, Zwei-Faktor-Daten verschlüsselt.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'gesperrt_ab' => 'datetime',
            'password' => 'hashed',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
        ];
    }

    public function istGesperrt(): bool
    {
        return $this->gesperrt_ab !== null && $this->gesperrt_ab->isPast();
    }

    /** Filament fragt das bei der Anmeldung und bei jeder Anfrage. */
    public function canAccessPanel(Panel $panel): bool
    {
        return ! $this->istGesperrt()
            && app(Berechtigungen::class)->istVerwaltungskonto($this->id, now()->toDateString());
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[\SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->kontoSpeichern($secret === null ? 'Zweiter Faktor entfernt' : 'Zweiter Faktor eingerichtet');
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    /** @return ?array<string> */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /** @param  ?array<string>  $codes */
    public function saveAppAuthenticationRecoveryCodes(#[\SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes;
        $this->kontoSpeichern('Wiederherstellungscodes geändert');
    }

    /**
     * Filament speichert den zweiten Faktor über diese beiden Methoden, an keinem Dienst vorbei sonst. users ist
     * protokolliert; darum eigene Transaktion mit Vorgang (E-07, Kontextpflicht). Die Werte selbst sind geschützte
     * Spalten und erscheinen im Protokoll nur als „(geändert)“.
     */
    private function kontoSpeichern(string $vorgang): void
    {
        DB::transaction(function () use ($vorgang): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Kontoanbieter::quelle(), $vorgang, bezug: 'users:'.$this->id);
            $this->save();
        });
    }
}
