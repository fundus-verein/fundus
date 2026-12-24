<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Formulare\Kontaktantworten;
use App\Postfach\Weiterleitungen;
use App\Rechnungen\Girocodeerzeugung;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Eine Nachricht im Ausgang bearbeiten (Fachkonzept 11.3; 25.11.2026, E-48): Betreff und Text, bis sie freigegeben
 * oder verworfen ist. Empfänger, Kanal, Anhänge, Anschriftfeld, GiroCode und QR-Code bleiben, wie sie beim Erzeugen
 * entstanden sind; neu gesetzt wird nur der Text. Die Fassung davor bleibt im Änderungsprotokoll, und
 * nachricht_bearbeitung hält fest, wer bearbeitet hat: Mit zweiter Person gibt keiner der Schreibenden frei.
 *
 * Pflichtangaben: Ist die Nachricht zugleich Vorabankündigung oder nennt sie ein Mandat, müssen Betrag, Termin,
 * Mandatsreferenz und Gläubiger-ID stehen bleiben, soweit die Nachricht sie nannte (8.2, 8.3).
 */
final class Nachrichtbearbeitung
{
    public function __construct(private readonly Ausgang $ausgang) {}

    /**
     * Was das Formular zeigt. „stand“ erkennt beim Speichern, ob inzwischen jemand anders bearbeitet hat.
     *
     * @return array{betreff: string, text: string, stand: string}
     */
    public function entwurf(int $nachrichtId): array
    {
        $n = $this->nachricht($nachrichtId);

        return ['betreff' => (string) $n->betreff, 'text' => self::quelle($n), 'stand' => self::stand($n)];
    }

    /** Warum dieser Benutzer die Nachricht nicht bearbeiten darf; es gilt dasselbe wie beim Verwerfen */
    public function hindernis(int $userId, int $erstelltVon): ?string
    {
        return $this->ausgang->hindernis($userId, $erstelltVon, 'verworfen');
    }

    /**
     * Der Inhalt, wie er nach dem Speichern aussähe; speichert nichts.
     *
     * @return array{betreff: string, inhalt_html: ?string, inhalt_text: string, inhalt_satz: ?string, quelltext: string}
     */
    public function inhalt(int $nachrichtId, string $betreff, string $text): array
    {
        return $this->setzen($this->nachricht($nachrichtId), $betreff, $text);
    }

    /** Der Brief mit dem bearbeiteten Text als PDF, samt Anlagen; speichert nichts */
    public function briefVorschau(int $nachrichtId, string $betreff, string $text): string
    {
        $n = $this->nachricht($nachrichtId);
        $inhalt = $this->setzen($n, $betreff, $text);
        if ($inhalt['inhalt_satz'] === null) {
            throw new \DomainException('Diese Nachricht ist kein Brief.');
        }

        return Briefsatz::pdf((array) json_decode($inhalt['inhalt_satz'], true, flags: JSON_THROW_ON_ERROR), 'Vorschau: '.$inhalt['betreff'],
            (string) $n->tag, app(Anhaenge::class)->derNachricht($nachrichtId));
    }

