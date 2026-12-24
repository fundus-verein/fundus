<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Rechnungen\Girocodeerzeugung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Persönliche Nachricht an eine Person: Mail oder Brief direkt aus der Partneransicht (Fachkonzept 11.3; Wünsche
 * 20.11.2026). Man wählt eine Vorlage als Ausgangstext, z. B. „Kündigungsbestätigung“ oder die leere
 * „Persönliche Nachricht“, und bearbeitet Betreff und Text frei. Platzhalter wie {{briefanrede}} oder
 * {{mitglied_bis}} im bearbeiteten Text setzt Fundus beim Erzeugen ein (nur die allgemeinen aus Platzhalter::KATALOG,
 * weil es für eine Einzelnachricht keinen Bereich gibt, der Werte wie Beträge oder Mandate liefert).
 *
 * Die Nachricht trägt Zweck und Fassung der gewählten Vorlage, damit der Kommunikationsverlauf „Kündigungsbestätigung“
 * zeigt und Sperren und Einwilligungen des Zwecks greifen (Kanalwahl::fuerKanal). Danach läuft alles wie bei jeder
 * Nachricht: Momentaufnahme in `nachricht`. Sie liegt dann im Ausgang (App\Kommunikation\Ausgang) und geht erst nach der
 * Freigabe hinaus (Mail im nächsten Versand, Brief bei den Einzelbriefen des Briefstapels); mit „sofort versenden“
 * gibt die schreibende Person sie gleich selbst frei (21.11.2026).
 *
 * Recht: „Nachrichten an einzelne Personen schreiben“ (25.11.2026), damit auch die Kasse Mitgliedern schreiben kann.
 */
final class PersoenlicheNachrichten
{
    public const string ZWECK = 'persoenlich';

    public function __construct(
        private readonly Kanalwahl $kanalwahl,
        private readonly Nachrichten $nachrichten,
        private readonly Vorlagen $vorlagen,
        private readonly Berechtigungen $berechtigungen,
        private readonly Anhaenge $anhaenge,
    ) {}

    /** Wohin die Nachricht ginge, mit Grund, wenn sie nicht gehen kann */
    public function weg(int $partnerId, string $kanal, ?string $tag = null, string $zweck = self::ZWECK): Zustellweg
    {
        return $this->kanalwahl->fuerKanal($partnerId, $zweck, $tag ?? now()->toDateString(), self::kanal($kanal));
    }

    /** Die Vorlage „Persönliche Nachricht“ für den Kanal, oder null, wenn es noch keine gibt */
    public function vorlage(string $kanal): ?int
    {
        return $this->vorlageFuer($kanal, self::ZWECK);
    }

    /** Die neueste Vorlage eines Zwecks für den Kanal, z. B. die Kündigungsbestätigung nach dem Erfassen der Kündigung */
    public function vorlageFuer(string $kanal, string $zweck): ?int
    {
        return $this->vorlagen->jeKanal($zweck)[self::kanal($kanal)] ?? null;
    }

    /**
     * Vorlagen, die als Ausgangstext taugen: alle heute gültigen des Kanals, „Persönliche Nachricht“ zuerst, dann die übrigen
     * Standardvorlagen, dann die eigenen Vorlagen (5.12.2026), je nach Name. Auch Anlassvorlagen (Mahnung, Mitteilung
     * zur Zusammenführung …) sind wählbar (27.11.2026); was nur der Anlass weiß, steht im Entwurf als Lücke ‹…› (entwurf()).
     *
     * @param  string  $vorne  Zweck, dessen Standardvorlage zuerst steht; bei Antworten aus dem Posteingang „antwort“
     * @return array<int, string> ID => Bezeichnung
     */
    public function auswahl(string $kanal, ?string $tag = null, string $vorne = self::ZWECK): array
    {
        $auswahl = [];
        foreach ($this->auswahlzeilen($kanal, $tag, $vorne) as $z) {
            $auswahl[(int) $z->id] = (string) $z->bezeichnung;
        }

        return $auswahl;
    }

    /**
     * Dieselbe Auswahl für das Auswahlfeld, in Gruppen „Vorlagen“ und „Eigene Vorlagen“
     *
     * @return array<string, array<int, string>>
     */
    public function auswahlInGruppen(string $kanal, ?string $tag = null, string $vorne = self::ZWECK): array
    {
        $gruppen = [];
        foreach ($this->auswahlzeilen($kanal, $tag, $vorne) as $z) {
            $gruppen[$z->eigen ? 'Eigene Vorlagen' : 'Vorlagen'][(int) $z->id] = (string) $z->bezeichnung;
        }

        return $gruppen;
    }

