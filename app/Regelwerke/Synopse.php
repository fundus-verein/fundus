<?php

declare(strict_types=1);

namespace App\Regelwerke;

use App\Dokumente\Dokumente;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Gegenüberstellung zweier Fassungen eines Regelwerks, alt links und neu rechts (Fachkonzept 12.5 „Änderungsübersicht“;
 * für Satzungsänderungen Anlage der Einladung zur Mitgliederversammlung, 14.1).
 *
 * Grundlage ist die Textebene des Wortlaut-PDFs (pdftotext aus poppler-utils, im Image enthalten). Fundus teilt den
 * Text in Absätze (Leerzeile, neuer Paragraph „§“ oder nummerierter Absatz „(2)“), ordnet gleiche Absätze einander zu (längste gemeinsame
 * Folge) und markiert in geänderten Absätzen die Wörter: gestrichen links, neu rechts. Ein eingescanntes PDF ohne
 * Textebene lässt sich nicht vergleichen; dann sagt die Seite das, statt zu raten. Nichts wird gespeichert, die
 * Gegenüberstellung entsteht bei jedem Aufruf neu aus den unveränderlichen Wortlauten.
 */
final class Synopse
{
    /** Obergrenze für den Wortvergleich je Absatzpaar (Wörter alt × neu), damit ein Riesenabsatz die Seite nicht lähmt */
    private const int GRENZE_WOERTER = 250_000;

