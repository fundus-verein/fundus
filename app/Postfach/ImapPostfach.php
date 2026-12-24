<?php

declare(strict_types=1);

namespace App\Postfach;

use Webklex\PHPIMAP\Config;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;
use Webklex\PHPIMAP\Exceptions\AuthFailedException;

/**
 * IMAP-Treiber für das Vereinspostfach (E-16, technische Konzeption 5.6).
 *
 * Er benutzt nur die Protokollschicht der Bibliothek webklex/php-imap (reines PHP, keine
 * PHP-Erweiterung nötig), nicht deren Nachrichtenmodell: Das Parsen übernimmt {@see Mailleser}
 * aus der rohen Mail, damit Tests ohne Mail-Server mit .eml-Dateien arbeiten können.
 *
 * Eine Verbindung gilt für einen Lauf. Zuerst wird der Eingangsordner gewählt; erst wenn
 * {@see aufraeumen} gerufen wird, wechselt der Treiber in den Ordner „übernommen“. Jede Mail wird
 * mit BODY.PEEK geholt, damit sie im Postfach ungelesen bleibt, falls das Verschieben scheitert und
 * ein Mensch sie dort sieht.
 */
final class ImapPostfach implements Postfachtreiber
{
    private ?ImapProtocol $verbindung = null;

    private ?int $uidValidity = null;

    private string $gewaehlterOrdner = '';

