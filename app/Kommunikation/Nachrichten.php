<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Jobs\VersandWelle;
use App\Support\Anzeige;
use App\Support\Datenbank\Feldliste;
use Illuminate\Support\Facades\DB;

/**
 * Einzelnachrichten (Fachkonzept 5.4.8, 11.3): Nachrichten, die ein Bereich selbst auslöst, z. B. die
 * Vorabankündigung im Lastschriftlauf, eine Mahnung oder eine Kündigungsbestätigung. Wie bei einer
 * Aussendung entsteht eine unveränderliche Momentaufnahme (Ziel, Betreff, fertiger Text), nur ohne
 * Aussendung. Der Versand (E-Mail-Wellen, Briefstapel) arbeitet danach nur auf `nachricht`.
 *
 * Kein eigenes Recht und keine eigene Transaktion: Der auslösende Dienst prüft sein Recht und ruft
 * erzeugen() in seiner Transaktion mit seinem Kontext::vorgang auf, damit Nachricht und fachlicher
 * Vorgang (z. B. die Vorabankündigung mit ihrer nachricht_id) zusammen entstehen oder gar nicht.
 */
final class Nachrichten
{
    /**
     * Zwecke ohne Vorlage und ohne Kanalwahl (Datenmodell-Durchsicht 1.12.2026, Befund 3): eine weitergeleitete
     * Eingangsmail und die Antwort auf eine Kontaktanfrage. Sie gehen nur per Mail, an eine Adresse, die der Aufrufer
     * kennt, auch ohne Partner. Auswahllisten für Vorlagen und Kommunikationsvorgaben blenden sie aus.
     */
    public const array OHNE_VORLAGE = ['weiterleitung', 'kontaktantwort'];

    public function __construct(
        private readonly Kanalwahl $kanalwahl,
        private readonly Vorlagen $vorlagen,
        private readonly Anhaenge $anhaenge,
    ) {}

