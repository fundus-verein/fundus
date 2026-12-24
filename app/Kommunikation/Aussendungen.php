<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Beitraege\Beitragsinformationen;
use App\Gruppen\Gruppen;
use App\Jobs\VersandWelle;
use App\Mitglieder\GespeicherteFilter;
use App\Mitglieder\Mitgliederfilter;
use App\Partner\Darstellung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vorstand\Versammlungen;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Aussendungen (Fachkonzept 5.4.8, 11.3, I69): eine Rundmail oder ein Serienbrief an eine Gruppe
 * oder an die Treffer eines gespeicherten Filters.
 *
 * Ablauf in drei Schritten, jeder ein unveränderliches Ereignis:
 *   1. vorbereiten: Auswahl zum Stichtag festhalten (Klartext, Empfängerzahl) und für jeden Partner
 *      die Kanalwahl am Versandtag speichern. Das ist die Vorschau „957 E-Mail, 38 Brief, 5 nicht
 *      zustellbar“ (11.3). Die Vorlagenfassung je Kanal wird hier festgelegt.
 *   2. freigeben: erzeugt je Empfänger die Nachricht als Momentaufnahme (Adresse, Betreff, fertiger
 *      Text). Versendet wird erst danach (E-Mail in Wellen, Briefe als Briefstapel).
 *   3. oder verwerfen, mit Grund. Eine falsche Aussendung wird nie geändert, sondern verworfen und neu
 *      vorbereitet; so bleibt nachvollziehbar, wer wann welche Auswahl gesehen hat.
 *
 * Zwecke mit eigenen Platzhaltern (z. B. die Vorabankündigung) laufen nicht als Aussendung, weil nur
 * der auslösende Bereich deren Werte kennt.
 */
final class Aussendungen
{
    /** Zweck, den auch die Kasse verschicken darf (darfZweck) */
    public const string BEITRAGSINFORMATION = 'beitragsinformation';

    public function __construct(
        private readonly Kanalwahl $kanalwahl,
        private readonly Vorlagen $vorlagen,
        private readonly Versammlungen $versammlungen,
        private readonly Anhaenge $anhaenge,
    ) {}

