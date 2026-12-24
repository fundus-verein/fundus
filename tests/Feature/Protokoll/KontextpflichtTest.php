<?php

declare(strict_types=1);

namespace Tests\Feature\Protokoll;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/**
 * Kontextpflicht im Änderungsprotokoll (E-07, Migration 2027_04_19_100000_protokoll_kontextpflicht; Prüfung 30.11.2026).
 *
 * Jede protokollierte Änderung gehört zu einem Vorgang (Kontext::vorgang). Die Tests schalten die Pflicht für ihre
 * Verbindung ein (Tests\TestCase); im Betrieb ist sie vorerst aus. Hier: die Sperre selbst und die Schreibpfade, die
 * Laravel und Filament an den Diensten vorbei nehmen (Merk-Token, Kennwort-Hash, zweiter Faktor).
 */
final class KontextpflichtTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    #[Test]
    public function ohne_vorgang_lehnt_der_trigger_ab(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ohne Vorgang');
        DB::insert('insert into buchungskategorie default values');
    }

    #[Test]
    public function ohne_den_schalter_bleibt_es_beim_eintrag_ohne_aenderungsart(): void
    {
        // So läuft es heute im Betrieb: kein Abbruch, aber ein Eintrag ohne Änderungsart
        DB::select("select set_config('fundus.kontext_pflicht', '', false)");
        $user = Kontextpflicht::testaufbau(fn () => User::factory()->create());
        DB::table('users')->where('id', $user->id)->update(['name' => 'Ohne Vorgang']);

        $eintrag = DB::selectOne("select aenderungsart, quelle from aenderungsprotokoll where tabelle = 'users' and datensatz = ? order by lfd_nr desc limit 1", [(string) $user->id]);
        $this->assertNull($eintrag->aenderungsart);
        $this->assertNull($eintrag->quelle);
    }

    #[Test]
    public function das_merk_token_allein_kommt_nicht_ins_protokoll(): void
    {
        $user = $this->konto('Bleibt angemeldet');
        $zaehlen = fn (): int => (int) DB::scalar("select count(*) from aenderungsprotokoll where tabelle = 'users' and datensatz = ?", [(string) $user->id]);
        $vorher = $zaehlen();

        // Laravel schreibt das Merk-Token bei jeder An- und Abmeldung selbst, ohne Vorgang (Kontextpflicht greift nicht)
        Auth::guard('web')->getProvider()->updateRememberToken($user, 'neues-token');
        $this->assertSame('neues-token', DB::table('users')->where('id', $user->id)->value('remember_token'));
        $this->assertSame($vorher, $zaehlen(), 'Ein UPDATE nur am Merk-Token gehört nicht ins Protokoll.');

        // Jede andere Änderung an users steht weiter im Protokoll
        $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
        $this->assertSame($vorher + 1, $zaehlen());
    }

    #[Test]
    public function zweiter_faktor_und_kennwort_hash_stehen_mit_vorgang_im_protokoll(): void
    {
        $user = $this->konto('Merkt sich');

        // Filament speichert den zweiten Faktor über das Modell
        $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
        $this->assertSame('Zweiter Faktor eingerichtet', $this->letzterVorgang($user));
        $user->saveAppAuthenticationRecoveryCodes(['a', 'b']);
        $this->assertSame('Wiederherstellungscodes geändert', $this->letzterVorgang($user));

        // Ein veralteter Kennwort-Hash wird bei der Anmeldung neu berechnet (hier erzwungen; die Tests hashen billig)
        Auth::guard('web')->getProvider()->rehashPasswordIfRequired($user, ['password' => 'password'], force: true);
        $this->assertSame('Anmeldung: Kennwort-Hash erneuert', $this->letzterVorgang($user));
    }

    private function letzterVorgang(User $user): ?string
    {
        return DB::scalar("select vorgang from aenderungsprotokoll where tabelle = 'users' and datensatz = ? order by lfd_nr desc limit 1", [(string) $user->id]);
    }
}