    /**
     * Legt die Nachricht an und gibt ihre ID zurück; null, wenn nichts zu versenden ist (kein Kanal,
     * Portal oder keine Vorlage für den gewählten Kanal). Wer die Kanalwahl schon selbst gebraucht hat,
     * gibt ihr Ergebnis als $weg mit, damit Nachricht und eigener Vermerk denselben Weg nennen.
     *
     * @param  array{email?: int|null, brief?: int|null}  $vorlagen  Vorlage-ID je Kanal
     * @param  array<string, string>  $zusatz  Werte der Platzhalter des Zwecks (Platzhalter::JE_ZWECK)
     * @param  array{eingangsmail_id: int, in_antwort_auf: ?string, referenzen: list<string>}|null  $antwortAuf  die Mail, auf die diese Nachricht antwortet (Fadenbezug, 11.6)
     * @param  array{betreff: string, text: string}|null  $eigenerText  bearbeiteter Text statt dem der Fassung; die Nachricht verweist trotzdem auf die Fassung, von der er ausging
     * @param  list<int>|null  $anhaenge  Dokumentversionen als Anhang (vom Aufrufer mit Anhaenge::pruefen geprüft); null = die festen Anhänge der Fassung
     * @param  int|null  $nachgesandtVon  die E-Mail, die dieser Brief nachsendet (Briefnachsendung, 11.3)
     */
    public function erzeugen(int $partnerId, string $zweck, array $vorlagen, string $versandtag, array $zusatz = [], ?Zustellweg $weg = null, ?array $antwortAuf = null, ?array $eigenerText = null, ?array $anhaenge = null, ?int $nachgesandtVon = null): ?int
    {
        $weg ??= $this->kanalwahl->fuer($partnerId, $zweck, $versandtag);
        $kanal = $weg->kanal;
        if ($kanal === null || $kanal === 'portal' || ($vorlagen[$kanal] ?? null) === null) {
            return null;
        }

        $fassung = $this->vorlagen->fassung((int) $vorlagen[$kanal], $versandtag)
            ?? throw new \DomainException('Die '.Vorlagen::KANAL[$kanal].'-Vorlage hat am '.Anzeige::datum($versandtag).' noch keine gültige Fassung.');
        if ($fassung->zweck !== $zweck || ! Vorlagen::passt((string) $fassung->kanal, $kanal)) {
            throw new \DomainException('Die '.Vorlagen::KANAL[$kanal].'-Vorlage gehört nicht zu diesem Zweck oder Kanal.');
        }
        $fehlend = array_diff(array_keys(Platzhalter::JE_ZWECK[$zweck] ?? []), array_keys($zusatz));
        if ($fehlend !== [] && $eigenerText === null) {
            throw new \InvalidArgumentException('Werte fehlen für: '.implode(', ', $fehlend));
        }

        $inhalt = $this->vorlagen->nachFassung((int) $fassung->id, $versandtag, $partnerId, $kanal, $zusatz, $eigenerText, $zweck);

        $id = (int) DB::table('nachricht')->insertGetId([
            'partner_id' => $partnerId, 'zweck' => $zweck, 'kanal' => $kanal,
            'ziel' => $kanal === 'email' ? $weg->email : $weg->anschrift,
            'vorlage_fassung_id' => $fassung->id, 'betreff' => $inhalt['betreff'],
            'inhalt_html' => $kanal === 'email' ? $inhalt['email'] : null, 'inhalt_text' => $inhalt['text'].($kanal === 'email' ? Textsatz::fusstext($partnerId, $zweck, $versandtag) : ''),
            'quelltext' => $inhalt['quelltext'],
            // Für „Neu aus Vorlage“ im Briefstapel (11.5, E-51): die Werte des Zwecks und ob ein eigener Text statt der Fassung kam
            'platzhalterwerte' => json_encode((object) $zusatz, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'eigener_text' => $eigenerText !== null,
            'eingangsmail_id' => $antwortAuf['eingangsmail_id'] ?? null,
            'in_antwort_auf' => $antwortAuf['in_antwort_auf'] ?? null,
            'referenzen' => Feldliste::text($antwortAuf['referenzen'] ?? []),
            'nachgesandt_von' => $nachgesandtVon,
            'inhalt_satz' => $kanal === 'brief'
                ? json_encode(Briefsatz::satz($partnerId, (int) $weg->anschriftId, $versandtag, $inhalt['betreff'], $inhalt['bloecke']) + Briefsatz::girocode($zweck, $partnerId, $zusatz, $versandtag), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                : null,
        ]);
        // Ohne eigene Auswahl gehen die festen Anhänge der Fassung mit (z. B. die Satzung an der Begrüßung)
        if ($anhaenge === null) {
            $fest = $this->anhaenge->derFassung((int) $fassung->id);
            $anhaenge = array_map(fn (\stdClass $v): int => $v->id, $this->anhaenge->pruefen($fest, 0, $fest, $versandtag, $kanal === 'brief'));
        }
        $this->anhaenge->anNachricht($id, $kanal, $anhaenge);
        if ($kanal === 'email') {
            VersandWelle::dispatch()->afterCommit();
        }

        return $id;
    }

    /**
     * Legt eine Mail ohne Vorlage und Kanalwahl an (OHNE_VORLAGE). Inhalt fertig mit Rahmen (Momentaufnahme); der Aufrufer
     * legt sie in seiner Transaktion in den Ausgang (Ausgang::ablegen), wie jede Einzelnachricht.
     *
     * Auch die Antwort auf eine Mail ohne Partner (Zweck „antwort“, 18.12.2026) entsteht so; sie bringt ihren
     * Fadenbezug (in_antwort_auf, referenzen) im Bezug mit.
     *
     * @param  'weiterleitung'|'kontaktantwort'|'antwort'  $zweck
     * @param  array{betreff: string, inhalt_html: string, inhalt_text: string, quelltext: ?string}  $inhalt
     * @param  array{partner_id?: ?int, user_id?: ?int, eingangsmail_id?: ?int, formulareingang_id?: ?int, in_antwort_auf?: ?string, referenzen?: list<string>}  $bezug
     * @param  list<int>  $anhaenge  Dokumentversionen, z. B. die .eml der weitergeleiteten Mail
     */
    public function ohneVorlage(string $zweck, string $ziel, array $inhalt, array $bezug, array $anhaenge = []): int
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Nachrichten::ohneVorlage gehört in die Transaktion, die die Nachricht in den Ausgang legt.');
        }
        $id = (int) DB::table('nachricht')->insertGetId([
            'zweck' => $zweck, 'kanal' => 'email', 'ziel' => $ziel,
            'partner_id' => $bezug['partner_id'] ?? null, 'user_id' => $bezug['user_id'] ?? null,
            'eingangsmail_id' => $bezug['eingangsmail_id'] ?? null, 'formulareingang_id' => $bezug['formulareingang_id'] ?? null,
            'in_antwort_auf' => $bezug['in_antwort_auf'] ?? null, 'referenzen' => Feldliste::text($bezug['referenzen'] ?? []),
            'betreff' => $inhalt['betreff'], 'inhalt_html' => $inhalt['inhalt_html'], 'inhalt_text' => $inhalt['inhalt_text'],
            'quelltext' => $inhalt['quelltext'],
        ]);
        $this->anhaenge->anNachricht($id, 'email', $anhaenge);

        return $id;
    }

    /**
     * Kommunikationsverlauf einer Person (11.3), neueste zuerst. „ausgang“ sagt, ob die Nachricht noch im Ausgang
     * liegt oder dort verworfen wurde (sonst null).
     *
     * @return list<\stdClass>
     */
    public function verlauf(int $partnerId): array
    {
        return array_values(DB::select(
            "select n.id, n.zweck, z.bezeichnung as zweck_bezeichnung, n.kanal, n.ziel, n.betreff, n.erzeugt_am, n.aussendung_id,
                    case when a.entscheidung = 'verworfen' then 'verworfen'
                         when a.nachricht_id is not null and a.entscheidung is null then 'im Ausgang' end as ausgang,
                    exists (select 1 from nachricht_zustellung u where u.nachricht_id = n.id and u.ereignis = 'unzustellbar') as unzustellbar
               from nachricht n join kommunikationszweck z on z.schluessel = n.zweck
               left join nachricht_ausgang a on a.nachricht_id = n.id
              where n.partner_id = ?
                 -- die Antwort auf eine Mail, als sie noch keinen Partner hatte (18.12.2026): gehört dem Partner der Mail
                 or (n.partner_id is null and n.zweck = 'antwort'
                     and n.eingangsmail_id in (select e.id from eingangsmail e where e.partner_id = ?))
              order by n.id desc",
            [$partnerId, $partnerId],
        ));
    }
}
