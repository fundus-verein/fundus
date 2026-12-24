<?php

declare(strict_types=1);

namespace App\Postfach;

/**
 * Ein Postfach, aus dem Fundus Mails abholt (technische Konzeption 5.6: „Die Schnittstelle ist so
 * geschnitten, dass ein weiterer Postfachtyp nur einen zweiten Treiber braucht“). Gebaut ist IMAP
 * ({@see ImapPostfach}); in Tests ersetzt ein Treiber im Speicher den Mail-Server.
 *
 * Der Treiber kennt nur Orte und Bytes. Was eine Mail bedeutet, entscheidet {@see Postfachabruf}.
 */
interface Postfachtreiber
{
    /** UIDVALIDITY des Eingangsordners; ändert sie sich, sind alte UIDs wertlos (Message-ID bleibt maßgeblich) */
    public function uidValidity(): int;

    /**
     * UIDs der Mails im Eingangsordner, älteste zuerst.
     *
     * @return list<int>
     */
    public function eingang(): array;

    /** Größe der Mail in Byte, bevor sie abgeholt wird */
    public function groesse(int $uid): int;

    /** Die ganze Mail, wie sie beim Server liegt (Kopf und Körper), ohne sie als gelesen zu markieren */
    public function holen(int $uid): string;

    /** Die Mail in den Ordner „übernommen“ verschieben (nicht löschen) */
    public function uebernehmen(int $uid): void;

    /**
     * Mails im Ordner „übernommen“ löschen, die vor dem Stichtag eingegangen sind.
     *
     * @return int Zahl der gelöschten Mails
     */
    public function aufraeumen(\DateTimeImmutable $vor): int;

    /**
     * Name des Ordners „Gesendet“: der eingestellte, sonst der mit dem Kennzeichen \Sent (RFC 6154), sonst ein
     * üblicher Name. null, wenn es keinen gibt.
     */
    public function gesendetOrdner(): ?string;

    /**
     * Eine versendete Mail (roh, wie sie über SMTP hinausging) als gelesen in den Ordner „Gesendet“ legen.
     *
     * @return string der Ordner, in dem sie jetzt liegt
     */
    public function gesendetAblegen(string $roh, \DateTimeInterface $versendet): string;

    public function schliessen(): void;
}
