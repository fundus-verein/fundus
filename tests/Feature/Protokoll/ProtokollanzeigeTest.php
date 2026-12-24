<?php

declare(strict_types=1);

namespace Tests\Feature\Protokoll;

use App\Models\Protokolleintrag;
use App\Protokoll\Protokollanzeige;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Lesbare Fassung eines einzelnen Protokolleintrags (Backlog 3, Teil B; 8.12.2026); Feldnamen und Typen aus dem Schema */
final class ProtokollanzeigeTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @param  array<string, mixed>|null  $alt
     * @param  array<string, mixed>|null  $neu
     */
    private function eintrag(string $tabelle, string $aktion, ?array $alt, ?array $neu, string $art = 'Fortschreibung'): Protokolleintrag
    {
        $e = new Protokolleintrag;
        $e->lfd_nr = 1;
        $e->transaktion = 1;
        $e->tabelle = $tabelle;
        $e->datensatz = '5';
        $e->aktion = $aktion;
        $e->alt = $alt;
        $e->neu = $neu;
        $e->aenderungsart = $art;

        return $e;
    }

    #[Test]
    public function beim_aendern_stehen_nur_die_geaenderten_felder_mit_alt_und_neu(): void
    {
        $e = $this->eintrag('anschrift_zustand', 'UPDATE',
            ['id' => 5, 'ort' => 'Mannheim', 'plz' => '68159', 'gueltig' => '[2026-01-01,)'],
            ['id' => 5, 'ort' => 'Heidelberg', 'plz' => '68159', 'gueltig' => '[2026-01-01,2026-07-01)']);

        $a = Protokollanzeige::aenderungen($e);

        $this->assertSame(['Ort'], array_column($a, 'name'), 'PLZ blieb gleich, id ist technisch, der Zeitraum steht im Titel');
        $this->assertSame(['Mannheim', 'Heidelberg'], [$a[0]['alt'], $a[0]['neu']]);
        $this->assertSame('Anschrift beendet zum 30.06.2026', Protokollanzeige::was($e));
        $this->assertSame('Ort: Mannheim → Heidelberg', Protokollanzeige::kurz($e));
    }

    #[Test]
    public function beim_anlegen_und_loeschen_stehen_alle_gefuellten_felder(): void
    {
        $neu = Protokollanzeige::aenderungen($this->eintrag('notiz', 'INSERT', null, ['id' => 1, 'text' => 'Ruft lieber an', 'datum' => '2026-12-04', 'sichtbarkeit' => null], 'Ersterfassung'));
        $this->assertSame([['Datum', null, '04.12.2026'], ['Text', null, 'Ruft lieber an']],
            array_map(fn (array $a): array => [$a['name'], $a['alt'], $a['neu']], $neu));

        $weg = Protokollanzeige::aenderungen($this->eintrag('notiz', 'DELETE', ['id' => 1, 'text' => 'Ruft lieber an'], null));
        $this->assertSame([['Text', 'Ruft lieber an', null]], array_map(fn (array $a): array => [$a['name'], $a['alt'], $a['neu']], $weg));
    }

    #[Test]
    public function codes_betraege_und_abschluesse_lesen_sich_fachlich(): void
    {
        $e = $this->eintrag('beitragsvereinbarung_zustand', 'UPDATE',
            ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift'],
            ['jahresbetrag' => '36.00', 'rhythmus' => 'halbjaehrlich', 'zahlweise' => 'ueberweisung']);
        $this->assertSame('Jahresbetrag: 24,00 € → 36,00 €; Rhythmus: jährlich → halbjährlich; Zahlweise: Lastschrift → Überweisung', Protokollanzeige::kurz($e));

        $storno = $this->eintrag('spende', 'UPDATE', ['storniert_am' => null, 'storno_grund' => null], ['storniert_am' => '2026-12-04 09:25:00+01', 'storno_grund' => 'doppelt erfasst']);
        $this->assertSame('Spende storniert', Protokollanzeige::was($storno));
    }

    #[Test]
    public function geheimnisse_werden_nie_angezeigt(): void
    {
        $e = $this->eintrag('users', 'UPDATE',
            ['password' => '$2y$geheim-alt', 'app_authentication_secret' => 'x', 'name' => 'Anna'],
            ['password' => '$2y$geheim-neu', 'app_authentication_secret' => 'y', 'name' => 'Berta']);

        $alles = json_encode(Protokollanzeige::aenderungen($e));

        $this->assertStringNotContainsString('geheim', (string) $alles);
        $this->assertStringContainsString('(nicht angezeigt)', (string) $alles, 'es steht nur, dass sich etwas geändert hat');
        $this->assertStringContainsString('Berta', (string) $alles);

        $iban = $this->eintrag('bankverbindung_zustand', 'UPDATE', ['iban_suchwert' => 'abc', 'iban_verschluesselt' => 'x'], ['iban_suchwert' => 'def', 'iban_verschluesselt' => 'y']);
        $this->assertSame(['IBAN'], array_column(Protokollanzeige::aenderungen($iban), 'name'), 'die Suchhilfe erscheint gar nicht');

        // Vor der Verschlüsselung (E-08) stand die IBAN im Klartext im Protokoll: nie zeigen
        $alt = $this->eintrag('bankverbindung', 'INSERT', null, ['iban' => 'DE89370400440532013000', 'kontoinhaber' => 'Alt'], 'Import');
        $this->assertStringNotContainsString('0532013000', (string) json_encode(Protokollanzeige::aenderungen($alt)));
    }

    #[Test]
    public function tabellen_und_aktionen_haben_lesbare_namen(): void
    {
        $this->assertSame('Anschrift', Protokollanzeige::tabelle('anschrift_zustand'));
        $this->assertSame(['angelegt', 'geändert', 'gelöscht'], [Protokollanzeige::aktion('INSERT'), Protokollanzeige::aktion('UPDATE'), Protokollanzeige::aktion('DELETE')]);
    }
}
