<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Klasse und Seitengrenzen aus den bisherigen Einordnungen lernen (Fachkonzept 11.9; 26.11.2026).
 *
 * Verfahren: multinomialer Naive Bayes, das einfachste lernende Verfahren für Texte. Für jede Dokumentklasse zählt es,
 * wie oft jedes Wortfach ({@see Wortmerkmale}) auf Seiten dieser Klasse vorkam. Eine neue Seite bekommt die Klasse, deren
 * Wortzählung am besten zu ihren Wörtern passt. Dasselbe noch einmal mit zwei Klassen „erste Seite“ und „Folgeseite“
 * schlägt vor, wo ein Schriftstück beginnt.
 *
 * Gelernt wird aus dem, was Menschen eingeordnet haben, nie aus Vorschlägen: Eine Seite eines aufgeteilten Stapels hat die
 * Klasse ihres Teildokuments, die Seite eines nicht aufgeteilten Eingangs die Klasse des Dokuments. Seiten noch nicht
 * eingeordneter Dokumente, weggelassene Seiten und Scan-Stapel zählen nicht. Es gibt kein gespeichertes Modell: Die
 * Zählung entsteht bei jedem Lesen frisch in der Datenbank (nur für die Wortfächer der neuen Seiten), also wirkt jede
 * Einordnung sofort und eine Löschung ebenso.
 *
 * Schlagwörter (26.11.2026): Jedes Stichwort einer aktiven
 * Erkennungsregel und die Bezeichnung jeder aktiven Dokumentklasse zählen als zusätzliche Beispielseite ihrer Klasse,
 * mit den Wörtern als Kopfwörtern und GEWICHT_SCHLAGWORT-fach. So schlägt die Erkennung schon vor, bevor es eingeordnete
 * Seiten gibt; mit der Zeit überwiegen die echten Einordnungen von selbst. Eine eigene Schlagwortliste gibt es nicht:
 * Wer ein Schlagwort ergänzen will, legt eine Erkennungsregel an.
 *
 * Grenzen, mit Absicht:
 *  - Es schweigt, solange weniger als zwei Klassen genug Material haben (MINDESTENS_JE_KLASSE eingeordnete Seiten oder
 *    ein Schlagwort) und es weder MINDESTENS_SEITEN eingeordnete Seiten noch Schlagwörter für zwei Klassen gibt.
 *  - Naive Bayes überschätzt seine Sicherheit, weil es jedes Wort als unabhängigen Beweis zählt. Darum zählt eine Seite
 *    höchstens wie WOERTER_HOECHSTENS Wörter. Ein Vorschlag gilt erst ab dem Vereinsparameter
 *    dokumente.ki_sicherheit_schwelle (Vorgabe 80 %), wie bei den Feldern der KI.
 *  - Felder (Betrag, IBAN, Name) liest es nicht; das bleibt Sache der Erkennungsregeln und der KI.
 */
