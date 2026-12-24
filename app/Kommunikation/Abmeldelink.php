<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Abmeldelink in jeder Nachricht, die nur mit Einwilligung oder bis zum Widerspruch gesendet werden darf
 * (Fachkonzept 11.3; Rundbrief, Veranstaltungseinladung, Spendenaufruf). Pflichtkommunikation und Antworten auf ein
 * Anliegen der Person (Spendendank, Antragskorrespondenz …) haben keinen: Dort gibt es nichts abzubestellen.
 *
 * Der Link gilt unbefristet (signierte Adresse ohne Ablauf): § 7 Abs. 3 UWG und Art. 21 Abs. 4 DSGVO verlangen, dass
 * der Widerspruch jederzeit und einfach möglich ist, auch aus einer alten Mail. Er bestellt den Einwilligungszweck ab
 * („Vereinsinformation“ deckt Rundbrief und Veranstaltungseinladung), nicht nur die einzelne Mail.
 */
final class Abmeldelink
{
    public function __construct(private readonly Einwilligungen $einwilligungen) {}

    /** Der Link für eine Nachricht an $partnerId mit Kommunikationszweck $zweck, null ohne Abmeldung */
    public function fuer(?int $partnerId, ?string $zweck): ?string
    {
        $einwilligungszweck = $partnerId === null || $zweck === null ? null : self::einwilligungszweck($zweck);

        return $einwilligungszweck === null ? null : URL::signedRoute('formulare.abbestellen', ['partner' => $partnerId, 'zweck' => $einwilligungszweck]);
    }

    /** Einwilligungszweck, den der Link abbestellt, oder null (Pflicht oder ohne Einwilligung) */
    public static function einwilligungszweck(string $kommunikationszweck): ?string
    {
        $z = DB::table('kommunikationszweck')->where('schluessel', $kommunikationszweck)->first(['pflicht', 'einwilligung_noetig', 'einwilligungszweck']);

        return $z === null || $z->pflicht || $z->einwilligung_noetig === 'nie' ? null : (string) $z->einwilligungszweck;
    }

    /** @return string|null Bezeichnung des Einwilligungszwecks, null wenn es ihn nicht gibt */
    public static function bezeichnung(string $einwilligungszweck): ?string
    {
        $wert = DB::table('einwilligungszweck')->where('schluessel', $einwilligungszweck)->value('bezeichnung');

        return $wert === null ? null : (string) $wert;
    }

    /** Klick auf „Abmelden“: Widerspruch ab heute, Quelle Formular. Gibt zurück, ob ein neuer Stand entstand. */
    public function abbestellen(int $partnerId, string $einwilligungszweck): bool
    {
        return DB::transaction(fn (): bool => Kontext::vorrang(Aenderungsart::Fortschreibung, Quelle::Formular, 'Abmeldung über den Link in einer E-Mail', null,
            fn (): bool => $this->einwilligungen->widersprechen($partnerId, $einwilligungszweck, now()->toDateString(), 'email', 'Abmeldelink')));
    }
}
