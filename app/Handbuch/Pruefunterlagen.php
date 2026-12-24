<?php

declare(strict_types=1);

namespace App\Handbuch;

use App\Support\Version;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Gate;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Verfahrensdokumentation und Verzeichnis der Verarbeitungstätigkeiten im System abrufbar (Fachkonzept 19.1 Regel 5):
 * für Kassenprüfung, Betriebsprüfung, Steuerberatung, Datenschutz und Administration, die keinen Zugang zum
 * Repository haben. Quelle sind die Markdown-Dateien in docs/, die mit dem Code im selben Pull Request geändert
 * werden; das Image enthält sie (.dockerignore). So passt die angezeigte Fassung immer zur laufenden Installation.
 *
 * Wer was sieht: Die Verfahrensdokumentation braucht „Kassenbuch einzeln sehen“ (Kasse, Kassenprüfung, Betriebs-
 * prüfung, Steuerberatung), VVT und TOMs „Datenschutzanfragen bearbeiten“; die Administration sieht alles. Die TOMs
 * beschreiben Schutzmaßnahmen im Einzelnen und gehören nicht in jede Hand.
 */
final class Pruefunterlagen
{
    /** @var array<string, array{titel: string, datei: string, rechte: list<Recht>, zweck: string}> */
    public const array UNTERLAGEN = [
        'verfahrensdoku' => [
            'titel' => 'Verfahrensdokumentation (GoBD)', 'datei' => 'docs/verfahrensdoku/README.md',
            'rechte' => [Recht::KassenbuchEinzelnSehen, Recht::BenutzerVerwalten],
            'zweck' => 'Für Kassenprüfung, Finanzamt und Steuerberatung: wie Kassenbuch, Belege, Beiträge, Lastschrift und Spenden in Fundus nachvollziehbar und unveränderbar geführt werden.',
        ],
        'vvt' => [
            'titel' => 'Verzeichnis der Verarbeitungstätigkeiten (Art. 30 DSGVO)', 'datei' => 'docs/vvt/README.md',
            'rechte' => [Recht::DatenschutzanfrageBearbeiten, Recht::BenutzerVerwalten],
            'zweck' => 'Bausteine für das Verzeichnis des Vereins: Zwecke, Daten, Empfänger und Fristen je Verarbeitung.',
        ],
        'toms' => [
            'titel' => 'Technische und organisatorische Maßnahmen (Art. 32 DSGVO)', 'datei' => 'docs/vvt/toms.md',
            'rechte' => [Recht::DatenschutzanfrageBearbeiten, Recht::BenutzerVerwalten],
            'zweck' => 'Die Schutzmaßnahmen von Fundus und des Betriebs, Anlage zum Verzeichnis.',
        ],
    ];

    public static function darf(string $art): bool
    {
        $unterlage = self::UNTERLAGEN[$art] ?? null;

        return $unterlage !== null && array_any($unterlage['rechte'], fn (Recht $recht): bool => Gate::allows($recht->value));
    }

    /** @return list<string> Unterlagen, die die angemeldete Person sehen darf */
    public static function erlaubt(): array
    {
        return array_values(array_filter(array_keys(self::UNTERLAGEN), self::darf(...)));
    }

    public static function pfad(string $art): string
    {
        return base_path(self::UNTERLAGEN[$art]['datei'] ?? throw new \DomainException('Unbekannte Unterlage.'));
    }

    /** Stand der laufenden Installation, damit ein Ausdruck seine Fassung nennt */
    public static function stand(): string
    {
        $commit = Version::commit();

        return trim((Version::release() ?? '').' '.($commit === null ? '' : 'Commit '.substr($commit, 0, 7)));
    }

    /**
     * Die Unterlage als HTML. Verweise zwischen den drei Unterlagen führen auf ihre Seite in Fundus (über $adresse);
     * Verweise auf andere Dateien des Repositorys werden zu Text, weil es sie im System nicht gibt.
     *
     * @param  callable(string): string  $adresse  Adresse der Seite einer Unterlage
     */
    public function html(string $art, callable $adresse): string
    {
        $umgebung = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false]);
        $umgebung->addExtension(new CommonMarkCoreExtension);
        $umgebung->addExtension(new GithubFlavoredMarkdownExtension);
        $html = (string) new MarkdownConverter($umgebung)->convert((string) file_get_contents(self::pfad($art)));

        $basis = dirname(self::UNTERLAGEN[$art]['datei']);
        $ziele = array_flip(array_map(fn (array $u): string => $u['datei'], self::UNTERLAGEN));

        return (string) preg_replace_callback('#<a href="([^"]*)">(.*?)</a>#s', function (array $m) use ($basis, $ziele, $adresse): string {
            $href = html_entity_decode($m[1]);
            if (preg_match('#^(https?:|mailto:|\#)#', $href) === 1) {
                return $m[0];
            }
            [$datei, $anker] = array_pad(explode('#', $href, 2), 2, '');
            $ziel = self::normalisieren($basis.'/'.$datei);
            if (isset($ziele[$ziel])) {
                return '<a href="'.e($adresse($ziele[$ziel]).($anker === '' ? '' : '#'.$anker)).'">'.$m[2].'</a>';
            }

            return '<span title="'.e($ziel).'">'.$m[2].'</span>';
        }, $html);
    }

    /** „docs/verfahrensdoku/../vvt/toms.md“ → „docs/vvt/toms.md“ */
    private static function normalisieren(string $pfad): string
    {
        $teile = [];
        foreach (explode('/', $pfad) as $teil) {
            if ($teil === '..') {
                array_pop($teile);
            } elseif ($teil !== '.' && $teil !== '') {
                $teile[] = $teil;
            }
        }

        return implode('/', $teile);
    }
}