final readonly class LernendeErkennung
{
    public const int MINDESTENS_SEITEN = 20;

    public const int MINDESTENS_JE_KLASSE = 3;

    /** Dämpfung gegen überschätzte Sicherheit: so viele Wörter zählt eine Seite höchstens */
    public const int WOERTER_HOECHSTENS = 30;

    /** So oft zählen die Wörter eines Schlagworts: ein Titel wiegt mehr als ein Wort im Fließtext */
    public const int GEWICHT_SCHLAGWORT = 3;

    /** Vorgabe der Schwelle, falls der Parameter fehlt (Tests ohne Katalog) */
    private const int SCHWELLE = 80;

    public function __construct(private Vereinsparameter $parameter) {}

    public function eingeschaltet(?string $tag = null): bool
    {
        return $this->parameter->wert('dokumente.lernende_erkennung', $tag ?? now()->toDateString()) === true;
    }

    /**
     * Vorschläge für die Seiten eines Eingangs. Eine Klasse bzw. ein Beginn steht nur da, wenn die Sicherheit die
     * Schwelle erreicht; sonst null.
     *
     * @param  array<int, array<int, int>>  $merkmaleJe  Seite => Merkmale (Fach => Anzahl)
     * @return array<int, array{klasse: ?string, sicherheit: ?int, beginnt: ?bool}> nur Seiten mit einem Vorschlag
     */
    public function vorschlagen(array $merkmaleJe, ?string $tag = null): array
    {
        $merkmaleJe = array_filter($merkmaleJe, fn (array $m): bool => $m !== []);
        if ($merkmaleJe === []) {
            return [];
        }
        $schwelle = (int) ($this->parameter->wert('dokumente.ki_sicherheit_schwelle', $tag ?? now()->toDateString()) ?? self::SCHWELLE);
        $faecher = array_values(array_unique(array_merge(...array_map(array_keys(...), array_values($merkmaleJe)))));

        $klassen = $this->zaehlung('klasse', $faecher);
        $anfang = $this->zaehlung('erste', $faecher);

        $vorschlaege = [];
        foreach ($merkmaleJe as $seite => $merkmale) {
            $klasse = $klassen === null ? null : self::bestes($klassen, $merkmale);
            $beginn = $anfang === null ? null : self::bestes($anfang, $merkmale);
            $vorschlag = [
                'klasse' => $klasse !== null && $klasse[1] >= $schwelle ? $klasse[0] : null,
                'sicherheit' => $klasse !== null && $klasse[1] >= $schwelle ? $klasse[1] : null,
                'beginnt' => $beginn !== null && $beginn[1] >= $schwelle ? $beginn[0] === 't' : null,
            ];
            if ($vorschlag['klasse'] !== null || $vorschlag['beginnt'] !== null) {
                $vorschlaege[$seite] = $vorschlag;
            }
        }

        return $vorschlaege;
    }

    /**
     * Für den Kasten in der Einrichtung: wie viel Lernmaterial es gibt und wie oft der Vorschlag gestimmt hat.
     *
     * @return array{seiten: int, klassen: int, schlagwortklassen: int, bereit: bool, vorschlaege: int, richtig: int}
     */
    public function stand(): array
    {
        $zahlen = DB::select('WITH beispiel AS ('.self::BEISPIELE.") SELECT klasse, count(*) AS seiten FROM beispiel
            WHERE klasse IS NOT NULL AND klasse <> 'scanstapel' GROUP BY klasse", ['kennung' => Wortmerkmale::kennung()]);
        $seiten = array_sum(array_map(fn (\stdClass $z): int => (int) $z->seiten, $zahlen));
        $klassen = count(array_filter($zahlen, fn (\stdClass $z): bool => (int) $z->seiten >= self::MINDESTENS_JE_KLASSE));

        // Trefferquote: Seiten mit gelerntem Vorschlag, deren endgültige Klasse inzwischen feststeht
        $treffer = DB::selectOne('WITH beispiel AS ('.self::BEISPIELE.')
            SELECT count(*) AS vorschlaege, count(*) FILTER (WHERE s.gelernt_dokumentklasse = b.klasse) AS richtig
              FROM beispiel b JOIN stapelanalyse_seite s ON s.dokument_version_id = b.dokument_version_id AND s.seite = b.seite
             WHERE s.gelernt_dokumentklasse IS NOT NULL', ['kennung' => Wortmerkmale::kennung()]);

        $schlagwortklassen = count(array_unique(array_column($this->schlagwoerter(), 0)));

        return [
            'seiten' => $seiten,
            'klassen' => $klassen,
            'schlagwortklassen' => $schlagwortklassen,
            'bereit' => ($seiten >= self::MINDESTENS_SEITEN && $klassen >= 2) || $schlagwortklassen >= 2,
            'vorschlaege' => (int) ($treffer->vorschlaege ?? 0),
            'richtig' => (int) ($treffer->richtig ?? 0),
        ];
    }

    /**
     * Die Beispielseiten mit ihrer Klasse und ob sie ein Schriftstück beginnen. Eine Seite eines aufgeteilten Eingangs
     * nimmt Klasse und Beginn von ihrem Teildokument; ohne Teile nimmt sie die Klasse des Dokuments, und die erste
     * gelesene Seite beginnt.
     */
    private const string BEISPIELE = <<<'SQL'
        SELECT m.dokument_version_id, m.seite, m.merkmale,
               CASE WHEN EXISTS (SELECT 1 FROM dokument_teil x WHERE x.quelle_version_id = m.dokument_version_id)
                    THEN t.klasse ELSE d.dokumentklasse END AS klasse,
               coalesce(t.erste, m.seite = (SELECT min(n.seite) FROM stapelanalyse_merkmal n WHERE n.dokument_version_id = m.dokument_version_id)) AS erste
          FROM stapelanalyse_merkmal m
          JOIN dokument_version v ON v.id = m.dokument_version_id
          JOIN dokument d ON d.id = v.dokument_id
          LEFT JOIN LATERAL (SELECT dt.dokumentklasse AS klasse, m.seite = tt.seiten[1] AS erste
                               FROM dokument_teil tt JOIN dokument dt ON dt.id = tt.dokument_id
                              WHERE tt.quelle_version_id = m.dokument_version_id AND m.seite = ANY (tt.seiten)
                              LIMIT 1) t ON true
         WHERE m.schluessel = :kennung
        SQL;

    /**
     * Zählung je Gruppe (Klasse oder erste/Folgeseite) für die gefragten Fächer, oder null, wenn das Lernmaterial nicht reicht.
     *
     * @param  'klasse'|'erste'  $nach
     * @param  list<int>  $faecher
     * @return array{gruppen: non-empty-array<string, array{seiten: int, woerter: int}>, faecher: array<string, array<int, int>>, vokabular: int}|null
     */
    private function zaehlung(string $nach, array $faecher): ?array
    {
        $gruppe = $nach === 'klasse' ? 'b.klasse' : "CASE WHEN b.erste THEN 't' ELSE 'f' END";
        $mit = 'WITH beispiel AS ('.self::BEISPIELE.") SELECT * FROM beispiel WHERE klasse IS NOT NULL AND klasse <> 'scanstapel'";
        $kennung = ['kennung' => Wortmerkmale::kennung()];

        $gruppen = [];
        foreach (DB::select("SELECT {$gruppe} AS gruppe, count(*) AS seiten, sum(w.summe) AS woerter
                FROM ({$mit}) b, LATERAL (SELECT coalesce(sum(value::int), 0) AS summe FROM jsonb_each_text(b.merkmale)) w
               GROUP BY 1", $kennung) as $z) {
            $gruppen[(string) $z->gruppe] = ['seiten' => (int) $z->seiten, 'woerter' => (int) $z->woerter];
        }
        $echteSeiten = array_sum(array_column($gruppen, 'seiten'));

        // Schlagwörter nur für die Klasse; den Beginn lernt die Erkennung allein aus echten Einordnungen
        $schlagwoerter = $nach === 'klasse' ? $this->schlagwoerter() : [];
        $mitSchlagwort = [];
        $zaehlung = [];
        $vokabularSchlagwort = [];
        foreach ($schlagwoerter as [$klasse, $merkmale]) {
            $mitSchlagwort[$klasse] = true;
            $gruppen[$klasse] ??= ['seiten' => 0, 'woerter' => 0];
            $gruppen[$klasse]['seiten']++;
            $gruppen[$klasse]['woerter'] += self::GEWICHT_SCHLAGWORT * array_sum($merkmale);
            foreach ($merkmale as $fach => $anzahl) {
                $vokabularSchlagwort[$fach] = true;
                if (in_array($fach, $faecher, true)) {
                    $zaehlung[$klasse][$fach] = ($zaehlung[$klasse][$fach] ?? 0) + self::GEWICHT_SCHLAGWORT * $anzahl;
                }
            }
        }

        $gruppen = array_filter($gruppen, fn (array $z, string $g): bool => $z['seiten'] >= self::MINDESTENS_JE_KLASSE || isset($mitSchlagwort[$g]), ARRAY_FILTER_USE_BOTH);
        if (count($gruppen) < 2 || ($echteSeiten < self::MINDESTENS_SEITEN && count($mitSchlagwort) < 2)) {
            return null;
        }

        $vokabular = (int) DB::scalar("SELECT count(DISTINCT f) FROM ({$mit}) b, jsonb_object_keys(b.merkmale) f", $kennung) + count($vokabularSchlagwort);
        foreach (DB::select("SELECT {$gruppe} AS gruppe, f.key AS fach, sum(f.value::int) AS anzahl
                FROM ({$mit}) b, jsonb_each_text(b.merkmale) f
               WHERE f.key = ANY (CAST(:faecher AS text[]))
               GROUP BY 1, 2", $kennung + ['faecher' => '{'.implode(',', $faecher).'}']) as $z) {
            if (isset($gruppen[(string) $z->gruppe])) {
                $zaehlung[(string) $z->gruppe][(int) $z->fach] = ($zaehlung[(string) $z->gruppe][(int) $z->fach] ?? 0) + (int) $z->anzahl;
            }
        }
        $zaehlung = array_intersect_key($zaehlung, $gruppen);

        return ['gruppen' => $gruppen, 'faecher' => $zaehlung, 'vokabular' => max(1, $vokabular)];
    }

    /**
     * Schlagwörter als Beispielseiten: Stichwörter aktiver Erkennungsregeln und Bezeichnungen aktiver Dokumentklassen
     * (ohne Scan-Stapel). Ein Schlagwort steht für einen Titel, also zählen seine Wörter auch als Kopfwörter.
     *
     * @return list<array{0: string, 1: array<int, int>}> Klasse und Merkmale
     */
    private function schlagwoerter(): array
    {
        $texte = DB::table('erkennungsregel as r')->join('dokumentklasse as k', 'k.schluessel', '=', 'r.dokumentklasse')
            ->where('r.aktiv', true)->where('k.aktiv', true)->where('k.schluessel', '<>', 'scanstapel')->where('k.nur_ordnung', false)
            ->get(['k.schluessel as klasse', 'r.stichwort as text'])
            // Ordnungsklassen (Tags) taugen nie als Hauptklasse und werden darum nicht vorgeschlagen (18.12.2026)
            ->concat(DB::table('dokumentklasse')->where('aktiv', true)->where('schluessel', '<>', 'scanstapel')->where('nur_ordnung', false)->get(['schluessel as klasse', 'bezeichnung as text']));
        $ergebnis = [];
        foreach ($texte as $zeile) {
            $merkmale = Wortmerkmale::aus((string) $zeile->text);
            if ($merkmale !== []) {
                $ergebnis[] = [(string) $zeile->klasse, $merkmale];
            }
        }

        return $ergebnis;
    }

    /**
     * Die Gruppe, die am besten passt, mit ihrer Sicherheit in Prozent.
     *
     * @param  array{gruppen: non-empty-array<string, array{seiten: int, woerter: int}>, faecher: array<string, array<int, int>>, vokabular: int}  $zaehlung
     *                                                                                                                                                        Wörter, die in keiner Gruppe je vorkamen, zählen nicht: Sie sagen nichts über die Klasse, würden aber über die
     *                                                                                                                                                        Glättung Gruppen mit wenig Wörtern bevorzugen (eine Seite „Beitrittserklärung“ mit Fließtext landete sonst bei
     *                                                                                                                                                        einer Klasse, deren einziges Schlagwort kürzer ist). Bleibt kein bekanntes Wort übrig, gibt es keinen Vorschlag.
     * @param  array<int, int>  $merkmale
     * @return array{0: string, 1: int}|null
     */
    private static function bestes(array $zaehlung, array $merkmale): ?array
    {
        $bekannt = [];
        foreach ($zaehlung['faecher'] as $faecher) {
            $bekannt += $faecher;
        }
        $merkmale = array_intersect_key($merkmale, $bekannt);
        if ($merkmale === []) {
            return null;
        }
        $alleSeiten = array_sum(array_column($zaehlung['gruppen'], 'seiten'));
        $woerter = array_sum($merkmale);
        $daempfung = min(1.0, self::WOERTER_HOECHSTENS / max(1, $woerter));

        $punkte = [];
        foreach ($zaehlung['gruppen'] as $gruppe => $zahl) {
            $wahrscheinlichkeit = 0.0;
            foreach ($merkmale as $fach => $anzahl) {
                // Laplace-Glättung: ein nie gesehenes Wort macht eine Klasse unwahrscheinlicher, aber nicht unmöglich
                $wahrscheinlichkeit += $anzahl * log((($zaehlung['faecher'][$gruppe][$fach] ?? 0) + 1) / ($zahl['woerter'] + $zaehlung['vokabular']));
            }
            $punkte[$gruppe] = log($zahl['seiten'] / $alleSeiten) + $daempfung * $wahrscheinlichkeit;
        }

        // In Wahrscheinlichkeiten umrechnen (Softmax), stabil durch Abziehen des Höchstwerts
        $hoechst = max($punkte);
        $summe = array_sum(array_map(fn (float $p): float => exp($p - $hoechst), $punkte));
        arsort($punkte);
        $beste = (string) array_key_first($punkte);

        return [$beste, (int) floor(100 * exp($punkte[$beste] - $hoechst) / $summe)];
    }
}