    /** @return list<\stdClass> id, zweck, eigen, bezeichnung in der Reihenfolge der Auswahl */
    private function auswahlzeilen(string $kanal, ?string $tag, string $vorne): array
    {
        $tag ??= now()->toDateString();
        // Bezeichnung aus der am Tag gültigen Fassung, wie Vorlagen::fassung() sie wählt (spätester Beginn)
        $zeilen = DB::select(
            'select distinct on (v.id) v.id, v.zweck, v.eigen, f.bezeichnung from vorlage_waehlbar v
               join vorlage_fassung f on f.vorlage_id = v.id and f.gilt_ab <= ?::date
              where v.kanal = ? order by v.id, f.gilt_ab desc, f.version desc',
            [$tag, self::kanal($kanal)]);
        usort($zeilen, fn (\stdClass $a, \stdClass $b): int => [(bool) $a->eigen, $a->eigen || $a->zweck !== $vorne, mb_strtolower((string) $a->bezeichnung), $a->id]
            <=> [(bool) $b->eigen, $b->eigen || $b->zweck !== $vorne, mb_strtolower((string) $b->bezeichnung), $b->id]);

        return $zeilen;
    }

    /**
     * Betreff und Text der Vorlage als Ausgangspunkt im Textfeld. Bei „Persönliche Nachricht“ bleiben Betreff
     * und die Stelle für den eigenen Text leer, Anrede und Gruß stehen schon da. Bei einer Anlassvorlage werden die
     * Platzhalter, deren Wert nur der Anlass kennt, zur Lücke ‹name›; gesendet wird erst, wenn keine mehr übrig ist.
     * Bringt der Aufrufer die Werte mit ($werte, Platzhalter::einsetzen), stehen sie gleich im Text.
     *
     * @param  array<string, string>  $werte
     * @return array{betreff: string, text: string}
     */
    public function entwurf(int $vorlageId, ?string $tag = null, array $werte = []): array
    {
        $fassung = $this->vorlagen->fassung($vorlageId, $tag ?? now()->toDateString())
            ?? throw new \DomainException('Diese Vorlage hat heute noch keine gültige Fassung.');
        $zweck = (string) DB::table('vorlage')->where('id', $vorlageId)->value('zweck');
        // Mit Werten des Anlasses (z. B. Mandatsreferenz bei der Bitte um ein neues Mandat) stehen sie gleich im Entwurf
        $leer = fn (string $t): string => Platzhalter::einsetzen((string) preg_replace('/\{\{\s*(betreff|nachrichtentext)\s*\}\}/', '', $t), $zweck, $werte);

        return ['betreff' => trim($leer((string) $fassung->betreff)), 'text' => $leer((string) $fassung->text)];
    }

    /**
     * Die festen Anhänge der Vorlage als Vorschlag für den Dialog (Dokument-IDs); man kann sie dort abwählen.
     *
     * @return list<int>
     */
    public function vorgeschlageneAnhaenge(int $vorlageId, ?string $tag = null): array
    {
        $fassung = $this->vorlagen->fassung($vorlageId, $tag ?? now()->toDateString());

        return $fassung === null ? [] : $this->anhaenge->derFassung((int) $fassung->id);
    }

