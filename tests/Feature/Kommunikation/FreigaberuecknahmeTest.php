<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Kommunikation\Ausgang;
use App\Kommunikation\Briefstapel;
use App\Kommunikation\Freigaberuecknahme;
use App\Kommunikation\Nachrichtbearbeitung;
use App\Kommunikation\PersoenlicheNachrichten;
use App\Kommunikation\Vorlagen;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Freigabe eines noch nicht gedruckten Briefs zurücknehmen (Fachkonzept 11.3, E-57). Daten erfunden. */
final class FreigaberuecknahmeTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $ich;

    private int $partner;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('local');
        $this->travelTo('2026-05-04 10:00');
        $this->ich = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->ich, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->ich);
        foreach (['email', 'brief'] as $kanal) {
            app(Vorlagen::class)->anlegen('persoenlich', $kanal, '2026-01-01', 'Persönlich', '{{betreff}}', "{{briefanrede}},\n\n{{nachrichtentext}}");
        }
        $this->partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Eva', 'nachname' => 'Beispiel'],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim'], email: 'eva@example.org');
    }

    private function freigegeben(string $kanal, string $betreff = 'Ihr Helferdienst'): int
    {
        $id = app(PersoenlicheNachrichten::class)->senden($this->partner, $kanal, $betreff, 'danke für Ihre Hilfe.');
        app(Ausgang::class)->freigeben($this->ich->id, [$id]);

        return $id;
    }

    private function hindernis(int $id): ?string
    {
        return app(Freigaberuecknahme::class)->moeglich($this->ich->id, $id)['hindernis'];
    }

    #[Test]
    public function der_brief_liegt_wieder_im_ausgang_und_laesst_sich_bearbeiten(): void
    {
        $id = $this->freigegeben('brief');
        $dienst = app(Freigaberuecknahme::class);

        $this->assertSame(['hindernis' => null, 'stapel' => null, 'weitere' => 0], $dienst->moeglich($this->ich->id, $id));
        $this->assertNull($dienst->zuruecknehmen($this->ich->id, $id, ' Tippfehler '));

        $this->assertSame([], app(Briefstapel::class)->wartend(), 'kommt nicht mehr in den nächsten Stapel');
        $this->assertSame('Schrift', app(Ausgang::class)->offen()[0]->zurueckgenommen);
        $this->assertSame([['Schrift', 'Schrift', 'Tippfehler']], array_map(fn (\stdClass $r): array => [$r->name, $r->freigegeben_von_name, $r->grund], $dienst->verlauf($id)));

        app(Nachrichtbearbeitung::class)->speichern($this->ich->id, $id, 'Berichtigt', 'Neuer Text.');
        app(Ausgang::class)->freigeben($this->ich->id, [$id]);
        $this->assertSame(['Berichtigt'], array_column(app(Briefstapel::class)->wartend(), 'betreff'));
    }

    #[Test]
    public function aus_einem_ungedruckten_stapel_setzt_fundus_die_uebrigen_neu(): void
    {
        $eins = $this->freigegeben('brief', 'Erster');
        $zwei = $this->freigegeben('brief', 'Zweiter');
        $stapel = app(Briefstapel::class);
        $alt = $stapel->erstellen(null);
        $dienst = app(Freigaberuecknahme::class);

        $this->assertSame(['hindernis' => null, 'stapel' => $alt, 'weitere' => 1], $dienst->moeglich($this->ich->id, $eins));
        $neu = $dienst->zuruecknehmen($this->ich->id, $eins);
        $this->assertNotNull($neu);
        $this->assertSame([$zwei], DB::table('briefstapel_brief')->where('briefstapel_id', $neu)->pluck('nachricht_id')->all());
        $this->assertNotNull(DB::table('briefstapel')->where('id', $alt)->value('ersetzt_am'));
        $this->assertStringStartsWith('%PDF', $stapel->datei($alt), 'der alte Stapel bleibt als Nachweis');

        // Der letzte Brief: kein neuer Stapel
        $this->assertNull($dienst->zuruecknehmen($this->ich->id, $zwei));

        // Nach der neuen Freigabe wieder ganz normal in einen Stapel; gedruckt ist Schluss
        app(Ausgang::class)->freigeben($this->ich->id, [$eins]);
        $dritter = $stapel->erstellen(null);
        $stapel->gedruckt($dritter, '2026-05-04');
        $this->assertStringContainsString('schon gedruckt', (string) $this->hindernis($eins));
        $stapel->zurPost($dritter, '2026-05-04');
        $this->assertStringContainsString('zur Post', (string) $this->hindernis($eins));
        $this->expectException(\DomainException::class);
        $dienst->zuruecknehmen($this->ich->id, $eins);
    }

    #[Test]
    public function nicht_bei_mails_wartenden_und_ohne_recht(): void
    {
        $this->assertStringContainsString('E-Mail', (string) $this->hindernis($this->freigegeben('email')));
        $wartet = app(PersoenlicheNachrichten::class)->senden($this->partner, 'brief', 'Wartet', 'Text');
        $this->assertStringContainsString('nicht freigegeben', (string) $this->hindernis($wartet));

        $brief = $this->freigegeben('brief');
        $ohne = $this->mitZweitemFaktor($this->konto('Ohne'));
        $this->assertNotNull(app(Freigaberuecknahme::class)->moeglich($ohne->id, $brief)['hindernis']);
    }

    /** Die Erinnerung zählt ab der Rücknahme, sonst käme sie Minuten danach */
    #[Test]
    public function erinnerung_zaehlt_ab_der_ruecknahme(): void
    {
        $id = $this->freigegeben('brief');
        app(Freigaberuecknahme::class)->zuruecknehmen($this->ich->id, $id);
        // Der Zeitpunkt der Rücknahme kommt aus der Datenbank (heute), nicht aus der gestellten Uhr
        $this->travelTo(now()->parse((string) DB::table('nachricht_ruecknahme')->value('zurueckgenommen_am'))->addMinutes(10));
        $this->assertSame(0, app(Ausgang::class)->erinnern());
        $this->travel(1)->days();
        $this->assertSame(1, app(Ausgang::class)->erinnern());
    }

    #[Test]
    public function die_datenbank_nimmt_nur_mit_vermerk_und_ohne_stapel_zurueck(): void
    {
        $leeren = fn (int $id) => DB::table('nachricht_ausgang')->where('nachricht_id', $id)->update(['entschieden_am' => null, 'entschieden_von' => null, 'entscheidung' => null]);
        $vermerk = fn (int $id) => DB::insert('insert into nachricht_ruecknahme (nachricht_id, freigegeben_am, freigegeben_von, zurueckgenommen_von)
            select nachricht_id, entschieden_am, entschieden_von, ? from nachricht_ausgang where nachricht_id = ?', [$this->ich->id, $id]);
        $brief = $this->freigegeben('brief');
        $gestapelt = $this->freigegeben('brief');
        app(Briefstapel::class)->erstellen(null, $gestapelt);
        $mail = $this->freigegeben('email');
        $verworfen = app(PersoenlicheNachrichten::class)->senden($this->partner, 'brief', 'Weg', 'Text');
        app(Ausgang::class)->verwerfen($this->ich->id, [$verworfen]);

        foreach ([
            'ohne Vermerk' => fn () => $leeren($brief),
            'im Stapel' => fn () => [$vermerk($gestapelt), $leeren($gestapelt)],
            'Mail' => fn () => [$vermerk($mail), $leeren($mail)],
            'verworfen' => fn () => [$vermerk($verworfen), $leeren($verworfen)],
            'umentscheiden' => fn () => DB::table('nachricht_ausgang')->where('nachricht_id', $brief)->update(['entscheidung' => 'verworfen']),
            'Vermerk ändern' => fn () => [$vermerk($brief), DB::table('nachricht_ruecknahme')->update(['grund' => 'x'])],
        ] as $was => $schritt) {
            try {
                DB::transaction($schritt);
                $this->fail($was);
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
