<?php

declare(strict_types=1);

/*
 * =============================================================================
 * Fundus: Prüfung der Dokumentationspflichten (Fachkonzept 19.1, Definition of Done)
 * =============================================================================
 *
 * Läuft in der CI bei jedem Push und Pull Request. Zwei Prüfungen:
 *
 *  1. Sind alle Pflichtdokumente vorhanden und nicht leer?
 *     (Technische Doku, VVT-Bausteine, Verfahrensdoku, Schwellwertprüfung, SBOM-Hinweise)
 *
 *  2. Nur bei Pull Requests: Passt die Doku zu den geänderten Dateien?
 *     Beispiel: Wer eine Migration ändert, muss auch das Datenmodell beschreiben.
 *     Die Regeln stehen unten in REGELN und sind bewusst einfach gehalten.
 *
 * Aufruf:
 *   php scripts/doku-pruefen.php                 # nur Prüfung 1
 *   php scripts/doku-pruefen.php origin/main     # Prüfung 1 und 2 gegen den Zweig origin/main
 *
 * Ausnahme: Betrifft eine Änderung die Doku wirklich nicht (z. B. reine
 * Umformatierung), bekommt der Pull Request das Label "doku-nicht-betroffen".
 * Die CI setzt dann DOKU_AUSNAHME=1 und Prüfung 2 meldet nur Hinweise.
 * Die Begründung gehört in die PR-Beschreibung.
 */

const PFLICHTDOKUMENTE = [
    'CHANGELOG.md' => 'Änderungshistorie je Version',
    'docs/README.md' => 'Übersicht der Dokumentation',
    'docs/technik/architektur.md' => 'Technische Doku: Architektur und Komponenten',
    'docs/technik/entscheidungen.md' => 'Technische Doku: Architekturentscheidungen',
    'docs/technik/datenmodell.md' => 'Technische Doku: Datenmodell und Datenwörterbuch',
    'docs/technik/installation.md' => 'Technische Doku: Installation, Update, Sicherung',
    'docs/technik/ci-und-deploy.md' => 'Technische Doku: CI-Pipeline und Deploy',
    'docs/technik/vereinsparameter.md' => 'Technische Doku: Konfiguration und Vereinsparameter',
    'docs/technik/devcontainer.md' => 'Technische Doku: Devcontainer und Codespaces',
    'docs/technik/notfallhandbuch.md' => 'Technische Doku: Notfallhandbuch (17.8, 18.6)',
    'docs/technik/kassenbuch-tabellenformat.md' => 'Datenwörterbuch Kassenbuch-Tabellenformat (18.3, 18.4)',
    'docs/vvt/README.md' => 'Bausteine Verzeichnis von Verarbeitungstätigkeiten',
    'docs/vvt/toms.md' => 'Technische und organisatorische Maßnahmen (Art. 32 DSGVO)',
    'docs/verfahrensdoku/README.md' => 'Verfahrensdokumentation nach GoBD',
    'docs/datenschutz/schwellwertpruefung.md' => 'Schwellwertprüfung Datenschutz-Folgenabschätzung',
    'docs/fachkonzept/README.md' => 'Fachkonzept: Inhaltsverzeichnis',
    'docs/handbuch/README.md' => 'Benutzerhandbuch',
    'docs/sbom/README.md' => 'Software-Stückliste (SBOM) und Lizenzprüfung',
];

/**
 * Regeln für Pull Requests: Wenn eine Datei geändert wird, deren Pfad zu "wenn"
 * passt, muss mindestens eine Datei geändert werden, deren Pfad zu "dann" passt.
 * Muster sind reguläre Ausdrücke auf den Pfad relativ zum Repository.
 */
