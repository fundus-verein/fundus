<?php

declare(strict_types=1);

namespace Tests\Feature\Antraege;

use App\Antraege\Antraege;
use App\Antraege\Antragsarten;
use App\Antraege\Antragsstatus;
use App\Antraege\Auszahlungen;
use App\Antraege\Foerderrichtlinie;
use App\Antraege\Verwendungsnachweise;
use App\Filament\Ablauf\Antragsablauf;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Filament\Seiten\Vorstand\Antragsakte;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sammelueberweisungen;
use App\Kassenbuch\Sphaere;
use App\Lastschrift\Bankverbindungen;
use App\Models\Kontoumsatz;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Projekte\Projektart;
use App\Projekte\Projekte;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Beschluesse;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Nach der Bewilligung: Auszahlung in Raten mit Zweitfreigabe, Verwendungsnachweis, Abschluss (Fachkonzept 13.7) */
final class AuszahlungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Antraege $antraege;

    private Auszahlungen $auszahlungen;

    private User $kasse;

    private User $vorsitz;

    private int $vorstand;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        $this->antraege = app(Antraege::class);
        $this->auszahlungen = app(Auszahlungen::class);
        $this->vorstand = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'V');

        // Kasse erfasst (Kassenbuch buchen), Vorsitz gibt frei und bearbeitet Anträge
        $this->kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($this->kasse, Rolle::Kasse, '2020-01-01');
        $this->vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($this->vorsitz, Rolle::Vorsitz, '2020-01-01');
        $this->actingAs($this->vorsitz);
    }

    /** Antrag über 800 €, bewilligt mit $betrag und Zusage versandt */
    private function zugesagt(string $betrag = '800.00', string $verfahren = 'sitzung'): int
    {
        $schule = app(Partnerverwaltung::class)->organisationAnlegen('2026-01-01', ['name' => 'Grundschule Auszahlung']);
        $art = $verfahren === 'einzelentscheidung' ? 'kleinfoerderung' : 'projektfoerderung';
        $id = $this->antraege->erfassen($schule, app(Antragsarten::class)->id($art), '2026-04-01', 'koerperschaft',
            'Theater-AG', 'Kostüme für die Theater-AG.', $betrag);
        if ($verfahren !== 'einzelentscheidung') {
            $this->antraege->statusWechseln($id, Antragsstatus::InVorpruefung);
            $this->antraege->statusWechseln($id, Antragsstatus::InBeratung);
        }
        $this->antraege->entscheiden($id, 'bewilligt', $this->vorstand, '2026-04-20', $verfahren, fristVerwendungsnachweis: '2026-09-30');
        $this->antraege->statusWechseln($id, Antragsstatus::ZusageVersandt);

        return $id;
    }

    private function freigabe(string $aktion, bool $an): void
    {
        app(Vereinsparameter::class)->festlegen("freigabe.{$aktion}", '2026-05-01', $an, grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2026-05-01');
    }

    #[Test]
    public function raten_mit_zweitfreigabe_bis_zum_abschluss(): void
    {
        $antrag = $this->zugesagt();

        // 1. Rate: die Kasse erfasst, der Vorsitz gibt frei
        $this->actingAs($this->kasse);
        $erste = $this->auszahlungen->erfassen($antrag, '500.00', '2026-05-04', '1. Rate');
        $this->assertSame('0.00', $this->auszahlungen->ausgezahlt($antrag), 'zählt erst mit der Freigabe');
        // „Nächster Schritt“ sagt, dass jetzt die zweite Person dran ist (Audit 22.12.2026, N9)
        $this->assertStringContainsString('Auszahlung freigeben (zweite Person)', (string) Antragsablauf::fuer($antrag)->naechster);
        $this->assertSame(Antragsstatus::ZusageVersandt, $this->antraege->status($antrag));
        try {
            $this->auszahlungen->freigeben($erste);
            $this->fail('Vier-Augen: nicht die erfassende Person');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('andere Person', $e->getMessage());
        }

        $this->actingAs($this->vorsitz);
        $this->auszahlungen->freigeben($erste);
        $this->assertSame(Antragsstatus::Ausgezahlt, $this->antraege->status($antrag));
        $this->assertSame('300.00', $this->auszahlungen->offen($antrag));

        // Mehr als bewilligt geht nicht
        $this->actingAs($this->kasse);
        try {
            $this->auszahlungen->erfassen($antrag, '300.01', '2026-05-10');
            $this->fail('über dem bewilligten Betrag');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('300,00 €', $e->getMessage());
        }

        // 2. Rate: vollständig → Verwendungsnachweis offen, Beschluss erledigt
        $zweite = $this->auszahlungen->erfassen($antrag, '300.00', '2026-05-10', '2. Rate');
        $this->actingAs($this->vorsitz);
        $this->auszahlungen->freigeben($zweite);
        $this->assertSame(Antragsstatus::NachweisOffen, $this->antraege->status($antrag));
        $this->assertSame('800.00', app(Foerderrichtlinie::class)->ausgezahlt(2026));
        $beschluss = (int) DB::table('antrag_entscheidung')->where('antrag_id', $antrag)->value('beschluss_id');
        $this->assertSame('erledigt', app(Beschluesse::class)->statusAm($beschluss, '2026-05-04'));

        // Verwendungsnachweis, Prüfung, Abschluss
        $nachweise = app(Verwendungsnachweise::class);
        $this->assertStringContainsString('Verwendungsnachweis erfassen', (string) Antragsablauf::fuer($antrag)->naechster);
        $nachweise->eingangErfassen($antrag, '2026-09-01', 'Kurzbericht mit Fotos, 4 Rechnungen');
        $this->assertStringContainsString('„Nachweis prüfen“', (string) Antragsablauf::fuer($antrag)->naechster);
        $this->assertNull(Antragsablauf::fuer($antrag)->wartet);
        $nachweise->pruefen($antrag, '2026-09-05', 'in_ordnung');
        $this->assertSame(Antragsstatus::NachweisGeprueft, $this->antraege->status($antrag));
        $this->antraege->statusWechseln($antrag, Antragsstatus::Abgeschlossen);
        $this->assertSame(Antragsstatus::Abgeschlossen, $this->antraege->status($antrag));
    }

    #[Test]
    public function datenbank_haelt_vier_augen_und_betrag(): void
    {
        $antrag = $this->zugesagt('100.00');
        $this->actingAs($this->kasse);
        $id = $this->auszahlungen->erfassen($antrag, '100.00', '2026-05-04');

        Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
        try {
            // eigene Transaktion (Sicherungspunkt), damit die Testtransaktion weiterläuft
            DB::transaction(fn () => DB::table('antrag_auszahlung')->where('id', $id)->update(['freigabe_am' => now(), 'freigabe_ergebnis' => 'freigegeben', 'freigabe_von' => $this->kasse->id]));
            $this->fail('Freigabe durch die erfassende Person');
        } catch (QueryException $e) {
            $this->assertStringContainsString('andere Person', $e->getMessage());
        }

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('mehr als bewilligt');
        DB::table('antrag_auszahlung')->insert(['antrag_id' => $antrag, 'betrag' => '0.01', 'ausgezahlt_am' => '2026-05-04',
            'erfasst_von' => $this->kasse->id, 'ohne_zweitfreigabe' => false]);
    }

    #[Test]
    public function abgelehnte_auszahlung_zaehlt_nicht(): void
    {
        $antrag = $this->zugesagt('200.00');
        $this->actingAs($this->kasse);
        $id = $this->auszahlungen->erfassen($antrag, '200.00', '2026-05-04');
        $this->assertSame('0.00', $this->auszahlungen->offen($antrag), 'vorgemerkt');

        $this->actingAs($this->vorsitz);
        $this->auszahlungen->ablehnen($id, 'Falsches Empfängerkonto');
        $this->assertSame('200.00', $this->auszahlungen->offen($antrag));
        $this->assertSame(Antragsstatus::ZusageVersandt, $this->antraege->status($antrag));

        $this->expectExceptionMessage('schon entschieden');
        $this->auszahlungen->freigeben($id);
    }

    #[Test]
    public function kleinfoerderung_ohne_zweitfreigabe_wenn_abgeschaltet(): void
    {
        // Abgeschaltet ist nur die Freigabe für Kleinförderungen; die allgemeine bleibt an
        $this->freigabe('kleinfoerderung', false);
        $klein = $this->zugesagt('150.00', 'einzelentscheidung');
        $regel = $this->zugesagt('800.00');

        $this->auszahlungen->erfassen($klein, '150.00', '2026-05-04');
        $this->assertSame(Antragsstatus::NachweisOffen, $this->antraege->status($klein));
        $this->assertTrue((bool) DB::table('antrag_auszahlung')->where('antrag_id', $klein)->value('ohne_zweitfreigabe'), 'Nachkontrolle (I64)');

        $this->auszahlungen->erfassen($regel, '800.00', '2026-05-04');
        $this->assertSame(Antragsstatus::ZusageVersandt, $this->antraege->status($regel), 'wartet auf die zweite Person');
    }

    #[Test]
    public function rueckforderung_und_ueberfaelliger_nachweis(): void
    {
        $this->freigabe('auszahlung', false);
        $antrag = $this->zugesagt('400.00');
        $this->auszahlungen->erfassen($antrag, '400.00', '2026-05-04');

        $this->travelTo('2026-10-05 10:00');
        $liste = collect(Arbeitslisten::fuer($this->vorsitz->id))->firstWhere('titel', 'Verwendungsnachweise überfällig');
        $this->assertSame(1, $liste['anzahl'] ?? null);

        $nachweise = app(Verwendungsnachweise::class);
        $nachweise->eingangErfassen($antrag, '2026-10-04', 'Bericht, Belege über 250 €');
        try {
            $nachweise->pruefen($antrag, '2026-10-05', 'rueckforderung', '400.01', 'Nur 250 € belegt');
            $this->fail('mehr als ausgezahlt');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('ausgezahlten Betrag', $e->getMessage());
        }
        $nachweise->pruefen($antrag, '2026-10-05', 'rueckforderung', '150.00', 'Nur 250 € belegt');
        $this->assertSame('150.00', $nachweise->pruefung($antrag)?->rueckforderung);
        $this->assertSame(0, collect(Arbeitslisten::fuer($this->vorsitz->id))->firstWhere('titel', 'Verwendungsnachweise überfällig')['anzahl'] ?? null);
    }

    #[Test]
    public function aus_der_akte(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $antrag = $this->zugesagt('300.00');

        $this->actingAs($this->kasse);
        Livewire::test(Antragsakte::class, ['antrag' => $antrag])
            ->assertActionVisible('auszahlung')
            ->callAction('auszahlung', data: ['betrag' => '300.00', 'ausgezahlt_am' => '2026-05-04'])
            ->assertHasNoActionErrors()
            ->assertSee('wartet auf zweite Person');

        $this->actingAs($this->vorsitz);
        $this->assertSame(1, collect(Arbeitslisten::fuer($this->vorsitz->id))->firstWhere('titel', 'Auszahlungen freigeben')['anzahl'] ?? null);
        // Wer erfasst hat, sieht die eigene Auszahlung nicht in der Liste (I63)
        $this->assertSame(0, collect(Arbeitslisten::fuer($this->kasse->id))->firstWhere('titel', 'Auszahlungen freigeben')['anzahl'] ?? 0);
        $auszahlung = (int) DB::table('antrag_auszahlung')->where('antrag_id', $antrag)->value('id');
        Livewire::test(Antragsakte::class, ['antrag' => $antrag])
            ->callAction(TestAction::make('freigeben')->arguments(['auszahlung' => $auszahlung]))
            ->assertHasNoActionErrors()
            ->assertActionHidden('auszahlung')
            ->assertActionVisible('nachweis');
        $this->assertSame(Antragsstatus::NachweisOffen, $this->antraege->status($antrag));
    }

    #[Test]
    public function auszahlung_mit_konto_kommt_in_die_ueberweisungsdatei_und_wird_gebucht(): void
    {
        // A9: Konto des Empfängers → Überweisungsdatei, danach Kontoumsatz mit Projekt und Partner buchen
        app(Vereinsparameter::class)->festlegen('lastschrift.name_bei_bank', '2020-01-01', 'Testverein e. V.', grundlage: 'Beschluss (Test)', kommentar: 'Test', heute: '2020-01-01');
        app(Geschaeftsjahre::class)->anlegen(2026);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2026-01-01', 'Testgiro', iban: 'DE89370400440532013000');
        $kategorie = app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Förderungen', Richtung::Ausgabe, Sphaere::Ideell);
        $antrag = $this->zugesagt('800.00');
        $schule = $this->auszahlungen->antragsteller($antrag);
        $beschluss = (int) DB::table('antrag_entscheidung')->where('antrag_id', $antrag)->value('beschluss_id');
        $projekt = app(Projekte::class)->anlegen('Theater-AG', Projektart::Foerderprojekt, '2026-04-20', beschlussId: $beschluss);
        $this->assertSame($projekt, $this->auszahlungen->projekt($antrag), 'Projekt über den Beschluss');

        $this->actingAs($this->kasse);
        $konto = app(Bankverbindungen::class)->anlegen($schule, '2026-01-01', 'Schulträger Test', 'DE02120300000000202051');
        $this->assertSame([$konto => 'Schulträger Test, DE02 … 2051'], $this->auszahlungen->konten($schule));
        $id = $this->auszahlungen->erfassen($antrag, '800.00', '2026-05-04', null, $konto);
        $dienst = app(Sammelueberweisungen::class);
        $this->assertSame([], $dienst->offene(), 'erst nach der Freigabe');

        $this->actingAs($this->vorsitz);
        $this->auszahlungen->freigeben($id);
        $this->actingAs($this->kasse);
        $this->assertSame(['f'.$id], array_keys($dienst->offene()));
        $datei = $dienst->erzeugen(['f'.$id]);
        $nummer = $this->antraege->antrag($antrag)->nummer;
        $this->assertStringContainsString('<Ustrd>Foerderung Antrag '.$nummer.' Testverein e. V.</Ustrd>', $datei['xml']);
        $this->assertStringContainsString('<IBAN>DE02120300000000202051</IBAN>', $datei['xml']);
        $this->assertStringContainsString('<Nm>Schulträger Test</Nm>', $datei['xml']);
        $this->assertSame([], $dienst->offene(), 'höchstens in einer geltenden Datei');

        // Kontoumsatz: erkannt an Betrag und Antragsnummer, gebucht mit Partner und Projekt
        $anderer = app(Kontoumsaetze::class)->erfassen($giro, '2026-05-06', '-800.00', ['verwendungszweck' => 'Miete']);
        $umsatz = app(Kontoumsaetze::class)->erfassen($giro, '2026-05-06', '-800.00', ['verwendungszweck' => 'Foerderung Antrag '.$nummer.' Testverein e. V.']);
        $this->assertNull($this->auszahlungen->zumUmsatz($anderer));
        $this->assertSame($id, $this->auszahlungen->zumUmsatz($umsatz));
        $this->assertSame($umsatz, array_key_first($this->auszahlungen->passendeUmsaetze($id)), 'passender Umsatz zuerst');

        $buchung = $this->auszahlungen->buchen($id, $umsatz, $kategorie, $projekt);
        $zeile = DB::table('buchung_zeile')->where('buchung_id', $buchung)->first();
        $this->assertNotNull($zeile);
        $this->assertSame([$schule, $projekt, '-800.00'], [(int) $zeile->partner_id, (int) $zeile->projekt_id, (string) $zeile->betrag]);
        $this->assertSame($buchung, (int) DB::table('antrag_auszahlung')->where('id', $id)->value('buchung_id'));
        $this->assertSame($kategorie, $this->auszahlungen->letzteKategorie());
        $this->assertNull($this->auszahlungen->zumUmsatz($umsatz), 'schon gebucht');

        $this->expectExceptionMessage('schon gebucht');
        $this->auszahlungen->buchungVermerken($id, $buchung);
    }

    #[Test]
    public function buchung_erst_nach_der_freigabe_und_nur_einmal(): void
    {
        $antrag = $this->zugesagt('100.00');
        $this->actingAs($this->kasse);
        $id = $this->auszahlungen->erfassen($antrag, '100.00', '2026-05-04');
        try {
            $this->auszahlungen->buchungVermerken($id, 1);
            $this->fail('vor der Freigabe');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('nach der Freigabe', $e->getMessage());
        }

        // Auch die Datenbank lässt die Buchung nicht vor der Freigabe zu (CHECK antrag_auszahlung_buchung)
        Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
        $this->expectException(QueryException::class);
        DB::table('antrag_auszahlung')->where('id', $id)->update(['buchung_id' => 1]);
    }

    #[Test]
    public function aus_der_akte_per_datei_und_buchen(): void
    {
        Filament::setCurrentPanel('verwaltung');
        app(Geschaeftsjahre::class)->anlegen(2026);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2026-01-01', 'Testgiro', iban: 'DE89370400440532013000');
        $kategorie = app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Förderungen', Richtung::Ausgabe, Sphaere::Ideell);
        $antrag = $this->zugesagt('300.00');
        $this->actingAs($this->kasse);
        $konto = app(Bankverbindungen::class)->anlegen($this->auszahlungen->antragsteller($antrag), '2026-01-01', null, 'DE02120300000000202051');

        // Vorbelegt: per Datei an das einzige Konto des Antragstellers
        Livewire::test(Antragsakte::class, ['antrag' => $antrag])
            ->mountAction('auszahlung')
            ->assertSchemaStateSet(['weg' => 'datei', 'bankverbindung_id' => $konto], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertSee('Überweisungsdatei');
        $auszahlung = (int) DB::table('antrag_auszahlung')->where('antrag_id', $antrag)->value('id');
        $this->assertSame($konto, (int) DB::table('antrag_auszahlung')->where('id', $auszahlung)->value('bankverbindung_id'));

        $this->actingAs($this->vorsitz);
        $this->auszahlungen->freigeben($auszahlung);
        $this->actingAs($this->kasse);
        $umsatz = app(Kontoumsaetze::class)->erfassen($giro, '2026-05-06', '-300.00', ['verwendungszweck' => 'Foerderung Antrag '.$this->antraege->antrag($antrag)->nummer]);
        Livewire::test(Antragsakte::class, ['antrag' => $antrag])
            ->callAction(TestAction::make('buchen')->arguments(['auszahlung' => $auszahlung]), data: ['kategorie' => $kategorie])
            ->assertHasNoActionErrors()
            ->assertSee('gebucht');
        $this->assertNotNull(DB::table('antrag_auszahlung')->where('id', $auszahlung)->value('buchung_id'));
        $this->assertSame(1, DB::table('buchung_kontoumsatz_gueltig')->where('kontoumsatz_id', $umsatz)->count());
    }

    #[Test]
    public function kontoumsatz_buchen_erkennt_die_foerderung(): void
    {
        // Buchen-Dialog der Kontoumsätze: Text und Projekt vorbelegt, die Auszahlung merkt sich die Buchung
        Filament::setCurrentPanel('verwaltung');
        app(Geschaeftsjahre::class)->anlegen(2026);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2026-01-01', 'Testgiro', iban: 'DE89370400440532013000');
        $kategorie = app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Förderungen', Richtung::Ausgabe, Sphaere::Ideell);
        $antrag = $this->zugesagt('250.00');
        $beschluss = (int) DB::table('antrag_entscheidung')->where('antrag_id', $antrag)->value('beschluss_id');
        $projekt = app(Projekte::class)->anlegen('Theater-AG', Projektart::Foerderprojekt, '2026-04-20', beschlussId: $beschluss);
        $this->actingAs($this->kasse);
        $konto = app(Bankverbindungen::class)->anlegen($this->auszahlungen->antragsteller($antrag), '2026-01-01', null, 'DE02120300000000202051');
        $id = $this->auszahlungen->erfassen($antrag, '250.00', '2026-05-04', null, $konto);
        $this->actingAs($this->vorsitz);
        $this->auszahlungen->freigeben($id);
        $this->actingAs($this->kasse);
        // Erkannt an der IBAN des Empfängers, auch ohne Antragsnummer im Verwendungszweck
        $umsatz = app(Kontoumsaetze::class)->erfassen($giro, '2026-05-06', '-250.00', ['verwendungszweck' => 'Ueberweisung', 'gegenpartei_iban' => 'DE02120300000000202051']);

        Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table(Kontoumsatz::liste()->findOrFail($umsatz)))
            ->assertSchemaStateSet(['antrag_auszahlung_id' => $id, 'buchungstext' => $this->auszahlungen->buchungstext($id)])
            ->fillForm(['vorschlag' => $kategorie])
            ->assertSchemaStateSet(['zeilen' => [['betrag' => '-250,00', 'kategorie' => $kategorie, 'sphaere' => 'ideell', 'text' => null, 'aufteilungsschluessel' => null, 'projekt' => $projekt]]])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Gebucht');

        $buchung = (int) DB::table('antrag_auszahlung')->where('id', $id)->value('buchung_id');
        $this->assertSame($projekt, (int) DB::table('buchung_zeile')->where('buchung_id', $buchung)->value('projekt_id'));
    }
}
