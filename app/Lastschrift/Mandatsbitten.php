<?php

declare(strict_types=1);

namespace App\Lastschrift;

use App\Kommunikation\Anhaenge;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\PersoenlicheNachrichten;
use App\Kommunikation\Textsatz;
use App\Portal\Portalfunktionen;
use App\Regelwerke\Papiervorlagen;
use Illuminate\Support\Facades\DB;

/**
 * Bitte um ein neues SEPA-Mandat (Abkürzung A10, 28.11.2026; Fachkonzept 8.2, 11.3). Ist ein Mandat verfallen
 * (36 Monate ohne Lastschrift, SEPA-Regelwerk) oder gesperrt, schreibt die Kasse dem Zahler mit der Vorlage zum Zweck
 * „mandat_erbitten“. Dieser Dienst liefert, was der Mail- oder Brief-Dialog der Partneransicht vorab wissen muss:
 * die Werte für den Text (Mandatsreferenz, verfallen oder gesperrt, Link ins Portal) und, wenn das Portal kein Mandat
 * annimmt, die Papiervorlage „SEPA-Lastschriftmandat“ als Anhang. Die Nachricht entsteht wie jede persönliche
 * Nachricht (PersoenlicheNachrichten) und liegt danach im Ausgang. Für viele Zahler auf einmal (Sammelaktion unter
 * Vereinbarungen & Mandate, 8.12.2026) schreibt senden() die Bitte ohne Dialog mit dem Text der Vorlage.
 */
final class Mandatsbitten
{
    public const string ZWECK = 'mandat_erbitten';

    /** Für diese Stände ist ein neues Mandat nötig; ein widerrufenes hat der Zahler selbst beendet */
    public const array STAENDE = ['verfallen', 'gesperrt'];

    public function __construct(
        private readonly Portalfunktionen $portal,
        private readonly Papiervorlagen $papiervorlagen,
    ) {}

    /** Stand des Mandats am Tag, wenn es um ein neues gebeten werden kann; sonst null */
    public function stand(int $mandatId, string $tag): ?string
    {
        $status = DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $mandatId)->whereRaw('gueltig @> ?::date', [$tag])->value('status');

