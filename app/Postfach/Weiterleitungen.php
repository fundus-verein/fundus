<?php

declare(strict_types=1);

namespace App\Postfach;

use App\Dokumente\Sichtbarkeit;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Nachrichten;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Eine eingegangene Mail weiterleiten (Fachkonzept 11.6; 24.11.2026, Entscheidung
 * „Auch freie Adresse“): an einen Benutzer, einen Partner oder eine eingetippte Adresse, etwa den Steuerberater.
 *
 * Die Mail geht unverändert als Anlage (.eml) weiter, so bleiben Kopf, Text und alle Anhänge vollständig, und der
 * Empfänger sieht sie in seinem Mailprogramm wie das Original. Davor steht ein kurzer Begleittext und, damit man es auch
 * ohne die Anlage versteht, Absender, Datum und Betreff der Originalmail.
 *
 * Seit 2.12.2026 (Datenmodell-Durchsicht, Befund 3) ist eine Weiterleitung eine `nachricht` mit dem Zweck
 * `weiterleitung`: ohne Vorlage und Kanalwahl, Partner nur, wenn er der Empfänger ist. Die .eml hängt als genaue
 * Dokumentversion in `nachricht_anlage`; der Versand prüft ihre Prüfsumme (Anhaenge::dateien), passt sie nicht, geht
 * nichts hinaus. Freigeben, verwerfen, bearbeiten und versenden geht wie bei jeder Einzelnachricht über den Ausgang
 * und die Versandwelle. Weiterleiten darf nur, wer die Mail sehen darf (Dokumentklasse, 4.3); das Recht
 * „Dokumente bearbeiten“ prüft die Oberfläche.
 */
final class Weiterleitungen
{
    public const string ZWECK = 'weiterleitung';

    public function __construct(
        private readonly Ausgang $ausgang,
        private readonly Nachrichten $nachrichten,
        private readonly Sichtbarkeit $sichtbarkeit,
    ) {}

