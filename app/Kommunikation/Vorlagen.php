<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Rechnungen\Girocodeerzeugung;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Vorlagen je Zweck, für E-Mail, Brief oder beide, mit Fassungen ab einem Datum (Fachkonzept 5.4.8, 11.3).
 *
 * Je Zweck und Kanal gilt eine Standardvorlage; nur sie nutzt Fundus von selbst (Vorbelegung, Anlässe, Bestätigungen).
 * Daneben gibt es eigene Vorlagen unter eigenem Namen (`vorlage.eigen`, 5.12.2026), die nur in den Schreib-Dialogen
 * zur Auswahl stehen, z. B. „Erstattung nach nicht erfasster Kündigung“.
 *
 * Eine Änderung ist immer eine neue Fassung; frühere bleiben, weil Nachrichten und Aussendungen auf
 * die Fassung verweisen, mit der sie entstanden sind. Pflegen darf, wer „Rundmail an alle“ hat
 * (Rechtematrix 4.3: Vorsitz, Stellvertretung, Vorstand, Schriftführung).
 */
final class Vorlagen
{
    /** @var array<string, string> */
    public const KANAL = ['email' => 'E-Mail', 'brief' => 'Brief'];

    /** Eine Vorlage für beide Kanäle (25.11.2026); kleine Unterschiede regelt {{#wenn brief}} im Text */
    public const string BEIDE = 'beide';

    /** @var array<string, string> */
    public const array ARTEN = [...self::KANAL, self::BEIDE => 'E-Mail und Brief'];

    /** Taugt eine Vorlage dieses Kanals für E-Mail bzw. Brief? */
    public static function passt(string $vorlage, string $kanal): bool
    {
        return $vorlage === $kanal || $vorlage === self::BEIDE;
    }

    /**
     * Die heute geltenden Standardvorlagen eines Zwecks, je Kanal eine: eine des Kanals vor der gemeinsamen, sonst die
     * neueste. Eigene Vorlagen zählen hier nie (Sicht vorlage_je_kanal).
     *
     * @return array{email?: int, brief?: int}
     */
    public function jeKanal(string $zweck): array
    {
        $vorlagen = [];
        foreach (DB::table('vorlage_je_kanal')->where('zweck', $zweck)->orderBy('fuer_beide')->orderByDesc('id')->get(['id', 'kanal']) as $v) {
            $vorlagen[(string) $v->kanal] ??= (int) $v->id;
        }

        /** @var array{email?: int, brief?: int} $vorlagen */
        return $vorlagen;
    }

    public function __construct(private readonly Berechtigungen $berechtigungen) {}

