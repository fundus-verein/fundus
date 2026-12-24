<?php

declare(strict_types=1);

namespace App\Datenschutz;

use App\Support\Gueltigkeit\Zeitreihe;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Nachweis der Datenschutzinformation (Fachkonzept 17.3, 6.5 Schritt 6; Art. 13, 14, Art. 5 Abs. 2 DSGVO):
 * wer welche Fassung der Datenschutzhinweise wann auf welchem Weg bekommen hat.
 *
 * Fassung = der Tag, ab dem der Text im Vereinsparameter verein.datenschutzhinweise gilt. Ändert der Verein den Text
 * ab einem neuen Tag, ist das eine neue Fassung, und alle Betroffenen stehen wieder auf der Liste „nicht informiert“.
 *
 * Betroffen sind die Personen, deren Daten der Verein gerade nutzt: laufende Mitgliedschaft (auch Kinder in
 * Familienmitgliedschaften und alle aus dem Altdatenimport) oder ein aktives SEPA-Mandat (Kontoinhaber, die für ein
 * Mitglied zahlen). Organisationen nicht: Die DSGVO schützt nur natürliche Personen.
 */
final class Datenschutzinformation
{
    public const string PARAMETER = 'verein.datenschutzhinweise';

    /** Wege, auf denen die Hinweise ankommen können (Spalte weg) */
    public const array WEGE = [
        'email' => 'E-Mail', 'brief' => 'Brief', 'portal' => 'Mitgliederportal', 'formular' => 'Formular',
        'persoenlich' => 'persönlich ausgehändigt', 'sonstiger' => 'sonstiger Weg',
    ];

    /** Status, in denen eine Mitgliedschaft noch läuft (wie in der Löschliste) */
    private const array LAUFEND = ['beantragt', 'aktiv', 'ruhend'];

    /** Beginn der Fassung, die am Tag gilt; null, solange der Verein keine Datenschutzhinweise hinterlegt hat */
    public function fassungAm(string $tag): ?string
    {
        $zeile = (new Zeitreihe('parameter_wert', ['schluessel' => self::PARAMETER]))->am($tag);
        if ($zeile === null) {
            return null;
        }
        $text = json_decode((string) $zeile->wert, true, flags: JSON_THROW_ON_ERROR);

        return is_string($text) && trim($text) !== '' ? (string) $zeile->ab : null;
    }