    /**
     * @param  array{gruppe?: int, filter?: int, beitrag_offen?: true}  $auswahl  genau eins davon; „beitrag_offen“ nur beim Zweck
     *                                                                            „beitragsinformation“ (Beitragsinformationen)
     * @param  array{email?: int|null, brief?: int|null}  $vorlagen  Vorlage-ID je Kanal
     * @param  int|null  $versammlungId  nur bei der Einladung zur Mitgliederversammlung: Fundus setzt Ort, Zeit und
     *                                   Tagesordnung dieser Versammlung für die Platzhalter ein (14.1)
     * @param  list<int>|null  $anhaenge  Dokumente als Anhang, in dieser Reihenfolge; null = die festen Anhänge der Vorlagen
     * @param  list<int>  $hochgeladen  davon im Dialog hochgeladen (ohne Sichtprüfung)
     * @return int die ID der Aussendung
     */
    public function vorbereiten(string $zweck, string $titel, array $auswahl, array $vorlagen, string $stichtag, string $versandtag, ?int $versammlungId = null, ?array $anhaenge = null, array $hochgeladen = []): int
    {
        $userId = $this->darf($zweck);
        $heute = now()->toDateString();
        if ($versandtag < $heute) {
            throw new \DomainException('Der Versandtag liegt in der Vergangenheit.');
        }
        if (array_key_exists($zweck, Platzhalter::JE_ZWECK) && ! in_array($zweck, Platzhalter::MIT_BEZUG, true)) {
            throw new \DomainException('Nachrichten zu diesem Zweck erzeugt der Bereich, der sie auslöst, nicht eine Aussendung.');
        }
        if (trim($titel) === '') {
            throw new \DomainException('Bitte einen Titel angeben.');
        }
        if ($versammlungId !== null) {
            if ($zweck !== 'einladung_mv') {
                throw new \DomainException('Eine Versammlung gehört nur zur Einladung zur Mitgliederversammlung.');
            }
            if ($this->versammlungen->versammlung($versammlungId)->status === 'durchgefuehrt') {
                throw new \DomainException('Die Versammlung ist schon durchgeführt.');
            }
        }

        $fassungen = [];
        foreach (Vorlagen::KANAL as $kanal => $name) {
            $vorlageId = $vorlagen[$kanal] ?? null;
            if ($vorlageId === null) {
                continue;
            }
            $fassung = $this->vorlagen->fassung((int) $vorlageId, $versandtag)
                ?? throw new \DomainException("Die {$name}-Vorlage hat am Versandtag noch keine gültige Fassung.");
            if ($fassung->zweck !== $zweck || ! Vorlagen::passt((string) $fassung->kanal, $kanal)) {
                throw new \DomainException("Die {$name}-Vorlage gehört nicht zu diesem Zweck oder Kanal.");
            }
            // Ohne Bezug wüsste Fundus nicht, welcher Ort und welche Tagesordnung in den Text gehören
            $verwendet = Platzhalter::verwendet($fassung->betreff."\n".$fassung->text, $zweck);
            if ($versammlungId === null && $verwendet !== []) {
                throw new \DomainException("Die {$name}-Vorlage verwendet Platzhalter der Versammlung (".implode(', ', array_map(fn (string $p): string => '{{'.$p.'}}', $verwendet)).'). Bitte die Versammlung wählen.');
            }
            $fassungen[$kanal] = $fassung;
        }
        if ($fassungen === []) {
            throw new \DomainException('Bitte mindestens eine Vorlage wählen.');
        }
        // Anhänge (11.3): alle Empfänger bekommen dieselben; Briefempfänger nur die PDF-Dateien. Festgehalten wird die
        // Version, die jetzt gilt, wie Auswahl und Fassung. Die festen Anhänge der Vorlagen darf jeder mitschicken.
        $fest = array_values(array_unique(array_merge(...array_map(fn (\stdClass $f): array => $this->anhaenge->derFassung((int) $f->id), array_values($fassungen)))));
        $versionen = array_map(fn (\stdClass $v): int => $v->id,
            $this->anhaenge->pruefen($anhaenge ?? $fest, $userId, [...$hochgeladen, ...$fest], $versandtag, isset($fassungen['brief'])));

        [$art, $partner, $beschreibung] = $this->auswahl($auswahl, $stichtag, $userId, $zweck);
        if ($partner === []) {
            throw new \DomainException('Die Auswahl trifft am Stichtag niemanden.');
        }
        $klartext = $beschreibung.' · '.(count($partner) === 1 ? '1 Empfänger' : count($partner).' Empfänger');

        $wege = [];
        $this->kanalwahl->vorladen($partner, $versandtag);
        foreach ($partner as $partnerId) {
            $wege[$partnerId] = $this->weg($partnerId, $zweck, $versandtag, $fassungen);
        }

        return DB::transaction(function () use ($zweck, $titel, $art, $auswahl, $klartext, $fassungen, $stichtag, $versandtag, $userId, $wege, $versammlungId, $versionen): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Aussendung vorbereiten: '.trim($titel));
            $id = (int) DB::table('aussendung')->insertGetId([
                'zweck' => $zweck, 'titel' => trim($titel),
                'fassung_email_id' => $fassungen['email']->id ?? null, 'fassung_brief_id' => $fassungen['brief']->id ?? null,
                'auswahl_art' => $art, 'gruppe_id' => $auswahl['gruppe'] ?? null, 'filter_id' => $auswahl['filter'] ?? null,
                'auswahl_klartext' => $klartext, 'stichtag' => $stichtag, 'versandtag' => $versandtag, 'vorbereitet_von' => $userId,
                'versammlung_id' => $versammlungId,
            ]);
            foreach (array_chunk($wege, 500, true) as $teil) {
                DB::table('aussendung_empfaenger')->insert(array_map(fn (array $w): array => ['aussendung_id' => $id] + $w, array_values($teil)));
            }
            $this->anhaenge->anAussendung($id, $versionen);

            return $id;
        });
    }

    /**
     * Freigabe: erzeugt die Nachrichten (Momentaufnahme) für alle Empfänger mit Kanal.
     *
     * @return int Anzahl der Nachrichten
     */
    public function freigeben(int $aussendungId): int
    {
        $a = $this->offen($aussendungId);
        $userId = $this->darf((string) $a->zweck);
        if ($a->versandtag < now()->toDateString()) {
            throw new \DomainException('Der Versandtag ist vorbei. Bitte die Aussendung verwerfen und neu vorbereiten.');
        }

        return DB::transaction(function () use ($a, $userId): int {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Aussendung freigeben: '.$a->titel);
            $this->entscheiden((int) $a->id, $userId, 'freigegeben', null);

            $anzahl = 0;
            $zusatz = $a->versammlung_id === null ? [] : $this->versammlungen->platzhalter((int) $a->versammlung_id);
            $empfaenger = DB::table('aussendung_empfaenger')->where('aussendung_id', $a->id)
                ->whereIn('kanal', array_keys(Vorlagen::KANAL))->whereNull('herausgenommen_grund')->orderBy('partner_id')->get();
            $anhaenge = $this->anhaenge->derAussendung((int) $a->id);
            foreach ($empfaenger as $e) {
                $fassungId = (int) ($e->kanal === 'email' ? $a->fassung_email_id : $a->fassung_brief_id);
                $inhalt = $this->vorlagen->nachFassung($fassungId, $a->versandtag, (int) $e->partner_id, $e->kanal === 'brief' ? 'brief' : 'email', $zusatz, self::eigener($e), (string) $a->zweck);
                $nachrichtId = (int) DB::table('nachricht')->insertGetId([
                    'aussendung_id' => $a->id, 'partner_id' => $e->partner_id, 'zweck' => $a->zweck, 'kanal' => $e->kanal,
                    'ziel' => $e->ziel, 'vorlage_fassung_id' => $fassungId, 'betreff' => $inhalt['betreff'],
                    'inhalt_html' => $e->kanal === 'email' ? $inhalt['email'] : null,
                    'inhalt_text' => $inhalt['text'].($e->kanal === 'email' ? Textsatz::fusstext((int) $e->partner_id, (string) $a->zweck, $a->versandtag) : ''),
                    'quelltext' => $inhalt['quelltext'],
                    'platzhalterwerte' => json_encode((object) $zusatz, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'eigener_text' => self::eigener($e) !== null,
                    'inhalt_satz' => $e->kanal === 'brief' ? self::satz($e, $a->versandtag, $inhalt, (string) $a->zweck) : null,
                ]);
                $this->anhaenge->anNachricht($nachrichtId, (string) $e->kanal, $anhaenge);
                $anzahl++;
            }
            // Versand nach dem Commit anstoßen. Eine Aussendung mit späterem Versandtag wartet NICHT als
            // verzögerter Job: Der hielte die Einmal-Sperre der Welle bis zu diesem Tag, und Einzelnachrichten
            // (Vorabankündigung, Mahnung) blieben so lange liegen. Am Versandtag stößt der Zeitplan an
            // (routes/console.php, fundus:nachrichten-versenden --nur-anstossen).
            if ($a->versandtag <= now()->toDateString()) {
                VersandWelle::dispatch()->afterCommit();
            }

            return $anzahl;
        });
    }

    public function verwerfen(int $aussendungId, string $grund): void
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        $a = $this->offen($aussendungId);
        $userId = $this->darf((string) $a->zweck);

        DB::transaction(function () use ($a, $userId, $grund): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Aussendung verwerfen: '.$a->titel, kommentar: trim($grund));
            $this->entscheiden((int) $a->id, $userId, 'verworfen', trim($grund));
        });
    }

    /**
     * Vorschau für einen echten Empfänger (11.3). Vor der Freigabe wird mit der festgehaltenen Fassung
     * frisch gesetzt; danach zeigt sie die Nachricht so, wie sie festgehalten wurde.
     *
     * @param  array{betreff: string, text: string}|null  $entwurf  noch nicht gespeicherter eigener Text
     * @return array{kanal: string, betreff: string, email: ?string, text: string, satz: ?array<string, mixed>}
     */
    public function vorschau(int $aussendungId, int $partnerId, ?array $entwurf = null): array
    {
        $n = DB::table('nachricht')->where(['aussendung_id' => $aussendungId, 'partner_id' => $partnerId])->first();
        if ($n !== null) {
            return [
                'kanal' => (string) $n->kanal, 'betreff' => (string) $n->betreff, 'email' => $n->inhalt_html, 'text' => (string) $n->inhalt_text,
                'satz' => $n->inhalt_satz === null ? null : (array) json_decode((string) $n->inhalt_satz, true, flags: JSON_THROW_ON_ERROR),
            ];
        }

        $a = DB::selectOne('select a.*, a.versandtag::text as versandtag from aussendung a where a.id = ?', [$aussendungId])
            ?? throw new \DomainException('Unbekannte Aussendung.');
        $e = $this->empfaengerzeile($aussendungId, $partnerId);
        $inhalt = $this->inhalt($a, $e, $entwurf ?? self::eigener($e));

        return [
            'kanal' => (string) $e->kanal, 'betreff' => $inhalt['betreff'], 'text' => $inhalt['text'],
            'email' => $e->kanal === 'email' ? $inhalt['email'] : null,
            'satz' => $e->kanal === 'brief' ? (array) json_decode(self::satz($e, $a->versandtag, $inhalt, (string) $a->zweck), true, flags: JSON_THROW_ON_ERROR) : null,
        ];
    }

    /**
     * Betreff und Text eines Empfängers zum Bearbeiten: der eigene Text oder der fertige aus der Vorlage.
     *
     * @return array{betreff: string, text: string}
     */
    public function entwurf(int $aussendungId, int $partnerId): array
    {
        $e = $this->empfaengerzeile($aussendungId, $partnerId);
        $inhalt = $this->inhalt($this->offen($aussendungId), $e, self::eigener($e));

        return ['betreff' => $inhalt['betreff'], 'text' => $inhalt['quelltext']];
    }

    /**
     * Eigener Text für einen Empfänger, bis die Aussendung entschieden ist (25.11.2026); null: wieder die Vorlage.
     * Die Fassung davor bleibt im Änderungsprotokoll.
     *
     * @param  array{betreff: string, text: string}|null  $text
     */
    public function textSetzen(int $aussendungId, int $partnerId, ?array $text): void
    {
        $a = $this->offen($aussendungId);
        $this->darf((string) $a->zweck);
        $e = $this->empfaengerzeile($aussendungId, $partnerId);
        if ($text !== null) {
            $text = ['betreff' => trim($text['betreff']), 'text' => trim($text['text'])];
            if ($text['betreff'] === '' || $text['text'] === '') {
                throw new \DomainException('Bitte Betreff und Text eingeben.');
            }
            Vorlagen::pruefen($text['betreff'], $text['text'], (string) $a->zweck);
            if ($a->versammlung_id === null && Platzhalter::verwendet($text['betreff']."\n".$text['text'], (string) $a->zweck) !== []) {
                throw new \DomainException('Der Text verwendet Platzhalter der Versammlung, die Aussendung hat aber keine.');
            }
            if ($text === $this->entwurf($aussendungId, $partnerId)) {
                throw new \DomainException('Betreff und Text sind unverändert.');
            }
        }

        DB::transaction(function () use ($a, $e, $text): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung,
                'Aussendung: '.($text === null ? 'eigenen Text entfernen: ' : 'Text eines Empfängers bearbeiten: ').$a->titel, bezug: 'partner:'.$e->partner_id);
            DB::table('aussendung_empfaenger')->where(['aussendung_id' => $a->id, 'partner_id' => $e->partner_id])
                ->update(['eigener_betreff' => $text['betreff'] ?? null, 'eigener_text' => $text['text'] ?? null]);
        });
    }

    /**
     * Empfänger herausnehmen, solange die Aussendung nicht entschieden ist (11.3; 27.11.2026): Sie bekommen bei der
     * Freigabe keine Nachricht. Nichts wird gelöscht; die Zeile behält Kanal und Ziel und trägt die Begründung, wer und
     * wann steht im Änderungsprotokoll. Schon herausgenommene bleiben mit ihrer ersten Begründung.
     *
     * @param  list<int>  $partnerIds
     * @return int Anzahl der neu herausgenommenen Empfänger
     */
    public function herausnehmen(int $aussendungId, array $partnerIds, string $grund): int
    {
        $a = $this->offen($aussendungId);
        $this->darf((string) $a->zweck);
        $grund = trim($grund);
        if ($grund === '') {
            throw new \DomainException('Bitte begründen, warum diese Empfänger nichts bekommen.');
        }
        if ($partnerIds === []) {
            throw new \DomainException('Bitte mindestens einen Empfänger markieren.');
        }

        return DB::transaction(function () use ($a, $partnerIds, $grund): int {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Aussendung: Empfänger herausnehmen: '.$a->titel, kommentar: $grund);

            return DB::table('aussendung_empfaenger')->where('aussendung_id', $a->id)->whereIn('partner_id', $partnerIds)
                ->whereNull('herausgenommen_grund')->update(['herausgenommen_grund' => $grund]);
        });
    }

    /**
     * Herausgenommene Empfänger wieder aufnehmen, solange die Aussendung nicht entschieden ist. Kanal und Ziel sind die
     * beim Vorbereiten festgehaltenen.
     *
     * @param  list<int>  $partnerIds
     * @return int Anzahl der wieder aufgenommenen Empfänger
     */
    public function wiederAufnehmen(int $aussendungId, array $partnerIds): int
    {
        $a = $this->offen($aussendungId);
        $this->darf((string) $a->zweck);
        if ($partnerIds === []) {
            throw new \DomainException('Bitte mindestens einen Empfänger markieren.');
        }

        return DB::transaction(function () use ($a, $partnerIds): int {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Aussendung: Empfänger wieder aufnehmen: '.$a->titel);

            return DB::table('aussendung_empfaenger')->where('aussendung_id', $a->id)->whereIn('partner_id', $partnerIds)
                ->whereNotNull('herausgenommen_grund')->update(['herausgenommen_grund' => null]);
        });
    }

    /**
     * Aufteilung nach Kanal für die Vorschau (11.3). Klärungsfälle (E-Mail wäre vorgesehen, aber es gibt keine zustellbare
     * Adresse) zusätzlich je Kanal, auf den sie ausweichen, damit der Hinweis dort steht und nicht mit den
     * Herausgenommenen verwechselt wird (1.12.2026).
     *
     * @return array{email: int, brief: int, portal: int, ausgeschlossen: int, herausgenommen: int, klaerung: int, klaerung_brief: int, klaerung_portal: int, klaerung_ohne: int, gesamt: int}
     */
    public function aufteilung(int $aussendungId): array
    {
        $z = DB::selectOne(
            "select count(*) filter (where kanal = 'email' and herausgenommen_grund is null) as email,
                    count(*) filter (where kanal = 'brief' and herausgenommen_grund is null) as brief,
                    count(*) filter (where kanal = 'portal' and herausgenommen_grund is null) as portal,
                    count(*) filter (where kanal is null) as ausgeschlossen,
                    count(*) filter (where herausgenommen_grund is not null) as herausgenommen,
                    count(*) filter (where klaerung and herausgenommen_grund is null) as klaerung,
                    count(*) filter (where klaerung and kanal = 'brief' and herausgenommen_grund is null) as klaerung_brief,
                    count(*) filter (where klaerung and kanal = 'portal' and herausgenommen_grund is null) as klaerung_portal,
                    count(*) filter (where klaerung and kanal is null and herausgenommen_grund is null) as klaerung_ohne,
                    count(*) as gesamt
               from aussendung_empfaenger where aussendung_id = ?",
            [$aussendungId],
        );

        return [
            'email' => (int) $z->email, 'brief' => (int) $z->brief, 'portal' => (int) $z->portal,
            'ausgeschlossen' => (int) $z->ausgeschlossen, 'herausgenommen' => (int) $z->herausgenommen, 'klaerung' => (int) $z->klaerung,
            'klaerung_brief' => (int) $z->klaerung_brief, 'klaerung_portal' => (int) $z->klaerung_portal, 'klaerung_ohne' => (int) $z->klaerung_ohne,
            'gesamt' => (int) $z->gesamt,
        ];
    }

    /**
     * „1.000 Empfänger: 957 E-Mail, 38 Brief (davon 3 ohne zustellbare E-Mail-Adresse), 5 herausgenommen“. Der
     * Klärungshinweis hängt am Kanal, auf den die Fälle ausweichen; ein „(n zur Klärung)“ am Ende las sich wie die
     * Herausgenommenen (1.12.2026).
     */
    public function aufteilungKlartext(int $aussendungId): string
    {
        $a = $this->aufteilung($aussendungId);
        $davon = fn (int $n): string => $n > 0 ? " (davon {$n} ohne zustellbare E-Mail-Adresse)" : '';
        $teile = array_filter([
            $a['email'] > 0 ? $a['email'].' E-Mail' : null,
            $a['brief'] > 0 ? $a['brief'].' Brief'.$davon($a['klaerung_brief']) : null,
            $a['portal'] > 0 ? $a['portal'].' Portal'.$davon($a['klaerung_portal']) : null,
            $a['ausgeschlossen'] > 0 ? $a['ausgeschlossen'].' ohne Versand'.$davon($a['klaerung_ohne']) : null,
            $a['herausgenommen'] > 0 ? $a['herausgenommen'].' herausgenommen' : null,
        ]);

        return number_format($a['gesamt'], 0, ',', '.').' Empfänger: '.implode(', ', $teile);
    }

    /**
     * Alle Aussendungen mit Status, neueste zuerst.
     *
     * @return list<\stdClass>
     */
    public function liste(): array
    {
        return array_values(DB::select(
            "select a.id, a.titel, a.zweck, z.bezeichnung as zweck_bezeichnung, a.auswahl_klartext, a.stichtag::text as stichtag,
                    a.versandtag::text as versandtag, a.vorbereitet_am, u.name as vorbereitet_von_name,
                    coalesce(a.entscheidung, 'vorbereitet') as status, a.entschieden_am, a.entschieden_von, a.vorbereitet_von, a.entscheidungsgrund as grund,
                    (select count(*) from nachricht n where n.aussendung_id = a.id) as nachrichten,
                    (select string_agg(v.dateiname, ', ' order by x.reihenfolge) from aussendung_anlage x
                       join dokument_version v on v.id = x.dokument_version_id where x.aussendung_id = a.id) as anhaenge
               from aussendung a
               join kommunikationszweck z on z.schluessel = a.zweck
               join users u on u.id = a.vorbereitet_von
              order by a.id desc",
        ));
    }

    /**
     * Empfängerliste einer Aussendung mit Name, Kanal, Ziel und Begründung.
     *
     * @return list<\stdClass>
     */
    public function empfaenger(int $aussendungId): array
    {
        return array_values(DB::select(
            "select e.*, coalesce(nullif(concat_ws(' ', p.vorname, p.nachname), ''), o.name, 'Partner '||e.partner_id) as name
               from aussendung_empfaenger e
               join aussendung a on a.id = e.aussendung_id
               left join personenname p on p.partner_id = e.partner_id and p.gueltig @> a.stichtag
               left join organisationsname o on o.partner_id = e.partner_id and o.gueltig @> a.stichtag
              where e.aussendung_id = ?
              order by e.kanal nulls last, name",
            [$aussendungId],
        ));
    }

    /**
     * Partner der Auswahl am Stichtag und ihre Beschreibung in Klartext (I69).
     *
     * @param  array{gruppe?: int, filter?: int, beitrag_offen?: true}  $auswahl
     * @return array{0: 'gruppe'|'filter'|'beitrag_offen', 1: list<int>, 2: string}
     */
    private function auswahl(array $auswahl, string $stichtag, int $userId, string $zweck): array
    {
        $gruppeId = $auswahl['gruppe'] ?? null;
        $filterId = $auswahl['filter'] ?? null;
        $datum = Darstellung::datum($stichtag);
        if (($auswahl['beitrag_offen'] ?? false) === true) {
            // Fachkonzept 7.4 Schritt 5: wer überweist und noch kein Schreiben zum offenen Beitrag hat. Abgeleitet zum
            // Zeitpunkt des Vorbereitens; der Stichtag gilt nur für Kanalwahl und Klartext.
            if ($gruppeId !== null || $filterId !== null) {
                throw new \DomainException('Bitte entweder eine Gruppe, einen gespeicherten Filter oder „offener Beitrag“ wählen.');
            }
            if ($zweck !== 'beitragsinformation') {
                throw new \DomainException('„Offener Beitrag ohne Beitragsinformation“ gibt es nur für die Beitragsinformation.');
            }

            return ['beitrag_offen', app(Beitragsinformationen::class)->offen(), "Offener Beitrag zur Überweisung, noch ohne Beitragsinformation, am {$datum}"];
        }
        if (($gruppeId === null) === ($filterId === null)) {
            throw new \DomainException('Bitte entweder eine Gruppe oder einen gespeicherten Filter wählen.');
        }

        if ($gruppeId !== null) {
            $gruppen = app(Gruppen::class);
            $gruppe = $gruppen->am((int) $gruppeId, $stichtag) ?? throw new \DomainException("Die Gruppe besteht am {$datum} nicht.");
            $partner = array_values(array_unique(array_map(fn (\stdClass $m): int => (int) $m->partner_id, $gruppen->mitgliederAm((int) $gruppeId, $stichtag))));
            sort($partner);

            return ['gruppe', $partner, 'Gruppe „'.$gruppe->bezeichnung."“ am {$datum}"];
        }

        $filter = app(GespeicherteFilter::class);
        if (! $filter->darfAnwenden((int) $filterId, $userId)) {
            throw new \DomainException('Diesen persönlichen Filter darf nur sein Besitzer verwenden.');
        }
        $definition = $filter->definitionAm((int) $filterId, $stichtag) ?? throw new \DomainException("Der Filter gilt am {$datum} nicht.");
        $name = (string) $filter->am((int) $filterId, $stichtag)?->bezeichnung;

        return ['filter', Mitgliederfilter::partnerAm($definition, $stichtag), "Filter „{$name}“: ".Mitgliederfilter::klartext($definition, $stichtag)];
    }

    /**
     * Kanalwahl am Versandtag für einen Empfänger; ohne Vorlage für den gewählten Kanal kein Versand.
     *
     * @param  array<string, \stdClass>  $fassungen
     * @return array{partner_id: int, kanal: string|null, ziel: string|null, begruendung: string, klaerung: bool, ausgeschlossen: string|null, anschrift_id: int|null}
     */
    private function weg(int $partnerId, string $zweck, string $versandtag, array $fassungen): array
    {
        $w = $this->kanalwahl->fuer($partnerId, $zweck, $versandtag);
        $kanal = $w->kanal;
        $ausgeschlossen = $w->ausgeschlossen;
        $begruendung = $w->begruendung;
        if ($kanal === 'portal') {
            [$kanal, $ausgeschlossen] = [null, 'Portal-Nachrichten gibt es noch nicht'];
        } elseif ($kanal !== null && ! isset($fassungen[$kanal])) {
            [$kanal, $ausgeschlossen] = [null, 'keine '.Vorlagen::KANAL[$kanal].'-Vorlage in dieser Aussendung'];
        }

        return [
            'partner_id' => $partnerId,
            'kanal' => $kanal,
            'ziel' => match ($kanal) {
                'email' => $w->email,
                'brief' => $w->anschrift,
                default => null,
            },
            'begruendung' => implode('; ', $begruendung) ?: '–',
            'klaerung' => $w->klaerung,
            'ausgeschlossen' => $ausgeschlossen,
            'anschrift_id' => $kanal === 'brief' ? $w->anschriftId : null,
        ];
    }

    /** @param  array{betreff: string, bloecke: list<array<string, mixed>>}  $inhalt */
    private static function satz(\stdClass $empfaenger, string $versandtag, array $inhalt, string $zweck): string
    {
        if ($empfaenger->anschrift_id === null) {
            throw new \DomainException('Für einen Brief fehlt die Anschrift. Bitte die Aussendung verwerfen und neu vorbereiten.');
        }

        return json_encode(Briefsatz::satz((int) $empfaenger->partner_id, (int) $empfaenger->anschrift_id, $versandtag, $inhalt['betreff'], $inhalt['bloecke'])
            + Briefsatz::girocode($zweck, (int) $empfaenger->partner_id, [], $versandtag),
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * Die Entscheidung steht als einmal setzbare Spalten an der Aussendung (E-37). Das WHERE lässt bei zwei
     * gleichzeitigen Klicks den zweiten warten und dann leer ausgehen.
     *
     * @param  'freigegeben'|'verworfen'  $entscheidung
     */
    private function entscheiden(int $aussendungId, int $userId, string $entscheidung, ?string $grund): void
    {
        $gesetzt = DB::table('aussendung')->where('id', $aussendungId)->whereNull('entschieden_am')->update([
            'entschieden_am' => DB::raw('now()'), 'entschieden_von' => $userId, 'entscheidung' => $entscheidung, 'entscheidungsgrund' => $grund,
        ]);
        if ($gesetzt !== 1) {
            throw new \DomainException('Die Aussendung ist bereits entschieden.');
        }
    }

    private function empfaengerzeile(int $aussendungId, int $partnerId): \stdClass
    {
        return DB::table('aussendung_empfaenger')->where(['aussendung_id' => $aussendungId, 'partner_id' => $partnerId])
            ->whereIn('kanal', array_keys(Vorlagen::KANAL))->whereNull('herausgenommen_grund')->first()
            ?? throw new \DomainException('Dieser Partner bekommt in der Aussendung weder E-Mail noch Brief.');
    }

    /** @return array{betreff: string, text: string}|null */
    private static function eigener(\stdClass $empfaenger): ?array
    {
        return $empfaenger->eigener_text === null ? null : ['betreff' => (string) $empfaenger->eigener_betreff, 'text' => (string) $empfaenger->eigener_text];
    }

    /**
     * @param  array{betreff: string, text: string}|null  $eigener
     * @return array{betreff: string, html: string, text: string, email: string, quelltext: string, bloecke: list<array<string, mixed>>}
     */
    private function inhalt(\stdClass $a, \stdClass $e, ?array $eigener): array
    {
        $zusatz = $a->versammlung_id === null ? [] : $this->versammlungen->platzhalter((int) $a->versammlung_id);

        return $this->vorlagen->nachFassung((int) ($e->kanal === 'email' ? $a->fassung_email_id : $a->fassung_brief_id), $a->versandtag,
            (int) $e->partner_id, $e->kanal === 'brief' ? 'brief' : 'email', $zusatz, $eigener, (string) $a->zweck);
    }

    /** Eine noch nicht entschiedene Aussendung */
    private function offen(int $aussendungId): \stdClass
    {
        $a = DB::selectOne('select a.*, a.versandtag::text as versandtag from aussendung a where a.id = ?', [$aussendungId])
            ?? throw new \DomainException('Unbekannte Aussendung.');
        if ($a->entscheidung !== null) {
            throw new \DomainException("Die Aussendung ist bereits {$a->entscheidung}.");
        }

        return $a;
    }

    /**
     * Wer eine Aussendung dieses Zwecks vorbereiten, ändern, freigeben oder verwerfen darf: das Recht „Rundmail an alle“,
     * bei der Beitragsinformation auch die Kasse mit „Kassenbuch buchen“, die den Beitragslauf macht (7.4 Schritt 5;
     * 27.11.2026). Nur dieser Zweck, damit die Kasse keine Rundbriefe verschickt.
     */
    public static function darfZweck(int $userId, string $zweck): bool
    {
        $b = app(Berechtigungen::class);
        $heute = now()->toDateString();

        return $b->darf($userId, Recht::Rundmail, $heute)
            || ($zweck === self::BEITRAGSINFORMATION && $b->darf($userId, Recht::KassenbuchBuchen, $heute));
    }

    private function darf(string $zweck): int
    {
        $userId = (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.'));
        if (! self::darfZweck($userId, $zweck)) {
            throw new \DomainException($zweck === self::BEITRAGSINFORMATION
                ? 'Die Beitragsinformation bereitet vor und gibt frei, wer das Recht „Rundmail an alle“ oder „Kassenbuch buchen“ hat.'
                : 'Aussendungen bereitet vor und gibt frei, wer das Recht „Rundmail an alle“ hat.');
        }

        return $userId;
    }
}
