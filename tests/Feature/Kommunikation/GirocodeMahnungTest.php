<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Auslagen\Auslagenantraege;
use App\Beitraege\Beitragsarten;
use App\Filament\Seiten\PostUndDokumente\Vorlagenliste;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Kontoart;
use App\Kommunikation\Briefsatz;
use App\Kommunikation\Mailanhaenge;
use App\Kommunikation\Mustertexte;
use App\Kommunikation\Platzhalter;
use App\Kommunikation\Textsatz;
use App\Kommunikation\Vorlagen;
use App\Partner\Partnerverwaltung;
use App\Rechnungen\Girocodeerzeugung;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;
use Zxing\QrReader;

/** GiroCode auf der Mahnung (Fachkonzept 7.9) und Auslagen ohne Portal (10.13). Daten erfunden. */
final class GirocodeMahnungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private function parameter(string $schluessel, mixed $wert): void
    {
        app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');
    }

    #[Test]
    public function die_mahnung_traegt_den_code_nur_wenn_der_verein_ihn_will(): void
    {
        $this->travelTo('2026-05-04 10:00');
        app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2026-01-01', 'Testgiro', iban: 'DE89370400440532013000');
        $this->parameter('lastschrift.name_bei_bank', 'Testverein');
        $person = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Ida', 'nachname' => 'Muster'], anschrift: ['strasse' => 'Weg', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim']);
        // Ab Werk an (Audit 22.12.2026, N4)
        $giro = Briefsatz::girocode('mahnung', $person, ['betrag' => '1.024,50 €'], '2026-05-04');
        $this->assertStringContainsString('EUR1024.50', (string) json_encode($giro));
        $this->assertSame([], Briefsatz::girocode('rundbrief', $person, ['betrag' => '24,00 €'], '2026-05-04'));
        $satz = Briefsatz::satz($person, (int) DB::table('anschrift')->where('partner_id', $person)->value('id'), '2026-05-04', 'Mahnung', []) + $giro;
        $this->assertStringStartsWith('%PDF', Briefsatz::pdf($satz, 'Mahnung', '2026-05-04'));
        $this->parameter('kommunikation.girocode_mahnung', false);
        $this->assertSame([], Briefsatz::girocode('mahnung', $person, ['betrag' => '1.024,50 €'], '2026-05-04'));
    }

    /** Audit 22.12.2026, N4: Die Zahlungserinnerung per E-Mail sagte nicht, wohin überwiesen werden soll */
    #[Test]
    public function die_mustervorlage_der_mahnung_nennt_das_vereinskonto(): void
    {
        $this->travelTo('2026-05-04 10:00');
        $person = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['anrede' => 'Frau', 'vorname' => 'Ida', 'nachname' => 'Muster']);
        $this->vorlagenpflege();
        $this->assertSame(1, app(Mustertexte::class)->uebernehmen([(string) collect(app(Mustertexte::class)->fehlende())->search(fn (array $m): bool => $m['zweck'] === 'mahnung')], '2026-01-01'));
        $vorlage = (int) DB::table('vorlage')->where('zweck', 'mahnung')->value('id');
        $text = fn (): string => app(Vorlagen::class)->vorschau($vorlage, '2026-05-04', $person, ['mahnstufe' => 'Zahlungserinnerung', 'betrag' => '24,00 €', 'forderungen' => '- Beitrag 2026'])['text'];

        $this->assertStringContainsString('in den nächsten zwei Wochen und geben Sie Ihre Mitgliedsnummer', $text(), 'Ohne Girokonto bleibt der Satz ohne Lücke');
        app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2026-01-01', 'Testgiro', iban: 'DE89370400440532013000');
        $this->assertStringContainsString("in den nächsten zwei Wochen auf unser Konto:\n\n", $text());
        $this->assertStringContainsString('Konto: DE89 3704 0044 0532 0130 00', $text());
        $this->assertStringContainsString('IBAN: DE89 3704 0044 0532 0130 00', $text(), 'GiroCode-Block mit denselben Angaben');
    }

    #[Test]
    public function einer_eigenen_mahnvorlage_ohne_konto_sieht_man_es_an(): void
    {
        $this->vorlagenpflege();
        $vorlagen = app(Vorlagen::class);
        $ohne = $vorlagen->anlegen('mahnung', 'email', now()->toDateString(), 'Eigene Mahnung', 'Offen', 'Bitte zahlen Sie {{betrag}}.');
        $fehlt = fn (): bool => (bool) collect($vorlagen->liste(now()->toDateString()))->firstWhere('id', $ohne)?->ohne_konto;
        $this->assertTrue($fehlt());
        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)->assertSee('eigener Text · Vereinskonto fehlt im Text');

        foreach (['Bitte auf {{konto_verein}} überweisen.', 'Bitte auf DE89 3704 0044 0532 0130 00 überweisen.'] as $text) {
            $vorlagen->neueFassung($ohne, now()->toDateString(), 'Eigene Mahnung', 'Offen', $text, 'Konto ergänzt');
            $this->assertFalse($fehlt(), $text);
        }
        $rundbrief = $vorlagen->anlegen('rundbrief', 'email', now()->toDateString(), 'Rundbrief', 'Neues', 'Hallo');
        $this->assertFalse((bool) collect($vorlagen->liste(now()->toDateString()))->firstWhere('id', $rundbrief)?->ohne_konto, 'nur Mahnungen');
    }

    private function vorlagenpflege(): void
    {
        $konto = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($konto, Rolle::Vorsitz, '2020-01-01');
        $this->actingAs($konto);
    }

    #[Test]
    public function selbstzahler_bekommen_den_code_auf_der_beitragsinfo_oder_allen_pflichtschreiben(): void
    {
        $this->travelTo('2026-05-04 10:00');
        // Konto erst ab dem Beginn der Buchführung
        app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro', iban: 'DE89370400440532013000');
        $this->parameter('lastschrift.name_bei_bank', 'Testverein');
        $person = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Muster'], anschrift: ['strasse' => 'Weg', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim']);
        $art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Testbeitrag');
        $forderung = fn (string $grund, string $zahlweise, string $betrag): bool => Kontextpflicht::testaufbau(fn (): bool => DB::table('forderung')->insert(['schuldner_partner_id' => $person, 'beitragsart_id' => $art, 'leistungszeitraum' => '[2026-01-01,2027-01-01)',
            'betrag' => $betrag, 'faellig_am' => '2026-03-01', 'entstehungsgrund' => $grund, 'zahlweise' => $zahlweise, 'bezug' => 'Test']));
        $giro = fn (string $zweck): string => (string) json_encode(Briefsatz::girocode($zweck, $person, [], '2026-05-04'));

        $forderung('korrektur', 'lastschrift', '99.00');
        $this->parameter('kommunikation.girocode_selbstzahler', 'pflichtschreiben');
        $this->assertSame('[]', $giro('einladung_mv'), 'Lastschriftzahler bekommen keinen Code');
        $forderung('korrektur', 'ueberweisung', '24.00');
        $forderung('ruecklastschriftgebuehr', 'ueberweisung', '3.50');
        $this->assertStringContainsString('EUR24.00', $giro('einladung_mv'));
        // Vorlagen kennen Zahlweg und offenen Beitrag der Person
        $werte = app(Platzhalter::class)->werte($person, '2026-05-04');
        $this->assertSame(['24,00 €', 'DE89 3704 0044 0532 0130 00', ''], [$werte['beitrag_offen'], $werte['konto_verein'], $werte['zahlt_per_lastschrift']]);
        $this->assertSame(['2026', ''], [$werte['beitrag_zeitraum'], $werte['beitrag_teilweise_offen']]);
        $this->assertStringContainsString('Beitrag 2026', $giro('einladung_mv'));
        $this->assertStringContainsString(' via QR', $giro('einladung_mv'));
        $this->assertSame('offen 24,00 €', trim(Textsatz::text('{{#wenn zahlt_per_lastschrift}}Einzug{{#sonst}}offen {{beitrag_offen}}{{/wenn}}', $werte)));
        $this->assertStringContainsString('EUR24.00', $giro('beitragsinformation'));
        $this->assertSame('[]', $giro('rundbrief'));
        $this->parameter('kommunikation.girocode_selbstzahler', 'beitragsinformation');
        $this->assertSame('[]', $giro('einladung_mv'));
        $this->assertStringContainsString('EUR24.00', $giro('beitragsinformation'));
        $this->parameter('kommunikation.girocode_selbstzahler', 'aus');
        $this->assertSame('[]', $giro('beitragsinformation'));
        Kontextpflicht::testaufbau(fn () => // Offenes aus Vorjahren zählt mit, auch mit einer Lücke dazwischen
        DB::table('forderung')->insert(['schuldner_partner_id' => $person, 'beitragsart_id' => $art, 'leistungszeitraum' => '[2024-01-01,2025-01-01)',
            'betrag' => '20.00', 'faellig_am' => '2024-03-01', 'entstehungsgrund' => 'korrektur', 'zahlweise' => 'ueberweisung', 'bezug' => 'Test']));
        $werte = app(Platzhalter::class)->werte($person, '2026-05-04');
        $this->assertSame(['2024 und 2026', '44,00 €'], [$werte['beitrag_zeitraum'], $werte['beitrag_offen']]);
    }

    #[Test]
    public function die_kasse_erfasst_auslagen_fuer_personen_ohne_portal(): void
    {
        $this->travelTo('2026-05-04 10:00');
        $this->parameter('auslagen.aktiv', true);
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse, '2020-01-01');
        $this->actingAs($kasse);
        $person = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Muster']);
        $id = app(Auslagenantraege::class)->einreichen($kasse->id, $person, 'erstattung', [['datum' => '2026-05-01', 'zweck' => 'Fahrt', 'kilometer' => 10]], 'DE89370400440532013000', null, Quelle::Verwaltung);
        $this->assertSame($person, (int) DB::table('auslagenantrag')->where('id', $id)->value('partner_id'));
        $this->assertSame('Verwaltung', DB::table('aenderungsprotokoll')->where('tabelle', 'auslagenantrag')->where('datensatz', (string) $id)->value('quelle'));
    }

    #[Test]
    public function der_code_steht_auch_in_der_email_als_eingebettetes_bild_und_als_text(): void
    {
        $inhalt = Girocodeerzeugung::inhalt('Testverein & Co', 'DE89370400440532013000', '24.00', 'Beitrag 2026, Mitglied 42 via QR');
        $block = Girocodeerzeugung::mailblock($inhalt);
        $this->assertStringContainsString('Testverein &amp; Co', $block['html']);
        $this->assertStringContainsString('cid:'.Girocodeerzeugung::bildname($inhalt), $block['html']);
        $this->assertStringContainsString("IBAN: DE89 3704 0044 0532 0130 00\nBetrag: 24,00 €\nVerwendungszweck: Beitrag 2026, Mitglied 42\n", $block['text']);
        $this->assertStringNotContainsString('http', $block['html'], 'Nichts wird nachgeladen.');

        // Im Versand als eingebettetes PNG, in der Vorschau als data:-Adresse; ein fremder Inhalt wird kein Bild
        $browser = Mailanhaenge::fuerBrowser($block['html']);
        $this->assertStringNotContainsString('cid:', $browser);
        $this->assertStringContainsString('data:image/png;base64,', $browser);
        $mail = new Message($email = new Email);
        Mailanhaenge::anhaengen($mail, $block['html']);
        $this->assertSame(Girocodeerzeugung::bildname($inhalt), $email->getAttachments()[0]->getName());
        $this->assertStringStartsWith("\x89PNG", $email->getAttachments()[0]->getBody());
        $this->assertStringContainsString('cid:', Mailanhaenge::fuerBrowser(str_replace(base64_encode($inhalt), base64_encode('fremd'), $block['html'])));

        // Die gelesene Grafik enthält genau den Inhalt
        $this->assertSame($inhalt, (new QrReader(Girocodeerzeugung::png($inhalt), QrReader::SOURCE_TYPE_BLOB, false))->text());
    }
}
