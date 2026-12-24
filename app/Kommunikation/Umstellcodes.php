<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Lastschrift\Kontoaenderungen;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Portal\Aenderungsmeldungen;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * „Post lieber per E-Mail?“ (Fachkonzept 11.4, 15.2; 24.11.2026): der persönliche Einmal-Code auf jedem Brief.
 *
 *   vorgesehen()  Bekommt ein Brief an diese Person am Versandtag einen Code? Steht als Ja/Nein im Satz des Briefs.
 *   erzeugen()    Beim Briefstapel: neuer Code für genau diesen Brief, mit Link, Kurzlink und QR-Grafik.
 *   finden()      Der offene, noch gültige Code zu einer Eingabe (oder null).
 *   einloesen()   Nach der Bestätigung per Link: E-Mail-Adresse an die Person, allgemeine Vorgabe „E-Mail“ ab heute.
 *
 * Der Code entsteht erst beim Druck (Briefstapel), nicht schon mit der Nachricht: Die Nachricht ist eine
 * Momentaufnahme, die im Kommunikationsverlauf jeder sieht, der die Person sehen darf. Dort ist der Code darum
 * unkenntlich wie die Links in Systemmails (11.3). Gespeichert wird nur sein Hash.
 */
final class Umstellcodes
{
    /** Zeichen des Codes: ohne 0/O, 1/I/L und U, damit sich beim Abtippen nichts verwechseln lässt */
    public const string ZEICHEN = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** Länge des Codes: 30^10 ≈ 2^49 Möglichkeiten; mit der Drosselung der Portalseite nicht zu erraten (Schutzregel, fest) */
    public const int LAENGE = 10;

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Kanalwahl $kanalwahl,
        private readonly Kontoaenderungen $konto,
    ) {}

    /**
     * Ein Brief bekommt den Code, wenn der Verein ihn eingeschaltet hat, das Portal am Versandtag erreichbar ist und
     * die Person nicht ohnehin allgemein per E-Mail Post bekommt (Entscheidung „Alle, außer schon E-Mail gewählt“):
     * Kommt ein Brief trotz E-Mail, verlangt ihn der Zweck, und ein Code wäre sinnlos.
     */
    public function vorgesehen(int $partnerId, string $versandtag): bool
    {
        return in_array(true, $this->angebot($partnerId, $versandtag), true);
    }

    /**
     * Was der Code dieser Person anbietet: Post per E-Mail und, wenn sie ihren Beitrag selbst zahlt, ein Lastschriftmandat
     * (25.11.2026: ein Code, der beides abfragt). Ohne Text des Vereins für das Mandat bleibt es bei der E-Mail.
     *
     * @return array{email: bool, mandat: bool}
     */
    public function angebot(int $partnerId, string $tag): array
    {
        if (! $this->eingeschaltet($tag)) {
            return ['email' => false, 'mandat' => false];
        }

        return ['email' => $this->kanalwahl->fuer($partnerId, 'alle', $tag)->kanal !== 'email',
            'mandat' => filled($this->parameter->wert('kommunikation.qr_text_mandat', $tag)) && $this->konto->fehltMandat($partnerId, $tag)];
    }

    /** Vereinsparameter an und Portal erreichbar: Ohne Portal führte der Code ins Leere. */
    public function eingeschaltet(string $tag): bool
    {
        return $this->parameter->wert('kommunikation.qr_email_statt_brief', $tag) === true
            && $this->parameter->wert('portal.aktiv', $tag) === true;
    }

    /**
     * Neuer Code für einen Brief. Gibt die Angaben für den Satz zurück (Link, Kurzlink, Code, Text) und die
     * QR-Grafik als SVG. Läuft in der Transaktion des Briefstapels; ohne die gibt es keinen Code.
     *
     * @return array{satz: array{link: string, kurzlink: string, code: string, text: string}, svg: string}
     */
    public function erzeugen(int $nachrichtId, int $partnerId, string $tag): array
    {
        $code = '';
        for ($i = 0; $i < self::LAENGE; $i++) {
            $code .= self::ZEICHEN[random_int(0, strlen(self::ZEICHEN) - 1)];
        }
        $monate = max(1, (int) $this->parameter->wert('kommunikation.qr_gueltig_monate', $tag));
        $bis = date('Y-m-d', (int) strtotime("{$tag} +{$monate} months"));

        DB::table('umstellcode')->insert([
            'nachricht_id' => $nachrichtId,
            'partner_id' => $partnerId,
            'code_hash' => self::hash($code),
            'gueltig_bis' => $bis,
        ]);

        $lesbar = self::lesbar($code);
        $link = route('portal.kurzweg', ['code' => $lesbar]);

        return [
            'satz' => [
                'link' => $link,
                'kurzlink' => self::kurzlink(),
                'code' => $lesbar,
                'text' => $this->text($tag, $this->angebot($partnerId, $tag)),
            ],
            'svg' => self::svg($link),
        ];
    }

    /**
     * Adresse zum Abtippen: der Kurzweg /p, mit https:// (27.11.2026: so erkennt jeder sofort eine Adresse).
     * Wie der QR-Code über die Route, damit beide mit eigener Portaladresse (PORTAL_URL) dorthin zeigen und nicht
     * auf die Verwaltung.
     */
    private static function kurzlink(): string
    {
        return route('portal.kurzweg');
    }

    /**
     * Was im Brief steht, wenn der Code nicht gedruckt wird (Vorschau, Kommunikationsverlauf): Text und Kurzlink
     * wie im Druck, statt des Codes ein Platzhalter. Die Vorlage zeichnet dann ein graues Feld statt der Grafik.
     *
     * @return array{link: null, kurzlink: string, code: string, text: string}
     */
    public function platzhalter(string $tag, bool $email = true, bool $mandat = false): array
    {
        return [
            'link' => null,
            'kurzlink' => self::kurzlink(),
            'code' => 'XXXXX-XXXXX',
            'text' => $this->text($tag, ['email' => $email, 'mandat' => $mandat]),
        ];
    }

    /**
     * Der offene Code zu einer Eingabe: bekannt, nicht eingelöst, nicht abgelaufen. Leerzeichen, Bindestriche
     * und Kleinbuchstaben in der Eingabe sind egal.
     */
    public function finden(string $eingabe): ?\stdClass
    {
        $code = self::normalisiert($eingabe);
        if (strlen($code) !== self::LAENGE) {
            return null;
        }

        return DB::table('umstellcode as c')
            ->whereNull('c.eingeloest_am')
            ->where('c.code_hash', self::hash($code))
            ->where('c.gueltig_bis', '>=', now()->toDateString())
            ->first(['c.id', 'c.partner_id', 'c.gueltig_bis']);
    }

    /**
     * Ein Aufruf der Seite mit gültigem Code: nur die Anzahl je Jahr, ohne Person und Zeitpunkt (25.11.2026). Die Seite
     * zählt je Browsersitzung einmal.
     */
    public function aufrufZaehlen(): void
    {
        DB::statement('insert into umstellcode_aufruf (jahr, anzahl) values (?, 1) on conflict (jahr) do update set anzahl = umstellcode_aufruf.anzahl + 1', [now()->year]);
    }

    /**
     * Name der Person so gekürzt, dass er nur der Person selbst etwas sagt: „H. G. in Mannheim“. So sieht sie, dass
     * der Code ihrer ist, und wer einen Code findet, erfährt kaum etwas.
     */
    public function kurzname(int $partnerId): string
    {
        $name = DB::table('personenname')->where('partner_id', $partnerId)->whereRaw('gueltig @> current_date')->first(['vorname', 'nachname']);
        $teile = $name === null
            ? [(string) DB::table('organisationsname')->where('partner_id', $partnerId)->whereRaw('gueltig @> current_date')->value('name')]
            : [(string) $name->vorname, (string) $name->nachname];
        $kurz = implode(' ', array_filter(array_map(
            fn (string $t): string => trim($t) === '' ? '' : Str::upper(Str::substr(trim($t), 0, 1)).'.', $teile)));
        $ort = DB::scalar('select a.ort from partner_anschrift(?, ?::date) a where a.rang = 1', [$partnerId, now()->toDateString()]);

        return trim($kurz.($ort !== null ? ' in '.$ort : ''));
    }

    /**
     * Löst den Code ein (die Person hat den Link in der Mail an die neue Adresse angeklickt): Die Adresse kommt ab
     * heute an die Person, bestätigt; gibt es sie schon, gilt sie wieder als zustellbar und bestätigt. Die
     * allgemeine Vorgabe ist ab heute „E-Mail“ an diese Adresse und ersetzt spätere Vorgaben (die Person hat
     * gerade selbst gesagt, was künftig gelten soll). Briefe, die ein Zweck verlangt, bleiben Briefe (Kanalwahl 5.6).
     *
     * Quelle im Protokoll ist „Formular“, nicht „Portal“: Die Seite ist öffentlich, ohne Anmeldung (wie die Formulare in
     * 15.1). Die Regel „im Portal nur die eigenen Angaben“ hängt am angemeldeten Konto; hier sichert stattdessen die
     * Datenbank, dass die Adresse der Einlösung zur Person des Codes gehört (Trigger umstellcode_einloesung_pruefen).
     *
     * @throws \DomainException wenn der Code schon eingelöst oder abgelaufen ist
     */
    public function einloesen(int $codeId, string $email): void
    {
        $email = Str::lower(trim($email));
        $heute = now()->toDateString();

        // Vorher lesen: Jede bisherige Adresse erfährt von der neuen, falls jemand anderes den Brief abgefangen hat (N-02)
        $person = DB::table('umstellcode')->where('id', $codeId)->value('partner_id');
        $bisherige = $person === null ? [] : app(Aenderungsmeldungen::class)->bisherigeAdressen((int) $person);

        $partnerId = DB::transaction(function () use ($codeId, $email, $heute): int {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Formular, 'Post per E-Mail statt Brief (QR-Code)');
            // Zwei gleichzeitige Klicks auf denselben Link: der zweite wartet und sieht dann die Einlösung (den Rest
            // sichert die Datenbank: die Einlösung lässt sich nur einmal setzen, E-37)
            DB::select('select pg_advisory_xact_lock(hashtext(?), ?)', ['umstellcode', $codeId]);
            $code = DB::table('umstellcode')->where('id', $codeId)->first(['id', 'partner_id', 'gueltig_bis', 'eingeloest_am']);
            if ($code === null || $code->eingeloest_am !== null) {
                throw new \DomainException('Dieser Code wurde schon benutzt. Ihre Einstellung ist bereits gespeichert.');
            }
            if ((string) $code->gueltig_bis < $heute) {
                throw new \DomainException('Dieser Code ist abgelaufen. Bitte wenden Sie sich an den Verein.');
            }
            $partnerId = (int) $code->partner_id;

            return Kontext::vorrang(Aenderungsart::Fortschreibung, Quelle::Formular, 'Post per E-Mail statt Brief (QR-Code)', null,
                function () use ($codeId, $partnerId, $email, $heute): int {
                    $verwaltung = app(Partnerverwaltung::class);
                    $anker = DB::scalar('select email_adresse_id from partner_zur_email(?, ?::date) where partner_id = ?', [$email, $heute, $partnerId]);
                    $anker = $anker === null ? $verwaltung->emailHinzufuegen($partnerId, $heute, $email) : (int) $anker;
                    $verwaltung->fortschreiben(Merkmalsgruppe::Email, $anker, $heute,
                        ['bestaetigt_am' => now()->toDateTimeString(), 'unzustellbar_seit' => null],
                        Folgezustaende::Erhalten, 'Adresse per Link bestätigt (QR-Code auf einem Brief)');
                    app(Kommunikationsvorgaben::class)->setzen($partnerId, 'alle', $heute, 'email', emailAdresseId: $anker,
                        folge: Folgezustaende::Ersetzen, kommentar: 'Selbst gewählt über den QR-Code auf einem Brief');
                    DB::table('umstellcode')->where('id', $codeId)->update(['eingeloest_am' => DB::raw('now()'), 'eingeloest_email_adresse_id' => $anker]);

                    return $partnerId;
                });
        });

        app(Aenderungsmeldungen::class)->melden($partnerId, 'Post per E-Mail', [
            "Neue Adresse für Post vom Verein: {$email}",
            'Gilt ab: '.Anzeige::datum($heute),
            'Briefe kommen nur noch, wenn eine Mitteilung schriftlich sein muss.',
        ], [$email, ...$bisherige]);
    }

    /** Groß, ohne Trenner: so wird gehasht */
    public static function normalisiert(string $eingabe): string
    {
        return (string) preg_replace('/[^0-9A-Z]/', '', Str::upper($eingabe));
    }

    /** „ABCDE-FGHJK“: in zwei Fünfergruppen, wie im Brief */
    public static function lesbar(string $code): string
    {
        return substr($code, 0, 5).'-'.substr($code, 5);
    }

    public static function hash(string $code): string
    {
        return hash('sha256', self::normalisiert($code));
    }

    /** QR-Grafik als SVG (bacon/bacon-qr-code, ohne Imagick); mit schmaler Ruhezone, das Feld im Brief ist weiß */
    public static function svg(string $inhalt): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd)))->writeString($inhalt);
    }

    /** @param  array{email: bool, mandat: bool}  $angebot */
    private function text(string $tag, array $angebot): string
    {
        $mandat = $angebot['mandat'] ? trim((string) $this->parameter->wert('kommunikation.qr_text_mandat', $tag)) : '';

        return $mandat !== '' && ! $angebot['email'] ? $mandat.' Code scannen oder Adresse öffnen und Code eingeben.'
            : trim($mandat.' '.trim((string) $this->parameter->wert('kommunikation.qr_text', $tag)));
    }
}