    /**
     * @param  list<int>  $anhaenge  feste Anhänge der Fassung (Dokumente, z. B. die Satzung), in dieser Reihenfolge
     * @param  list<int>  $hochgeladen  davon im Dialog hochgeladen
     * @return int die ID der Vorlage
     */
    public function anlegen(string $zweck, string $kanal, string $giltAb, string $bezeichnung, string $betreff, string $text, array $anhaenge = [], array $hochgeladen = [], bool $eigen = false): int
    {
        $userId = $eigen ? $this->darfEigenePflegen() : $this->darfPflegen();
        if (! array_key_exists($kanal, self::ARTEN)) {
            throw new \InvalidArgumentException("Unbekannter Kanal: {$kanal}");
        }
        self::pruefen($betreff, $text, $zweck);
        $this->anhaengePruefen($kanal, $anhaenge, $hochgeladen, $userId, $giltAb);

        if ($eigen && trim($bezeichnung) === '') {
            throw new \DomainException('Eine eigene Vorlage braucht einen Namen.');
        }

        return DB::transaction(function () use ($zweck, $kanal, $giltAb, $bezeichnung, $betreff, $text, $userId, $anhaenge, $eigen): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, ($eigen ? 'Eigene Vorlage anlegen: ' : 'Vorlage anlegen: ').trim($bezeichnung));
            $id = (int) DB::table('vorlage')->insertGetId(['zweck' => $zweck, 'kanal' => $kanal, 'eigen' => $eigen]);
            $this->fassungEinfuegen($id, 1, $giltAb, $bezeichnung, $betreff, $text, null, $userId, $anhaenge);

            return $id;
        });
    }

    /**
     * Neue Fassung ab einem Datum; der Grund ist Pflicht. Die festen Anhänge gehören zur Fassung: Wer sie ändern
     * will, legt eine neue Fassung an (der Dialog schlägt die der bisherigen Fassung vor).
     *
     * @param  list<int>  $anhaenge
     * @param  list<int>  $hochgeladen
     */
    public function neueFassung(int $vorlageId, string $giltAb, string $bezeichnung, string $betreff, string $text, string $aenderungsgrund, array $anhaenge = [], array $hochgeladen = []): int
    {
        $vorlage = DB::table('vorlage')->where('id', $vorlageId)->first() ?? throw new \DomainException('Unbekannte Vorlage.');
        $userId = $vorlage->eigen ? $this->darfEigenePflegen() : $this->darfPflegen();
        if ($vorlage->abgeloest_am !== null) {
            throw new \DomainException('Diese Vorlage ist abgelöst. Bitte die Seite neu laden.');
        }
        self::pruefen($betreff, $text, (string) $vorlage->zweck);
        if (trim($aenderungsgrund) === '') {
            throw new \DomainException('Bitte kurz angeben, was sich ändert.');
        }
        // Was schon an einer Fassung dieser Vorlage hing, darf bleiben, auch wenn man es selbst nicht sieht
        $bisher = DB::table('vorlage_fassung_anlage')->join('vorlage_fassung', 'vorlage_fassung.id', '=', 'vorlage_fassung_anlage.vorlage_fassung_id')
            ->where('vorlage_fassung.vorlage_id', $vorlageId)->pluck('dokument_id')->map(intval(...))->values()->all();
        $this->anhaengePruefen((string) $vorlage->kanal, $anhaenge, [...$hochgeladen, ...$bisher], $userId, $giltAb);

        return DB::transaction(function () use ($vorlageId, $giltAb, $bezeichnung, $betreff, $text, $aenderungsgrund, $userId, $anhaenge): int {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, "Vorlage: neue Fassung ab {$giltAb}", kommentar: trim($aenderungsgrund));
            $version = (int) DB::table('vorlage_fassung')->where('vorlage_id', $vorlageId)->max('version') + 1;
            $this->fassungEinfuegen($vorlageId, $version, $giltAb, $bezeichnung, $betreff, $text, trim($aenderungsgrund), $userId, $anhaenge);

            return $version;
        });
    }

    /**
     * Feste Anhänge einer Fassung: sichtbar für die pflegende Person, zusammen nicht zu groß, bei Briefen nur PDF.
     *
     * @param  list<int>  $anhaenge
     * @param  list<int>  $freigestellt
     */
    private function anhaengePruefen(string $kanal, array $anhaenge, array $freigestellt, int $userId, string $tag): void
    {
        foreach (app(Anhaenge::class)->pruefen($anhaenge, $userId, $freigestellt, $tag, self::passt($kanal, 'brief')) as $v) {
            if (self::passt($kanal, 'brief') && $v->mime !== Anhaenge::PDF) {
                throw new \DomainException('Eine Vorlage für Briefe kann nur PDF-Dateien als Anlage tragen; „'.$v->dateiname.'“ ist keine.');
            }
        }
    }

    /** Die am Stichtag gültige Fassung (spätester Beginn bis zum Stichtag, am selben Tag die höhere Version) oder null */
    public function fassung(int $vorlageId, string $stichtag): ?\stdClass
    {
        return DB::selectOne(
            'select f.*, f.gilt_ab::text as gilt_ab, v.zweck, v.kanal from vorlage_fassung f join vorlage v on v.id = f.vorlage_id
              where f.vorlage_id = ? and f.gilt_ab <= ?::date order by f.gilt_ab desc, f.version desc limit 1',
            [$vorlageId, $stichtag],
        );
    }

    /**
     * Alle Vorlagen mit ihrer am Stichtag gültigen (sonst ersten künftigen) Fassung.
     *
     * @return list<\stdClass>
     */
    public function liste(string $stichtag): array
    {
        return array_values(DB::select(
            'select v.id, v.zweck, v.kanal, v.eigen, z.bezeichnung as zweck_bezeichnung, z.gruppe, z.reihenfolge, f.version, f.gilt_ab::text as gilt_ab, f.bezeichnung, f.betreff,
                    (select count(*) from vorlage_fassung x where x.vorlage_id = v.id) as fassungen,
                    (select count(*) from vorlage_fassung_anlage a where a.vorlage_fassung_id = f.id) as anhaenge,
                    v.zweck = \'mahnung\' and f.text !~ \'[{][{]\s*konto_verein\s*[}][}]|\m[A-Z]{2}[0-9]{2}(\s*[0-9A-Z]{4}){3}\' as ohne_konto
               from vorlage v
               join kommunikationszweck z on z.schluessel = v.zweck
               join lateral (select * from vorlage_fassung f where f.vorlage_id = v.id
                              order by (f.gilt_ab <= ?::date) desc, case when f.gilt_ab <= ?::date then f.gilt_ab end desc, f.gilt_ab, f.version desc
                              limit 1) f on true
              where v.abgeloest_am is null
              order by z.gruppe, z.reihenfolge, z.bezeichnung, v.eigen, v.kanal desc, f.bezeichnung',
            [$stichtag, $stichtag],
        ));
    }

    /**
     * Vorschau einer Fassung für einen Partner (oder mit Beispielwerten). $zusatz sind die Werte der
     * Platzhalter des Zwecks, die der auslösende Bereich liefert.
     *
     * @param  array<string, string>  $zusatz
     * @return array{betreff: string, html: string, text: string}
     */
    public function vorschau(int $vorlageId, string $versandtag, ?int $partnerId = null, array $zusatz = []): array
    {
        $fassung = $this->fassung($vorlageId, $versandtag)
            ?? throw new \DomainException('Am '.Anzeige::datum($versandtag).' gilt noch keine Fassung dieser Vorlage.');
        $platzhalter = app(Platzhalter::class);
        $werte = ['brief' => ''] + $zusatz + ($partnerId === null ? $platzhalter->beispiel($versandtag, $fassung->zweck) : $platzhalter->werte($partnerId, $versandtag));

        $inhalt = self::setzen($fassung, $werte);
        $giro = $partnerId === null ? (Briefsatz::girocodeBeispiel((string) $fassung->zweck, $versandtag)['giro']['inhalt'] ?? null) : (Briefsatz::girocode((string) $fassung->zweck, $partnerId, $zusatz, $versandtag)['giro']['inhalt'] ?? null);

        return $giro === null ? $inhalt : self::mitGirocode($inhalt, $giro);
    }

    /**
     * Brief-Vorschau als PDF mit Beispielwerten und einer erfundenen Anschrift, gesetzt mit derselben
     * Typst-Vorlage wie der Briefstapel (Fachkonzept 11.5, E-14). So sieht man Umbrüche und Seitenlänge.
     */
    public function briefVorschau(int $vorlageId, string $versandtag): string
    {
        $fassung = $this->fassung($vorlageId, $versandtag)
            ?? throw new \DomainException('Am '.Anzeige::datum($versandtag).' gilt noch keine Fassung dieser Vorlage.');
        $fest = app(Anhaenge::class)->derFassung((int) $fassung->id);
        $anlagen = array_map(fn (\stdClass $v): int => $v->id, app(Anhaenge::class)->pruefen($fest, 0, $fest, $versandtag, true));

        return $this->entwurfBriefVorschau((string) $fassung->zweck, (string) $fassung->betreff, (string) $fassung->text, $versandtag, $anlagen, titel: (string) $fassung->bezeichnung, pruefen: false);
    }

    /**
     * Vorschau eines noch nicht gespeicherten Texts mit Beispielwerten, als E-Mail mit Rahmen (1.12.2026: Vorschau
     * im Dialog „Neue Fassung“ und „Vorlage anlegen“). Unbekannte Platzhalter meldet die Prüfung wie beim Speichern.
     *
     * @return array{betreff: string, html: string, text: string}
     */
    public function entwurfVorschau(string $zweck, string $betreff, string $text, string $versandtag): array
    {
        self::pruefen($betreff, $text, $zweck);
        $werte = ['brief' => ''] + app(Platzhalter::class)->beispiel($versandtag, $zweck);
        $inhalt = self::setzen((object) ['betreff' => $betreff, 'text' => $text], $werte);
        $giro = Briefsatz::girocodeBeispiel($zweck, $versandtag)['giro']['inhalt'] ?? null;

        return $giro === null ? $inhalt : self::mitGirocode($inhalt, $giro);
    }

    /**
     * Brief-Vorschau eines noch nicht gespeicherten Texts (wie briefVorschau())
     *
     * @param  list<int>  $anlagen  Dokumentversionen, hinter den Brief gedruckt
     * @param  list<array{pfad: string, name: string}>  $ungespeichert  im Dialog hochgeladene PDF-Dateien
     * @param  bool  $pruefen  false für eine gespeicherte Fassung: sie zeigt sich auch, wenn ein Platzhalter inzwischen fehlt
     */
    public function entwurfBriefVorschau(string $zweck, string $betreff, string $text, string $versandtag, array $anlagen = [], array $ungespeichert = [], string $titel = 'Entwurf', bool $pruefen = true): string
    {
        if ($pruefen) {
            self::pruefen($betreff, $text, $zweck);
        }
        $werte = ['brief' => 'ja'] + app(Platzhalter::class)->beispiel($versandtag, $zweck);
        $ort = trim((string) app(Vereinsparameter::class)->wert('verein.ort', $versandtag));

        return Briefsatz::pdf([
            'anschrift' => ['Frau', 'Erika Muster', 'Musterstraße 1', '12345 Musterstadt'],
            'plz' => '12345',
            'datum' => ($ort === '' ? '' : $ort.', ').Anzeige::datum($versandtag),
            'betreff' => Textsatz::betreff($betreff, $werte),
            'bloecke' => Briefsatz::bloecke($text, $werte),
            ...Briefsatz::girocodeBeispiel($zweck, $versandtag),
            // Die Vorschau zeigt den Platz des QR-Codes, sobald der Verein ihn eingeschaltet hat (11.4)
            'qr' => app(Umstellcodes::class)->eingeschaltet($versandtag),
        ], 'Vorschau: '.$titel, $versandtag, $anlagen, $ungespeichert);
    }

    /**
     * Text einer bestimmten Fassung für einen Partner. Aussendungen halten die Fassung bei der
     * Vorbereitung fest; eine später angelegte Fassung ändert eine vorbereitete Aussendung nicht.
     *
     * @param  array<string, string>  $zusatz
     * @param  'email'|'brief'  $kanal  für {{#wenn brief}}
     * @param  string|null  $zweck  Zweck der Nachricht, für den GiroCode in der E-Mail
     * @param  array{betreff: string, text: string}|null  $eigenerText  statt Betreff und Text der Fassung (bearbeitete Einzelnachricht)
     * @return array{betreff: string, html: string, text: string, email: string, quelltext: string, bloecke: list<array<string, mixed>>}
     */
    public function nachFassung(int $fassungId, string $versandtag, int $partnerId, string $kanal, array $zusatz = [], ?array $eigenerText = null, ?string $zweck = null): array
    {
        $fassung = DB::table('vorlage_fassung')->where('id', $fassungId)->first()
            ?? throw new \DomainException("Unbekannte Vorlagenfassung {$fassungId}.");
        if ($eigenerText !== null) {
            // Einzelnachricht: Die Fassung war nur der Ausgangstext, gesetzt wird der bearbeitete Text (PersoenlicheNachrichten)
            $fassung = (object) ['betreff' => $eigenerText['betreff'], 'text' => $eigenerText['text']];
        }

        $werte = ['brief' => $kanal === 'brief' ? 'ja' : ''] + $zusatz + app(Platzhalter::class)->werte($partnerId, $versandtag);
        $inhalt = self::setzen($fassung, $werte);

        // GiroCode für Selbstzahler auch in der E-Mail (7.9; 25.11.2026); im Brief steht er im Satz (Briefsatz::girocode)
        $giro = $kanal === 'email' && $zweck !== null ? (Briefsatz::girocode($zweck, $partnerId, $zusatz, $versandtag)['giro']['inhalt'] ?? null) : null;
        if ($giro !== null) {
            $inhalt = self::mitGirocode($inhalt, $giro);
        }

        // Die E-Mail wird mit ihrem Rahmen festgehalten, so wie sie hinausgeht (Momentaufnahme 5.4.8)
        return $inhalt + [
            'email' => Textsatz::email($inhalt['html'], $inhalt['betreff'], $versandtag, $partnerId, $zweck),
            'quelltext' => Textsatz::quelltext((string) $fassung->text, $werte),
            'bloecke' => Briefsatz::bloecke((string) $fassung->text, $werte),
        ];
    }

    /**
     * @param  array<string, string>  $werte
     * @return array{betreff: string, html: string, text: string}
     */
    private static function setzen(\stdClass $fassung, array $werte): array
    {
        return [
            'betreff' => Textsatz::betreff((string) $fassung->betreff, $werte),
            'html' => Textsatz::html((string) $fassung->text, $werte),
            'text' => Textsatz::text((string) $fassung->text, $werte),
        ];
    }

    /**
     * @param  array{betreff: string, html: string, text: string}  $inhalt
     * @return array{betreff: string, html: string, text: string}
     */
    private static function mitGirocode(array $inhalt, string $giro): array
    {
        $block = Girocodeerzeugung::mailblock($giro);

        return ['betreff' => $inhalt['betreff'], 'html' => $inhalt['html'].$block['html'], 'text' => $inhalt['text'].$block['text']];
    }

    /** Nur Platzhalter, die es für den Zweck gibt, in Betreff und Text */
    public static function pruefen(string $betreff, string $text, string $zweck): void
    {
        $unbekannt = Platzhalter::unbekannt($betreff."\n".$text, $zweck);
        if ($unbekannt !== []) {
            throw new \DomainException('Unbekannte Platzhalter: '.implode(', ', array_map(fn (string $p): string => '{{'.$p.'}}', $unbekannt))
                .'. Erlaubt sind: '.implode(', ', array_map(fn (string $p): string => '{{'.$p.'}}', array_keys(Platzhalter::fuer($zweck)))).'.');
        }
        $fehler = Platzhalter::bedingungsfehler($betreff) ?? Platzhalter::bedingungsfehler($text);
        if ($fehler !== null) {
            throw new \DomainException($fehler);
        }
    }

    /**
     * Eine E-Mail- und eine Briefvorlage desselben Zwecks zusammenlegen: Eine neue Vorlage für beide Kanäle übernimmt alle
     * Fassungen der gewählten, beide bisherigen werden abgelöst. Nichts wird geändert, Nachrichten verweisen weiter auf ihre Fassung.
     *
     * @param  int  $behalten  die Vorlage, deren Text künftig gilt
     */
    public function zusammenlegen(int $behalten, int $andere): int
    {
        $this->darfPflegen();

        return DB::transaction(function () use ($behalten, $andere): int {
            [$a, $b] = [$this->sperren($behalten), $this->sperren($andere)];
            if ($a->zweck !== $b->zweck || ! in_array([$a->kanal, $b->kanal], [['email', 'brief'], ['brief', 'email']], true)) {
                throw new \DomainException('Zusammenlegen lassen sich eine E-Mail- und eine Briefvorlage desselben Zwecks.');
            }
            if (DB::table('vorlage_fassung')->where('vorlage_id', $andere)->where('gilt_ab', '>', now()->toDateString())->exists()) {
                throw new \DomainException('Die Vorlage, deren Text entfällt, hat noch eine Fassung, die erst künftig gilt.');
            }
            $nichtPdf = DB::table('vorlage_fassung_anlage as x')->join('vorlage_fassung as f', 'f.id', '=', 'x.vorlage_fassung_id')
                ->join('dokument_version as d', 'd.dokument_id', '=', 'x.dokument_id')->where('f.vorlage_id', $behalten)
                ->whereRaw('f.version = (select max(y.version) from vorlage_fassung y where y.vorlage_id = f.vorlage_id)')
                ->where('d.mime', '<>', Anhaenge::PDF)->value('d.dateiname');
            if ($nichtPdf !== null) {
                throw new \DomainException('Eine Vorlage für Briefe kann nur PDF-Dateien als Anlage tragen; „'.$nichtPdf.'“ ist keine.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Vorlagen für E-Mail und Brief zusammenlegen', bezug: "vorlage:{$behalten}");
            $neu = $this->kopieren($behalten, (string) $a->zweck, self::BEIDE);
            $this->abloesen([$behalten, $andere]);

            return $neu;
        });
    }

    /**
     * Eine gemeinsame Vorlage trennen: je Kanal eine neue mit allen bisherigen Fassungen; die gemeinsame wird abgelöst.
     *
     * @return array{email: int, brief: int}
     */
    public function trennen(int $vorlageId): array
    {
        $this->darfPflegen();

        return DB::transaction(function () use ($vorlageId): array {
            $v = $this->sperren($vorlageId);
            if ($v->kanal !== self::BEIDE) {
                throw new \DomainException('Diese Vorlage gilt schon nur für einen Kanal.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Vorlage für E-Mail und Brief trennen', bezug: "vorlage:{$vorlageId}");
            $neu = ['email' => $this->kopieren($vorlageId, (string) $v->zweck, 'email'), 'brief' => $this->kopieren($vorlageId, (string) $v->zweck, 'brief')];
            $this->abloesen([$vorlageId]);

            return $neu;
        });
    }

    /**
     * Abgelöste Vorlagen (nach Trennen oder Zusammenlegen) mit ihrer letzten Fassung und dem Tag der Ablösung, neueste
     * zuerst. Sie bleiben, weil gesendete Nachrichten auf ihre Fassungen verweisen (Abgleich „Daten ohne Anzeige“).
     *
     * @return list<\stdClass> id, zweck_bezeichnung, kanal, bezeichnung, version, abgeloest_am
     */
    public function abgeloeste(): array
    {
        return array_values(DB::select(
            'select v.id, z.bezeichnung as zweck_bezeichnung, v.kanal, f.bezeichnung, f.version, v.abgeloest_am
               from vorlage v join kommunikationszweck z on z.schluessel = v.zweck
               join lateral (select x.bezeichnung, x.version from vorlage_fassung x where x.vorlage_id = v.id order by x.version desc limit 1) f on true
              where v.abgeloest_am is not null order by v.abgeloest_am desc, v.id desc',
        ));
    }

    /**
     * Eine eigene Vorlage nicht mehr anbieten (5.12.2026). Gelöscht wird nichts: Gesendete Nachrichten verweisen auf
     * ihre Fassungen, darum wird sie wie nach dem Trennen abgelöst und steht unter „Abgelöste Vorlagen“.
     */
    public function eigeneAbloesen(int $vorlageId): void
    {
        $this->darfEigenePflegen();
        DB::transaction(function () use ($vorlageId): void {
            $v = $this->sperren($vorlageId);
            if (! $v->eigen) {
                throw new \DomainException('Nur eigene Vorlagen lassen sich so ablösen; eine Standardvorlage ändert man mit einer neuen Fassung.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Eigene Vorlage nicht mehr anbieten', bezug: "vorlage:{$vorlageId}");
            $this->abloesen([$vorlageId]);
        });
    }

    /** Darf die angemeldete Person diese Vorlage pflegen? Eigene: wer Personen schreibt; Standard: wer Vorlagen pflegt */
    public function darfAendern(int $vorlageId): bool
    {
        $userId = (int) Auth::id();
        $recht = DB::table('vorlage')->where('id', $vorlageId)->value('eigen') ? Recht::NachrichtSchreiben : Recht::Rundmail;

        return $userId > 0 && $this->berechtigungen->darf($userId, $recht, now()->toDateString());
    }

    private function sperren(int $vorlageId): \stdClass
    {
        DB::select("select pg_advisory_xact_lock(hashtext('vorlage'), ?)", [$vorlageId]);
        $v = DB::table('vorlage')->where('id', $vorlageId)->first() ?? throw new \DomainException('Unbekannte Vorlage.');
        if ($v->abgeloest_am !== null) {
            throw new \DomainException('Diese Vorlage ist schon abgelöst. Bitte die Seite neu laden.');
        }

        return $v;
    }

    private function kopieren(int $vorlageId, string $zweck, string $kanal): int
    {
        $eigen = (bool) DB::table('vorlage')->where('id', $vorlageId)->value('eigen');
        $neu = (int) DB::table('vorlage')->insertGetId(['zweck' => $zweck, 'kanal' => $kanal, 'eigen' => $eigen]);
        foreach (DB::table('vorlage_fassung')->where('vorlage_id', $vorlageId)->orderBy('version')->get() as $f) {
            $werte = array_diff_key((array) $f, ['id' => 1, 'vorlage_id' => 1]);
            $werte['bezeichnung'] = (string) preg_replace('/ \(Brief\)$/', '', (string) $f->bezeichnung);
            $fassung = (int) DB::table('vorlage_fassung')->insertGetId(['vorlage_id' => $neu] + $werte);
            app(Anhaenge::class)->anFassung($fassung, app(Anhaenge::class)->derFassung((int) $f->id));
        }

        return $neu;
    }

    /** @param  list<int>  $ids */
    private function abloesen(array $ids): void
    {
        DB::table('vorlage')->whereIn('id', $ids)->update(['abgeloest_am' => DB::raw('now()')]);
    }

    /** @param  list<int>  $anhaenge */
    private function fassungEinfuegen(int $vorlageId, int $version, string $giltAb, string $bezeichnung, string $betreff, string $text, ?string $grund, int $userId, array $anhaenge = []): void
    {
        $fassungId = (int) DB::table('vorlage_fassung')->insertGetId([
            'vorlage_id' => $vorlageId, 'version' => $version, 'gilt_ab' => $giltAb, 'bezeichnung' => trim($bezeichnung),
            'betreff' => trim($betreff), 'text' => rtrim($text), 'aenderungsgrund' => $grund, 'erstellt_von' => $userId,
        ]);
        app(Anhaenge::class)->anFassung($fassungId, $anhaenge);
    }

    /**
     * Eigene Vorlagen legt jede Person an, die einzelnen Personen schreiben darf (5.12.2026), z. B. die Kasse für
     * wiederkehrende Einzelfälle. Sie ändern keine Automatik, darum reicht dieses Recht.
     */
    private function darfEigenePflegen(): int
    {
        $userId = (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.'));
        if (! $this->berechtigungen->darf($userId, Recht::NachrichtSchreiben, now()->toDateString())) {
            throw new \DomainException('Eigene Vorlagen legt an, wer das Recht „Nachrichten an einzelne Personen schreiben“ hat.');
        }

        return $userId;
    }

    private function darfPflegen(): int
    {
        $userId = (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.'));
        if (! $this->berechtigungen->darf($userId, Recht::Rundmail, now()->toDateString())) {
            throw new \DomainException('Vorlagen pflegt, wer das Recht „Rundmail an alle“ hat.');
        }

        return $userId;
    }
}
