<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Kassenbuch\Tabellenformat\KassenbuchTabelle;

/**
 * Kassenbuch-Vorlage mit wenigen leeren Zeilen statt 3000.
 *
 * Formate und Auswahllisten für 3000 Zeilen machen jede Vorlage rund 90 KB groß; Schreiben, Laden
 * und wieder Speichern kosten dann je Test zwei bis fünf Sekunden. Für die Rundreise und die
 * Nacherfassung reichen ein paar Zeilen: Gelesen wird nur, was ausgefüllt ist. Die volle Größe
 * prüft KassenbuchVorlageTest einmal je Format (XLSX und ODS).
 */
trait KleineKassenbuchvorlage
{
    /** So viele leere Zeilen bekommt die Vorlage im Test */
    protected const int LEERE_ZEILEN_IM_TEST = 20;

    protected function kleineKassenbuchvorlage(): void
    {
        $this->app->bind(KassenbuchTabelle::class, fn (): KassenbuchTabelle => new KassenbuchTabelle(self::LEERE_ZEILEN_IM_TEST));
    }
}