    /**
     * Eine Weiterleitung in den Ausgang legen; mit $sofort gleich freigeben, wenn keine zweite Person nötig ist.
     *
     * @param  ?int  $partnerId  Empfänger ist ein Partner (Adresse kommt vom Aufrufer, meist seine E-Mail-Adresse)
     * @param  ?int  $benutzerId  Empfänger ist ein Benutzer von Fundus (Anmelde-Adresse)
     * @return int die ID der Nachricht
     */
    public function anlegen(int $mailId, string $ziel, ?int $partnerId, ?int $benutzerId, ?string $begleittext, int $von, bool $sofort = false): int
    {
        $ziel = trim($ziel);
        if (filter_var($ziel, FILTER_VALIDATE_EMAIL) === false) {
            throw new \DomainException('„'.$ziel.'“ ist keine gültige E-Mail-Adresse.');
        }
        if ($partnerId !== null && $benutzerId !== null) {
            throw new \DomainException('Bitte entweder einen Partner oder einen Benutzer wählen.');
        }
        $mail = DB::table('eingangsmail as e')->join('dokument as d', 'd.id', '=', 'e.dokument_id')->where('e.id', $mailId)->first(['d.id', 'd.dokumentklasse']);
        if (! $mail instanceof \stdClass || ! $this->sichtbarkeit->darfDokumentSehen($von, (int) $mail->id)) {
            throw new \DomainException('Diese Mail gibt es nicht oder du darfst sie nicht sehen.');
        }
        if ($sofort && ! $this->ausgang->sofortMoeglich()) {
            throw new \DomainException('Sofort versenden geht nicht: Nachrichten gibt eine zweite Person im Ausgang frei.');
        }
        $begleittext = $begleittext !== null && trim($begleittext) !== '' ? trim($begleittext) : null;
        // Die .eml genau in der Fassung, die im Eingang liegt (erste Version: eine Mail wird nie neu hochgeladen)
        $eml = (int) DB::table('dokument_version')->where('dokument_id', $mail->id)->orderBy('nummer')->value('id');

        return DB::transaction(function () use ($mailId, $ziel, $partnerId, $benutzerId, $begleittext, $von, $sofort, $eml): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'E-Mail weiterleiten', bezug: 'e-mail:'.$mailId);
            $id = $this->nachrichten->ohneVorlage(self::ZWECK, $ziel, $this->inhalt($mailId, null, $begleittext, $von),
                ['partner_id' => $partnerId, 'user_id' => $benutzerId, 'eingangsmail_id' => $mailId], [$eml]);
            $this->ausgang->ablegen($id, $von);
            if ($sofort) {
                $this->ausgang->freigeben($von, [$id]);
            }

            return $id;
        });
    }

    /**
     * Die Zieladresse zum gewählten Empfänger: Benutzer mit seiner Anmelde-Adresse, Partner mit seiner heute gültigen
     * E-Mail-Adresse, sonst die eingetippte Adresse.
     *
     * @throws \DomainException wenn der Empfänger keine Adresse hat
     */
    public static function ziel(?int $partnerId, ?int $benutzerId, ?string $adresse): string
    {
        $ziel = match (true) {
            $benutzerId !== null => DB::table('users')->where('id', $benutzerId)->value('email'),
            $partnerId !== null => DB::scalar('select e.adresse from partner_email(?, ?::date) e where e.rang = 1 and e.zustellbar', [$partnerId, now()->toDateString()]),
            default => $adresse,
        };
        if ($ziel === null || trim((string) $ziel) === '') {
            throw new \DomainException($partnerId !== null ? 'Dieser Partner hat keine gültige E-Mail-Adresse.' : 'Bitte eine E-Mail-Adresse angeben.');
        }

        return trim((string) $ziel);
    }

    /** Betreff der Weiterleitung: „WG: “ vor dem Betreff der Mail, ohne doppelte Vorsilben */
    public static function betreff(string $betreff): string
    {
        $ohne = trim((string) preg_replace('/^(\s*(wg|fwd?|weitergeleitet)\s*:\s*)+/iu', '', $betreff));

        return 'WG: '.($ohne === '' ? '(ohne Betreff)' : $ohne);
    }

    /**
     * Die Mail, wie sie hinausgeht: Begleittext, darunter die Eckdaten der Originalmail, wie Mailprogramme eine
     * Weiterleitung einleiten. Beim Anlegen und beim Bearbeiten im Ausgang (Nachrichtbearbeitung); $betreff null = „WG: “
     * und der Betreff der Mail.
     *
     * @return array{betreff: string, inhalt_html: string, inhalt_text: string, quelltext: ?string}
     */
    public function inhalt(int $mailId, ?string $betreff, ?string $begleittext, int $von): array
    {
        $e = DB::table('eingangsmail')->where('id', $mailId)->first(['betreff', 'absender_adresse', 'absender_name', 'gesendet_am', 'empfangen_am'])
            ?? throw new \DomainException('Diese Mail gibt es nicht.');
        $vonName = DB::table('users')->where('id', $von)->value('name');
        $absender = $e->absender_name !== null && $e->absender_name !== ''
            ? $e->absender_name.' <'.$e->absender_adresse.'>' : (string) $e->absender_adresse;
        $datum = CarbonImmutable::parse((string) ($e->gesendet_am ?? $e->empfangen_am))->setTimezone((string) config('app.timezone'))->format('d.m.Y H:i');
        $begleittext = $begleittext !== null && trim($begleittext) !== '' ? trim($begleittext) : null;

        $text = trim(implode("\n", array_filter([
            $begleittext,
            $begleittext !== null ? '' : null,
            '-------- Weitergeleitete Nachricht --------',
            'Von: '.$absender,
            'Datum: '.$datum,
            'Betreff: '.((string) $e->betreff !== '' ? $e->betreff : '(ohne Betreff)'),
            '',
            'Die Nachricht hängt vollständig mit allen Anlagen an (.eml).'.($vonName !== null ? ' Weitergeleitet von '.$vonName.'.' : ''),
        ], fn (?string $zeile): bool => $zeile !== null)));
        $betreff = $betreff !== null && trim($betreff) !== '' ? trim($betreff) : self::betreff((string) $e->betreff);

        return ['betreff' => $betreff, 'inhalt_html' => nl2br(e($text)), 'inhalt_text' => $text, 'quelltext' => $begleittext];
    }
}