    /**
     * @return array{alt: \stdClass, neu: \stdClass, zeilen: list<array{art: string, alt: ?string, neu: ?string}>, fehler: ?string, geaendert: int}
     */
    public function vergleichen(int $altId, int $neuId): array
    {
        $fassung = fn (int $id): \stdClass => DB::selectOne('select f.id, f.nummer, f.regelwerk_id, f.aenderungen, regelwerk_fassung_wirksam(f)::text as wirksam_ab, r.bezeichnung
              from regelwerk_fassung f join regelwerk r on r.id = f.regelwerk_id where f.id = ?', [$id]) ?? throw new \DomainException('Fassung nicht gefunden.');
        $alt = $fassung($altId);
        $neu = $fassung($neuId);
        if ($alt->regelwerk_id !== $neu->regelwerk_id) {
            throw new \DomainException('Nur Fassungen desselben Regelwerks lassen sich gegenüberstellen.');
        }

        $textAlt = $this->text($altId);
        $textNeu = $this->text($neuId);
        if ($textAlt === null || $textNeu === null) {
            $ohne = implode(' und ', array_filter([$textAlt === null ? 'Fassung '.$alt->nummer : null, $textNeu === null ? 'Fassung '.$neu->nummer : null]));

            return ['alt' => $alt, 'neu' => $neu, 'zeilen' => [], 'geaendert' => 0,
                'fehler' => "Der Wortlaut von {$ohne} hat keine Textebene (eingescanntes PDF). Für die Gegenüberstellung ein PDF mit Text ablegen, z. B. aus der Textverarbeitung exportiert."];
        }
        $zeilen = $this->gegenueberstellen(self::absaetze($textAlt), self::absaetze($textNeu));

        return ['alt' => $alt, 'neu' => $neu, 'zeilen' => $zeilen, 'fehler' => null,
            'geaendert' => count(array_filter($zeilen, fn (array $z): bool => $z['art'] !== 'gleich'))];
    }

    /** Text des Wortlaut-PDFs; null ohne Textebene oder ohne lesbare Datei */
    public function text(int $fassungId): ?string
    {
        $v = DB::selectOne('select v.sha256, v.mime from regelwerk_fassung f join dokument_version v on v.dokument_id = f.dokument_id where f.id = ? order by v.id desc limit 1', [$fassungId]);
        if ($v === null || $v->mime !== 'application/pdf') {
            return null;
        }
        $pfad = Dokumente::ablagepfad((string) $v->sha256);
        if (! Dokumente::ablage()->exists($pfad)) {
            return null;
        }
        $datei = (string) tempnam(sys_get_temp_dir(), 'synopse');
        try {
            file_put_contents($datei, (string) Dokumente::ablage()->get($pfad));
            $prozess = new Process(['pdftotext', '-enc', 'UTF-8', '-q', $datei, '-']);
            $prozess->setTimeout(60);
            $prozess->run();
            $text = $prozess->isSuccessful() ? $prozess->getOutput() : '';
        } finally {
            @unlink($datei);
        }

        return trim(str_replace("\f", "\n\n", $text)) === '' ? null : $text;
    }

    /**
     * Absätze: getrennt an Leerzeilen, vor jedem Paragraphen („§ 3“) und nummerierten Absatz („(2)“), Zeilenumbrüche im Absatz zu Leerzeichen,
     * Silbentrennung am Zeilenende zusammengezogen. Kopf- und Fußzeilen der Seiten und reine Seitenangaben („Seite 2 von 3“,
     * „- 4 -“) fallen weg: Sie sind kein Wortlaut und würden sonst als Änderung erscheinen, sobald sich die Seitenzahl verschiebt.
     *
     * @return list<string>
     */
    public static function absaetze(string $text): array
    {
        $text = self::ohneKopfUndFuss(str_replace(["\r\n", "\r"], "\n", $text));
        $text = (string) preg_replace('/(\p{Ll})-\n(\p{Ll})/u', '$1$2', $text);
        // Paragraph („§ 3“) und nummerierter Absatz („(2)“) beginnen immer neu; pdftotext liefert nicht jede Leerzeile
        $text = (string) preg_replace('/\n(?=\s*(?:§\s*\d|\(\d+[a-z]?\)\s))/u', "\n\n", $text);
        $absaetze = [];
        foreach (preg_split('/\n\s*\n/u', $text) ?: [] as $block) {
            $absatz = trim((string) preg_replace('/\s+/u', ' ', $block));
            if ($absatz !== '' && preg_match(self::SEITENANGABE, $absatz) !== 1) {
                $absaetze[] = $absatz;
            }
        }

        return $absaetze;
    }

    /** Eine Seitenangabe allein: „3“, „- 3 -“, „Seite 3“, „3 / 7“, „Seite 3 von 7“ */
    private const string SEITENANGABE = '/^[-–]?\s*(Seite\s+)?\d+(\s*(von|\/)\s*\d+)?\s*[-–]?$/iu';

    /**
     * Zeilen, die oben oder unten auf jeder Seite wiederkehren (Kopf- und Fußzeile), entfernen und die Seiten mit
     * Leerzeile verbinden. Ziffern zählen dabei als gleich, damit „Satzung · Seite 2 von 5“ auf jeder Seite passt.
     * Erst ab zwei Seiten; geprüft werden je Seite die ersten und letzten drei Zeilen.
     */
    private static function ohneKopfUndFuss(string $text): string
    {
        $seiten = array_values(array_filter(explode("\f", $text), fn (string $seite): bool => trim($seite) !== ''));
        if (count($seiten) < 2) {
            return implode("\n\n", $seiten);
        }
        $muster = fn (string $zeile): string => (string) preg_replace('/\d+/u', '#', (string) preg_replace('/\s+/u', ' ', trim($zeile)));
        $raender = array_map(function (string $seite) use ($muster): array {
            $zeilen = array_values(array_filter(explode("\n", $seite), fn (string $z): bool => trim($z) !== ''));

            return array_unique(array_map($muster, [...array_slice($zeilen, 0, 3), ...array_slice($zeilen, -3)]));
        }, $seiten);
        $wiederkehrend = array_flip(array_intersect(...$raender));

        return implode("\n\n", array_map(fn (string $seite): string => implode("\n", array_filter(explode("\n", $seite),
            fn (string $z): bool => trim($z) === '' || ! isset($wiederkehrend[$muster($z)]))), $seiten));
    }

    /**
     * Zeilen der Gegenüberstellung. art: gleich, geaendert, entfernt, neu. alt und neu sind fertiges, maskiertes HTML
     * mit <del> bzw. <ins> für geänderte Wörter.
     *
     * @param  list<string>  $alt
     * @param  list<string>  $neu
     * @return list<array{art: string, alt: ?string, neu: ?string}>
     */
    public function gegenueberstellen(array $alt, array $neu): array
    {
        $zeilen = [];
        $weg = [];
        $dazu = [];
        foreach (self::folge($alt, $neu) as [$op, $wert]) {
            if ($op === '=') {
                array_push($zeilen, ...$this->paaren($weg, $dazu));
                $weg = [];
                $dazu = [];
                $zeilen[] = ['art' => 'gleich', 'alt' => e($wert), 'neu' => e($wert)];
            } elseif ($op === '-') {
                $weg[] = $wert;
            } else {
                $dazu[] = $wert;
            }
        }
        array_push($zeilen, ...$this->paaren($weg, $dazu));

        return $zeilen;
    }

    /**
     * Gestrichene und neue Absätze zwischen zwei gleichen: der Reihe nach als Änderung paaren, der Rest bleibt allein.
     *
     * @param  list<string>  $weg
     * @param  list<string>  $dazu
     * @return list<array{art: string, alt: ?string, neu: ?string}>
     */
    private function paaren(array $weg, array $dazu): array
    {
        $zeilen = [];
        for ($i = 0; $i < max(count($weg), count($dazu)); $i++) {
            if (isset($weg[$i], $dazu[$i])) {
                [$links, $rechts] = $this->woerter($weg[$i], $dazu[$i]);
                $zeilen[] = ['art' => 'geaendert', 'alt' => $links, 'neu' => $rechts];
            } elseif (isset($weg[$i])) {
                $zeilen[] = ['art' => 'entfernt', 'alt' => '<del>'.e($weg[$i]).'</del>', 'neu' => null];
            } else {
                $zeilen[] = ['art' => 'neu', 'alt' => null, 'neu' => '<ins>'.e($dazu[$i]).'</ins>'];
            }
        }

        return $zeilen;
    }

    /** @return array{0: string, 1: string} alt mit <del>, neu mit <ins> */
    private function woerter(string $alt, string $neu): array
    {
        // Wörter, Leerraum und Satzzeichen getrennt, damit „Schriftführung.“ → „Schriftführung und Beisitz.“ nur die neuen Wörter markiert
        $zerlegen = fn (string $text): array => preg_split('/(\s+|[.,;:!?„“”"()])/u', $text, -1, PREG_SPLIT_NO_EMPTY | PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $a = $zerlegen($alt);
        $b = $zerlegen($neu);
        if (count($a) * count($b) > self::GRENZE_WOERTER) {
            return ['<del>'.e($alt).'</del>', '<ins>'.e($neu).'</ins>'];
        }
        $links = '';
        $rechts = '';
        foreach (self::folge($a, $b) as [$op, $wort]) {
            $leer = trim($wort) === '';
            match ($op) {
                '=' => [$links .= e($wort), $rechts .= e($wort)],
                '-' => $links .= $leer ? e($wort) : '<del>'.e($wort).'</del>',
                default => $rechts .= $leer ? e($wort) : '<ins>'.e($wort).'</ins>',
            };
        }

        // Benachbarte Markierungen zusammenfassen, damit „<del>a</del> <del>b</del>“ als ein Stück gelesen wird
        return [
            (string) preg_replace('#</del>(\s+)<del>#u', '$1', $links),
            (string) preg_replace('#</ins>(\s+)<ins>#u', '$1', $rechts),
        ];
    }

    /**
     * Längste gemeinsame Folge als Schritte: '=' gleich, '-' nur in a, '+' nur in b.
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return list<array{0: string, 1: string}>
     */
    private static function folge(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        $l = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $l[$i][$j] = $a[$i] === $b[$j] ? $l[$i + 1][$j + 1] + 1 : max($l[$i + 1][$j], $l[$i][$j + 1]);
            }
        }
        $schritte = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $schritte[] = ['=', $a[$i]];
                $i++;
                $j++;
            } elseif ($l[$i + 1][$j] >= $l[$i][$j + 1]) {
                $schritte[] = ['-', $a[$i++]];
            } else {
                $schritte[] = ['+', $b[$j++]];
            }
        }
        while ($i < $n) {
            $schritte[] = ['-', $a[$i++]];
        }
        while ($j < $m) {
            $schritte[] = ['+', $b[$j++]];
        }

        return $schritte;
    }
}
