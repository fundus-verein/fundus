<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Filament\Seiten\PostUndDokumente\Vorlagenliste;
use App\Kommunikation\Kommunikationsvorgaben;
use App\Kommunikation\Mustertexte;
use App\Kommunikation\Textthemen;
use App\Kommunikation\Vorlagen;
use App\Partner\Partnerverwaltung;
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

/** Eine Vorlage für E-Mail und Brief, trennen und zusammenlegen (Fachkonzept 11.3). Daten erfunden. */
final class VorlageFuerBeideTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Vorlagen $vorlagen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Schrift'));
        $this->aktiveRolle($user, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($user);
        $this->vorlagen = app(Vorlagen::class);
    }

    #[Test]
    public function ein_text_fuer_beide_mit_bedingung_brief(): void
    {
        $id = $this->vorlagen->anlegen('spendendank', 'beide', '2026-01-01', 'Dank', 'Danke{{#wenn brief}} per Post{{/wenn}}', '{{#wenn brief}}Schreiben{{#sonst}}Mail{{/wenn}} an {{name}}');
        $this->assertSame(['email' => $id, 'brief' => $id], $this->vorlagen->jeKanal('spendendank'));
        $person = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Muster']);
        $fassung = (int) $this->vorlagen->fassung($id, '2026-02-01')?->id;
        $this->assertSame(["Mail an Ida Muster\n", 'Danke'], [($v = $this->vorlagen->nachFassung($fassung, '2026-02-01', $person, 'email'))['text'], $v['betreff']]);
        $this->assertSame(["Schreiben an Ida Muster\n", 'Danke per Post'], [($v = $this->vorlagen->nachFassung($fassung, '2026-02-01', $person, 'brief'))['text'], $v['betreff']]);
        $this->assertSame('Schreiben an Ida Muster', $v['bloecke'][0]['teile'][0]['text']);
        $this->assertStringContainsString('Mail an', $this->vorlagen->vorschau($id, '2026-02-01')['text']);

        // Eine eigene Briefvorlage geht der gemeinsamen vor
        $brief = $this->vorlagen->anlegen('spendendank', 'brief', '2026-01-01', 'Dank Brief', 'Danke', 'Nur Brief');
        $this->assertEqualsCanonicalizing(['email' => $id, 'brief' => $brief], $this->vorlagen->jeKanal('spendendank'));

        // Ein Zweck nur für E-Mail kennt keine gemeinsame Vorlage
        $this->expectException(QueryException::class);
        $this->vorlagen->anlegen('rundbrief', 'beide', '2026-01-01', 'Rundbrief', 'Neues', 'Text');
    }

    #[Test]
    public function trennen_und_zusammenlegen_behalten_alle_fassungen(): void
    {
        $id = $this->vorlagen->anlegen('spendendank', 'beide', '2026-01-01', 'Dank', 'Danke', 'Text 1');
        $this->vorlagen->neueFassung($id, '2026-02-01', 'Dank', 'Danke', 'Text 2', 'kürzer');
        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)
            ->assertActionVisible(TestAction::make('vorschau')->table((string) $id))
            ->assertActionVisible(TestAction::make('briefVorschau')->table((string) $id))
            ->assertActionHidden(TestAction::make('zusammenlegen')->table((string) $id))
            ->callAction(TestAction::make('trennen')->table((string) $id))
            ->assertNotified('Gespeichert')
            ->assertCanNotSeeTableRecords([(string) $id]);

        $neu = $this->vorlagen->jeKanal('spendendank');
        $this->assertNotSame($neu['email'] ?? 0, $neu['brief'] ?? 0);
        foreach ($neu as $v) {
            $this->assertSame(['Text 1', 'Text 2'], DB::table('vorlage_fassung')->where('vorlage_id', $v)->orderBy('version')->pluck('text')->all());
            $this->assertSame('Text 1', $this->vorlagen->fassung($v, '2026-01-15')?->text);
        }
        // Die alte Vorlage bleibt lesbar, bekommt aber keine Fassung mehr
        $this->assertSame('Text 2', $this->vorlagen->fassung($id, '2026-03-01')?->text);
        try {
            $this->vorlagen->neueFassung($id, '2026-03-01', 'Dank', 'Danke', 'Text 3', 'neu');
            $this->fail('hätte scheitern müssen');
        } catch (\DomainException) {
        }
        try {
            $this->vorlagen->trennen($id);
            $this->fail('hätte scheitern müssen');
        } catch (\DomainException) {
        }

        // Zusammenlegen mit dem Text des Briefs
        $this->vorlagen->neueFassung((int) ($neu['brief'] ?? 0), '2026-04-01', 'Dank', 'Danke', 'Brieftext', 'anders');
        Livewire::withQueryParams(['thema' => Vorlagenliste::ALLE])->test(Vorlagenliste::class)
            ->callAction(TestAction::make('zusammenlegen')->table((string) ($neu['email'] ?? 0)), ['andere' => $neu['brief'] ?? 0, 'text' => 'andere'])
            ->assertHasNoActionErrors();
        $gemeinsam = $this->vorlagen->jeKanal('spendendank');
        $this->assertSame($gemeinsam['email'] ?? 0, $gemeinsam['brief'] ?? -1);
        $this->assertSame('Brieftext', $this->vorlagen->fassung((int) ($gemeinsam['email'] ?? 0), '2026-05-01')?->text);
        $this->assertCount(1, array_filter(app(Textthemen::class)->liste('2026-05-01'), fn (array $z): bool => ($z['zweck'] ?? '') === 'spendendank'));

        // Abgelöste Vorlagen und der Katalog der Zwecke sind nachzulesen (Abgleich „Daten ohne Anzeige“)
        $this->assertSame([$id, $neu['email'] ?? 0, $neu['brief'] ?? 0], array_map(fn (\stdClass $v): int => (int) $v->id,
            array_reverse(array_filter($this->vorlagen->abgeloeste(), fn (\stdClass $v): bool => in_array((int) $v->id, [$id, ...array_values($neu)], true)))));
        Livewire::test(Vorlagenliste::class)->assertActionVisible('abgeloest')->assertActionVisible('zwecke');
        $html = view('filament.teile.abgeloeste-vorlagen', ['vorlagen' => $this->vorlagen->abgeloeste()])->render();
        $this->assertStringContainsString('Spendendank', $html);
        $html = view('filament.teile.kommunikationszwecke', ['zwecke' => app(Kommunikationsvorgaben::class)->katalog()])->render();
        $this->assertStringContainsString('Einladung zur Mitgliederversammlung', $html);
        $this->assertStringContainsString('bei Nichtmitgliedern', $html);
    }

    #[Test]
    public function ein_muster_ist_eine_vorlage_und_fehlt_nur_fuer_den_anderen_kanal(): void
    {
        $muster = app(Mustertexte::class);
        $this->assertSame('beide', $muster->fehlende()['spendendank']['kanal']);
        $this->vorlagen->anlegen('spendendank', 'email', '2026-01-01', 'Dank', 'Danke', 'Text');
        $this->assertSame('brief', $muster->fehlende()['spendendank']['kanal']);
        $muster->uebernehmen(['spendendank', 'mahnung'], '2026-01-01');
        $this->assertArrayNotHasKey('spendendank', $muster->fehlende());
        $this->assertSame(['beide'], DB::table('vorlage')->where('zweck', 'mahnung')->pluck('kanal')->all());
    }
}