        return in_array($status, self::STAENDE, true) ? (string) $status : null;
    }

    /**
     * Werte der Platzhalter des Zwecks (Platzhalter::JE_ZWECK['mandat_erbitten']).
     *
     * @return array{mandatsreferenz: string, mandat_verfallen: string, portal_link: string}
     */
    public function werte(int $mandatId, string $tag): array
    {
        $mandat = DB::table('sepa_mandat')->where('id', $mandatId)->first(['partner_id', 'mandatsreferenz'])
            ?? throw new \DomainException('Dieses Mandat gibt es nicht.');

        return [
            'mandatsreferenz' => (string) $mandat->mandatsreferenz,
            'mandat_verfallen' => $this->stand($mandatId, $tag) === 'verfallen' ? 'ja' : '',
            'portal_link' => $this->portalLink((int) $mandat->partner_id, $tag) ?? '',
        ];
    }

    /**
     * Link „Hier Mandat erteilen“: Im Portal erteilt die Person ein Mandat unter Kontaktdaten › Bankverbindung, wenn das
     * Portal offen ist, sie heute Mitglied ist und der Verein „Bankverbindung ändern“ eingeschaltet hat (wie der
     * Lastschrift-Hinweis im Fuß der Mails, Textsatz::lastschriftLink).
     */
    public function portalLink(int $partnerId, string $tag): ?string
    {
        return Textsatz::portalLink($partnerId) !== null && $this->portal->an('bank_aendern', $tag)
            ? route('portal.kontaktdaten').'#bank' : null;
    }

    /**
     * Mail oder Brief? Wie bei der Kündigungsbestätigung: zuerst der Kanal, den Fundus für diesen Zweck wählt, sonst der
     * andere; nur mit Vorlage und Weg. kanal null mit Grund, wenn beides nicht geht.
     *
     * @return array{kanal: ?string, grund: string}
     */
    public function kanal(int $partnerId, string $tag): array
    {
        $dienst = app(PersoenlicheNachrichten::class);
        $grund = 'Es gibt keine Vorlage „Bitte um ein neues SEPA-Mandat“ (Post & Dokumente › Einstellungen › Vorlagen › Mustertexte übernehmen).';
        $bevorzugt = app(Kanalwahl::class)->fuer($partnerId, self::ZWECK, $tag)->kanal;
        foreach (array_unique(array_filter([$bevorzugt === 'portal' ? null : $bevorzugt, 'email', 'brief'])) as $kanal) {
            if ($dienst->vorlageFuer($kanal, self::ZWECK) === null) {
                continue;
            }
            $weg = $dienst->weg($partnerId, $kanal, $tag, self::ZWECK);
            if ($weg->wirdVersendet()) {
                return ['kanal' => $kanal, 'grund' => ''];
            }
            $grund = 'Kein Weg für die Nachricht: '.$weg->ausgeschlossen;
        }

        return ['kanal' => null, 'grund' => $grund];
    }

    /** Gehört das Mandat dem Partner und ist es heute verfallen oder gesperrt? */
    public function erbittbar(int $mandatId, int $partnerId, string $tag): bool
    {
        return (int) DB::table('sepa_mandat')->where('id', $mandatId)->value('partner_id') === $partnerId && $this->stand($mandatId, $tag) !== null;
    }

    /**
     * Die Bitte ohne Dialog: Kanal wie kanal(), Text der Vorlage mit den Werten des Mandats, ohne Portal-Link die
     * Papiervorlage als Anhang. Die Nachricht wartet im Ausgang.
     *
     * @return int die ID der Nachricht
     */
    public function senden(int $mandatId, int $partnerId, ?string $tag = null): int
    {
        $tag ??= now()->toDateString();
        if (! $this->erbittbar($mandatId, $partnerId, $tag)) {
            throw new \DomainException('Das Mandat ist nicht verfallen oder gesperrt.');
        }
        $wahl = $this->kanal($partnerId, $tag);
        $kanal = $wahl['kanal'] ?? throw new \DomainException($wahl['grund']);
        $dienst = app(PersoenlicheNachrichten::class);
        $vorlage = (int) $dienst->vorlageFuer($kanal, self::ZWECK);
        $werte = $this->werte($mandatId, $tag) + ['brief' => $kanal === 'brief' ? 'ja' : ''];
        ['betreff' => $betreff, 'text' => $text] = $dienst->entwurf($vorlage, $tag, $werte);

        return DB::transaction(function () use ($dienst, $partnerId, $kanal, $betreff, $text, $vorlage, $werte, $tag): int {
            $anlagen = [];
            if ($werte['portal_link'] === '') {
                try {
                    $pdf = $this->papiervorlage($tag);
                } catch (\RuntimeException $e) {
                    throw new \DomainException('Die Papiervorlage SEPA-Mandat ließ sich nicht erzeugen: '.$e->getMessage(), previous: $e);
                }
                $pfad = (string) tempnam(sys_get_temp_dir(), 'mandat');
                file_put_contents($pfad, $pdf);
                $anlagen = app(Anhaenge::class)->ablegen([['pfad' => $pfad, 'name' => 'SEPA-Lastschriftmandat.pdf']], $partnerId);
                @unlink($pfad);
            }

            return $dienst->senden($partnerId, $kanal, $betreff, $text, $vorlage, $anlagen, $anlagen);
        });
    }

    /**
     * Wann zuletzt um ein neues Mandat gebeten wurde, seit das Mandat in seinem jetzigen Stand ist (gesperrt seit,
     * verfallen seit). Verworfene Bitten zählen nicht. Für den Beitragslauf-Assistenten, damit niemand doppelt schreibt.
     *
     * @param  array<int, string>  $seit  Mandat => Beginn des Stands
     * @return array<int, array{am: string, im_ausgang: bool}> Mandat => Tag der Bitte, ob sie noch im Ausgang wartet
     */
    public function erbeten(array $seit): array
    {
        if ($seit === []) {
            return [];
        }
        $ergebnis = [];
        foreach (DB::select(
            "select distinct on (m.id) m.id, n.erzeugt_am::date::text as am, a.entschieden_am is null as im_ausgang
               from sepa_mandat m
               join unnest(?::bigint[], ?::date[]) as s(mandat, seit) on s.mandat = m.id
               join nachricht n on n.partner_id = m.partner_id and n.zweck = ? and n.erzeugt_am::date >= s.seit
               join nachricht_ausgang a on a.nachricht_id = n.id
              where a.entscheidung is distinct from 'verworfen'
              order by m.id, n.erzeugt_am desc",
            ['{'.implode(',', array_map(intval(...), array_keys($seit))).'}', '{'.implode(',', array_values($seit)).'}', self::ZWECK],
        ) as $z) {
            $ergebnis[(int) $z->id] = ['am' => (string) $z->am, 'im_ausgang' => (bool) $z->im_ausgang];
        }

        return $ergebnis;
    }

    /** Papiervorlage „SEPA-Lastschriftmandat“ als PDF, für den Anhang, wenn das Portal kein Mandat annimmt */
    public function papiervorlage(string $tag): string
    {
        return $this->papiervorlagen->pdf('sepa_mandat', $tag);
    }
}
