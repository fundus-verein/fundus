<?php

declare(strict_types=1);

namespace App\Formulare;

use App\Kommunikation\Ausgang;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\Textsatz;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Antwort auf eine Kontaktanfrage aus dem öffentlichen Formular (Fachkonzept 11.6, 15.1; 1.12.2026, Entscheidung
 * „Über Fundus, auch ohne Partner“). Vorher öffnete „Per E-Mail antworten“ das eigene Mailprogramm (mailto), und die
 * Antwort lief am Ausgang und am Änderungsprotokoll vorbei.
 *
 * Die Antwort geht an die Adresse des Formulars, an die schon der Bestätigungslink ging; einen Partner braucht es nicht.
 * Seit 2.12.2026 (Datenmodell-Durchsicht, Befund 3) ist sie eine `nachricht` mit dem Zweck `kontaktantwort` und
 * `formulareingang_id`, ohne Partner, Vorlage und Kanalwahl. Die Mail steht beim Anlegen fertig mit Rahmen fest
 * (Momentaufnahme), der eingegebene Text als `quelltext`. Freigeben, verwerfen, bearbeiten und versenden geht wie bei
 * jeder Einzelnachricht über den Ausgang und die Versandwelle.
 */
final class Kontaktantworten
{
    public const string ZWECK = 'kontaktantwort';

    public function __construct(
        private readonly Ausgang $ausgang,
        private readonly Nachrichten $nachrichten,
        private readonly Vereinsparameter $parameter,
    ) {}

    /**
     * Vorschlag für Betreff und Text: „Re: “ und der Betreff der Anfrage, Anrede mit Namen, Gruß mit dem Vereinsnamen.
     *
     * @return array{betreff: string, text: string}
     */
    public function entwurf(int $eingangId): array
    {
        $e = $this->eingang($eingangId);
        /** @var array<string, string> $a */
        $a = $e->angaben === null ? [] : json_decode((string) $e->angaben, true, 512, JSON_THROW_ON_ERROR);
        $name = trim(($a['vorname'] ?? '').' '.($a['nachname'] ?? ''));
        $titel = trim($a['titel'] ?? '');

        return [
            'betreff' => 'Re: '.($titel === '' ? 'Ihre Anfrage' : $titel),
            'text' => ($name === '' ? 'Guten Tag' : 'Guten Tag '.$name).",\n\n\n\nViele Grüße\n".$this->parameter->wert('verein.name', now()->toDateString()),
        ];
    }

    /** @return array{betreff: string, html: string, text: string} die Mail, wie sie hinausginge */
    public function vorschau(int $eingangId, string $betreff, string $text): array
    {
        $this->eingang($eingangId);
        $mail = self::inhalt($betreff, $text, now()->toDateString());

        return ['betreff' => $mail['betreff'], 'html' => $mail['inhalt_html'], 'text' => $mail['inhalt_text']];
    }

    /**
     * Die Antwort in den Ausgang legen; mit $sofort gleich freigeben, wenn keine zweite Person nötig ist.
     *
     * @return int die ID der Nachricht
     */
    public function anlegen(int $eingangId, string $betreff, string $text, int $von, bool $sofort = false): int
    {
        $e = $this->eingang($eingangId);
        if ($sofort && ! $this->ausgang->sofortMoeglich()) {
            throw new \DomainException('Sofort versenden geht nicht: Nachrichten gibt eine zweite Person im Ausgang frei.');
        }
        $mail = self::inhalt($betreff, $text, now()->toDateString());

        return DB::transaction(function () use ($e, $mail, $von, $sofort): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Kontaktanfrage beantworten', bezug: 'formulareingang:'.$e->id);
            $id = $this->nachrichten->ohneVorlage(self::ZWECK, (string) $e->email, $mail, ['formulareingang_id' => (int) $e->id]);
            $this->ausgang->ablegen($id, $von);
            if ($sofort) {
                $this->ausgang->freigeben($von, [$id]);
            }

            return $id;
        });
    }

    /**
     * Antworten zu einem Eingang mit ihrem Stand, für die Liste der Formulareingänge.
     *
     * @return list<\stdClass> id, betreff, erstellt_am, stand (offen, freigegeben, verworfen, versendet)
     */
    public function zumEingang(int $eingangId): array
    {
        $heute = now()->toDateString();

        return array_values(DB::select(
            "select n.id, n.betreff, n.erzeugt_am as erstellt_am,
                    case s.stand when 'ausgang' then 'offen' when 'verworfen' then 'verworfen' when 'versendet' then 'versendet'
                                 when 'unzustellbar' then 'unzustellbar' else 'freigegeben' end as stand
               from nachricht n cross join lateral nachricht_stand(n.id, ?::date, ?) s
              where n.formulareingang_id = ? order by n.id",
            [$heute, (int) $this->parameter->wert('kommunikation.versand_versuche', $heute), $eingangId],
        ));
    }

    /**
     * Die Mail mit Rahmen, wie sie hinausgeht; beim Anlegen und beim Bearbeiten im Ausgang (Nachrichtbearbeitung).
     *
     * @return array{betreff: string, inhalt_html: string, inhalt_text: string, quelltext: string}
     */
    public static function inhalt(string $betreff, string $text, string $tag): array
    {
        [$betreff, $text] = [trim($betreff), trim($text)];
        if ($betreff === '' || $text === '') {
            throw new \DomainException('Bitte Betreff und Text angeben.');
        }

        return [
            'betreff' => $betreff,
            'inhalt_html' => Textsatz::email(Textsatz::seite($text), $betreff, $tag),
            'inhalt_text' => Textsatz::text($text, []),
            'quelltext' => $text,
        ];
    }

    private function eingang(int $eingangId): \stdClass
    {
        $e = DB::table('formulareingang')->where('id', $eingangId)->first(['id', 'art', 'status', 'email', 'angaben']);
        if (! $e instanceof \stdClass || $e->art !== Anfrageformulare::KONTAKT || $e->status === 'unbestaetigt') {
            throw new \DomainException('Antworten gibt es nur auf bestätigte Kontaktanfragen.');
        }

        return $e;
    }
}
