<?php

declare(strict_types=1);

namespace App\Postfach;

use App\Formulare\Kontaktantworten;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Nachrichten;
use App\Kommunikation\PersoenlicheNachrichten;
use App\Kommunikation\Testmail;
use App\Kommunikation\Vorlagen;
use App\Models\Eingangsmail;
use App\Models\User;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Eine Mail aus dem Vereinspostfach beantworten (Fachkonzept 11.3, 11.6).
 *
 * Die Antwort ist eine gewöhnliche Nachricht des Zwecks „antwort“: Momentaufnahme, Kanalwahl, Versand in
 * Wellen, Zustellereignisse und Eintrag im Kommunikationsverlauf wie bei jeder anderen. Dazu kommt der
 * Fadenbezug (In-Reply-To, References), damit das Mailprogramm des Empfängers sie in den Faden einsortiert.
 *
 * Zwei Sicherungen, weil Absender sich fälschen lassen:
 *  - Mit bestätigtem Partner geht die Antwort an die Adresse, die Fundus für den Partner kennt (Kanalwahl, mit
 *    Kommunikationssperre), nicht an die Absenderadresse der Mail.
 *  - Ohne bestätigten Partner (18.12.2026) geht sie an die Absenderadresse, aber
 *    ohne Vorlage und ohne Platzhalter: Anrede aus dem Absendernamen, eigener Text, Gruß mit dem Vereinsnamen. So
 *    verrät sie einem gefälschten Absender nichts aus Fundus. Sie ist gebaut wie die Antwort auf eine Kontaktanfrage
 *    (Nachrichten::ohneVorlage) und erscheint später im Verlauf des Partners, dem die Mail zugeordnet wird.
 *  - Auf Rückläufer, Abwesenheitsnotizen und andere Automatik antwortet Fundus nie (Mailschleifen).
 *
 * Geschrieben wird wie eine Mail am Partner (1.12.2026): Jede E-Mail-Vorlage taugt als Ausgangstext, „Antwort auf
 * E-Mail“ steht vorne; Anrede, Gruß und allgemeine Platzhalter stehen im bearbeitbaren Text, dazu Anhänge, Vorschau,
 * Testmail und „sofort versenden“ (PersoenlicheNachrichten). Die Nachricht trägt trotzdem immer den Zweck „antwort“ und
 * die Fassung der Antwort-Vorlage: Die Datenbank verlangt zu einer Antwort ihre Mail (nachricht_antwort_mit_mail), und
 * Sperren und Einwilligungen eines anderen Zwecks passen nicht zu einer Antwort auf eine Anfrage.
 *
 * Das Recht prüft die Oberfläche („Dokumente bearbeiten“); die Transaktion öffnet der Dienst selbst (E-07).
 */
final class Antworten
{
    public const string ZWECK = 'antwort';

    /** Obergrenze der Kette, die im Kopf References mitgeführt wird; ältere Glieder lassen Mailprogramme ohnehin weg */
    private const int LAENGSTE_KETTE = 20;

    public function __construct(
        private readonly Nachrichten $nachrichten,
        private readonly PersoenlicheNachrichten $persoenlich,
    ) {}

    /** Die E-Mail-Vorlage „Antwort auf E-Mail“, oder null, wenn es noch keine gibt */
    public function vorlage(): ?int
    {
        return app(Vorlagen::class)->jeKanal(self::ZWECK)['email'] ?? null;
    }

    /**
     * Alle heute gültigen E-Mail-Vorlagen als Ausgangstext, „Antwort auf E-Mail“ zuerst
     *
     * @return array<int, string> ID => Bezeichnung
     */
    public function auswahl(): array
    {
        return $this->persoenlich->auswahl('email', vorne: self::ZWECK);
    }

    /**
     * Betreff und Text als Ausgangspunkt im Dialog. Der Betreff ist immer „Re: …“ der beantworteten Mail, auch wenn
     * eine andere Vorlage den Text liefert; an der Stelle für den eigenen Text steht die Lücke ‹antworttext›.
     *
     * @return array{betreff: string, text: string}
     */
    public function entwurf(int $mailId, int $vorlageId): array
    {
        $original = $this->ohneAntwortpraefix((string) DB::table('eingangsmail')->where('id', $mailId)->value('betreff'));
        // {{antworttext}} bleibt ohne Wert und wird zur Lücke ‹antworttext›: Sie zeigt, wo der eigene Text hingehört, und
        // eine Antwort ohne eigenen Text lässt sich nicht erstellen (PersoenlicheNachrichten::pruefen)
        $entwurf = $this->persoenlich->entwurf($vorlageId, null, ['betreff_original' => $original]);

        return ['betreff' => $original === '' ? 'Re:' : 'Re: '.$original, 'text' => $entwurf['text']];
    }