    /**
     * @param  string|null  $stand  aus entwurf(); null überspringt die Prüfung auf gleichzeitiges Bearbeiten
     */
    public function speichern(int $userId, int $nachrichtId, string $betreff, string $text, ?string $stand = null, ?string $grund = null): void
    {
        $grund = $grund !== null && trim($grund) !== '' ? trim($grund) : null;

        DB::transaction(function () use ($userId, $nachrichtId, $betreff, $text, $stand, $grund): void {
            // Dieselbe Sperre wie beim Freigeben und Verwerfen (Ausgang::entscheiden)
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['nachricht_ausgang']);
            $n = $this->nachricht($nachrichtId);
            $hindernis = $this->hindernis($userId, (int) $n->erstellt_von);
            if ($hindernis !== null) {
                throw new \DomainException($hindernis);
            }
            if ($stand !== null && $stand !== self::stand($n)) {
                throw new \DomainException('Inzwischen hat jemand anders diese Nachricht bearbeitet. Bitte den Dialog schließen und neu öffnen.');
            }
            $inhalt = $this->setzen($n, $betreff, $text);
            if ($inhalt['betreff'] === (string) $n->betreff && $inhalt['quelltext'] === self::quelle($n)) {
                throw new \DomainException('Betreff und Text sind unverändert.');
            }
            $this->pflichtangabenPruefen($n, $inhalt);

            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Nachricht im Ausgang bearbeiten', kommentar: $grund, bezug: 'nachricht:'.$nachrichtId);
            DB::table('nachricht_bearbeitung')->insert(['nachricht_id' => $nachrichtId, 'bearbeitet_von' => $userId, 'grund' => $grund]);
            DB::table('nachricht')->where('id', $nachrichtId)->update($inhalt);
        });
    }

    /**
     * Wer die Nachricht wann bearbeitet hat, älteste zuerst.
     *
     * @return list<\stdClass> bearbeitet_von, name, bearbeitet_am, grund
     */
    public function verlauf(int $nachrichtId): array
    {
        return array_values(DB::table('nachricht_bearbeitung as b')->join('users as u', 'u.id', '=', 'b.bearbeitet_von')
            ->where('b.nachricht_id', $nachrichtId)->orderBy('b.id')->get(['b.bearbeitet_von', 'u.name', 'b.bearbeitet_am', 'b.grund'])->all());
    }

    private function nachricht(int $id): \stdClass
    {
        $n = DB::selectOne(
            'select n.*, n.erzeugt_am::date::text as tag, a.erstellt_von, a.entschieden_am
               from nachricht n join nachricht_ausgang a on a.nachricht_id = n.id where n.id = ?',
            [$id],
        ) ?? throw new \DomainException('Diese Nachricht liegt nicht im Ausgang.');
        if ($n->entschieden_am !== null) {
            throw new \DomainException('Die Nachricht ist schon entschieden und lässt sich nicht mehr bearbeiten.');
        }

        return $n;
    }

    private static function quelle(\stdClass $n): string
    {
        // Bei einer Weiterleitung ist nur der Begleittext eigener Text; die Eckdaten der Mail setzt Weiterleitungen::inhalt
        if ($n->zweck === Weiterleitungen::ZWECK) {
            return trim((string) $n->quelltext);
        }

        return trim((string) ($n->quelltext ?? $n->inhalt_text));
    }

    private static function stand(\stdClass $n): string
    {
        return hash('sha256', $n->betreff."\n".self::quelle($n));
    }

    /** @return array{betreff: string, inhalt_html: ?string, inhalt_text: string, inhalt_satz: ?string, quelltext: string} */
    private function setzen(\stdClass $n, string $betreff, string $text): array
    {
        [$betreff, $text] = [trim($betreff), trim($text)];
        if ($betreff === '' || $text === '') {
            throw new \DomainException('Bitte Betreff und Text eingeben.');
        }
        // Weiterleitung und Kontaktantwort haben keine Vorlage und keine Platzhalter: neu gesetzt wie beim Anlegen
        if ($n->zweck === Weiterleitungen::ZWECK) {
            return ['inhalt_satz' => null, 'quelltext' => $text] + app(Weiterleitungen::class)->inhalt((int) $n->eingangsmail_id, $betreff, $text, (int) $n->erstellt_von);
        }
        // Die Antwort auf eine Mail ohne Partner (18.12.2026) ist gebaut wie die Kontaktantwort: ohne Platzhalter
        if ($n->zweck === Kontaktantworten::ZWECK || $n->vorlage_fassung_id === null) {
            return Kontaktantworten::inhalt($betreff, $text, (string) $n->tag) + ['inhalt_satz' => null];
        }
        Vorlagen::pruefen($betreff, $text, '');
        $partner = (int) $n->partner_id;
        $tag = (string) $n->tag;
        $werte = ['brief' => $n->kanal === 'brief' ? 'ja' : ''] + app(Platzhalter::class)->werte($partner, $tag);
        $betreff = Textsatz::betreff($betreff, $werte);

        $inhalt = ['betreff' => $betreff, 'inhalt_html' => null, 'inhalt_text' => Textsatz::text($text, $werte), 'inhalt_satz' => null,
            'quelltext' => Textsatz::quelltext($text, $werte)];
        if ($n->kanal === 'brief') {
            // Anschriftfeld, Datum, GiroCode und QR-Code bleiben aus der Momentaufnahme, nur der Text ist neu
            if ($n->inhalt_satz === null) {
                throw new \DomainException('Dieser Brief hat keinen gespeicherten Satz und lässt sich nicht bearbeiten. Bitte verwerfen und neu schreiben.');
            }
            $satz = ['betreff' => $betreff, 'bloecke' => Briefsatz::bloecke($text, $werte)] + (array) json_decode((string) $n->inhalt_satz, true, flags: JSON_THROW_ON_ERROR);
            $inhalt['inhalt_satz'] = json_encode($satz, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

            return $inhalt;
        }

        $html = Textsatz::html($text, $werte);
        if (preg_match('/data-girocode="([A-Za-z0-9+\/=]+)"/', (string) $n->inhalt_html, $t) === 1) {
            $block = Girocodeerzeugung::mailblock((string) base64_decode($t[1], true));
            $html .= $block['html'];
            $inhalt['inhalt_text'] .= $block['text'];
        }
        $inhalt['inhalt_html'] = Textsatz::email($html, $betreff, $tag, $partner, (string) $n->zweck);
        $inhalt['inhalt_text'] .= Textsatz::fusstext($partner, (string) $n->zweck, $tag);

        return $inhalt;
    }

    /** @param  array{betreff: string, inhalt_text: string}  $neu */
    private function pflichtangabenPruefen(\stdClass $n, array $neu): void
    {
        $glatt = fn (string $t): string => (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', $t);
        $vorher = $glatt($n->betreff."\n".$n->inhalt_text);
        $nachher = $glatt($neu['betreff']."\n".$neu['inhalt_text']);

        $angaben = [];
        foreach (DB::table('sepa_mandat')->where('partner_id', $n->partner_id)->pluck('mandatsreferenz') as $referenz) {
            $angaben[] = ['Mandatsreferenz', (string) $referenz];
        }
        $v = DB::selectOne(
            'select v.betrag::text as betrag, v.termin::text as termin, v.art, m.mandatsreferenz, l.glaeubiger_id
               from vorabankuendigung v join sepa_mandat m on m.id = v.sepa_mandat_id
               left join lastschriftlauf l on l.id = v.lastschriftlauf_id where v.nachricht_id = ?',
            [$n->id],
        );
        if ($v !== null) {
            $angaben[] = ['Betrag', Anzeige::euro((string) $v->betrag)];
            $angaben[] = ['Termin', Anzeige::datum((string) $v->termin)];
            if ($v->art === 'dauer') {
                $angaben[] = ['Termin', date('d.m.', (int) strtotime((string) $v->termin))];
            }
            $angaben[] = ['Mandatsreferenz', (string) $v->mandatsreferenz];
            $angaben[] = ['Gläubiger-ID', (string) ($v->glaeubiger_id ?? app(Vereinsparameter::class)->wert('lastschrift.glaeubiger_id', (string) $n->tag))];
        }
        $fehlend = [];
        foreach ($angaben as [$name, $wert]) {
            $wert = $glatt($wert);
            if ($wert !== '' && str_contains($vorher, $wert) && ! str_contains($nachher, $wert)) {
                $fehlend[] = "{$name} „{$wert}“";
            }
        }
        if ($fehlend !== []) {
            throw new \DomainException('Diese Angaben zum Lastschriftmandat müssen stehen bleiben: '.implode(', ', array_unique($fehlend)).'.');
        }
    }
}