    /**
     * Von Hand vermerken (Brief, Aushändigung, Altfälle), für eine oder mehrere Personen. Wer die geltende Fassung
     * schon hat, bleibt unverändert.
     *
     * @param  list<int>  $partnerIds
     * @return int Anzahl neuer Vermerke
     */
    public function vermerken(array $partnerIds, string $am, string $weg, int $userId, ?string $kommentar = null): int
    {
        if (! array_key_exists($weg, self::WEGE)) {
            throw new \DomainException('Unbekannter Weg.');
        }
        if ($am > now()->toDateString()) {
            throw new \DomainException('Der Tag liegt in der Zukunft.');
        }
        $fassung = $this->fassungAm($am) ?? throw new \DomainException('Am '.date('d.m.Y', (int) strtotime($am)).' galten noch keine Datenschutzhinweise (Post & Dokumente › Einstellungen › Vorlagen).');
        $kommentar = $kommentar !== null && trim($kommentar) !== '' ? trim($kommentar) : null;

        return DB::transaction(function () use ($partnerIds, $am, $weg, $userId, $kommentar, $fassung): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Datenschutzinformation vermerken', kommentar: $kommentar);
            $neu = 0;
            foreach (array_unique($partnerIds) as $partnerId) {
                $neu += DB::table('partner_datenschutzinformation')->insertOrIgnore([
                    'partner_id' => $partnerId, 'fassung_ab' => $fassung, 'informiert_am' => $am, 'weg' => $weg,
                    'vermerkt_von' => $userId, 'kommentar' => $kommentar,
                ]);
            }

            return $neu;
        });
    }

    /**
     * Nach dem Versand einer Mail (App\Kommunikation\Versand, innerhalb seines Vorgangs): Trug ihr Fuß den Link auf
     * die Datenschutzhinweise, hat die Person die Fassung bekommen, die am Versandtag gilt (17.3 „mit der ersten
     * Nachricht“). Mails ohne Partner (Weiterleitungen, Systemmails an Benutzer) zählen nicht.
     */
    public function nachMail(\stdClass $nachricht, string $tag): void
    {
        $html = (string) $nachricht->inhalt_html;
        // Der Mail-Fuß verlinkt mit eingeschaltetem Portal dessen Fassung (Textsatz::fusslinks); beide zählen
        if ($nachricht->partner_id === null || (! str_contains($html, route('formulare.datenschutz')) && ! str_contains($html, route('portal.datenschutz')))) {
            return;
        }
        $fassung = $this->fassungAm($tag);
        if ($fassung === null) {
            return;
        }
        DB::table('partner_datenschutzinformation')->insertOrIgnore([
            'partner_id' => (int) $nachricht->partner_id, 'fassung_ab' => $fassung, 'informiert_am' => $tag, 'weg' => 'email',
            'nachricht_id' => (int) $nachricht->id,
        ]);
    }

    /**
     * Arbeitsliste „Datenschutzinformation fehlt“: Betroffene ohne Vermerk für die geltende Fassung. Leer, solange
     * der Verein keine Datenschutzhinweise hinterlegt hat.
     *
     * @return list<\stdClass> mit partner_id, partnernummer, name, bezug, email (bool), zuletzt_am, zuletzt_fassung, zuletzt_weg
     */
    public function offen(string $heute): array
    {
        $fassung = $this->fassungAm($heute);
        if ($fassung === null) {
            return [];
        }

        return array_values(array_map(function (\stdClass $z): \stdClass {
            $z->partner_id = (int) $z->partner_id;
            $z->email = (bool) $z->email;

            return $z;
        }, DB::select(
            "with betroffen as (
                select m.partner_id, 'Mitglied' as bezug
                  from mitgliedschaft m join mitgliedschaft_status s on s.mitgliedschaft_id = m.id
                 where s.status = any (?::text[]) and s.gueltig @> ?::date
                union
                select sm.partner_id, 'Kontoinhaber (SEPA-Mandat)'
                  from sepa_mandat sm join sepa_mandat_zustand z on z.sepa_mandat_id = sm.id
                 where z.status = 'aktiv' and z.gueltig @> ?::date
            )
            select p.id as partner_id, p.partnernummer,
                   concat_ws(' ', n.vorname, n.nachname) as name,
                   string_agg(distinct b.bezug, ', ' order by b.bezug) as bezug,
                   exists (select from partner_email(p.id, ?::date)) as email,
                   l.informiert_am::text as zuletzt_am, l.fassung_ab::text as zuletzt_fassung, l.weg as zuletzt_weg
              from betroffen b
              join partner p on p.id = b.partner_id and p.typ = 'person'
              left join personenname n on n.partner_id = p.id and n.gueltig @> ?::date
              left join lateral (select d.informiert_am, d.fassung_ab, d.weg from partner_datenschutzinformation d
                                  where d.partner_id = p.id order by d.fassung_ab desc limit 1) l on true
             where not exists (select 1 from partner_datenschutzinformation d where d.partner_id = p.id and d.fassung_ab = ?::date)
             group by p.id, p.partnernummer, n.vorname, n.nachname, l.informiert_am, l.fassung_ab, l.weg
             order by n.nachname, n.vorname, p.partnernummer",
            ['{'.implode(',', self::LAUFEND).'}', $heute, $heute, $heute, $heute, $fassung],
        )));
    }

    /** Für die Arbeitslisten auf der Startseite */
    public function anzahlOffen(string $heute): int
    {
        return count($this->offen($heute));
    }

    /**
     * Vermerke einer Person, neueste Fassung zuerst (Partneransicht, Auskunft nach Art. 15).
     *
     * @return list<\stdClass>
     */
    public function derPerson(int $partnerId): array
    {
        return array_values(DB::select(
            'select d.fassung_ab::text as fassung_ab, d.informiert_am::text as informiert_am, d.weg, d.nachricht_id, d.kommentar,
                    u.name as vermerkt_von
               from partner_datenschutzinformation d left join users u on u.id = d.vermerkt_von
              where d.partner_id = ? order by d.fassung_ab desc',
            [$partnerId],
        ));
    }
}
