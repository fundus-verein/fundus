<?php

declare(strict_types=1);

/*
| Anbindung an Dienste außerhalb der Anwendung. Adressen und Schlüssel kommen nur aus der
| .env-Datei: Sie sind Betriebseinstellungen der Installation, keine Vereinsparameter (5.12).
*/

return [

    // Adressverzeichnis (Fachkonzept 18.7, E-55): Auszug, aus dem fundus:adressverzeichnis-laden monatlich lädt, sobald
    // der Vereinsparameter „Adressprüfung“ an ist. Vorgabe ist der deutsche Auszug (seit 4.12.2026; vorher musste die
    // Adresse in die .env). ADRESSVERZEICHNIS_QUELLE überschreibt sie (anderes Land, Spiegel, Datei); leer gesetzt
    // heißt: kein Verzeichnis, keine Adressprüfung, alles andere läuft wie immer (so in .env.example für Entwicklung und Tests).
    'adressverzeichnis' => [
        'quelle' => env('ADRESSVERZEICHNIS_QUELLE', 'https://download1.graphhopper.com/public/europe/germany/photon-dump-germany-1.0-latest.jsonl.zst'),
    ],

    // Sprachmodell für Vorschläge (Fachkonzept 11.9 Stufe 3, E-15): Ollama im eigenen Compose-Dienst „ki“,
    // Vorgabe Qwen3 4B (Apache 2.0, läuft auf der CPU). Leer = keins eingerichtet; dann gibt es keine
    // KI-Vorbelegung und alles andere läuft wie immer. Ob der Verein sie nutzt, ist der Vereinsparameter
    // dokumente.ki_vorbelegung.
    'ki' => [
        'url' => env('KI_URL'),
        'modell' => env('KI_MODELL', 'qwen3:4b'),
        // Sekunden für eine Antwort. Auf der CPU braucht ein 4B-Modell für eine Seite grob 30 bis 90 Sekunden;
        // es rechnet im Hintergrund, niemand wartet darauf.
        'zeitgrenze' => (int) env('KI_ZEITGRENZE', 600),
        // So lange bleibt das Modell nach der letzten Anfrage im Arbeitsspeicher (Ollama keep_alive). Kurz, weil
        // die Test-VM keinen Swap hat und Postgres den Speicher auch braucht.
        'haltezeit' => env('KI_HALTEZEIT', '2m'),
    ],

    // Mistral (EU) als Texterkennung für Beitrittserklärungen (Fachkonzept 11.9, E-41): nur mit Schlüssel UND dem
    // Vereinsparameter dokumente.ki_ocr_dienst = „Mistral OCR (EU-Dienst)“. Leer = die Seiten bleiben auf dem Server
    // (Tesseract). Je Seite eine Anfrage.
    'mistral' => [
        'schluessel' => env('MISTRAL_API_KEY'),
        'url' => env('MISTRAL_URL', 'https://api.mistral.ai/v1'),
        'ocr_modell' => env('MISTRAL_OCR_MODELL', 'mistral-ocr-latest'),
        // Für Texte wie den Entwurf des Jahresberichts (Fachkonzept 10.14, 11.9)
        'text_modell' => env('MISTRAL_TEXT_MODELL', 'mistral-small-latest'),
        // Bildmodell für den Eingang und die Felder (Fachkonzept 11.9, E-43): liest Seitenbilder mit Druck und Handschrift,
        // teilt, ordnet ein und füllt die Felder in einem Aufruf; dasselbe Modell liest Felder aus Text (Rückfallweg)
        'felder_modell' => env('MISTRAL_FELDER_MODELL', 'mistral-medium-latest'),
        'zeitgrenze' => (int) env('MISTRAL_ZEITGRENZE', 90),
    ],

    // Satzprogramm Typst für Briefe (E-14). Im Container-Image fest gepinnt unter /usr/local/bin/typst;
    // in der Entwicklung reicht ein typst im PATH.
    'typst' => [
        'programm' => env('TYPST_PROGRAMM', 'typst'),
        // Sekunden für einen Stapel; 1.000 Briefe brauchen deutlich unter einer Sekunde
        'zeitgrenze' => (int) env('TYPST_ZEITGRENZE', 120),
    ],

];