    /**
     * @param  int|null  $vorlageId  die gewählte Vorlage (Ausgangstext; ihre festen Anhänge gelten als geprüft)
     * @param  list<int>  $anhaenge  Dokumente als Anhang, in dieser Reihenfolge
     * @param  list<int>  $hochgeladen  davon im Dialog hochgeladen
     * @param  bool  $sofort  gleich freigeben statt im Ausgang liegen lassen; nur ohne zweite Person
     * @return int die ID der Nachricht, die der Versand abschickt
     */
    public function senden(int $mailId, string $betreff, string $text, ?int $vorlageId = null, array $anhaenge = [], array $hochgeladen = [], bool $sofort = false): int
    {
        [$betreff, $text] = PersoenlicheNachrichten::pruefen($betreff, $text);
        $userId = (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.'));
        $ausgang = app(Ausgang::class);
        if ($sofort && ! $ausgang->sofortMoeglich()) {
            throw new \DomainException('Sofort versenden geht nicht: Nachrichten gibt eine zweite Person im Ausgang frei.');
        }
        // Zweck der Antwort: der der gewählten Vorlage, z. B. „kuendigungsbestaetigung“ (5.12.2026), damit Sperren und
        // die Liste „Kündigung ohne Bestätigung“ greifen. Eine allgemeine Vorlage (persönlich, Antwort) bleibt „antwort“.
        [$zweck, $antwortvorlage] = $this->zweckUndVorlage($vorlageId);
        $versionen = array_map(fn (\stdClass $v): int => $v->id, $this->persoenlich->anhaengePruefen('email', $vorlageId ?? $antwortvorlage, $anhaenge, $hochgeladen));

        return DB::transaction(function () use ($mailId, $betreff, $text, $zweck, $antwortvorlage, $versionen, $userId, $ausgang, $sofort): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'E-Mail beantworten', bezug: 'e-mail:'.$mailId);
            $mail = DB::table('eingangsmail')->where('id', $mailId)->lockForUpdate()->first();
            if (! $mail instanceof \stdClass) {
                throw new \DomainException('Diese Mail gibt es nicht.');
            }
            if ($mail->art !== 'normal') {
                throw new \DomainException('Auf Rückläufer, Abwesenheitsnotizen und automatische Mails antwortet Fundus nicht.');
            }
            if (! self::mitPartner($mail)) {
                throw new \DomainException('Diese Mail hat keinen bestätigten Partner: Die Antwort geht ohne Partner an die Absenderadresse, ohne Platzhalter.');
            }
            if (DB::table('nachricht')->where('eingangsmail_id', $mailId)->where('zweck', '<>', 'weiterleitung')->exists()) {
                throw new \DomainException('Diese Mail ist schon beantwortet worden.');
            }

            // Der bearbeitete Text ersetzt den der Fassung; die Werte des Zwecks stehen schon darin (leer für die Pflichtprüfung)
            $nachricht = $this->nachrichten->erzeugen(
                (int) $mail->partner_id, $zweck, ['email' => $antwortvorlage], now()->toDateString(),
                ['antworttext' => '', 'betreff_original' => $this->ohneAntwortpraefix((string) $mail->betreff)],
                antwortAuf: $this->faden($mail), eigenerText: ['betreff' => $betreff, 'text' => $text], anhaenge: $versionen,
            ) ?? throw new \DomainException('Für diesen Partner gibt es keine E-Mail-Adresse, an die Fundus schreiben darf (fehlt, unzustellbar oder gesperrt).');
            // Auch Antworten liegen erst im Ausgang (21.11.2026); „sofort versenden“ gibt sie gleich frei
            $ausgang->ablegen($nachricht, $userId);
            if ($sofort) {
                $ausgang->freigeben($userId, [$nachricht]);
            }

            return $nachricht;
        });
    }

    /** Hat die Mail einen bestätigten Partner? Sonst geht nur die Antwort ohne Partner (ohnePartnerSenden). */
    public static function mitPartner(\stdClass|Eingangsmail $mail): bool
    {
        return $mail->partner_id !== null && $mail->partner_geprueft_am !== null;
    }

    /**
     * Vorschlag für die Antwort ohne Partner: „Re: …“, Anrede mit dem Absendernamen, Lücke für den eigenen Text, Gruß
     * mit dem Vereinsnamen. Keine Vorlage, keine Platzhalter (18.12.2026).
     *
     * @return array{betreff: string, text: string, an: string}
     */
    public function ohnePartnerEntwurf(int $mailId): array
    {
        $mail = $this->ohnePartnerMail($mailId);
        $original = $this->ohneAntwortpraefix((string) $mail->betreff);
        $name = trim((string) $mail->absender_name);
        // Ein Name, der selbst eine Adresse ist („kim@example.org“), taugt nicht für die Anrede
        $anrede = $name === '' || str_contains($name, '@') ? 'Guten Tag' : 'Guten Tag '.$name;

        return [
            'betreff' => $original === '' ? 'Re:' : 'Re: '.$original,
            'text' => $anrede.",\n\n\n\nViele Grüße\n".app(Vereinsparameter::class)->wert('verein.name', now()->toDateString()),
            'an' => (string) $mail->absender_adresse,
        ];
    }

    /** @return array{betreff: string, html: string, text: string} die Antwort ohne Partner, wie sie hinausginge */
    public function ohnePartnerVorschau(int $mailId, string $betreff, string $text): array
    {
        $this->ohnePartnerMail($mailId);
        $mail = Kontaktantworten::inhalt($betreff, $text, now()->toDateString());

        return ['betreff' => $mail['betreff'], 'html' => $mail['inhalt_html'], 'text' => $mail['inhalt_text']];
    }

    /**
     * Antwort ohne Partner an die Absenderadresse in den Ausgang legen; mit $sofort gleich freigeben (nur ohne zweite Person).
     *
     * @return int die ID der Nachricht
     */
    public function ohnePartnerSenden(int $mailId, string $betreff, string $text, bool $sofort = false): int
    {
        $userId = (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.'));
        $ausgang = app(Ausgang::class);
        if ($sofort && ! $ausgang->sofortMoeglich()) {
            throw new \DomainException('Sofort versenden geht nicht: Nachrichten gibt eine zweite Person im Ausgang frei.');
        }
        $inhalt = Kontaktantworten::inhalt($betreff, $text, now()->toDateString());

        return DB::transaction(function () use ($mailId, $inhalt, $userId, $ausgang, $sofort): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'E-Mail ohne Partner beantworten', bezug: 'e-mail:'.$mailId);
            $mail = $this->ohnePartnerMail($mailId, sperren: true);
            $faden = $this->faden($mail);
            $id = $this->nachrichten->ohneVorlage(self::ZWECK, (string) $mail->absender_adresse, $inhalt, [
                'eingangsmail_id' => $faden['eingangsmail_id'], 'in_antwort_auf' => $faden['in_antwort_auf'], 'referenzen' => $faden['referenzen'],
            ]);
            $ausgang->ablegen($id, $userId);
            if ($sofort) {
                $ausgang->freigeben($userId, [$id]);
            }

            return $id;
        });
    }

    /** Die Mail, wenn sie sich ohne Partner beantworten lässt; sonst eine Meldung, warum nicht */
    private function ohnePartnerMail(int $mailId, bool $sperren = false): \stdClass
    {
        $abfrage = DB::table('eingangsmail')->where('id', $mailId);
        $mail = ($sperren ? $abfrage->lockForUpdate() : $abfrage)->first();
        if (! $mail instanceof \stdClass) {
            throw new \DomainException('Diese Mail gibt es nicht.');
        }
        if ($mail->art !== 'normal') {
            throw new \DomainException('Auf Rückläufer, Abwesenheitsnotizen und automatische Mails antwortet Fundus nicht.');
        }
        if (self::mitPartner($mail)) {
            throw new \DomainException('Diese Mail hat einen bestätigten Partner: Die Antwort geht an seine Adresse.');
        }
        if (! is_string($mail->absender_adresse) || filter_var($mail->absender_adresse, FILTER_VALIDATE_EMAIL) === false) {
            throw new \DomainException('Die Mail hat keine gültige Absenderadresse.');
        }
        if (DB::table('nachricht')->where('eingangsmail_id', $mailId)->where('zweck', '<>', 'weiterleitung')->exists()) {
            throw new \DomainException('Diese Mail ist schon beantwortet worden.');
        }

        return $mail;
    }

    /**
     * Die Antwort, wie sie hinausginge (Vorschau und Testmail); erzeugt keine Nachricht. Gesetzt mit der Antwort-Vorlage,
     * wie beim Senden, damit die Vorschau nicht etwa den GiroCode einer anderen gewählten Vorlage zeigt.
     *
     * @return array{betreff: string, html: string, text: string}
     */
    public function vorschau(int $mailId, string $betreff, string $text): array
    {
        $partner = DB::table('eingangsmail')->where('id', $mailId)->value('partner_id')
            ?? throw new \DomainException('Diese Mail hat noch keinen Partner.');

        return $this->persoenlich->mailVorschau((int) $partner, $betreff, $text, $this->vorlage()
            ?? throw new \DomainException('Es gibt noch keine E-Mail-Vorlage für den Zweck „Antwort auf eine E-Mail“.'));
    }

    /**
     * Die Antwort, wie sie hinausginge, als Testmail an die eigene Adresse (19.11.2026). Erzeugt keine Nachricht.
     *
     * @param  list<array{name: string, mime: string, inhalt: string}>  $anlagen
     * @return array{ok: bool, text: string}
     */
    public function testmail(int $mailId, string $betreff, string $text, User $an, array $anlagen = []): array
    {
        try {
            $v = $this->vorschau($mailId, $betreff, $text);
        } catch (\DomainException $e) {
            return ['ok' => false, 'text' => $e->getMessage()];
        }

        return app(Testmail::class)->senden($an, $v['betreff'], $v['html'], $v['text'], $anlagen);
    }

    /**
     * Fadenbezug einer Antwort auf diese Mail (auch für die automatische Kündigungsbestätigung, Anlassnachrichten)
     *
     * @return array{eingangsmail_id: int, in_antwort_auf: ?string, referenzen: list<string>}
     */
    public function faden(\stdClass $mail): array
    {
        // Eine Kennung „sha256:…“ hat Fundus selbst gebildet, weil die Mail keine hatte: Sie gehört in keinen Kopf
        $id = str_starts_with((string) $mail->message_id, 'sha256:') ? null : (string) $mail->message_id;
        if ($id === null) {
            return ['eingangsmail_id' => (int) $mail->id, 'in_antwort_auf' => null, 'referenzen' => []];
        }

        $bisher = DB::selectOne('select array_to_json(referenzen) as liste from eingangsmail where id = ?', [$mail->id]);
        /** @var list<string> $kette */
        $kette = json_decode((string) $bisher?->liste, true, 512, JSON_THROW_ON_ERROR);
        $kette = array_values(array_unique([...$kette, $id]));

        return ['eingangsmail_id' => (int) $mail->id, 'in_antwort_auf' => $id, 'referenzen' => array_slice($kette, -self::LAENGSTE_KETTE)];
    }

    /**
     * Zweck und Vorlage der Antwort: Eine Vorlage mit fachlichem Zweck (Kündigungsbestätigung …) gibt ihn der Antwort mit;
     * sonst Zweck „antwort“ mit der Vorlage „Antwort auf E-Mail“.
     *
     * @return array{0: string, 1: int}
     */
    private function zweckUndVorlage(?int $vorlageId): array
    {
        $zweck = $vorlageId === null ? null : DB::table('vorlage')->where('id', $vorlageId)->value('zweck');
        if ($vorlageId !== null && is_string($zweck) && ! in_array($zweck, [self::ZWECK, PersoenlicheNachrichten::ZWECK], true)) {
            return [$zweck, $vorlageId];
        }

        return [self::ZWECK, $this->vorlage()
            ?? throw new \DomainException('Es gibt noch keine E-Mail-Vorlage für den Zweck „Antwort auf eine E-Mail“. Bitte unter Vorlagen anlegen oder die Mustertexte übernehmen.')];
    }

    /** Betreff ohne „Re:“, und ohne „WG:/Fwd:“ einer Weiterleitung an den Verein (5.12.2026): „Re: Kündigung“ statt „Re: WG: Kündigung“ */
    private function ohneAntwortpraefix(string $betreff): string
    {
        return trim((string) preg_replace('/^(\s*(re|aw|antwort|wg|fwd?|weitergeleitet)\s*:\s*)+/iu', '', $betreff));
    }
}
