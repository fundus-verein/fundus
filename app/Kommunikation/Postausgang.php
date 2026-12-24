<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Postfach\Mailansicht;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Der Postausgang (Fachkonzept 11.3; 1.12.2026): alles, was Fundus hinausschickt oder hinausschicken will, über alle Partner in einer Liste.
 *
 * Zwei Quellen, eine Zeile je ausgehender Post:
 *  - `nachricht`: Einzelnachrichten, Aussendungen, Mahnungen, Vorabankündigungen, Antworten (Mail und Brief), seit
 *    2.12.2026 auch Weiterleitungen eingegangener Mails und Antworten auf Kontaktanfragen (Befund 3 der
 *    Datenmodell-Durchsicht; vorher eigene Tabellen und zwei weitere Teile dieser Abfrage)
 *  - `systemmail`: Anmeldelink, Portal-Zugang, Änderungsmeldung (Links schon beim Speichern unkenntlich)
 *
 * Nur lesend. Den Stand einer Nachricht liefert die Tabellenfunktion nachricht_stand (E-53), damit die Liste danach
 * filtern und sortieren kann, ohne die Zeilen in PHP zu laden: Aussendungen bringen schnell zehntausende Nachrichten.
 */
final class Postausgang
{
    /** Stand einer ausgehenden Post: Schlüssel => Text, in der Reihenfolge des Ablaufs (wie nachricht_stand) */
    public const STAND = [
        'ausgang' => 'im Ausgang',
        'aussendung_offen' => 'Aussendung nicht freigegeben',
        'geplant' => 'geplant',
        'wartet' => 'wartet auf Versand',
        'fehlgeschlagen' => 'Versand fehlgeschlagen',
        'versendet' => 'versendet',
        'unzustellbar' => 'unzustellbar',
        'brief_offen' => 'wartet auf Briefstapel',
        'im_stapel' => 'im Briefstapel',
        'gedruckt' => 'gedruckt',
        'zur_post' => 'zur Post',
        'verworfen' => 'verworfen',
    ];

    /** Farbe je Stand: Erledigtes grün, Offenes blau oder gelb (braucht jemanden), Fehler rot */
    public const FARBE = [
        'ausgang' => 'warning', 'aussendung_offen' => 'warning', 'geplant' => 'info', 'wartet' => 'info',
        'fehlgeschlagen' => 'danger', 'versendet' => 'success', 'unzustellbar' => 'danger',
        'brief_offen' => 'info', 'im_stapel' => 'info', 'gedruckt' => 'info', 'zur_post' => 'success', 'verworfen' => 'gray',
    ];

    /**
     * Versand als linearer Ablauf wie die anderen Vorgänge (18.12.2026, Baukasten „Ablauf“): In welchem Schritt
     * steht eine Nachricht? „freigeben“ (im Ausgang oder Aussendung nicht freigegeben), „versenden“ (Mail wartet oder
     * Brief noch nicht gedruckt), „zur_post“ (Brief gedruckt, noch nicht zur Post), „fehler“ (fehlgeschlagen,
     * unzustellbar), „erledigt“ (versendet, zur Post) und „verworfen“.
     */
    public const SCHRITT = [
        'ausgang' => 'freigeben', 'aussendung_offen' => 'freigeben',
        'geplant' => 'versenden', 'wartet' => 'versenden', 'brief_offen' => 'versenden', 'im_stapel' => 'versenden',
        'gedruckt' => 'zur_post',
        'fehlgeschlagen' => 'fehler', 'unzustellbar' => 'fehler',
        'versendet' => 'erledigt', 'zur_post' => 'erledigt',
        'verworfen' => 'verworfen',
    ];

    /** Bezeichnungen der Schritte für den Filter */
    public const SCHRITTE = [
        'freigeben' => 'Freigeben', 'versenden' => 'Versenden', 'zur_post' => 'Zur Post bringen',
        'fehler' => 'Fehler', 'erledigt' => 'Erledigt', 'verworfen' => 'Verworfen',
    ];

