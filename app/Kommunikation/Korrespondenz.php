<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Dokumente\Dokumente;
use App\Dokumente\Sichtbarkeit;
use App\Postfach\Mailansicht;
use App\Postfach\Mailinhalt;
use App\Protokoll\Erfassung;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Die Korrespondenz mit einem Partner ansehen (Fachkonzept 11.3, 11.6): gesendete Nachrichten von
 * Fundus und eingegangene Mails in einem Verlauf (21.11.2026).
 *
 * Nur lesend. Gesendete Nachrichten sind Momentaufnahmen in `nachricht`; eingegangene Mails sind
 * .eml-Dokumente im DMS und werden bei jedem Ansehen neu gelesen (Mailansicht). Eine Eingangsmail
 * sieht nur, wer ihre Dokumentklasse sehen darf, genau wie beim Herunterladen der .eml.
 */
final class Korrespondenz
{
    public function __construct(
        private readonly Sichtbarkeit $sichtbarkeit,
        private readonly Mailansicht $mailansicht,
    ) {}

    /**
     * Gesendete und eingegangene Mails eines Partners, neueste zuerst. Dazu gehören auch Rückläufer zu
     * seinen Nachrichten, die vom Mail-Server und nicht von ihm selbst kommen.
     *
     * @return list<\stdClass> je Eintrag: richtung (aus|ein|system), id, zeit, betreff, zusatz, kanal, stand, gefahr
     */
    public function verlauf(int $partnerId, int $userId, int $anzahl = 30): array
    {
        $eintraege = [];
        foreach (app(Nachrichten::class)->verlauf($partnerId) as $n) {
            $eintraege[] = (object) [
                'richtung' => 'aus', 'id' => (int) $n->id, 'zeit' => (string) $n->erzeugt_am,
                'betreff' => (string) $n->betreff, 'zusatz' => (string) $n->zweck_bezeichnung,
                'kanal' => Vorlagen::KANAL[$n->kanal] ?? (string) $n->kanal,
                'stand' => $n->ausgang ?? ($n->unzustellbar ? 'unzustellbar' : null),
                'gefahr' => (bool) $n->unzustellbar,
            ];
        }

        // Systemmails an die Person (Portal-Zugang, Anmeldelink, Änderungsmeldung …) mit vollem Inhalt (23.11.2026)
        foreach (DB::table('systemmail')->where('partner_id', $partnerId)->orderByDesc('id')->limit($anzahl)->get(['id', 'gesendet_am', 'betreff']) as $s) {
            $eintraege[] = (object) [
                'richtung' => 'system', 'id' => (int) $s->id, 'zeit' => (string) $s->gesendet_am,
                'betreff' => (string) $s->betreff, 'zusatz' => 'Systemmail', 'kanal' => 'E-Mail', 'stand' => null, 'gefahr' => false,
            ];
        }

        $sichtbar = $this->sichtbarkeit->arten($userId);
        $neue = $this->sichtbarkeit->darfBearbeiten($userId);
        $mails = DB::table('eingangsmail as e')->join('dokument as d', 'd.id', '=', 'e.dokument_id')
            ->where(fn ($query) => $query->where('e.partner_id', $partnerId)
                ->orWhereIn('e.nachricht_id', DB::table('nachricht')->select('id')->where('partner_id', $partnerId)))
            ->orderByDesc('e.id')->limit($anzahl)
            ->get(['e.id', 'e.empfangen_am', 'e.betreff', 'e.art', 'e.absender_adresse', 'd.dokumentklasse', 'd.id as dokument_id']);
        $erlaubt = $this->sichtbarkeit->weitereErlaubt($userId, array_values(array_map(fn (\stdClass $m): int => (int) $m->dokument_id, $mails->all())));
        foreach ($mails as $m) {
            if (! ($m->dokumentklasse === null ? $neue : in_array($m->dokumentklasse, $sichtbar, true)) || ! in_array((int) $m->dokument_id, $erlaubt, true)) {
                continue;
            }
            $eintraege[] = (object) [
                'richtung' => 'ein', 'id' => (int) $m->id, 'zeit' => (string) $m->empfangen_am,
                'betreff' => $m->betreff === '' ? '(ohne Betreff)' : (string) $m->betreff,
                'zusatz' => (string) $m->absender_adresse, 'kanal' => 'E-Mail',
                'stand' => match ($m->art) {
                    'zustellfehler' => 'Rückläufer', 'abwesenheit' => 'Abwesenheit', 'automatisch' => 'automatisch', default => null
                },
                'gefahr' => $m->art === 'zustellfehler',
            ];
        }

        // Auf die Mikrosekunde: Antwort und Rückläufer kommen oft in derselben Sekunde wie der Versand
        $zeit = fn (\stdClass $e): float => (float) CarbonImmutable::parse($e->zeit)->format('U.u');
        usort($eintraege, fn (\stdClass $a, \stdClass $b): int => $zeit($b) <=> $zeit($a));

        return array_slice($eintraege, 0, $anzahl);
    }

