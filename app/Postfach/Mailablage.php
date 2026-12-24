<?php

declare(strict_types=1);

namespace App\Postfach;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Hochladegrenzen;
use App\Support\Datenbank\Feldliste;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Eine E-Mail im DMS ablegen (Fachkonzept 11.6, 11.7): die .eml unverändert als Dokument, jede brauchbare Anlage
 * (PDF, Bild, XML) als eigenes Dokument, dazu der Eintrag `eingangsmail` mit Absender, Betreff und Fadenbezug.
 *
 * Zwei Wege führen hierher und laufen gleich:
 *  - der Abruf des Vereinspostfachs ({@see Postfachabruf}),
 *  - das Hochladen einer .eml, z. B. aus Thunderbird oder Outlook gesichert (24.11.2026;
 *    Entscheidung „Anlagen wie beim Postfach als eigene Dokumente“). Eine hochgeladene Mail steht danach wie eine
 *    abgeholte im Maileingang, lässt sich zuordnen, beantworten und überall ansehen.
 *
 * Die .eml bleibt das Original und der Beleg; Fundus legt kein PDF daraus ab (Entscheidung 24.11.2026; GoBD: das maschinell auswertbare Original aufbewahren, eine Umwandlung wäre nur
 * eine Zusatzfassung). Die Ansicht liest bei jedem Öffnen frisch aus der .eml ({@see Mailansicht}).
 *
 * Jede Mail gibt es genau einmal (I36): Kennt Fundus die Message-ID schon, entsteht nichts. Das greift auch, wenn
 * dieselbe Mail aus zwei Programmen gesichert wurde und die Dateien deshalb nicht Byte für Byte gleich sind; die
 * Prüfsumme allein würde das nicht erkennen.
 */
final class Mailablage
{
    /** Name im Feld `eingangsmail.postfach` für hochgeladene Mails; die aus dem Postfach tragen dessen Namen */
    public const string HOCHGELADEN = 'hochgeladen';

    /** Eingebettete Bilder unter dieser Größe sind Signaturlogos und Zählpixel, keine Dokumente */
    private const int KLEINSTES_EINGEBETTETES_BILD = 20 * 1024;

    /** Kopfzeilen, an denen Fundus eine Mail erkennt, wenn die Dateiart-Erkennung nur „Text“ sieht */
    private const string KOPFZEILE = '/^(From|Date|Subject|Message-ID|Received|Return-Path|MIME-Version|To|Delivered-To):/mi';

    public function __construct(
        private readonly Mailleser $leser,
        private readonly Dokumente $dokumente,
        private readonly Absenderzuordnung $zuordnung,
        private readonly Zustellfehler $zustellfehler,
        private readonly Fadenbezug $fadenbezug,
    ) {}

    /**
     * Ist die Datei eine E-Mail? Am Inhalt geprüft, nicht an der Endung: Die Dateiart-Erkennung meldet eine Mail als
     * „message/rfc822“, oft aber nur als Text. Dann zählt eine .eml-Datei, deren Kopf mit Mail-Kopfzeilen beginnt.
     */
    public static function istMail(string $pfad, string $name): bool
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($pfad);
        if ($mime === Dokumente::MAIL_TYP) {
            return true;
        }
        if (! str_ends_with(strtolower($name), '.eml') || ! str_starts_with($mime, 'text/')) {
            return false;
        }
        $anfang = (string) file_get_contents($pfad, false, null, 0, 16 * 1024);
        // Nur der Kopf zählt: alles vor der ersten Leerzeile
        $kopf = preg_split('/\R\R/', $anfang, 2)[0] ?? '';

