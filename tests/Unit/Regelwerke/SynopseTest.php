<?php

declare(strict_types=1);

namespace Tests\Unit\Regelwerke;

use App\Regelwerke\Synopse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Absätze und Wortmarkierung der Gegenüberstellung (Fachkonzept 12.5). */
final class SynopseTest extends TestCase
{
    #[Test]
    public function absaetze_an_paragraphen_nummern_und_leerzeilen(): void
    {
        $text = "§ 1 Name\nDer Verein heißt\nFörderverein.\n§ 2 Zweck\n(1) Zweck ist die Förde-\nrung der Erziehung.\n(2) Er ist selbstlos tätig.\n\nSchlussformel";
        $this->assertSame([
            '§ 1 Name Der Verein heißt Förderverein.',
            '§ 2 Zweck',
            '(1) Zweck ist die Förderung der Erziehung.',
            '(2) Er ist selbstlos tätig.',
            'Schlussformel',
        ], Synopse::absaetze($text));
    }

    #[Test]
    public function kopf_fuss_und_seitenzahlen_fallen_weg(): void
    {
        $seite = fn (int $nr, string $inhalt): string => "Förderverein am Park e. V.\nSatzung\n\n{$inhalt}\n\nSatzung · Seite {$nr} von 3\n";
        $text = $seite(1, "§ 1 Name\nDer Verein heißt Förderverein.")."\f"
            .$seite(2, "§ 2 Zweck\nZweck ist die Förderung.\n\n- 2 -")."\f"
            .$seite(3, "§ 3 Satzung\nDiese Satzung tritt in Kraft.\n\n3 / 3")."\f";
        $this->assertSame([
            '§ 1 Name Der Verein heißt Förderverein.',
            '§ 2 Zweck Zweck ist die Förderung.',
            '§ 3 Satzung Diese Satzung tritt in Kraft.',
        ], Synopse::absaetze($text));
    }

    #[Test]
    public function eine_seite_behaelt_ihre_zeilen_nur_die_seitenangabe_faellt_weg(): void
    {
        $this->assertSame(['Satzung', '§ 1 Name'], Synopse::absaetze("Satzung\n\n§ 1 Name\n\nSeite 1 von 1\f"));
    }

    #[Test]
    public function gleiche_absaetze_bleiben_geaenderte_zeigen_die_woerter(): void
    {
        $zeilen = app(Synopse::class)->gegenueberstellen(
            ['§ 1 Name', 'Der Beitrag beträgt 20 Euro im Jahr.', 'Alter Absatz <b>.', 'Schluss'],
            ['§ 1 Name', 'Der Beitrag beträgt 24 Euro im Jahr.', 'Schluss', 'Ganz neuer Absatz'],
        );
        $this->assertSame(['gleich', 'geaendert', 'entfernt', 'gleich', 'neu'], array_column($zeilen, 'art'));
        $this->assertSame('Der Beitrag beträgt <del>20</del> Euro im Jahr.', $zeilen[1]['alt']);
        $this->assertSame('Der Beitrag beträgt <ins>24</ins> Euro im Jahr.', $zeilen[1]['neu']);
        $this->assertSame('<del>Alter Absatz &lt;b&gt;.</del>', $zeilen[2]['alt'], 'Text aus dem PDF wird maskiert');
        $this->assertNull($zeilen[2]['neu']);
        $this->assertSame('<ins>Ganz neuer Absatz</ins>', $zeilen[4]['neu']);
    }

    #[Test]
    public function benachbarte_woerter_sind_ein_stueck(): void
    {
        $zeilen = app(Synopse::class)->gegenueberstellen(['Der Vorstand besteht aus drei Personen.'], ['Der Vorstand besteht aus mindestens fünf Personen.']);
        $this->assertSame('Der Vorstand besteht aus <del>drei</del> Personen.', $zeilen[0]['alt']);
        $this->assertSame('Der Vorstand besteht aus <ins>mindestens fünf</ins> Personen.', $zeilen[0]['neu']);
    }
}
