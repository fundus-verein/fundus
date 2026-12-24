<?php

declare(strict_types=1);

namespace Tests\Feature\Vorstand;

use App\Gruppen\Gruppen;
use App\Kommunikation\Aussendungen;
use App\Kommunikation\Vorlagen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\GeboreneStimmberechtigte;
use App\Vorstand\Versammlungen;
use App\Zugang\Rolle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Mitgliederversammlung: Einladung mit Fristprüfung, Tagesordnung, Teilnehmerliste (Fachkonzept 14.1, I71). Daten erfunden. */
final class VersammlungenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Versammlungen $mv;

    private Aussendungen $aussendungen;

    private User $schrift;

    /** @var array{email: int, brief: int} */
    private array $vorlagen;

    private int $mitgliedsart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        $this->mv = app(Versammlungen::class);
        $this->aussendungen = app(Aussendungen::class);
        $this->schrift = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($this->schrift, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($this->schrift);

        $v = app(Vorlagen::class);
        $this->vorlagen = [
            'email' => $v->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung MV', 'Einladung', "{{briefanrede}},\n\nwir laden ein."),
            'brief' => $v->anlegen('einladung_mv', 'brief', '2026-01-01', 'Einladung MV (Brief)', 'Einladung', "{{briefanrede}},\n\nwir laden ein."),
        ];
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2010-01-01', 'Ordentlich', true, true);
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Satzung (Test)', kommentar: 'Test', heute: '2020-01-01');
    }

    private function mitglied(string $nachname, ?string $email, string $ab = '2020-01-01'): int
    {
        $id = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Eva', 'nachname' => $nachname],
            anschrift: ['strasse' => 'Testweg 1', 'plz' => '68159', 'ort' => 'Mannheim'], email: $email);
        app(Mitgliederverwaltung::class)->aufnehmen($id, $ab, $this->mitgliedsart);

        return $id;
    }

    /** @param  list<int>  $partner */
    private function einladung(array $partner, string $versandtag, bool $freigeben = true): int
    {
        $gruppen = app(Gruppen::class);
        $gruppe = $gruppen->anlegen('Kreis '.uniqid(), '2020-01-01');
        $gruppen->aufnehmen($gruppe, $partner, '2020-01-01');
        $id = $this->aussendungen->vorbereiten('einladung_mv', 'MV 2026', ['gruppe' => $gruppe], $this->vorlagen, '2026-05-04', $versandtag);
        if ($freigeben) {
            $this->aussendungen->freigeben($id);
        }

        return $id;
    }

    private function versammlung(string $datum = '2026-06-30', string $form = 'praesenz', ?string $zugang = null): int
    {
        return $this->mv->anlegen('ordentlich', $datum, '19:00', 'Aula der Schule', $form, $zugang, '2026-06-01');
    }

    private function zeile(int $versammlungId, int $partnerId): int
    {
        return (int) DB::table('versammlung_teilnahme')->where(['versammlung_id' => $versammlungId, 'partner_id' => $partnerId])->value('id');
    }

    private function fehler(callable $aufruf): string
    {
        try {
            $aufruf();
        } catch (\DomainException $e) {
            return $e->getMessage();
        }
        $this->fail('Regel nicht gegriffen');
    }

    #[Test]
    public function anlegen_prueft_termin_stichtag_und_virtuelle_form(): void
    {
        $this->assertStringContainsString('Vergangenheit', $this->fehler(fn () => $this->mv->anlegen('ordentlich', '2026-05-01', '19:00', 'Aula', 'praesenz', null, '2026-04-01')));
        $this->assertStringContainsString('nach dem Termin', $this->fehler(fn () => $this->mv->anlegen('ordentlich', '2026-06-30', '19:00', 'Aula', 'praesenz', null, '2026-07-01')));
        $this->assertStringContainsString('Grundlage in der Satzung', $this->fehler(fn () => $this->mv->anlegen('ordentlich', '2026-06-30', '19:00', 'Online', 'virtuell', 'https://meeting.example/x', '2026-06-01')));

        $this->parameter('versammlung.virtuell_zulaessig', true);
        $this->assertGreaterThan(0, $this->mv->anlegen('ausserordentlich', '2026-06-30', '19:00', 'Online', 'virtuell', 'https://meeting.example/x', '2026-06-01'));
    }

    #[Test]
    public function die_tagesordnung_ist_lueckenlos_nummeriert_und_nach_der_einladung_fest(): void
    {
        $id = $this->versammlung();
        $this->mv->topHinzufuegen($id, 'Begrüßung');
        $zwei = $this->mv->topHinzufuegen($id, 'Jahresbericht', 'Bericht des Vorstands');
        $this->mv->topHinzufuegen($id, 'Kassenbericht');
        $this->mv->topAendern($zwei, 'Jahresbericht des Vorstands', null);

        $this->mv->topEntfernen($zwei);
        $this->assertSame([[1, 'Begrüßung'], [2, 'Kassenbericht']], array_map(fn ($t): array => [(int) $t->nummer, $t->titel], $this->mv->tagesordnung($id)));

        $mitglied = $this->mitglied('Weber', 'eva@example.org');
        $this->mv->einladen($id, $this->einladung([$mitglied], '2026-05-10'));

        $this->assertStringContainsString('nicht mehr', $this->fehler(fn () => $this->mv->topHinzufuegen($id, 'Verschiedenes')));
        foreach (['insert into versammlung_top (versammlung_id, nummer, titel) values (?, 9, \'X\')', 'delete from versammlung_top where versammlung_id = ?'] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql, [$id]));
                $this->fail('Die Datenbank hätte die Änderung ablehnen müssen');
            } catch (QueryException $e) {
                $this->assertStringContainsString('nach der Einladung nicht mehr', $e->getMessage());
            }
        }
    }

    #[Test]
    public function ohne_tagesordnung_und_ohne_freigegebene_aussendung_ist_keine_einladung_moeglich(): void
    {
        $id = $this->versammlung();
        $mitglied = $this->mitglied('Weber', 'eva@example.org');
        $offen = $this->einladung([$mitglied], '2026-05-10', freigeben: false);

        $ergebnis = $this->mv->pruefen($id, $offen);
        $this->assertCount(2, $ergebnis['fehler']);
        $this->assertStringContainsString('Ohne Tagesordnung', $ergebnis['fehler'][0]);
        $this->assertStringContainsString('noch nicht freigegeben', $ergebnis['fehler'][1]);
        $this->assertSame('2026-06-16', $ergebnis['spaetestens_am'], '14 Tage vor dem 30.06.');
        $this->assertStringContainsString('Aussendung', $this->mv->pruefen($id, null)['fehler'][1]);
    }

    #[Test]
    public function die_einladungsfrist_wird_gegen_den_versandtag_geprueft(): void
    {
        $id = $this->versammlung();
        $this->mv->topHinzufuegen($id, 'Begrüßung');
        $mitglied = $this->mitglied('Weber', 'eva@example.org');

        // 14 Tage vor dem 30.06. ist der 16.06.: am 17.06. ist es zu spät, am 16.06. genau recht
        $spaet = $this->einladung([$mitglied], '2026-06-17');
        $this->assertStringContainsString('Frist von 14 Tagen ist nicht eingehalten', $this->fehler(fn () => $this->mv->einladen($id, $spaet)));
        $this->mv->einladen($id, $this->einladung([$mitglied], '2026-06-16'));

        $v = $this->mv->versammlung($id);
        $this->assertSame('eingeladen', $v->status);
        $this->assertSame(14, (int) $v->einladungsfrist_tage);
        $this->assertSame('absendung', $v->einladungsfrist_beginn);
    }

    #[Test]
    public function laeuft_die_frist_ab_zugang_kommt_bei_briefen_die_postlaufzeit_dazu(): void
    {
        $this->parameter('versammlung.einladungsfrist_beginn', 'ab Zugang');
        $this->parameter('versammlung.postlaufzeit_tage', 3);
        $id = $this->versammlung();
        $this->mv->topHinzufuegen($id, 'Begrüßung');

        $nurMail = $this->mitglied('Mail', 'eva@example.org');
        $post = $this->mitglied('Post', null);

        // Mit einem Brief: Versand am 16.06. plus 3 Tage Post ist zu spät; mit E-Mail allein am 16.06. recht
        $mitBrief = $this->einladung([$nurMail, $post], '2026-06-16');
        $this->assertStringContainsString('plus Postlaufzeit', $this->fehler(fn () => $this->mv->einladen($id, $mitBrief)));
        $this->assertSame([], $this->mv->pruefen($id, $this->einladung([$nurMail], '2026-06-16'))['fehler']);
        $this->assertSame([], $this->mv->pruefen($id, $this->einladung([$nurMail, $post], '2026-06-13'))['fehler']);
    }

    #[Test]
    public function mitglieder_ohne_versandweg_werden_als_hinweis_gemeldet(): void
    {
        $id = $this->versammlung();
        $this->mv->topHinzufuegen($id, 'Begrüßung');
        $drin = $this->mitglied('Drin', 'drin@example.org');
        $this->mitglied('Vergessen', 'vergessen@example.org');

        $ergebnis = $this->mv->pruefen($id, $this->einladung([$drin], '2026-05-10'));

        $this->assertSame([], $ergebnis['fehler'], 'Ein Hinweis verhindert die Einladung nicht');
        $this->assertCount(1, $ergebnis['hinweise']);
        $this->assertStringContainsString('Eva Vergessen', $ergebnis['hinweise'][0]);
    }

    #[Test]
    public function hybrid_braucht_den_zugangsweg_in_der_einladung(): void
    {
        $id = $this->versammlung(form: 'hybrid');
        $this->mv->topHinzufuegen($id, 'Begrüßung');
        $mitglied = $this->mitglied('Weber', 'eva@example.org');

        $this->assertStringContainsString('Zugangsweg', $this->fehler(fn () => $this->mv->einladen($id, $this->einladung([$mitglied], '2026-05-10'))));

        $this->mv->aendern($id, 'ordentlich', '2026-06-30', '19:00', 'Aula der Schule', 'hybrid', 'https://meeting.example/mv', '2026-06-01');
        $this->mv->einladen($id, $this->einladung([$mitglied], '2026-05-10'));
        $this->assertSame('eingeladen', $this->mv->versammlung($id)->status);
    }

    #[Test]
    public function nach_der_einladung_aendert_sich_ihr_inhalt_nicht_mehr(): void
    {
        $id = $this->versammlung();
        $this->mv->topHinzufuegen($id, 'Begrüßung');
        $mitglied = $this->mitglied('Weber', 'eva@example.org');
        $this->mv->einladen($id, $this->einladung([$mitglied], '2026-05-10'));

        // Eine spätere Änderung der Vereinsparameter ändert die festgehaltene Frist nicht
        $this->parameter('versammlung.einladungsfrist_tage', 30);
        $this->assertSame(14, (int) $this->mv->versammlung($id)->einladungsfrist_tage);

        $this->assertStringContainsString('nicht mehr', $this->fehler(fn () => $this->mv->aendern($id, 'ordentlich', '2026-07-01', '19:00', 'Aula', 'praesenz', null, '2026-06-01')));
        $this->assertStringContainsString('nicht mehr', $this->fehler(fn () => $this->mv->loeschen($id)));
        foreach (["update versammlung set ort = 'Turnhalle' where id = ?", 'delete from versammlung where id = ?', "update versammlung set status = 'geplant' where id = ?"] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql, [$id]));
                $this->fail('Die Datenbank hätte die Änderung ablehnen müssen');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function die_teilnehmerliste_ist_eine_momentaufnahme_mit_geborenen_stimmberechtigten(): void
    {
        $id = $this->versammlung();
        $this->mv->topHinzufuegen($id, 'Begrüßung');
        $weber = $this->mitglied('Weber', 'eva@example.org');
        $schulleitung = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Karl', 'nachname' => 'Rektor']);
        app(GeboreneStimmberechtigte::class)->besetzen('Schulleitung', $schulleitung, '2020-01-01');
        // Wer zugleich Mitglied und geboren stimmberechtigt ist, steht nur einmal da (I71)
        $doppelt = $this->mitglied('Doppelt', 'doppelt@example.org');
        app(GeboreneStimmberechtigte::class)->besetzen('Stellvertretung', $doppelt, '2020-01-01');

        $this->mv->einladen($id, $this->einladung([$weber], '2026-05-10'));
        $this->assertStringContainsString('noch nicht erreicht', $this->fehler(fn () => $this->mv->teilnehmerlisteErzeugen($id)));

        $this->travelTo('2026-06-01 09:00');
        $neu = $this->mitglied('Spaet', 'spaet@example.org', '2026-06-01');
        $this->assertSame(4, $this->mv->teilnehmerlisteErzeugen($id), 'Wer am Stichtag (heute) schon Mitglied ist, steht drauf');

        // Wer später Mitglied wird, steht nicht auf der Liste
        $nachzuegler = $this->mitglied('Nachzuegler', 'n@example.org', '2026-06-10');
        $liste = $this->mv->teilnehmer($id);
        $this->assertCount(4, $liste);
        $this->assertNotContains($nachzuegler, array_map(fn ($t): int => (int) $t->partner_id, $liste));
        $this->assertContains($neu, array_map(fn ($t): int => (int) $t->partner_id, $liste));
        $doppeltZeilen = array_values(array_filter($liste, fn ($t): bool => (int) $t->partner_id === $doppelt));
        $this->assertCount(1, $doppeltZeilen);
        $this->assertSame('Mitglied, Stellvertretung', $doppeltZeilen[0]->grund);

        $this->assertStringContainsString('schon erzeugt', $this->fehler(fn () => $this->mv->teilnehmerlisteErzeugen($id)));
        $this->assertSame(['stimmberechtigt' => 4, 'anwesend_stimmberechtigt' => 0, 'praesenz' => 0, 'online' => 0, 'gaeste' => 0], $this->mv->zahlen($id));
    }

    #[Test]
    public function gaeste_haben_keine_stimme_und_stimmberechtigte_bleiben_auf_der_liste(): void
    {
        $id = $this->versammlung();
        $this->mv->topHinzufuegen($id, 'Begrüßung');
        $weber = $this->mitglied('Weber', 'eva@example.org');
        $this->mv->einladen($id, $this->einladung([$weber], '2026-05-10'));
        $this->travelTo('2026-06-01 09:00');
        $this->mv->teilnehmerlisteErzeugen($id);

        $gast = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Gerd', 'nachname' => 'Gast']);
        $this->mv->gastHinzufuegen($id, $gast, 'Gast');
        $this->assertStringContainsString('schon auf der Teilnehmerliste', $this->fehler(fn () => $this->mv->gastHinzufuegen($id, $gast, 'Gast')));
        $this->assertStringContainsString('schon auf der Teilnehmerliste', $this->fehler(fn () => $this->mv->gastHinzufuegen($id, $weber, 'Gast')));
        $this->assertSame(1, $this->mv->zahlen($id)['gaeste']);

        $this->assertStringContainsString('bleibt auf der Liste', $this->fehler(fn () => $this->mv->gastEntfernen($this->zeile($id, $weber))));
        try {
            DB::transaction(fn () => DB::statement('update versammlung_teilnahme set stimmberechtigt = true where id = ?', [$this->zeile($id, $gast)]));
            $this->fail('Das Stimmrecht ist festgeschrieben');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Momentaufnahme', $e->getMessage());
        }

        $this->mv->gastEntfernen($this->zeile($id, $gast));
        $this->assertSame(0, $this->mv->zahlen($id)['gaeste']);
    }

    #[Test]
    public function anwesenheit_gibt_es_am_tag_und_online_nur_bei_hybrid(): void
    {
        $id = $this->versammlung(form: 'hybrid', zugang: 'https://meeting.example/mv');
        $this->mv->topHinzufuegen($id, 'Begrüßung');
        $weber = $this->mitglied('Weber', 'eva@example.org');
        $lang = $this->mitglied('Lang', 'lang@example.org');
        $this->mv->einladen($id, $this->einladung([$weber, $lang], '2026-05-10'));
        $this->travelTo('2026-06-01 09:00');
        $this->mv->teilnehmerlisteErzeugen($id);

        $this->assertStringContainsString('am Tag der Versammlung', $this->fehler(fn () => $this->mv->anwesenheitVermerken($this->zeile($id, $weber), 'praesenz')));

        $this->travelTo('2026-06-30 18:45');
        $this->mv->anwesenheitVermerken($this->zeile($id, $weber), 'praesenz');
        $this->mv->anwesenheitVermerken($this->zeile($id, $lang), 'online');
        $this->assertSame(['stimmberechtigt' => 2, 'anwesend_stimmberechtigt' => 2, 'praesenz' => 1, 'online' => 1, 'gaeste' => 0], $this->mv->zahlen($id));

        $this->mv->anwesenheitVermerken($this->zeile($id, $lang), null);
        $this->assertSame(1, $this->mv->zahlen($id)['anwesend_stimmberechtigt']);
    }

    #[Test]
    public function in_einer_praesenzversammlung_gibt_es_keine_online_teilnahme(): void
    {
        $id = $this->versammlung();
        $this->mv->topHinzufuegen($id, 'Begrüßung');
        $weber = $this->mitglied('Weber', 'eva@example.org');
        $this->mv->einladen($id, $this->einladung([$weber], '2026-05-10'));
        $this->travelTo('2026-06-30 18:45');
        $this->mv->teilnehmerlisteErzeugen($id);
        $zeile = (int) DB::table('versammlung_teilnahme')->where('versammlung_id', $id)->value('id');

        $this->assertStringContainsString('keine Online-Teilnahme', $this->fehler(fn () => $this->mv->anwesenheitVermerken($zeile, 'online')));
    }

    #[Test]
    public function nach_dem_abschluss_aendert_sich_nichts_mehr(): void
    {
        $id = $this->versammlung();
        $this->mv->topHinzufuegen($id, 'Begrüßung');
        $weber = $this->mitglied('Weber', 'eva@example.org');
        $this->mv->einladen($id, $this->einladung([$weber], '2026-05-10'));

        $this->travelTo('2026-06-30 18:45');
        $this->assertStringContainsString('Ohne Teilnehmerliste', $this->fehler(fn () => $this->mv->abschliessen($id)));
        $this->mv->teilnehmerlisteErzeugen($id);
        $zeile = (int) DB::table('versammlung_teilnahme')->where('versammlung_id', $id)->value('id');
        $this->mv->anwesenheitVermerken($zeile, 'praesenz');
        $this->mv->abschliessen($id);

        $this->assertSame('durchgefuehrt', $this->mv->versammlung($id)->status);
        $this->assertStringContainsString('noch nicht abgeschlossen', $this->fehler(fn () => $this->mv->anwesenheitVermerken($zeile, null)));
        $gast = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Gerd', 'nachname' => 'Gast']);
        $this->assertStringContainsString('nicht mehr', $this->fehler(fn () => $this->mv->gastHinzufuegen($id, $gast, 'Gast')));
        try {
            DB::transaction(fn () => DB::statement('update versammlung_teilnahme set anwesenheit = null where id = ?', [$zeile]));
            $this->fail('Die Liste ist nach der Versammlung fest');
        } catch (QueryException $e) {
            $this->assertStringContainsString('ändert sich nicht mehr', $e->getMessage());
        }
    }

    #[Test]
    public function eine_geplante_versammlung_ohne_einladung_darf_weg(): void
    {
        $id = $this->versammlung();
        $this->mv->topHinzufuegen($id, 'Begrüßung');

        $this->mv->loeschen($id);

        $this->assertSame(0, DB::table('versammlung')->count());
        $this->assertSame(0, DB::table('versammlung_top')->count());
    }

    #[Test]
    public function die_einladungsvorlage_setzt_ort_zeit_und_tagesordnung_der_versammlung_ein(): void
    {
        $vorlage = app(Vorlagen::class)->anlegen('einladung_mv', 'email', '2026-01-01', 'Einladung mit Angaben', 'Einladung zur MV am {{versammlung_datum}}',
            "{{briefanrede}},\n\nwir laden ein: {{versammlung_beginn}}, {{versammlung_ort}} ({{versammlung_form}}).\n\n{{tagesordnung}}");
        $mitglied = $this->mitglied('Weber', 'weber@example.org');
        $gruppen = app(Gruppen::class);
        $gruppe = $gruppen->anlegen('Kreis MV', '2020-01-01');
        $gruppen->aufnehmen($gruppe, [$mitglied], '2020-01-01');

        $id = $this->versammlung();
        $this->mv->topHinzufuegen($id, 'Begrüßung');
        $this->mv->topHinzufuegen($id, 'Wahlen', 'Vorstand und Kassenprüfung');

        // Ohne Versammlung wüsste Fundus nicht, was in den Text gehört
        $this->assertStringContainsString('Platzhalter der Versammlung', $this->fehler(fn () => $this->aussendungen->vorbereiten(
            'einladung_mv', 'MV 2026', ['gruppe' => $gruppe], ['email' => $vorlage], '2026-05-04', '2026-05-10')));
        $this->assertStringContainsString('nur zur Einladung', $this->fehler(fn () => $this->aussendungen->vorbereiten(
            'veranstaltungseinladung', 'Fest', ['gruppe' => $gruppe], ['email' => $vorlage], '2026-05-04', '2026-05-10', $id)));

        $aussendung = $this->aussendungen->vorbereiten('einladung_mv', 'MV 2026', ['gruppe' => $gruppe], ['email' => $vorlage], '2026-05-04', '2026-05-10', $id);
        $vorschau = $this->aussendungen->vorschau($aussendung, $mitglied);
        $this->assertSame('Einladung zur MV am Dienstag, 30.06.2026', $vorschau['betreff']);
        $this->assertStringContainsString('19:00 Uhr, Aula der Schule (Präsenz)', $vorschau['text']);
        $this->assertStringContainsString("TOP 1: Begrüßung\nTOP 2: Wahlen – Vorstand und Kassenprüfung", $vorschau['text']);

        $this->aussendungen->freigeben($aussendung);
        $nachricht = DB::table('nachricht')->where('aussendung_id', $aussendung)->first();
        $this->assertNotNull($nachricht);
        $this->assertStringContainsString('Aula der Schule', (string) $nachricht->inhalt_text);

        // Was in den Nachrichten steht, ändert sich nicht mehr
        $this->assertStringContainsString('schon freigegeben', $this->fehler(fn () => $this->mv->topHinzufuegen($id, 'Verschiedenes')));
        $this->assertStringContainsString('schon freigegeben', $this->fehler(fn () => $this->mv->aendern($id, 'ordentlich', '2026-06-30', '19:00', 'Anderer Ort', 'praesenz', null, '2026-06-01')));

        // Die Einladung passt nur zu ihrer Versammlung
        $andere = $this->versammlung('2026-07-15');
        $this->mv->topHinzufuegen($andere, 'Begrüßung');
        $this->assertStringContainsString('andere Versammlung', implode(' ', $this->mv->pruefen($andere, $aussendung)['fehler']));
        $this->assertSame([], $this->mv->pruefen($id, $aussendung)['fehler']);
        $this->mv->einladen($id, $aussendung);
    }
}