const REGELN = [
    [
        'wenn' => '#^(app|bootstrap|config|database|resources|routes)/|^(composer\.(json|lock)|package(-lock)?\.json|Dockerfile|compose\.yaml)$#',
        // Ein Eintrag je PR als eigene Datei in changelog.d/ (docs/README.md), damit sich PRs nicht im CHANGELOG
        // überschneiden. Die README dort erklärt nur das Format und zählt nicht.
        'dann' => '#^CHANGELOG\.md$|^changelog\.d/(?!README\.md$)[^/]+\.md$#',
        'warum' => 'Jede Änderung an der Anwendung steht in der Änderungshistorie (19.1: Änderungshistorie je Version), als Eintrag in changelog.d/.',
    ],
    [
        'wenn' => '#^database/migrations/#',
        'dann' => '#^docs/technik/datenmodell\.md$#',
        'warum' => 'Eine geänderte Datenbankstruktur muss im Datenmodell beschrieben sein (19.1: Datenwörterbuch).',
    ],
    [
        // Steuerlich relevante Teile (19.1: Kassenbuch, Belege, Beiträge, Lastschrift, Spenden …)
        'wenn' => '#^app/(Kassenbuch|Beitraege|Lastschrift|Spenden|Rechnungen)/|^database/migrations/.*(kassenbuch|beleg|buchung|geldkonto|beitrag|lastschrift|spende|rechnung)#i',
        'dann' => '#^docs/verfahrensdoku/#',
        'warum' => 'Steuerlich relevante Abläufe gehören in die Verfahrensdokumentation (GoBD).',
    ],
    [
        // Neue personenbezogene Daten oder Empfänger
        'wenn' => '#^app/(Partner|Mitglieder|Kommunikation|Antraege)/|^database/migrations/.*(partner|person|mitglied|anschrift|email|einwilligung|bankverbindung)#i',
        'dann' => '#^docs/(vvt|datenschutz)/#',
        'warum' => 'Neue oder geänderte personenbezogene Daten: VVT-Baustein und Schwellwertprüfung anpassen (19.1 Regel 1).',
    ],
    [
        // Konfiguration und Vereinsparameter (19.1: Konfiguration und Vereinsparameter 5.12)
        'wenn' => '#^resources/katalog/#',
        'dann' => '#^docs/technik/vereinsparameter\.md$#',
        'warum' => 'Neue oder geänderte Katalogeinträge gehören in die Übersicht der Vereinsparameter.',
    ],
    [
        // Austauschformat Kassenbuch (18.3): Das Datenwörterbuch muss zum Code passen
        'wenn' => '#^app/Kassenbuch/Tabellenformat/#',
        'dann' => '#^docs/technik/kassenbuch-tabellenformat\.md$#',
        'warum' => 'Das Kassenbuch-Tabellenformat ist Spalte für Spalte im Datenwörterbuch beschrieben (18.3, 18.4).',
    ],
    [
        'wenn' => '#^app/(Zugang|Http/Middleware|Providers/Filament)/|^database/migrations/.*(anmeld|rolle|recht|user)#i',
        'dann' => '#^docs/vvt/toms\.md$#',
        'warum' => 'Anmeldung, Rollen und Rechte sind technische und organisatorische Maßnahmen (Art. 32 DSGVO).',
    ],
    [
        'wenn' => '#^\.devcontainer/|^database/seeders/DemoDatenSeeder#',
        'dann' => '#^docs/technik/devcontainer\.md$#',
        'warum' => 'Wie man Fundus im Devcontainer startet und welche Demo-Konten es gibt, steht in der Anleitung.',
    ],
    [
        'wenn' => '#^(Dockerfile|compose\.yaml|docker/|\.github/workflows/)#',
        'dann' => '#^docs/technik/(installation|ci-und-deploy|architektur)\.md$#',
        'warum' => 'Betrieb und Pipeline müssen so beschrieben sein, dass jemand anderes sie übernehmen kann (19).',
    ],
    [
        // Nur Hinweis: Nicht jede Änderung an einer Seite ist im Handbuch sichtbar (etwa schnellere Abfragen)
        'wenn' => '#^app/Filament/Seiten/|^resources/views/(filament|portal|formulare)/#',
        'dann' => '#^docs/handbuch/[^/]+\.md$#',
        'warum' => 'Geänderte Masken gehören ins Handbuch, samt neuer Screenshots.',
        'nurHinweis' => true,
    ],
];

$fehler = [];
$hinweise = [];

// --- Prüfung 1: Pflichtdokumente ---------------------------------------------
foreach (PFLICHTDOKUMENTE as $datei => $bedeutung) {
    if (! is_file($datei)) {
        $fehler[] = "Pflichtdokument fehlt: {$datei} ({$bedeutung})";

        continue;
    }
    // Mindestens etwas Inhalt außer der Überschrift
    if (strlen(trim((string) file_get_contents($datei))) < 200) {
        $fehler[] = "Pflichtdokument ist (fast) leer: {$datei} ({$bedeutung})";
    }
}

// --- Prüfung 2: Doku passend zu den Änderungen (nur mit Vergleichszweig) ------
$vergleich = $argv[1] ?? null;
if ($vergleich !== null) {
    $ausgabe = [];
    exec('git diff --name-only '.escapeshellarg($vergleich).'...HEAD', $ausgabe, $code);
    if ($code !== 0) {
        fwrite(STDERR, "git diff gegen {$vergleich} ist fehlgeschlagen.\n");
        exit(2);
    }
    $geaendert = array_values(array_filter($ausgabe));
    echo 'Geänderte Dateien: '.count($geaendert)."\n";

    $ausnahme = getenv('DOKU_AUSNAHME') === '1';

    foreach (REGELN as $regel) {
        $ausloeser = array_values(array_filter($geaendert, fn (string $d): bool => preg_match($regel['wenn'], $d) === 1));
        if ($ausloeser === []) {
            continue;
        }
        $erfuellt = array_filter($geaendert, fn (string $d): bool => preg_match($regel['dann'], $d) === 1) !== [];
        if ($erfuellt) {
            continue;
        }
        $meldung = $regel['warum']."\n    ausgelöst durch: ".implode(', ', array_slice($ausloeser, 0, 5))
            .(count($ausloeser) > 5 ? ' …' : '')
            ."\n    erwartet: Änderung an einer Datei passend zu ".$regel['dann'];
        if ($ausnahme || ($regel['nurHinweis'] ?? false)) {
            $hinweise[] = $meldung;
        } else {
            $fehler[] = $meldung;
        }
    }
}

// --- Ergebnis -------------------------------------------------------------------
foreach ($hinweise as $h) {
    echo "HINWEIS: {$h}\n";
}
if ($fehler !== []) {
    foreach ($fehler as $f) {
        echo "FEHLER: {$f}\n";
    }
    echo "\nDie Dokumentationspflichten (Fachkonzept 19.1) sind nicht erfüllt. Siehe docs/README.md.\n";
    exit(1);
}

echo "Dokumentationspflichten erfüllt.\n";
