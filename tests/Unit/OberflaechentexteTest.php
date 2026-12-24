<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Protokoll\Protokollanzeige;
use App\Support\Datenbank\Regelverstoss;
use App\Vereinsparameter\Werttyp;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Texte der Oberfläche ohne interne Kennungen und Rohwerte (Audit 22.12.2026, N16) */
final class OberflaechentexteTest extends TestCase
{
    /** Regeln und Entscheidungen des Fachkonzepts: (I63), (Fachkonzept 10.6), (8.2, I14), „Vier-Augen-Prinzip, I8)“ */
    private const string KUERZEL = '/\((?:Fachkonzept |Regel )?(?:[IG]\d{1,3}|E-?\d{1,3}(?! …)|\d{1,2}\.\d{1,2})(?:, [^()…]*)?\)|[,(] ?(?:I|G|E-)\d{1,3}\)|\(Fachkonzept/u';

    /** Schreibt Dateien für Betreiber, keine Oberfläche */
    private const array AUSNAHMEN = ['app/Betrieb/Installation.php'];

    /** Schreiben an andere: Bestandsliste für den Leihnehmer */
    private const array SCHREIBEN = ['resources/views/filament/seiten/bestandsliste.blade.php'];

    /** Anrede mit „Sie“: Wort mitten im Satz groß, „Ihnen“ oder „Ihr …“ am Anfang. „. Sie wartet“ meint die Nachricht. */
    private const string SIEZEN = '/(?<=[a-zäöüß,] )(?:Sie|Ihre?[nmrs]?)\b|\bIhnen\b|^[\'"]?Ihre? /u';

    /** Was nur Konten der Verwaltung sehen oder als Mail bekommen */
    private const array VERWALTUNG = ['app/Betrieb', 'app/Einrichtung', 'app/Filament', 'app/Vorstand', 'app/Wiedervorlagen', 'app/Zugang',
        'resources/views/filament', 'resources/views/mail', 'lang/de', 'lang/vendor'];

    #[Test]
    public function keine_kuerzel_des_fachkonzepts_in_texten(): void
    {
        $funde = [];
        foreach ($this->texte(['app', 'resources/views', 'lang/de']) as $stelle => $text) {
            if (preg_match(self::KUERZEL, $text, $m) === 1) {
                $funde[] = "{$stelle} {$m[0]}";
            }
        }
        $this->assertSame([], $funde, 'Kürzel gehören in Kommentare, nicht in Texte der Oberfläche.');
    }

    /** Die Verwaltung duzt (22.12.2026); Portal, Formulare und Schreiben an Mitglieder siezen. */
    #[Test]
    public function die_verwaltung_duzt(): void
    {
        $funde = [];
        foreach ($this->texte(self::VERWALTUNG) as $stelle => $text) {
            if (! in_array(strtok($stelle, ':'), self::SCHREIBEN, true) && preg_match(self::SIEZEN, $text, $m) === 1) {
                $funde[] = "{$stelle} {$m[0]}";
            }
        }
        $this->assertSame([], $funde, 'Texte der Verwaltung duzen.');
        foreach (['Bitte laden Sie die Seite neu', 'an Ihre Adresse', 'für Sie', 'Ihr Kennwort ist gesetzt'] as $siezt) {
            $this->assertSame(1, preg_match(self::SIEZEN, $siezt), $siezt);
        }
        $this->assertSame(0, preg_match(self::SIEZEN, 'Eine Nachricht entsteht. Sie wartet im Ausgang.'));
    }

    #[Test]
    public function erklaerungen_der_vereinsparameter_ohne_kuerzel(): void
    {
        $katalog = (string) file_get_contents(resource_path('katalog/vereinsparameter.json'));
        preg_match_all('/"(?:erklaerung|bezeichnung)": "(?:[^"\\\\]|\\\\.)*"/u', $katalog, $texte);
        $this->assertGreaterThan(200, count($texte[0]));
        $this->assertSame([], array_values(array_filter($texte[0], fn (string $t): bool => preg_match(self::KUERZEL, $t) === 1)));
    }

    #[Test]
    public function meldungen_der_datenbank_verlieren_das_kuerzel(): void
    {
        $this->assertSame('Geschäftsjahr 2026 ist abgeschlossen.', Regelverstoss::ohneKuerzel('Geschäftsjahr 2026 ist abgeschlossen (I12).'));
        $this->assertSame('Nein: Regel', Regelverstoss::ohneKuerzel('Nein (I63, G10): Regel'));
        $this->assertSame('Der Betrag (12,50 €) passt nicht', Regelverstoss::ohneKuerzel('Der Betrag (12,50 €) passt nicht'));
    }

    #[Test]
    public function auswahlwerte_und_bezuege_sind_lesbar(): void
    {
        $this->assertSame('Ende des Geschäftsjahres', Werttyp::Auswahl->anzeigen('geschaeftsjahresende'));
        $this->assertSame('jährlich, monatlich', Werttyp::Mehrfachauswahl->anzeigen(['jaehrlich', 'monatlich']));
        $this->assertSame('Online-Formular Nr. 12', Protokollanzeige::bezug('formulareingang:12'));
        $this->assertSame('Brief vom 10.09.2026', Protokollanzeige::bezug('Brief vom 10.09.2026'));

        /** @var array<string, mixed> $katalog */
        $katalog = json_decode((string) file_get_contents(resource_path('katalog/vereinsparameter.json')), true, flags: JSON_THROW_ON_ERROR);
        $roh = [];
        array_walk_recursive($katalog, function (mixed $wert, int|string $schluessel) use (&$roh): void {
            // Listeneinträge sind die erlaubten Werte einer Auswahl
            if (is_int($schluessel) && is_string($wert) && preg_match('/_|ae|oe|(?<![aeq])ue(?!r)/', Werttyp::wort($wert)) === 1) {
                $roh[] = $wert;
            }
        });
        $this->assertSame([], array_values(array_unique($roh)), 'Wert in Werttyp::WORTE übersetzen');
    }

    /**
     * Alle Texte aus PHP- und Blade-Dateien ohne Kommentare.
     *
     * @param  list<string>  $ordner
     * @return iterable<string, string> „Datei:Zeile“ => Text
     */
    private function texte(array $ordner): iterable
    {
        foreach ($ordner as $o) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($o), \FilesystemIterator::SKIP_DOTS)) as $datei) {
                $pfad = substr((string) $datei, strlen(base_path()) + 1);
                if (! str_ends_with($pfad, '.php') || in_array($pfad, self::AUSNAHMEN, true)) {
                    continue;
                }
                $quelle = (string) file_get_contents((string) $datei);
                if (str_ends_with($pfad, '.blade.php')) {
                    $quelle = (string) preg_replace('~\{\{--.*?--\}\}|/\*.*?\*/~s', '', $quelle);
                }
                foreach (token_get_all($quelle) as $t) {
                    if (is_array($t) && in_array($t[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true)) {
                        // Kommentare in SQL sieht niemand; „// …“ in Blade steht in @php und ist ebenfalls keiner
                        yield "{$pfad}:{$t[2]}" => (string) preg_replace('/^\s*(?:--|\/\/|\*).*$|\s--\s.*$/m', '', $t[1]);
                    }
                }
            }
        }
    }
}