    /**
     * Wie viele Nachrichten je Schritt stehen (für die Schrittleiste über der Liste), Briefe und Mails getrennt.
     *
     * @return array<string, array{email: int, brief: int}>
     */
    public function jeSchritt(): array
    {
        [$sql, $bindungen] = $this->abfrage();
        $ergebnis = array_fill_keys(array_keys(self::SCHRITTE), ['email' => 0, 'brief' => 0]);
        foreach (DB::select("select stand, kanal, count(*) as anzahl from {$sql} group by stand, kanal", $bindungen) as $z) {
            $schritt = self::SCHRITT[(string) $z->stand] ?? null;
            if ($schritt !== null) {
                $ergebnis[$schritt][$z->kanal === 'brief' ? 'brief' : 'email'] += (int) $z->anzahl;
            }
        }

        return $ergebnis;
    }

    /** Text für die Spalte „Art“ der Systemmails, die keinen Zweck haben */
    public const SYSTEMMAIL = 'Systemmail';

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /**
     * Die Abfrage als Tabelle „postausgang“ für FROM (mit ihren Bindungen). Spalten: schluessel (n…/s…),
     * quelle (nachricht|systemmail), nachricht_id, systemmail_id, eingangsmail_id (bei einer Weiterleitung),
     * zeitpunkt (erstellt), partner_id, empfaenger, kanal, ziel, betreff, zweck, art, aussendung_id, aussendung,
     * erstellt_von_name, stand, stand_am.
     *
     * @return array{0: literal-string, 1: list<mixed>}
     */
    public function abfrage(): array
    {
        $heute = now()->toDateString();
        $versuche = (int) $this->parameter->wert('kommunikation.versand_versuche', $heute);

        $sql = "(
            select 'n' || n.id as schluessel, 'nachricht' as quelle, n.id as nachricht_id, null::bigint as systemmail_id,
                   case when n.zweck = 'weiterleitung' then n.eingangsmail_id end as eingangsmail_id, n.erzeugt_am as zeitpunkt, n.partner_id,
                   ".Ausgang::EMPFAENGER." as empfaenger, n.kanal, n.ziel, n.betreff, n.zweck, z.bezeichnung as art,
                   n.aussendung_id, au.titel as aussendung, coalesce(ua.name, uv.name) as erstellt_von_name,
                   s.stand, s.stand_am
              from nachricht n
              join kommunikationszweck z on z.schluessel = n.zweck
              left join nachricht_ausgang a on a.nachricht_id = n.id
              left join aussendung au on au.id = n.aussendung_id
              left join users ua on ua.id = a.erstellt_von
              left join users uv on uv.id = au.vorbereitet_von
              cross join lateral nachricht_stand(n.id, ?::date, ?) s

            union all

            select 's' || m.id, 'systemmail', null, m.id, null, m.gesendet_am, m.partner_id,
                   coalesce(".self::name('m.partner_id').", m.an), 'email', m.an, m.betreff, null, '".self::SYSTEMMAIL."',
                   null, null, null, 'versendet', m.gesendet_am
              from systemmail m
        ) as postausgang";

        return [$sql, [$heute, $versuche]];
    }

    /**
     * Name des Partners heute, wie im Ausgang (App\Kommunikation\Ausgang::offen)
     *
     * @param  literal-string  $partner  Spalte mit der Partnernummer
     * @return literal-string
     */
    private static function name(string $partner): string
    {
        return "(select pn.anzeigename from partner_name_am({$partner}, current_date) pn)";
    }

    /**
     * Eine Systemmail zum Ansehen, so wie sie hinausging (Links unkenntlich). Anders als Korrespondenz::systemmail
     * ohne Partner: Systemmails an Benutzer ohne Partner stehen im Postausgang mit.
     *
     * @return ?array{mail: \stdClass, html: string, text: string}
     */
    public function systemmail(int $id): ?array
    {
        $s = DB::table('systemmail')->where('id', $id)->first(['id', 'an', 'betreff', 'inhalt_html', 'gesendet_am']);

        return $s === null ? null : ['mail' => $s, 'html' => Mailansicht::rahmen((string) $s->inhalt_html), 'text' => Mailansicht::alsText((string) $s->inhalt_html)];
    }
}