    /**
     * Eine Systemmail an den Partner, so wie sie hinausging (Links unkenntlich), im sandbox-Rahmen.
     *
     * @return ?array{mail: \stdClass, html: string, text: string}
     */
    public function systemmail(int $id, int $partnerId): ?array
    {
        $s = DB::table('systemmail')->where('id', $id)->where('partner_id', $partnerId)->first(['id', 'an', 'betreff', 'inhalt_html', 'gesendet_am']);

        return $s === null ? null : ['mail' => $s, 'html' => Mailansicht::rahmen((string) $s->inhalt_html), 'text' => Mailansicht::alsText((string) $s->inhalt_html)];
    }

    /**
     * Eine gesendete Nachricht mit Zustellereignissen, Anhängen und Rückläufern. $partnerId ist der Partner, zu dem sie
     * gehören muss; null bei einer Nachricht ohne Partner (Weiterleitung an Benutzer oder freie Adresse, Kontaktantwort),
     * die nur der Postausgang zeigt.
     *
     * @return ?array{nachricht: \stdClass, bearbeitungen: list<\stdClass>, ruecknahmen: list<\stdClass>, ereignisse: list<\stdClass>, anlagen: list<\stdClass>, ruecklaeufer: list<int>, html: ?string}
     */
    public function nachricht(int $nachrichtId, ?int $partnerId, int $userId): ?array
    {
        $n = DB::table('nachricht as n')->join('kommunikationszweck as z', 'z.schluessel', '=', 'n.zweck')
            ->where('n.id', $nachrichtId)->whereRaw('n.partner_id is not distinct from ?', [$partnerId])
            ->first(['n.id', 'n.kanal', 'n.ziel', 'n.betreff', 'n.inhalt_html', 'n.inhalt_text', 'n.inhalt_satz', 'n.erzeugt_am', 'n.aussendung_id', 'n.eingangsmail_id', 'n.nachgesandt_von', 'n.zweck as zweck_schluessel', 'z.bezeichnung as zweck']);
        if ($n === null) {
            return null;
        }
        // Als Brief nachgesandt (Briefnachsendung, 10.12.2026): an der Mail die Briefe, am Brief die Mail
        $n->nachsendungen = DB::table('nachricht')->where('nachgesandt_von', $nachrichtId)->orderBy('id')->pluck('erzeugt_am')->map(fn (mixed $am): string => (string) $am)->all();
        $n->nachgesandt_von_am = $n->nachgesandt_von === null ? null : DB::table('nachricht')->where('id', $n->nachgesandt_von)->value('erzeugt_am');
        // Wie Nachrichten::verlauf: noch im Ausgang oder dort verworfen, sonst null
        $ausgang = DB::selectOne(
            "select case when a.entscheidung = 'verworfen' then 'verworfen' when a.entscheidung is null then 'im Ausgang' end as stand,
                    a.erstellt_von, a.abgelegt_am, a.entscheidung, a.entschieden_von, a.entschieden_am, a.entscheidungsgrund
               from nachricht_ausgang a
              where a.nachricht_id = ?",
            [$nachrichtId],
        );
        $n->ausgang = $ausgang?->stand;
        // Wer die Nachricht in den Ausgang gelegt und wer sie freigegeben oder verworfen hat, mit Grund (Abgleich „Daten ohne Anzeige“)
        $n->ausgang_vermerk = $ausgang === null ? null : implode("\n", array_filter([
            Erfassung::vermerk('In den Ausgang gelegt', $ausgang->erstellt_von, $ausgang->abgelegt_am, uhrzeit: true),
            $ausgang->entscheidung === null ? null : Erfassung::vermerk($ausgang->entscheidung === 'verworfen' ? 'Verworfen' : 'Freigegeben',
                $ausgang->entschieden_von, $ausgang->entschieden_am, $ausgang->entscheidungsgrund, uhrzeit: true),
        ]));

        $sichtbar = $this->sichtbarkeit->arten($userId);
        $ruecklaeufer = array_values(DB::table('eingangsmail as e')->join('dokument as d', 'd.id', '=', 'e.dokument_id')
            ->where('e.nachricht_id', $nachrichtId)->where('e.art', 'zustellfehler')->orderBy('e.id')
            ->get(['e.id', 'd.dokumentklasse', 'd.id as dokument_id'])
            ->filter(fn (\stdClass $e): bool => ($e->dokumentklasse === null ? $this->sichtbarkeit->darfBearbeiten($userId) : in_array($e->dokumentklasse, $sichtbar, true))
                && $this->sichtbarkeit->weitereErlaubt($userId, [(int) $e->dokument_id]) !== [])
            ->map(fn (\stdClass $e): int => (int) $e->id)->all());

        return [
            'nachricht' => $n,
            'bearbeitungen' => app(Nachrichtbearbeitung::class)->verlauf($nachrichtId),
            'ruecknahmen' => app(Freigaberuecknahme::class)->verlauf($nachrichtId),
            'ereignisse' => array_values(DB::table('nachricht_zustellung')->where('nachricht_id', $nachrichtId)->orderBy('id')
                ->get(['ereignis', 'zeitpunkt', 'detail'])->all()),
            // Anhänge als genaue Dokumentversion (nachricht_anlage); verlinkt nur, was die Person sehen darf
            'anlagen' => array_values(DB::table('nachricht_anlage as a')->join('dokument_version as v', 'v.id', '=', 'a.dokument_version_id')
                ->join('dokument as d', 'd.id', '=', 'v.dokument_id')
                ->where('a.nachricht_id', $nachrichtId)->orderBy('a.reihenfolge')
                ->get(['v.id as version_id', 'v.dokument_id', 'v.dateiname', 'v.groesse', 'd.dokumentklasse'])
                ->each(function (\stdClass $a) use ($sichtbar, $userId): void {
                    $a->sichtbar = ($a->dokumentklasse === null ? $this->sichtbarkeit->darfBearbeiten($userId) : in_array($a->dokumentklasse, $sichtbar, true))
                        && $this->sichtbarkeit->weitereErlaubt($userId, [(int) $a->dokument_id]) !== [];
                })->all()),
            'ruecklaeufer' => $ruecklaeufer,
            // Eigenes HTML, trotzdem im sandbox-Rahmen; das Vereinslogo als data:-Adresse statt cid:
            'html' => $n->inhalt_html === null ? null : Mailansicht::rahmen(Mailanhaenge::fuerBrowser((string) $n->inhalt_html)),
        ];
    }

