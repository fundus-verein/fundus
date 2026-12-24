<?php

declare(strict_types=1);

namespace App\Zugang;

use App\Einrichtung\Betriebsphase;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Die Ersteinrichtung bei der Installation (Fachkonzept 4.2, I65, 5.12, E-38).
 *
 * Es genügt ein Konto: der Administrator (keine Fachrechte, aber Vereinsparameter und Benutzer verwalten). Er
 * richtet den Verein allein ein, solange dieser „in Einrichtung“ ist: Die Zweitfreigaben ruhen, auch für die
 * Rollenvergabe. Den Vorsitz legt er danach in der Oberfläche an, mit dem Recht „Einrichtung abnehmen“. Der
 * Vorsitz nimmt den vorgelegten Einrichtungsstand ab (Verwaltung › Abnahme); erst danach gilt der Normalbetrieb.
 *
 * Wer will, kann den Vorsitz schon hier mit anlegen (zweites Konto für eine zweite Person).
 * Beide Konten bekommen eine Person (Partner), weil jedes Konto zu einer Person gehört.
 *
 * Geht nur, solange es keine einzige Rollenzuweisung gibt (die Datenbank prüft das ebenfalls),
 * und steht als "Ersteinrichtung" im Protokoll.
 */
final class Ersteinrichtung
{
    public function moeglich(): bool
    {
        return ! (bool) DB::scalar('select exists (select 1 from rolle_zuweisung)');
    }

    /**
     * @param  string|null  $grundlage  z. B. "Wahl in der Mitgliederversammlung vom 14.03.2026"
     * @return array{administrator: User, vorsitz: ?User, link: ?string} link: Status des Kennwort-Links an den Vorsitz
     */
    public function einrichten(
        string $adminName,
        string $adminEmail,
        #[\SensitiveParameter] string $adminKennwort,
        ?string $vorsitzName = null,
        ?string $vorsitzEmail = null,
        ?string $vorsitzAb = null,
        ?string $grundlage = null,
    ): array {
        if (! $this->moeglich()) {
            throw new RollenvergabeNichtMoeglich('Es gibt bereits Rollen; weitere vergibt man in der Oberfläche, mit Freigabe.');
        }
        $mitVorsitz = filled($vorsitzName) && filled($vorsitzEmail);
        $adminEmail = mb_strtolower(trim($adminEmail));
        $vorsitzEmail = $mitVorsitz ? mb_strtolower(trim((string) $vorsitzEmail)) : null;
        $vorsitzAb ??= now()->toDateString();
        if ($mitVorsitz && $adminEmail === $vorsitzEmail) {
            throw new RollenvergabeNichtMoeglich('Administrator und Vorsitz müssen zwei verschiedene Personen sein, sonst kann niemand freigeben.');
        }

        [$admin, $vorsitz] = DB::transaction(function () use ($adminName, $adminEmail, $adminKennwort, $vorsitzName, $vorsitzEmail, $vorsitzAb, $grundlage): array {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Konsole, 'Ersteinrichtung', bezug: $grundlage);

            $admin = User::create(['name' => trim($adminName), 'email' => $adminEmail, 'password' => $adminKennwort]);
            // Zufälliges Kennwort, das niemand kennt; der Vorsitz setzt sein eigenes über den Link.
            $vorsitz = $vorsitzEmail === null ? null
                : User::create(['name' => trim((string) $vorsitzName), 'email' => $vorsitzEmail, 'password' => Str::password(40)]);

            // Jedes Konto gehört zu einer Person (18.11.2026), auch das des Administrators. Es gibt
            // noch keine Partner, darum legt die Ersteinrichtung sie als Personen an.
            $heute = now()->toDateString();
            foreach (array_filter([$admin, $vorsitz]) as $konto) {
                $partnerId = app(Partnerverwaltung::class)->personAnlegen($heute, Benutzerkonten::namensteile($konto->name), email: $konto->email,
                    quelle: Quelle::Konsole, kommentar: 'Ersteinrichtung');
                Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Konsole, 'Ersteinrichtung', bezug: $grundlage);
                DB::insert('insert into benutzer_partner (user_id, partner_id, gueltig) values (?, ?, daterange(?::date, null))', [$konto->id, $partnerId, $heute]);
            }

            // Heute nach der Uhr der Anwendung, nicht current_date der Datenbank: So rechnet
            // Fundus überall (Rollenvergabe::heute), und Tests mit festem Datum bleiben stabil.
            DB::insert(
                "insert into rolle_zuweisung (user_id, rolle, gueltig, status, ersteinrichtung, begruendung)
                 values (?, 'administrator', daterange(?::date, null), 'aktiv', true, 'Ersteinrichtung')",
                [$admin->id, $heute],
            );
            if ($vorsitz !== null) {
                DB::insert(
                    "insert into rolle_zuweisung (user_id, rolle, gueltig, status, ersteinrichtung, begruendung)
                     values (?, 'vorsitz', daterange(?::date, null), 'aktiv', true, ?)",
                    [$vorsitz->id, $vorsitzAb, $grundlage ?? 'Ersteinrichtung'],
                );
            }

            // Ab hier ist der Verein „in Einrichtung“: Zweitfreigaben ruhen, bis der Vorstand abnimmt (E-38)
            app(Betriebsphase::class)->beginnen($grundlage);

            return [$admin, $vorsitz];
        });

        return [
            'administrator' => $admin,
            'vorsitz' => $vorsitz,
            'link' => $vorsitz === null ? null : app(KennwortLink::class)->senden((string) $vorsitzEmail),
        ];
    }
}