    /** @var array<int, string> englische Monatskürzel, wie IMAP sie für SEARCH BEFORE verlangt (RFC 3501) */
    private const array MONATE = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun',
        7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
    ];

    /** @var list<string> übliche Namen des Gesendet-Ordners, falls der Server kein Kennzeichen \Sent liefert */
    private const array GESENDET_NAMEN = ['Sent', 'Gesendet', 'Gesendete Objekte', 'Gesendete Elemente', 'Sent Items', 'Sent Messages'];

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $verschluesselung,
        private readonly bool $zertifikatPruefen,
        private readonly string $benutzer,
        private readonly string $kennwort,
        private readonly string $ordnerEingang,
        private readonly string $ordnerUebernommen,
        private readonly string $ordnerGesendet = '',
    ) {
        if (! in_array($verschluesselung, ['ssl', 'starttls', 'keine'], true)) {
            throw new \InvalidArgumentException('POSTFACH_VERSCHLUESSELUNG ist ssl, starttls oder keine.');
        }
    }

    /** Der Treiber nach den Einstellungen der .env (config/postfach.php) */
    public static function ausEinstellungen(): self
    {
        $host = config('postfach.host');
        if (! is_string($host) || $host === '') {
            throw new \RuntimeException('Das Postfach ist nicht eingerichtet (POSTFACH_HOST fehlt in der .env).');
        }

        return new self(
            $host,
            (int) config('postfach.port'),
            (string) config('postfach.verschluesselung'),
            (bool) config('postfach.zertifikat_pruefen'),
            (string) config('postfach.benutzer'),
            (string) config('postfach.kennwort'),
            (string) config('postfach.ordner_eingang'),
            (string) config('postfach.ordner_uebernommen'),
            (string) config('postfach.ordner_gesendet'),
        );
    }

    public function uidValidity(): int
    {
        $this->ordnerWaehlen($this->ordnerEingang);

        return $this->uidValidity ?? 0;
    }

    public function eingang(): array
    {
        $this->ordnerWaehlen($this->ordnerEingang);
        $uids = $this->verbindung()->search(['ALL'])->data();

        // Der Server liefert die UIDs aufsteigend; sortiert wird trotzdem, weil die Reihenfolge der Abarbeitung zählt
        $uids = array_values(array_map('intval', is_array($uids) ? $uids : []));
        sort($uids);

        return $uids;
    }

    public function groesse(int $uid): int
    {
        $this->ordnerWaehlen($this->ordnerEingang);
        $antwort = $this->verbindung()->fetch(['RFC822.SIZE'], [$uid])->data();
        $eintrag = is_array($antwort) ? ($antwort[$uid] ?? null) : null;

        return (int) $eintrag;
    }

    public function holen(int $uid): string
    {
        $this->ordnerWaehlen($this->ordnerEingang);
        // Zwei Felder, damit die Bibliothek das Ergebnis je Feld ablegt: ein einzelnes Feld sucht sie unter dem
        // Namen der Anfrage (BODY.PEEK[]), der Server antwortet aber mit BODY[]
        $antwort = $this->verbindung()->fetch(['RFC822.SIZE', 'BODY.PEEK[]'], [$uid])->data();
        $eintrag = is_array($antwort) ? ($antwort[$uid] ?? null) : null;
        $roh = is_array($eintrag) ? ($eintrag['BODY[]'] ?? null) : null;
        if (! is_string($roh) || $roh === '') {
            throw new \RuntimeException("Die Mail mit der UID {$uid} lässt sich nicht lesen.");
        }

        return $roh;
    }

    public function uebernehmen(int $uid): void
    {
        $this->ordnerWaehlen($this->ordnerEingang);
        $this->ordnerAnlegenWennNoetig($this->ordnerUebernommen);

        // MOVE, wenn der Server es kann; die Bibliothek fällt sonst auf Kopieren, Löschen, Expunge zurück
        $antwort = $this->verbindung()->moveMessage($this->ordnerUebernommen, $uid);
        if (! $antwort->boolean()) {
            throw new \RuntimeException("Die Mail mit der UID {$uid} lässt sich nicht nach „{$this->ordnerUebernommen}“ verschieben.");
        }
    }

    public function aufraeumen(\DateTimeImmutable $vor): int
    {
        // Gibt es den Ordner noch nicht, wurde noch nie etwas übernommen
        if (! $this->ordnerVorhanden($this->ordnerUebernommen)) {
            return 0;
        }
        $this->ordnerWaehlen($this->ordnerUebernommen);

        $datum = $vor->format('j').'-'.self::MONATE[(int) $vor->format('n')].'-'.$vor->format('Y');
        $uids = $this->verbindung()->search(['BEFORE', $datum])->data();
        $uids = array_values(array_map('intval', is_array($uids) ? $uids : []));
        if ($uids === []) {
            return 0;
        }
        foreach ($uids as $uid) {
            $this->verbindung()->store(['\\Deleted'], $uid);
        }
        $this->verbindung()->expunge();

        return count($uids);
    }

    public function gesendetOrdner(): ?string
    {
        // Eingestellt: Den nimmt Fundus, auch wenn es ihn noch nicht gibt (gesendetAblegen legt ihn an)
        if ($this->ordnerGesendet !== '') {
            return $this->ordnerGesendet;
        }

        $ordnerliste = $this->verbindung()->folders('', '*')->data();
        $ordnerliste = is_array($ordnerliste) ? $ordnerliste : [];

        // Zuerst das Kennzeichen \Sent (RFC 6154): Es gilt unabhängig von Sprache und Namen, die der Webmailer zeigt
        foreach ($ordnerliste as $name => $angaben) {
            $kennzeichen = is_array($angaben) && is_array($angaben['flags'] ?? null) ? $angaben['flags'] : [];
            foreach ($kennzeichen as $k) {
                if (is_string($k) && strcasecmp($k, '\\Sent') === 0) {
                    return (string) $name;
                }
            }
        }

        // Sonst ein üblicher Name, auch unterhalb von INBOX (INBOX.Sent, INBOX/Gesendet)
        foreach (self::GESENDET_NAMEN as $ueblich) {
            foreach ($ordnerliste as $name => $angaben) {
                $trenner = is_array($angaben) && is_string($angaben['delimiter'] ?? null) && $angaben['delimiter'] !== '' ? $angaben['delimiter'] : '/';
                $teile = explode($trenner, (string) $name);
                if (strcasecmp((string) end($teile), $ueblich) === 0) {
                    return (string) $name;
                }
            }
        }

        return null;
    }

    public function gesendetAblegen(string $roh, \DateTimeInterface $versendet): string
    {
        $ordner = $this->gesendetOrdner();
        if ($ordner === null) {
            throw new \RuntimeException('Im Postfach gibt es keinen Ordner „Gesendet“. Bitte POSTFACH_ORDNER_GESENDET in der .env setzen.');
        }
        $this->ordnerAnlegenWennNoetig($ordner);

        // Als gelesen ablegen, mit dem Versandzeitpunkt als Eingangsdatum des Servers (RFC 3501, date-time)
        $datum = $versendet->format('d').'-'.self::MONATE[(int) $versendet->format('n')].'-'.$versendet->format('Y H:i:s O');
        $antwort = $this->verbindung()->appendMessage($ordner, $roh, ['\\Seen'], $datum);
        if (! $antwort->boolean()) {
            throw new \RuntimeException("Die gesendete Mail lässt sich nicht in „{$ordner}“ ablegen.");
        }

        return $ordner;
    }

    public function schliessen(): void
    {
        if ($this->verbindung !== null) {
            $this->verbindung->logout();
            $this->verbindung = null;
            $this->gewaehlterOrdner = '';
        }
    }

    private function verbindung(): ImapProtocol
    {
        if ($this->verbindung !== null) {
            return $this->verbindung;
        }

        $verbindung = new ImapProtocol(
            Config::make(['protocol' => 'imap']),
            $this->zertifikatPruefen,
            $this->verschluesselung === 'keine' ? false : $this->verschluesselung,
        );
        $verbindung->connect($this->host, $this->port);
        try {
            $verbindung->login($this->benutzer, $this->kennwort);
        } catch (AuthFailedException $e) {
            // Ohne eigene Meldung zeigt die Oberfläche nur „failed to authenticate“
            throw new \RuntimeException('Die Anmeldung am Postfach ist fehlgeschlagen: Benutzer oder Kennwort stimmen nicht (mehr).', 0, $e);
        }

        return $this->verbindung = $verbindung;
    }

    private function ordnerWaehlen(string $ordner): void
    {
        if ($this->gewaehlterOrdner === $ordner) {
            return;
        }
        $ergebnis = $this->verbindung()->selectFolder($ordner)->data();
        $this->gewaehlterOrdner = $ordner;
        if ($ordner === $this->ordnerEingang && is_array($ergebnis)) {
            $this->uidValidity = (int) ($ergebnis['uidvalidity'] ?? 0);
        }
    }

    private function ordnerVorhanden(string $ordner): bool
    {
        $ordnerliste = $this->verbindung()->folders('', $ordner)->data();

        return is_array($ordnerliste) && $ordnerliste !== [];
    }

    private function ordnerAnlegenWennNoetig(string $ordner): void
    {
        if (! $this->ordnerVorhanden($ordner)) {
            $this->verbindung()->createFolder($ordner);
        }
    }
}