    /** Der Brief einer Nachricht als PDF, genau aus der gespeicherten Momentaufnahme (inhalt_satz) */
    public function briefPdf(int $nachrichtId, int $partnerId): string
    {
        $n = DB::table('nachricht')->where(['id' => $nachrichtId, 'partner_id' => $partnerId, 'kanal' => 'brief'])->first(['betreff', 'inhalt_satz', 'erzeugt_am']);
        if ($n === null || $n->inhalt_satz === null) {
            throw new \DomainException('Zu dieser Nachricht ist kein Brief gespeichert.');
        }
        $satz = (array) json_decode((string) $n->inhalt_satz, true, flags: JSON_THROW_ON_ERROR);

        return Briefsatz::pdf($satz, (string) $n->betreff, date('Y-m-d', (int) strtotime((string) $n->erzeugt_am)),
            app(Anhaenge::class)->derNachricht($nachrichtId));
    }

    /**
     * Eine Eingangsmail zum Ansehen, nur wenn die Person die Dokumentklasse der .eml sehen darf.
     *
     * @return ?array{mail: \stdClass, inhalt: Mailinhalt, nachricht: ?\stdClass, abgelegt: array<string, int>}
     */
    public function eingangsmail(int $mailId, int $userId): ?array
    {
        $roh = $this->roh($mailId, $userId);
        if ($roh === null) {
            return null;
        }
        $mail = DB::table('eingangsmail')->where('id', $mailId)->first(['id', 'art', 'nachricht_id', 'partner_id', 'empfangen_am', 'dokument_id']);
        if ($mail === null) {
            return null;
        }
        $nachricht = $mail->nachricht_id === null ? null
            : DB::table('nachricht')->where('id', $mail->nachricht_id)->first(['id', 'partner_id', 'betreff', 'ziel', 'erzeugt_am']);

        return ['mail' => $mail, 'inhalt' => $this->mailansicht->lesen($roh), 'nachricht' => $nachricht, 'abgelegt' => $this->abgelegteAnhaenge($mailId)];
    }