        return preg_match_all(self::KOPFZEILE, $kopf) >= 2;
    }

    /**
     * Eine hochgeladene .eml ablegen, in eigener Transaktion.
     *
     * @param  ?int  $partnerId  beim Hochladen an einem Partner: Die Zuordnung hat ein Mensch gewählt und gilt als geprüft
     * @return int die ID des .eml-Dokuments
     *
     * @throws \DomainException kaputt, zu groß oder schon vorhanden (mit Nummer des vorhandenen Dokuments)
     */
    public function hochladen(string $pfad, string $eingangsdatum, Eingangsweg $eingangsweg = Eingangsweg::Upload, ?string $dokumentklasse = null, ?int $partnerId = null, Bezugsrolle $rolle = Bezugsrolle::Betrifft): int
    {
        if ((int) filesize($pfad) > Hochladegrenzen::mail()) {
            throw new \DomainException('Die E-Mail ist größer als '.intdiv(Hochladegrenzen::mail(), 1024 * 1024).' MB.');
        }
        $roh = (string) file_get_contents($pfad);
        try {
            $mail = $this->leser->lesen($roh);
        } catch (\Throwable) {
            throw new \DomainException('Die Datei lässt sich nicht als E-Mail lesen.');
        }
        unset($roh);
        $this->nichtDoppelt($mail->messageId);

        try {
            return DB::transaction(function () use ($pfad, $mail, $eingangsdatum, $eingangsweg, $dokumentklasse, $partnerId, $rolle): int {
                Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'E-Mail hochladen', 'e-mail:'.$mail->messageId);
                $mailId = $this->anlegen($pfad, $mail, self::HOCHGELADEN, null, null, $eingangsweg, $eingangsdatum, $dokumentklasse, $partnerId, $rolle);

                return (int) DB::table('eingangsmail')->where('id', $mailId)->value('dokument_id');
            });
        } catch (UniqueConstraintViolationException) {
            // Jemand anders hat dieselbe Mail im selben Augenblick abgelegt (I36)
            $this->nichtDoppelt($mail->messageId);

            throw new \DomainException('Diese E-Mail liegt schon in Fundus.');
        }
    }

    /**
     * Die Mail mit ihren Anlagen ablegen. Läuft in der Transaktion und im Vorgang des Aufrufers.
     *
     * @param  ?int  $partnerId  von einem Menschen gewählt (Hochladen am Partner); sonst schlägt Fundus nach der Absenderadresse vor
     * @return int die ID der neuen Eingangsmail
     */
    public function anlegen(
        string $datei,
        Mail $mail,
        string $postfach,
        ?int $uidValidity,
        ?int $uid,
        Eingangsweg $eingangsweg,
        string $eingangsdatum,
        ?string $dokumentklasse = null,
        ?int $partnerId = null,
        Bezugsrolle $rolle = Bezugsrolle::Betrifft,
    ): int {
        // Vor dem Ablegen lesen: Danach liegt die Datei in der Ablage
        $ursprung = $partnerId === null && $mail->art === 'normal' ? $this->ursprungsabsender($datei, $mail) : null;
        $titel = 'E-Mail: '.($mail->betreff === '' ? '(ohne Betreff)' : $mail->betreff);
        $ausPostfach = $postfach !== self::HOCHGELADEN;

        // Der Dateiname hilft beim Herunterladen; er zeigt den Betreff in Kleinbuchstaben ohne Sonderzeichen
        $kennung = Str::slug(mb_substr($mail->betreff, 0, 60));
        $dokumentId = $this->dokumente->ablegen(
            $datei,
            ($kennung === '' ? 'mail' : $kennung).'.eml',
            mb_substr($titel, 0, 200),
            $eingangsweg,
            $eingangsdatum,
            // Rückläufer und Automatik brauchen keine Sichtung: Sie sind „Sonstiges“, nicht „neu“, und stehen nicht im Posteingang
            dokumentklasse: $dokumentklasse ?? ($mail->art === 'normal' ? null : 'sonstiges'),
            eMail: true,
        );

        $gewaehlt = $partnerId !== null;
        // Bei einer Weiterleitung an den Verein zählt der ursprüngliche Absender (5.12.2026), nicht wer weitergeleitet hat
        $partnerId ??= $this->zuordnung->partnerFuer($ursprung ?? $mail->absenderAdresse, $eingangsdatum);
        // Ein Rückläufer gehört zu der Nachricht, deren Message-ID er nennt; so steht er im Verlauf des Partners. Nur beim
        // Abruf: Eine nachträglich hochgeladene alte Bounce-Mail soll keine heute gültige Adresse sperren.
        $ruecklaeuferZu = $ausPostfach && $mail->zustellbericht !== null ? $this->zustellfehler->verbuchen($mail->zustellbericht, $eingangsdatum) : null;

        $mailId = (int) DB::table('eingangsmail')->insertGetId([
            'dokument_id' => $dokumentId, 'message_id' => $mail->messageId, 'postfach' => $postfach,
            'uid_validity' => $uidValidity, 'uid' => $uid,
            'absender_adresse' => $mail->absenderAdresse, 'absender_name' => $mail->absenderName,
            'betreff' => $mail->betreff, 'gesendet_am' => $mail->gesendetAm?->format('Y-m-d H:i:sP'),
            'in_antwort_auf' => $mail->inAntwortAuf, 'art' => $mail->art,
            'referenzen' => Feldliste::text($mail->referenzen),
            'partner_id' => $partnerId,
            'partner_quelle' => $partnerId === null ? null : ($gewaehlt ? 'manuell' : 'Absenderadresse'),
            'partner_geprueft_am' => $gewaehlt ? now() : null,
            // Antwort auf oder Rückläufer zu einer Nachricht von Fundus? Nur ein Hinweis für die Anzeige, keine Zuordnung
            'nachricht_id' => $ruecklaeuferZu ?? $this->fadenbezug->nachrichtZu($mail),
        ]);
        if ($partnerId !== null) {
            $this->dokumente->partnerBezug($dokumentId, $partnerId, $gewaehlt ? $rolle : Bezugsrolle::Betrifft);
        }

        foreach ($mail->anhaenge as $anhang) {
            $this->anhangAblegen($mailId, $mail, $anhang, $eingangsweg, $eingangsdatum, $partnerId);
        }

        return $mailId;
    }

    /** Der ursprüngliche Absender einer weitergeleiteten Mail (Ursprungsabsender), sonst null; ein Lesefehler stört die Ablage nicht */
    private function ursprungsabsender(string $datei, Mail $mail): ?string
    {
        try {
            $roh = (string) file_get_contents($datei);

            return app(Ursprungsabsender::class)->adresse(app(Mailansicht::class)->lesen($roh), $mail->absenderAdresse, $mail->betreff);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @throws \DomainException wenn Fundus die Mail schon hat, mit der Nummer ihres Dokuments */
    private function nichtDoppelt(string $messageId): void
    {
        $vorhanden = DB::table('eingangsmail')->where('message_id', $messageId)->value('dokument_id');
        if ($vorhanden !== null) {
            throw new \DomainException('Diese E-Mail liegt schon in Fundus (Dokument Nr. '.$vorhanden.'), gleiche Message-ID.');
        }
    }

    private function anhangAblegen(int $mailId, Mail $mail, Mailanhang $anhang, Eingangsweg $eingangsweg, string $eingangsdatum, ?int $partnerId): void
    {
        $zeile = [
            'eingangsmail_id' => $mailId, 'dateiname' => mb_substr($anhang->dateiname, 0, 250),
            'mime' => $anhang->mime, 'groesse' => $anhang->groesse(),
        ];

        $grund = null;
        if ($anhang->groesse() === 0) {
            $grund = 'Die Anlage ist leer.';
        } elseif ($anhang->eingebettet && str_starts_with((string) $anhang->mime, 'image/') && $anhang->groesse() < self::KLEINSTES_EINGEBETTETES_BILD) {
            $grund = 'Eingebettetes kleines Bild (Signatur, Logo); bleibt in der E-Mail erhalten.';
        }

        $dokumentId = null;
        if ($grund === null) {
            $zwischen = tempnam(sys_get_temp_dir(), 'fundus-anlage-');
            if ($zwischen === false || file_put_contents($zwischen, $anhang->inhalt) === false) {
                throw new \RuntimeException('Die Anlage lässt sich nicht zwischenspeichern.');
            }
            chmod($zwischen, 0600);
            try {
                $dokumentId = $this->dokumente->ablegen(
                    $zwischen, $anhang->dateiname,
                    mb_substr('Anlage '.$anhang->dateiname.' (E-Mail: '.($mail->betreff === '' ? 'ohne Betreff' : $mail->betreff).')', 0, 200),
                    $eingangsweg, $eingangsdatum,
                );
            } catch (\DomainException $e) {
                // Typ nicht erlaubt (z. B. Word, ZIP) oder zu groß: Die Datei bleibt in der .eml erhalten
                $grund = $e->getMessage().' Sie bleibt in der E-Mail erhalten.';
            } finally {
                @unlink($zwischen);
            }
        }

        DB::table('eingangsmail_anlage')->insert([...$zeile, 'dokument_id' => $dokumentId, 'uebersprungen_grund' => $dokumentId === null ? $grund : null]);
        if ($dokumentId !== null && $partnerId !== null) {
            $this->dokumente->partnerBezug($dokumentId, $partnerId);
        }
    }
}