    /**
     * Gewählte Anhänge prüfen (Sichtbarkeit, Größe, bei Briefen nur PDF) und ihre Versionen liefern.
     *
     * @param  list<int>  $dokumentIds  gewählte Dokumente, in dieser Reihenfolge
     * @param  list<int>  $hochgeladen  davon im Dialog selbst hochgeladen (ohne Sichtprüfung)
     * @return list<\stdClass>
     */
    public function anhaengePruefen(string $kanal, ?int $vorlageId, array $dokumentIds, array $hochgeladen = []): array
    {
        $userId = (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.'));
        $vorlage = $this->vorlageZumKanal($kanal, $vorlageId);
        $versionen = $this->anhaenge->pruefen($dokumentIds, $userId, [...$hochgeladen, ...$this->vorgeschlageneAnhaenge($vorlage->id)],
            now()->toDateString(), $kanal === 'brief');
        if ($kanal === 'brief') {
            foreach ($versionen as $v) {
                if ($v->mime !== Anhaenge::PDF) {
                    throw new \DomainException('Ein Brief kann nur PDF-Dateien als Anlage tragen; „'.$v->dateiname.'“ ist keine.');
                }
            }
        }

        return $versionen;
    }

    /**
     * Erzeugt die Nachricht aus dem bearbeiteten Text.
     *
     * @param  int|null  $vorlageId  die gewählte Vorlage (Ausgangstext); null = „Persönliche Nachricht“
     * @param  list<int>  $anhaenge  Dokumente als Anhang (Fachkonzept 11.3), in dieser Reihenfolge
     * @param  list<int>  $hochgeladen  davon im Dialog hochgeladen
     * @param  bool  $sofort  gleich freigeben statt im Ausgang liegen lassen (21.11.2026); nur ohne zweite Person
     * @return int die ID der Nachricht
     */
    public function senden(int $partnerId, string $kanal, string $betreff, string $text, ?int $vorlageId = null, array $anhaenge = [], array $hochgeladen = [], bool $sofort = false): int
    {
        $userId = $this->darf();
        $ausgang = app(Ausgang::class);
        if ($sofort && ! $ausgang->sofortMoeglich()) {
            throw new \DomainException('Sofort versenden geht nicht: Nachrichten gibt eine zweite Person im Ausgang frei.');
        }
        [$betreff, $text] = self::pruefen($betreff, $text);
        $heute = now()->toDateString();
        $vorlage = $this->vorlageZumKanal($kanal, $vorlageId);
        $weg = $this->weg($partnerId, $kanal, $heute, $vorlage->zweck);
        if (! $weg->wirdVersendet()) {
            throw new \DomainException('So kann die Nachricht nicht gehen: '.$weg->ausgeschlossen.'.');
        }
        $versionen = array_map(fn (\stdClass $v): int => $v->id, $this->anhaengePruefen($kanal, $vorlage->id, $anhaenge, $hochgeladen));

        return DB::transaction(function () use ($partnerId, $kanal, $betreff, $text, $heute, $vorlage, $weg, $versionen, $userId, $ausgang, $sofort): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, Vorlagen::KANAL[$kanal].' an Person: '.$betreff, bezug: 'partner:'.$partnerId);

            // Die Werte der Platzhalter von „persoenlich“ stehen schon im Text; leer übergeben, damit die Pflichtprüfung passt
            $id = $this->nachrichten->erzeugen($partnerId, $vorlage->zweck, [$kanal => $vorlage->id], $heute,
                $vorlage->zweck === self::ZWECK ? ['betreff' => $betreff, 'nachrichtentext' => ''] : [], $weg,
                eigenerText: ['betreff' => $betreff, 'text' => $text], anhaenge: $versionen)
                ?? throw new \DomainException('Die Nachricht ließ sich nicht erzeugen.');
            // Erst in den Ausgang; „sofort versenden“ gibt sie in derselben Transaktion frei
            $ausgang->ablegen($id, $userId);
            if ($sofort) {
                $ausgang->freigeben($userId, [$id]);
            }

            return $id;
        });
    }

    /**
     * Der Brief als PDF, wie er gedruckt würde, mit den PDF-Anlagen dahinter; erzeugt nichts
     *
     * @param  list<int>  $anhaenge  Dokumentversionen (aus anhaengePruefen)
     * @param  list<array{pfad: string, name: string}>  $ungespeichert  im Dialog hochgeladene, noch nicht abgelegte PDF-Dateien
     */
    public function briefVorschau(int $partnerId, string $betreff, string $text, ?int $vorlageId = null, array $anhaenge = [], array $ungespeichert = []): string
    {
        [$betreff, $text] = self::pruefen($betreff, $text, mitLuecken: true);
        $heute = now()->toDateString();
        $vorlage = $this->vorlageZumKanal('brief', $vorlageId);
        $weg = $this->weg($partnerId, 'brief', $heute, $vorlage->zweck);
        if (! $weg->wirdVersendet()) {
            throw new \DomainException('Ein Brief kann nicht gehen: '.$weg->ausgeschlossen.'.');
        }
        $fassung = $this->vorlagen->fassung($vorlage->id, $heute)
            ?? throw new \DomainException('Die Briefvorlage hat heute noch keine gültige Fassung.');
        $inhalt = $this->vorlagen->nachFassung((int) $fassung->id, $heute, $partnerId, 'brief', eigenerText: ['betreff' => $betreff, 'text' => $text]);

        return Briefsatz::pdf(Briefsatz::satz($partnerId, (int) $weg->anschriftId, $heute, $inhalt['betreff'], $inhalt['bloecke']) + Briefsatz::girocode($vorlage->zweck, $partnerId, [], $heute), 'Vorschau: '.$inhalt['betreff'], $heute, $anhaenge, $ungespeichert);
    }

    /**
     * Die Mail, wie sie hinausginge, für die Testmail an die eigene Adresse
     *
     * @return array{betreff: string, html: string, text: string}
     */
    public function mailVorschau(int $partnerId, string $betreff, string $text, ?int $vorlageId = null): array
    {
        [$betreff, $text] = self::pruefen($betreff, $text, mitLuecken: true);
        $heute = now()->toDateString();
        $werte = ['brief' => ''] + app(Platzhalter::class)->werte($partnerId, $heute);
        $betreff = Textsatz::betreff($betreff, $werte);
        $giro = Briefsatz::girocode($this->vorlageZumKanal('email', $vorlageId)->zweck, $partnerId, [], $heute)['giro']['inhalt'] ?? null;
        $block = $giro === null ? ['html' => '', 'text' => ''] : Girocodeerzeugung::mailblock($giro);

        return ['betreff' => $betreff, 'html' => Textsatz::email(Textsatz::html($text, $werte).$block['html'], $betreff, $heute, $partnerId), 'text' => Textsatz::text($text, $werte).$block['text']];
    }

    /** @return object{id: int, zweck: string} */
    private function vorlageZumKanal(string $kanal, ?int $vorlageId): object
    {
        $vorlageId ??= $this->vorlage(self::kanal($kanal)) ?? throw new \DomainException('Es gibt noch keine '.Vorlagen::KANAL[$kanal]
            .'-Vorlage „Persönliche Nachricht“. Bitte unter Post & Dokumente › Texte › Mustertexte übernehmen.');
        if (! array_key_exists($vorlageId, $this->auswahl($kanal))) {
            throw new \DomainException('Diese Vorlage passt nicht zu einer '.Vorlagen::KANAL[$kanal].' an eine Person.');
        }

        return (object) ['id' => $vorlageId, 'zweck' => (string) DB::table('vorlage')->where('id', $vorlageId)->value('zweck')];
    }

    /** @return 'email'|'brief' */
    private static function kanal(string $kanal): string
    {
        return match ($kanal) {
            'email', 'brief' => $kanal,
            default => throw new \InvalidArgumentException("Unbekannter Kanal: {$kanal}"),
        };
    }

    /**
     * Betreff und Text prüfen; auch für Antworten aus dem Posteingang (App\Postfach\Antworten)
     *
     * @param  bool  $mitLuecken  Vorschau und Testmail zeigen offene Lücken ‹…›, erst Erstellen verlangt sie ausgefüllt
     * @return array{0: string, 1: string}
     */
    public static function pruefen(string $betreff, string $text, bool $mitLuecken = false): array
    {
        $betreff = trim($betreff);
        $text = trim($text);
        if ($betreff === '' || $text === '') {
            throw new \DomainException('Bitte Betreff und Text eingeben.');
        }
        preg_match_all(Platzhalter::LUECKE, $betreff."\n".$text, $luecken);
        if ($luecken[0] !== [] && ! $mitLuecken) {
            throw new \DomainException('Bitte erst die Lücken im Text ausfüllen: '.implode(', ', array_unique($luecken[0])).'.');
        }
        // Nur die allgemeinen Platzhalter: Für Beträge, Mandate usw. gibt es bei einer Einzelnachricht keine Werte
        Vorlagen::pruefen($betreff, $text, '');

        return [$betreff, $text];
    }

    /** @return int der angemeldete Benutzer */
    private function darf(): int
    {
        $userId = (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.'));
        if (! $this->berechtigungen->darf($userId, Recht::NachrichtSchreiben, now()->toDateString())) {
            throw new \DomainException('Dafür fehlt das Recht „Nachrichten an einzelne Personen schreiben“.');
        }

        return $userId;
    }
}
