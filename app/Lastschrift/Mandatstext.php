<?php

declare(strict_types=1);

namespace App\Lastschrift;

use App\Support\Anzeige;
use App\Vereinsparameter\Vereinsparameter;

/**
 * Wortlaut des SEPA-Lastschriftmandats im Online-Formular (Fachkonzept 8.1, 15.4).
 *
 * Ein Online-Mandat hat keine Unterschrift. Darum muss später beweisbar sein, was die Person vor sich
 * hatte: Fundus füllt den Text des Vereins (Vereinsparameter lastschrift.mandatstext) mit Vereinsname,
 * Gläubiger-ID und Vorlauf der Vorabankündigung, zeigt ihn und speichert genau diesen Wortlaut mit dem
 * Mandat. Die Fassungskennung (Tag und Prüfsumme des Wortlauts) steht am Mandat selbst.
 */
final class Mandatstext
{
    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** Ein Online-Mandat gibt es nur, wenn der Verein Gläubiger-ID, Namen bei der Bank und Wortlaut eingetragen hat. */
    public function verfuegbar(string $stichtag): bool
    {
        return filled($this->parameter->wert('lastschrift.glaeubiger_id', $stichtag))
            && filled($this->parameter->wert('lastschrift.name_bei_bank', $stichtag))
            && filled($this->parameter->wert('lastschrift.mandatstext', $stichtag));
    }

    /** Der fertige Wortlaut für den Tag, mit den Werten des Vereins eingesetzt. */
    public function text(string $stichtag): string
    {
        return strtr((string) $this->parameter->wert('lastschrift.mandatstext', $stichtag), [
            '{glaeubiger_name}' => (string) $this->parameter->wert('lastschrift.name_bei_bank', $stichtag),
            '{glaeubiger_id}' => (string) $this->parameter->wert('lastschrift.glaeubiger_id', $stichtag),
            '{vorlauf_tage}' => (string) $this->parameter->wert('lastschrift.vorabankuendigung_vorlauf_tage', $stichtag),
        ]);
    }

    public function glaeubigerId(string $stichtag): string
    {
        return (string) $this->parameter->wert('lastschrift.glaeubiger_id', $stichtag);
    }

    /**
     * Kennung der Fassung, die am Mandat gespeichert wird: Weg, Tag und Anfang der Prüfsumme des Wortlauts.
     *
     * @param  string  $weg  wo die Person den Wortlaut bestätigt hat, z. B. „Online-Mitgliedsantrag“ oder „Mitgliederportal“
     */
    public static function fassung(string $text, string $stichtag, string $weg = 'Online-Mitgliedsantrag'): string
    {
        return $weg.' vom '.Anzeige::datum($stichtag).', Prüfsumme '.substr(hash('sha256', $text), 0, 12);
    }
}