    /**
     * Die Eingangsmail zu einem .eml-Dokument (Fachkonzept 11.7, 24.11.2026): Jede .eml im DMS
     * gehört zu genau einer Eingangsmail, aus dem Postfach oder hochgeladen (eingangsmail.dokument_id ist eindeutig).
     */
    public function mailZumDokument(int $dokumentId): ?int
    {
        $id = DB::table('eingangsmail')->where('dokument_id', $dokumentId)->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Welche Anlagen einer Mail als eigenes Dokument abgelegt sind, nach Dateiname. Die Ansicht verlinkt sie auf ihr
     * Dokument, statt sie nur zum Herunterladen anzubieten.
     *
     * @return array<string, int> Dateiname => Dokument
     */
    public function abgelegteAnhaenge(int $mailId): array
    {
        $liste = [];
        foreach (DB::table('eingangsmail_anlage')->where('eingangsmail_id', $mailId)->whereNotNull('dokument_id')->orderBy('id')->get(['dateiname', 'dokument_id']) as $a) {
            $liste[(string) $a->dateiname] ??= (int) $a->dokument_id;
        }

        return $liste;
    }

    /**
     * Eine Anlage einer Eingangsmail, auch eine, die nicht als eigenes Dokument abgelegt ist (Word, ZIP).
     *
     * @return ?array{dateiname: string, mime: string, inhalt: string}
     */
    public function anhang(int $mailId, string $pfad, int $userId): ?array
    {
        $roh = $this->roh($mailId, $userId);

        return $roh === null ? null : $this->mailansicht->anhang($roh, $pfad);
    }

    /** Die .eml einer Eingangsmail; null, wenn es sie nicht gibt oder die Person sie nicht sehen darf */
    private function roh(int $mailId, int $userId): ?string
    {
        $dokument = DB::table('eingangsmail')->where('id', $mailId)->value('dokument_id');
        if ($dokument === null || ! $this->sichtbarkeit->darfDokumentSehen($userId, (int) $dokument)) {
            return null;
        }

        return $this->original($mailId);
    }

    /**
     * Die unveränderte .eml einer Eingangsmail, ohne Prüfung der Sichtbarkeit (die prüft der Aufrufer).
     *
     * @throws \DomainException wenn die Datei fehlt oder nicht zu ihrer Prüfsumme passt
     */
    public function original(int $mailId): string
    {
        $sha256 = DB::table('eingangsmail as e')->join('dokument_version as v', 'v.dokument_id', '=', 'e.dokument_id')
            ->where('e.id', $mailId)->orderBy('v.nummer')->value('v.sha256');
        $inhalt = $sha256 === null ? null : Dokumente::ablage()->get(Dokumente::ablagepfad((string) $sha256));
        // Unveränderbarkeit (GoBD): Passt die Datei nicht zur Prüfsumme, zeigt Fundus sie nicht an
        if ($inhalt === null || hash('sha256', $inhalt) !== $sha256) {
            Log::error('E-Mail-Datei fehlt oder passt nicht zur Prüfsumme', ['eingangsmail' => $mailId]);
            throw new \DomainException('Die Datei der E-Mail fehlt oder wurde verändert. Bitte die Betreuung der Installation informieren.');
        }

        return $inhalt;
    }
}
