<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Support\Anzeige;
use Illuminate\Support\Facades\DB;

/**
 * Mustertexte für die übliche Korrespondenz (19.11.2026, Fachkonzept 11.3): ein Startpunkt je Zweck, damit
 * ein neuer Verein nicht jede Vorlage selbst schreiben muss.
 *
 * Die Muster sind keine Vorlagen und gelten nirgends von selbst. Erst „Mustertexte übernehmen“ auf dem Reiter
 * Vorlagen legt daraus Vorlagen an, mit Fassung 1 ab dem gewählten Tag, über den Dienst Vorlagen (Recht, Prüfung der
 * Platzhalter, Änderungsprotokoll). Danach gehören die Texte dem Verein: Jede Änderung ist eine neue Fassung. Für
 * einen Zweck und Kanal, für den es schon eine Vorlage gibt, bietet die Seite kein Muster mehr an.
 *
 * Die Texte nutzen nur Platzhalter, die der Zweck kennt (Platzhalter::fuer); ein Test prüft das. Grußformel und
 * Unterschrift stehen im Text, weil die Briefvorlage (resources/typst) keine eigene setzt.
 */
final class Mustertexte
{
    private const string GRUSS = "Mit freundlichen Grüßen\n\nIhr Vorstand\n{{verein}}";

    // Bausteine für den Beitragseinzug (23.11.2026: Platzhalter liefern nur Werte, die Sätze stehen hier)
    private const string FAELLIG = '{{#wenn dauerankuendigung}}jährlich am {{faelligkeit_jaehrlich}}, erstmals am {{/wenn}}{{faelligkeit}}';

    private const string DAUER = 'Diese Nachricht ist zugleich die Vorabankündigung für alle künftigen Einzüge. Ändern sich Betrag, Termin oder Konto, kündigen wir neu an.';

    private const string EINZUG_NAECHSTER = "{{#wenn dauerankuendigung}}\nWir ziehen Ihren Mitgliedsbeitrag so ein:\n\n- Betrag: **{{betrag}}**\n- Fälligkeit: ".self::FAELLIG."\n\n".self::DAUER
        ."\n{{#sonst}}\nVor dem nächsten Einzug erhalten Sie von uns eine Vorabankündigung mit Betrag und Termin.\n{{/wenn}}";

    private const string EINZUG_ERSTER = "{{#wenn dauerankuendigung}}\nWir ziehen Ihren Mitgliedsbeitrag wie vereinbart ein:\n\n- Betrag: **{{betrag}}**\n- Fälligkeit: ".self::FAELLIG."\n\n".self::DAUER
        ."\n{{#sonst}}\nVor dem ersten Einzug erhalten Sie von uns eine Vorabankündigung mit Betrag und Termin.\n{{/wenn}}";

    /**
     * Zweck => Bezeichnung, Betreff, Text und Kanäle, für die das Muster passt.
     *
     * @var array<string, array{bezeichnung: string, betreff: string, text: string, kanaele: list<string>}>
     */
    private const array MUSTER = [
        'beitragsinformation' => [
            'bezeichnung' => 'Beitragsinformation',
            'betreff' => 'Ihr Mitgliedsbeitrag {{beitrag_zeitraum}}',
            // Wortlaut abgestimmt (25.11.2026)
            'text' => "{{briefanrede}},\n\nvielen Dank für Ihre Mitgliedschaft. Mit Ihrem Beitrag fördern wir Projekte, Ausflüge und Anschaffungen, die ohne den Verein nicht möglich wären.\n\n{{#wenn beitrag_offen}}\n{{#wenn beitrag_teilweise_offen}}Von Ihrem Mitgliedsbeitrag für {{beitrag_zeitraum}} sind noch {{beitrag_offen}} offen. Bitte überweisen Sie den Betrag{{#sonst}}Ihr Mitgliedsbeitrag für {{beitrag_zeitraum}} beträgt {{beitrag_offen}}. Bitte überweisen Sie ihn{{/wenn}} auf unser Konto:\n\n- Konto: {{konto_verein}}\n- Verwendungszweck: Beitrag {{beitrag_zeitraum}}, Mitglied {{mitgliedsnummer}}\n\nFalls Sie bereits überwiesen haben, betrachten Sie dieses Schreiben bitte als erledigt.\n\n{{#sonst}}\n{{#wenn zahlt_per_lastschrift}}\nIhren Mitgliedsbeitrag für {{beitrag_zeitraum}}{{#wenn beitrag_im_jahr}} von {{beitrag_im_jahr}}{{/wenn}} ziehen wir wie vereinbart per Lastschrift ein. Den Termin kündigen wir Ihnen vorher an, Sie müssen nichts weiter tun.\n\n{{/wenn}}\n{{/wenn}}\nBei Fragen oder Änderungen melden Sie sich gern bei uns.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'rechnung' => [
            'bezeichnung' => 'Rechnung',
            'betreff' => 'Ihre Rechnung vom {{verein}}',
            'text' => "{{briefanrede}},\n\nanbei erhalten Sie unsere Rechnung. Den Betrag überweisen Sie bitte bis zum dort genannten Termin; der QR-Code auf der Rechnung füllt die Überweisung in Ihrer Banking-App aus.\n\nVielen Dank!\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'vorabankuendigung' => [
            'bezeichnung' => 'Vorabankündigung SEPA-Lastschrift',
            'betreff' => 'Ankündigung der SEPA-Lastschrift für Ihren Mitgliedsbeitrag',
            'text' => "{{briefanrede}},\n\nwir ziehen Ihren Mitgliedsbeitrag wie vereinbart per SEPA-Lastschrift ein:\n\n- Betrag: **{{betrag}}**\n- Fälligkeit: ".self::FAELLIG."\n- Konto: {{iban_gekuerzt}} ({{kontoinhaber}})\n- Mandatsreferenz: {{mandatsreferenz}}\n- Gläubiger-ID des Vereins: {{glaeubiger_id}}\n\n{{#wenn bisherige_mandatsreferenz}}\nIhre Mandatsreferenz hat sich geändert: neu {{mandatsreferenz}}, bisher {{bisherige_mandatsreferenz}}. Das Mandat selbst gilt unverändert weiter.\n\n{{/wenn}}\nBitte sorgen Sie für ausreichende Deckung. Hat sich Ihre Bankverbindung geändert, geben Sie uns bitte vor dem Fälligkeitstag Bescheid.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'mandatsbestaetigung' => [
            'bezeichnung' => 'Begrüßung mit Mandatsbestätigung',
            'betreff' => 'Willkommen im {{verein}}',
            'text' => "{{briefanrede}},\n\nherzlich willkommen im {{verein}}! Ihre Mitgliedsnummer ist {{mitgliedsnummer}}.\n\nVielen Dank für Ihr SEPA-Lastschriftmandat vom {{erteilt_am}}. Wir ziehen Ihren Mitgliedsbeitrag wie vereinbart ein:\n\n- Betrag: **{{betrag}}**\n- Fälligkeit: ".self::FAELLIG."\n- Konto: {{iban_gekuerzt}} ({{kontoinhaber}})\n- Mandatsreferenz: {{mandatsreferenz}}\n- Gläubiger-ID des Vereins: {{glaeubiger_id}}\n\n{{#wenn dauerankuendigung}}".self::DAUER.' {{/wenn}}'."Hat sich Ihre Bankverbindung geändert, geben Sie uns bitte vor dem Fälligkeitstag Bescheid.\n\nWir freuen uns, dass Sie dabei sind.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        // Begrüßung ohne laufenden Beitragseinzug, z. B. bei Überweisung oder beitragsfrei (23.11.2026, Backlog 17)
        'begruessung' => [
            'bezeichnung' => 'Begrüßung',
            'betreff' => 'Willkommen im {{verein}}',
            'text' => "{{briefanrede}},\n\nherzlich willkommen im {{verein}}! Ihre Mitgliedsnummer ist {{mitgliedsnummer}}.\n\n{{#wenn mandatsreferenz}}\nVielen Dank für Ihr SEPA-Lastschriftmandat vom {{erteilt_am}}:\n\n- Konto: {{iban_gekuerzt}} ({{kontoinhaber}})\n- Mandatsreferenz: {{mandatsreferenz}}\n- Gläubiger-ID des Vereins: {{glaeubiger_id}}\n\n".self::EINZUG_ERSTER."\n{{/wenn}}\n\nMit Ihrer Mitgliedschaft unterstützen Sie unsere Arbeit. Über Veranstaltungen und Neuigkeiten informieren wir Sie regelmäßig. Haben Sie Fragen, antworten Sie einfach auf dieses Schreiben.\n\nWir freuen uns, dass Sie dabei sind.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        // Aufnahmeantrag abgelehnt (23.11.2026, Backlog 17)
        'aufnahme_abgelehnt' => [
            'bezeichnung' => 'Ablehnung des Aufnahmeantrags',
            'betreff' => 'Ihr Aufnahmeantrag beim {{verein}}',
            'text' => "{{briefanrede}},\n\nvielen Dank für Ihr Interesse am {{verein}}. Leider können wir Ihren Antrag auf Aufnahme nicht annehmen.\n\nEin bereits erteiltes SEPA-Lastschriftmandat verwenden wir nicht; wir ziehen nichts von Ihrem Konto ein. Haben Sie Fragen, antworten Sie einfach auf dieses Schreiben.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        // Mandat bei einem bestehenden Mitglied erfasst (21.11.2026)
        'mandat_bestaetigung' => [
            'bezeichnung' => 'Bestätigung eines SEPA-Mandats',
            'betreff' => 'Ihr SEPA-Lastschriftmandat beim {{verein}}',
            'text' => "{{briefanrede}},\n\nvielen Dank für Ihr SEPA-Lastschriftmandat vom {{erteilt_am}}. Wir haben es mit diesen Angaben erfasst:\n\n- Konto: {{iban_gekuerzt}} ({{kontoinhaber}})\n- Mandatsreferenz: {{mandatsreferenz}}\n- Gläubiger-ID des Vereins: {{glaeubiger_id}}\n\n".self::EINZUG_ERSTER."\n\nHat sich Ihre Bankverbindung geändert, geben Sie uns bitte vor dem Fälligkeitstag Bescheid.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        // Weitere Anlässe (23.11.2026, Backlog 17, Teil B)
        'mandat_widerruf' => [
            'bezeichnung' => 'Bestätigung des Mandatswiderrufs',
            'betreff' => 'Widerruf Ihres SEPA-Lastschriftmandats',
            'text' => "{{briefanrede}},\n\nwir bestätigen den Widerruf Ihres SEPA-Lastschriftmandats mit der Mandatsreferenz {{mandatsreferenz}} ab dem {{widerruf_ab}}. Ab diesem Tag ziehen wir nichts mehr von Ihrem Konto ein.\n\nIhren Mitgliedsbeitrag überweisen Sie bitte künftig auf das Konto des Vereins. Möchten Sie wieder am Lastschriftverfahren teilnehmen, erteilen Sie uns einfach ein neues Mandat.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        // Abkürzung A10 (28.11.2026): Bitte um ein neues Mandat, wenn das alte verfallen oder gesperrt ist
        'mandat_erbitten' => [
            'bezeichnung' => 'Bitte um ein neues SEPA-Mandat',
            'betreff' => 'Bitte um ein neues SEPA-Lastschriftmandat',
            'text' => "{{briefanrede}},\n\nIhren Beitrag ziehen wir per Lastschrift ein. {{#wenn mandat_verfallen}}Ihr SEPA-Lastschriftmandat mit der Mandatsreferenz {{mandatsreferenz}} ist verfallen, weil es 36 Monate lang nicht genutzt wurde; so sehen es die Regeln für SEPA-Lastschriften vor.{{#sonst}}Ihr SEPA-Lastschriftmandat mit der Mandatsreferenz {{mandatsreferenz}} können wir zurzeit nicht nutzen.{{/wenn}} Damit wir den Beitrag weiter bequem einziehen können, brauchen wir ein neues Mandat von Ihnen.\n\n"
                ."{{#wenn portal_link}}\nAm schnellsten geht das im Mitgliederportal: {{#wenn brief}}Melden Sie sich unter {{portal_link}} an und erteilen Sie dort das Mandat.{{#sonst}}[Hier Mandat erteilen]({{portal_link}}){{/wenn}}\n{{#sonst}}\nBitte füllen Sie dazu das beiliegende Formular „SEPA-Lastschriftmandat“ aus, unterschreiben Sie es und schicken Sie es an uns zurück.\n{{/wenn}}\n\n"
                ."Überweisen Sie lieber selbst, genügt eine kurze Nachricht an uns.\n\nVielen Dank für Ihre Unterstützung.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'mandat_kontowechsel' => [
            'bezeichnung' => 'Mitteilung zum Kontowechsel',
            'betreff' => 'Neue Bankverbindung für Ihr SEPA-Lastschriftmandat',
            'text' => "{{briefanrede}},\n\nab dem {{wechsel_ab}} ziehen wir Ihren Mitgliedsbeitrag von Ihrem neuen Konto ein:\n\n- Konto: {{iban_gekuerzt}} ({{kontoinhaber}})\n- Mandatsreferenz: {{mandatsreferenz}} (unverändert)\n\n".self::EINZUG_NAECHSTER."\n\nStimmt etwas nicht, antworten Sie einfach auf dieses Schreiben.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'beitragsaenderung' => [
            'bezeichnung' => 'Mitteilung zur Beitragsänderung',
            'betreff' => 'Ihr Mitgliedsbeitrag im {{verein}}',
            'text' => "{{briefanrede}},\n\nab dem {{aenderung_ab}} {{#wenn beitragsfrei}}sind Sie beitragsfrei{{#sonst}}beträgt Ihr Mitgliedsbeitrag {{jahresbeitrag}} {{rhythmus}}{{/wenn}} (Mitgliedsnummer {{mitgliedsnummer}}).\n\n{{#wenn lastschrift}}\n".self::EINZUG_NAECHSTER."\n{{/wenn}}\n\nVielen Dank, dass Sie den {{verein}} unterstützen. Haben Sie Fragen, antworten Sie einfach auf dieses Schreiben.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'streichung' => [
            'bezeichnung' => 'Mitteilung über die Streichung',
            'betreff' => 'Ihre Mitgliedschaft im {{verein}}',
            'text' => "{{briefanrede}},\n\nwie in unserer Satzung vorgesehen, haben wir Sie von der Mitgliederliste gestrichen. Ihre Mitgliedschaft (Mitgliedsnummer {{mitgliedsnummer}}) endet mit dem {{mitglied_bis}}.\n\nHaben Sie Fragen oder möchten Sie wieder Mitglied werden, antworten Sie einfach auf dieses Schreiben.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        // 26.11.2026: nach dem Zusammenführen; bewusst ohne Namen und Anschrift des anderen Eintrags (Datenschutz,
        // falls es doch zwei Personen waren). Die Liste der gespeicherten Angaben baut Fundus (wie {{forderungen}})
        'zusammenfuehrung_mitteilung' => [
            'bezeichnung' => 'Mitteilung zur Zusammenführung',
            'betreff' => 'Ihre Angaben beim {{verein}}',
            'text' => "{{briefanrede}},\n\nbei der Pflege unserer Mitgliederdaten ist uns aufgefallen, dass Sie bei uns zweimal geführt waren. Wir haben die beiden Einträge zu einem zusammengeführt."
                .'{{#wenn mitgliedsnummer}} Für Sie gilt nur noch die Mitgliedsnummer {{mitgliedsnummer}}.{{/wenn}}'
                .'{{#wenn bisherige_nummer}} Die Nummer {{bisherige_nummer}} verwenden wir nicht mehr.{{/wenn}}'
                ."\n\n{{#wenn beendete_mitgliedschaft}}Ihre zweite Mitgliedschaft (Nummer {{beendete_mitgliedschaft}}) haben wir beendet.{{#wenn beitrag_im_jahr}} Ihr Beitrag beträgt künftig {{beitrag_im_jahr}} im Jahr.{{/wenn}}{{/wenn}}"
                ."\n\nSo haben wir Sie jetzt gespeichert:\n\n{{gespeicherte_angaben}}\n\n{{#wenn ergaenzt}}Aus dem zweiten Eintrag haben wir {{ergaenzt}} übernommen.{{/wenn}}"
                ."\n\nBitte schauen Sie kurz darüber. Stimmt etwas nicht, oder sind Sie doch zwei verschiedene Personen, antworten Sie einfach auf dieses Schreiben. Wir korrigieren das dann.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'ausschluss' => [
            'bezeichnung' => 'Mitteilung über den Ausschluss',
            'betreff' => 'Ausschluss aus dem {{verein}}',
            'text' => "{{briefanrede}},\n\nnach Ihrer Anhörung wurde beschlossen, Sie aus dem {{verein}} auszuschließen. Ihre Mitgliedschaft (Mitgliedsnummer {{mitgliedsnummer}}) endet mit dem {{mitglied_bis}}.\n\nBegründung: {{ausschluss_begruendung}}\n\nOb und bis wann Sie dagegen Berufung einlegen können, regelt unsere Satzung. Die Berufung richten Sie schriftlich an den Vorstand.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        // Altdatenimport (21.11.2026): mehrere Mitgliedschaften zusammengefasst oder Mandat mit neuer Referenz
        'uebernahme_mitteilung' => [
            'bezeichnung' => 'Mitteilung zur Übernahme aus dem Altsystem',
            'betreff' => 'Ihre Mitgliedschaft im {{verein}}',
            'text' => "{{briefanrede}},\n\nwir haben unsere Mitgliederverwaltung auf ein neues Programm umgestellt. Dabei haben wir Ihre Angaben übernommen; Ihre Mitgliedsnummer ist {{mitgliedsnummer}}.\n\n{{#wenn bisherige_mitgliedsnummern}}\nSie waren bei uns bisher mehrfach als Mitglied geführt (Mitgliedsnummern {{bisherige_mitgliedsnummern}}). Wir haben das zu einer Mitgliedschaft zusammengefasst.{{#wenn jahresbeitrag}} Ihr Jahresbeitrag beträgt zusammen {{jahresbeitrag}}.{{/wenn}}\n{{/wenn}}\n\n{{#wenn mandatsreferenz}}\nIhren Beitrag ziehen wir per SEPA-Lastschrift von Ihrem Konto {{iban_gekuerzt}} ein. Mandatsreferenz: {{mandatsreferenz}}, Gläubiger-ID des Vereins: {{glaeubiger_id}}."
                .'{{#wenn mandatsreferenz_neu}} Die Mandatsreferenz ist neu, Ihr Mandat selbst gilt unverändert weiter.{{/wenn}}'
                .'{{#wenn entfallene_mandatsreferenzen}} Die bisherigen Mandatsreferenzen {{entfallene_mandatsreferenzen}} entfallen.{{/wenn}}'
                .'{{#wenn bisherige_mandatsreferenz}} Ihre bisherige Mandatsreferenz {{bisherige_mandatsreferenz}} gilt nicht mehr.{{/wenn}}'
                .'{{#wenn dauerankuendigung}}'."\n\nWir ziehen {{betrag}} jährlich am {{faelligkeit_jaehrlich}}, erstmals am {{faelligkeit}} ein. ".self::DAUER
                .'{{#sonst}} Betrag und Termin kündigen wir vor dem Einzug rechtzeitig an.{{/wenn}}'."\n{{/wenn}}\n\nStimmt etwas nicht, antworten Sie einfach auf dieses Schreiben.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        // Mit Konto (Audit 22.12.2026, N4): Ohne IBAN müsste die Person erst nachfragen, wohin sie überweisen soll
        'mahnung' => [
            'bezeichnung' => 'Zahlungserinnerung und Mahnung',
            'betreff' => '{{mahnstufe}}: offener Beitrag beim {{verein}}',
            'text' => "{{briefanrede}},\n\nin unserer Buchhaltung ist noch folgender Betrag offen ({{mahnstufe}}):\n\n{{forderungen}}\n\nInsgesamt: **{{betrag}}**\n\nSicher ist die Zahlung nur untergegangen. Bitte überweisen Sie den Betrag in den nächsten zwei Wochen{{#wenn konto_verein}} auf unser Konto:\n\n- Konto: {{konto_verein}}\n- Verwendungszweck: Mitglied {{mitgliedsnummer}}\n\n{{#sonst}} und geben Sie Ihre Mitgliedsnummer {{mitgliedsnummer}} als Verwendungszweck an. {{/wenn}}Haben Sie inzwischen gezahlt, betrachten Sie dieses Schreiben bitte als gegenstandslos.\n\nWenn es gerade schwierig ist, sprechen Sie uns bitte an. Wir finden eine Lösung.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        // 4.12.2026: je nach Rückgabegrund ein anderer Absatz; die Sätze stehen hier, die Platzhalter liefern nur Werte
        'ruecklastschrift' => [
            'bezeichnung' => 'Mitteilung zur Rücklastschrift',
            'betreff' => 'Ihr Mitgliedsbeitrag: Lastschrift zurückgegeben',
            'text' => "{{briefanrede}},\n\nleider konnten wir Ihren Beitrag nicht per Lastschrift einziehen: Ihre Bank hat die Lastschrift am {{rueckgabetag}} zurückgegeben (Grund laut Bank: {{rueckgabegrund}}). Damit ist wieder offen:\n\n{{forderungen}}\n\n"
                ."{{#wenn gebuehr}}\nFür die Rücklastschrift hat uns die Bank {{gebuehr}} berechnet. Diesen Betrag müssen wir an Sie weitergeben.\n{{/wenn}}\n\nInsgesamt offen: **{{betrag}}**\n\n"
                ."{{#wenn konto_ungueltig}}\nVon dem Konto, das wir für Sie gespeichert haben, lässt sich nicht mehr abbuchen. Bitte teilen Sie uns Ihre aktuelle Bankverbindung mit; mit einem neuen SEPA-Lastschriftmandat ziehen wir den offenen Betrag dann ein.{{#wenn portal_link}} {{#wenn brief}}Am schnellsten geht das im Mitgliederportal unter {{portal_link}}.{{#sonst}}Am schnellsten geht das [im Mitgliederportal]({{portal_link}}).{{/wenn}}{{/wenn}} Möchten Sie lieber selbst überweisen, nutzen Sie bitte unser Konto {{konto_verein}} mit Ihrer Mitgliedsnummer {{mitgliedsnummer}} als Verwendungszweck.\n{{/wenn}}\n\n"
                ."{{#wenn widerspruch}}\nSie haben der Lastschrift widersprochen. Bitte überweisen Sie den offenen Betrag in den nächsten zwei Wochen auf unser Konto {{konto_verein}} und geben Sie Ihre Mitgliedsnummer {{mitgliedsnummer}} als Verwendungszweck an. Sollen wir Ihren Beitrag künftig nicht mehr einziehen, genügt eine kurze Nachricht an uns.\n{{/wenn}}\n\n"
                ."{{#wenn erneuter_einzug}}\nWir versuchen den Einzug mit unserer nächsten Lastschrift noch einmal; Betrag und Termin kündigen wir Ihnen vorher an. Bitte sorgen Sie dann für ausreichende Deckung. Möchten Sie lieber selbst überweisen, nutzen Sie bitte unser Konto {{konto_verein}} mit Ihrer Mitgliedsnummer {{mitgliedsnummer}} als Verwendungszweck und geben Sie uns kurz Bescheid.\n{{/wenn}}\n\n"
                ."{{#wenn bitte_ueberweisen}}\nBitte überweisen Sie den offenen Betrag in den nächsten zwei Wochen auf unser Konto {{konto_verein}} und geben Sie Ihre Mitgliedsnummer {{mitgliedsnummer}} als Verwendungszweck an.\n{{/wenn}}\n\n"
                ."Haben Sie inzwischen schon bezahlt, betrachten Sie dieses Schreiben bitte als gegenstandslos. Wenn es gerade schwierig ist, sprechen Sie uns bitte an.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'kuendigungsbestaetigung' => [
            'bezeichnung' => 'Kündigungsbestätigung',
            'betreff' => 'Bestätigung Ihrer Kündigung',
            'text' => "{{briefanrede}},\n\nwir bestätigen den Eingang Ihrer Kündigung der Mitgliedschaft im {{verein}} (Mitgliedsnummer {{mitgliedsnummer}}). Ihre Mitgliedschaft endet mit Ablauf des {{mitglied_bis}}. Bis dahin bleibt es bei Ihrem Beitrag; danach ziehen wir nichts mehr ein.\n\nIhre Daten löschen wir, sobald wir sie nicht mehr brauchen und keine gesetzliche Aufbewahrungsfrist mehr besteht.\n\nVielen Dank für Ihre Unterstützung. Über einen Besuch bei unseren Veranstaltungen freuen wir uns auch weiterhin.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'einladung_mv' => [
            'bezeichnung' => 'Einladung zur Mitgliederversammlung',
            'betreff' => 'Einladung: {{versammlung_art}} am {{versammlung_datum}}',
            'text' => "{{briefanrede}},\n\nhiermit laden wir Sie herzlich ein: {{versammlung_art}}, {{verein}}.\n\n- Termin: {{versammlung_datum}}, {{versammlung_beginn}}\n- Ort: {{versammlung_ort}}\n- Form: {{versammlung_form}}\n\n{{versammlung_zugang}}\n\n**Tagesordnung**\n\n{{tagesordnung}}\n\nAnträge zur Tagesordnung reichen Sie bitte in der Frist, die unsere Satzung nennt, beim Vorstand ein. Wer nicht teilnehmen kann, darf sich nach der Satzung vertreten lassen.\n\nWir freuen uns auf Sie.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'rundbrief' => [
            'bezeichnung' => 'Rundbrief',
            'betreff' => 'Neues vom {{verein}}',
            'text' => "{{briefanrede}},\n\nhier sind die Neuigkeiten aus dem {{verein}}:\n\n- …\n- …\n\nVielen Dank für Ihre Unterstützung.\n\n".self::GRUSS,
            'kanaele' => ['email'],
        ],
        'veranstaltungseinladung' => [
            'bezeichnung' => 'Einladung zur Veranstaltung',
            'betreff' => 'Einladung: …',
            'text' => "{{briefanrede}},\n\nwir laden Sie herzlich ein zu unserer Veranstaltung\n\n**…**\n\nam …, ab … Uhr, in ….\n\nWir freuen uns auf Sie. Helferinnen und Helfer sind jederzeit willkommen; sprechen Sie uns gern an.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'spendenaufruf' => [
            'bezeichnung' => 'Spendenaufruf',
            'betreff' => 'Bitte um Ihre Unterstützung',
            'text' => "{{briefanrede}},\n\nfür … sammelt der {{verein}} Spenden. Jeder Betrag hilft.\n\nSpenden an den Verein sind steuerlich abzugsfähig. Bis 300 € genügt Ihr Kontoauszug als Nachweis, für höhere Beträge stellen wir Ihnen eine Zuwendungsbestätigung aus.\n\nHerzlichen Dank!\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'spendendank' => [
            'bezeichnung' => 'Dank für die Spende',
            'betreff' => 'Herzlichen Dank für Ihre Spende',
            'text' => "{{briefanrede}},\n\nherzlichen Dank für Ihre Spende an den {{verein}}! Sie kommt vollständig unseren satzungsgemäßen Zwecken zugute.\n\nDie Zuwendungsbestätigung für das Finanzamt erhalten Sie gesondert; bis 300 € genügt auch Ihr Kontoauszug.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'zuwendungsbestaetigung' => [
            'bezeichnung' => 'Begleitschreiben Zuwendungsbestätigung',
            'betreff' => 'Ihre Zuwendungsbestätigung',
            'text' => "{{briefanrede}},\n\nanbei erhalten Sie Ihre Zuwendungsbestätigung zur Vorlage beim Finanzamt. Bitte bewahren Sie sie zusammen mit Ihren Steuerunterlagen auf.\n\nNoch einmal herzlichen Dank für Ihre Unterstützung unseres Vereins.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'antragskorrespondenz' => [
            'bezeichnung' => 'Antrag: Rückfrage',
            'betreff' => 'Rückfrage zu Ihrem Antrag',
            'text' => "{{briefanrede}},\n\nvielen Dank für Ihren Antrag an den {{verein}}. Bevor der Vorstand entscheiden kann, brauchen wir noch folgende Angaben:\n\n- …\n\nBitte antworten Sie uns in den nächsten zwei Wochen. Sobald alles vorliegt, entscheidet der Vorstand und wir melden uns.\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'helfererinnerung' => [
            'bezeichnung' => 'Erinnerung an den Helferdienst',
            'betreff' => 'Erinnerung: Ihr Helferdienst',
            'text' => "{{briefanrede}},\n\nwir erinnern an Ihren Helferdienst bei …, am … um … Uhr. Vielen Dank, dass Sie mit anpacken!\n\nFalls Sie verhindert sind, sagen Sie uns bitte möglichst früh Bescheid.\n\n".self::GRUSS,
            'kanaele' => ['email'],
        ],
        'auslagenbescheid' => [
            'bezeichnung' => 'Auslagenerstattung',
            'betreff' => 'Ihre Auslagen beim {{verein}}',
            'text' => "{{briefanrede}},\n\nvielen Dank für Ihren Einsatz. Ihre eingereichten Auslagen haben wir geprüft und erstatten sie in den nächsten Tagen auf Ihr Konto.\n\n".self::GRUSS,
            'kanaele' => ['email'],
        ],
        'persoenlich' => [
            'bezeichnung' => 'Persönliche Nachricht',
            'betreff' => '{{betreff}}',
            'text' => "{{briefanrede}},\n\n{{nachrichtentext}}\n\n".self::GRUSS,
            'kanaele' => ['email', 'brief'],
        ],
        'antwort' => [
            'bezeichnung' => 'Antwort auf E-Mail',
            'betreff' => 'Re: {{betreff_original}}',
            'text' => "{{briefanrede}},\n\n{{antworttext}}\n\n".self::GRUSS,
            'kanaele' => ['email'],
        ],
    ];

    /**
     * Alle Muster, je Zweck eine Zeile: für E-Mail und Brief gemeinsam, wo Muster und Zweck beides vorsehen.
     *
     * @return array<string, array{zweck: string, kanal: string, zweck_bezeichnung: string, bezeichnung: string, betreff: string, text: string}> Schlüssel Zweck
     */
    public function alle(): array
    {
        $zwecke = [];
        foreach (DB::select("select schluessel, bezeichnung, array_to_json(kanaele) as kanaele from kommunikationszweck where schluessel <> 'alle'") as $z) {
            $zwecke[$z->schluessel] = ['bezeichnung' => $z->bezeichnung, 'kanaele' => (array) json_decode((string) $z->kanaele, true)];
        }
        $zeilen = [];
        foreach (self::MUSTER as $zweck => $m) {
            $kanaele = array_values(array_intersect($m['kanaele'], $zwecke[$zweck]['kanaele'] ?? [], array_keys(Vorlagen::KANAL)));
            if ($kanaele !== []) {
                $zeilen[$zweck] = [
                    'zweck' => $zweck, 'kanal' => count($kanaele) > 1 ? Vorlagen::BEIDE : $kanaele[0], 'zweck_bezeichnung' => $zwecke[$zweck]['bezeichnung'],
                    'bezeichnung' => $m['bezeichnung'], 'betreff' => $m['betreff'], 'text' => $m['text'],
                ];
            }
        }

        return $zeilen;
    }

    /**
     * Die Muster, für deren Zweck noch eine Vorlage fehlt; gibt es schon eine für einen Kanal, dann nur für den anderen.
     *
     * @return array<string, array{zweck: string, kanal: string, zweck_bezeichnung: string, bezeichnung: string, betreff: string, text: string}> Schlüssel Zweck
     */
    public function fehlende(): array
    {
        $fehlende = [];
        foreach ($this->alle() as $zweck => $m) {
            $vorhanden = array_keys(app(Vorlagen::class)->jeKanal($zweck));
            $offen = array_values(array_diff($m['kanal'] === Vorlagen::BEIDE ? array_keys(Vorlagen::KANAL) : [$m['kanal']], $vorhanden));
            if ($offen !== []) {
                $fehlende[$zweck] = ['kanal' => count($offen) > 1 ? Vorlagen::BEIDE : $offen[0]] + $m;
            }
        }

        return $fehlende;
    }

    /**
     * Legt aus den gewählten Mustern Vorlagen an (über Vorlagen::anlegen, also mit Recht und Prüfung).
     *
     * @param  list<string>  $schluessel  Zwecke
     * @return int Zahl der angelegten Vorlagen
     */
    public function uebernehmen(array $schluessel, string $giltAb): int
    {
        $fehlende = $this->fehlende();
        $vorlagen = app(Vorlagen::class);

        return DB::transaction(function () use ($schluessel, $fehlende, $vorlagen, $giltAb): int {
            $anzahl = 0;
            foreach (array_unique($schluessel) as $s) {
                $m = $fehlende[$s] ?? throw new \DomainException("Für „{$s}“ gibt es kein Muster oder schon eine Vorlage.");
                $vorlagen->anlegen($m['zweck'], $m['kanal'], $giltAb, $m['bezeichnung'], $m['betreff'], $m['text']);
                $anzahl++;
            }

            return $anzahl;
        });
    }

    /** Prüfsumme eines Mustertexts; Betreff und Text entscheiden, die Bezeichnung nicht */
    public static function pruefsumme(string $betreff, string $text): string
    {
        return hash('sha256', trim($betreff)."\n".trim(str_replace("\r\n", "\n", $text)));
    }

    /**
     * Alle Mustertexte, die Fundus je mitgeliefert hat, als Prüfsummen je Zweck (resources/katalog/mustertexte-fassungen.json).
     * Wer ein Muster ändert, ergänzt die neue Prüfsumme dort; die alten bleiben. Ein Test achtet darauf.
     *
     * @return array<string, list<string>>
     */
    public static function bekannte(): array
    {
        /** @var array<string, list<string>> */
        return json_decode((string) file_get_contents(resource_path('katalog/mustertexte-fassungen.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public const string HERKUNFT_MUSTER = 'muster';

    public const string HERKUNFT_GEAENDERT = 'geaendert';

    public const string HERKUNFT_EIGEN = 'eigen';

    /** @var array<string, string> */
    public const array HERKUNFT = [self::HERKUNFT_MUSTER => 'unverändert', self::HERKUNFT_GEAENDERT => 'geändert', self::HERKUNFT_EIGEN => 'eigener Text'];

    /**
     * Woher der Text einer Vorlage stammt: wörtlich ein Mustertext (auch ein früherer), aus einem Mustertext geändert (eine ältere
     * Fassung war einer), oder vom Verein selbst geschrieben.
     *
     * @return array<int, string> Vorlage => HERKUNFT
     */
    public function herkunft(): array
    {
        $bekannte = self::bekannte();
        $fassungen = DB::table('vorlage_fassung as f')->join('vorlage as v', 'v.id', '=', 'f.vorlage_id')->whereNull('v.abgeloest_am')->where('v.eigen', false)->orderBy('v.id')->orderByDesc('f.version')
            ->get(['v.id', 'v.zweck', 'f.betreff', 'f.text', 'f.aenderungsgrund', 'f.erstellt_von'])->groupBy('id');
        $herkunft = [];
        foreach ($fassungen as $id => $reihe) {
            $istMuster = fn (\stdClass $f): bool => in_array(self::pruefsumme((string) $f->betreff, (string) $f->text), $bekannte[$f->zweck] ?? [], true);
            $vomVerein = $reihe->first(self::vomVerein(...)) ?? $reihe->first();
            $herkunft[(int) $id] = match (true) {
                $vomVerein !== null && $istMuster($vomVerein) => self::HERKUNFT_MUSTER,
                $reihe->contains($istMuster) => self::HERKUNFT_GEAENDERT,
                default => self::HERKUNFT_EIGEN,
            };
        }

        return $herkunft;
    }

    /** Fassungen, die eine Migration geschrieben hat, zählen nicht als Änderung des Vereins */
    private static function vomVerein(\stdClass $f): bool
    {
        return $f->erstellt_von !== null || ! str_starts_with((string) $f->aenderungsgrund, 'Softwareupdate:');
    }

    /**
     * Vorlagen, deren Text hinter dem heutigen Mustertext zurückliegt und vom Verein nie geändert wurde: Ihre neueste Fassung
     * ist wörtlich ein früher mitgelieferter Mustertext. Fassungen, die eine Migration geschrieben hat (ohne Person,
     * „Softwareupdate: …“), zählen nicht als Änderung des Vereins.
     *
     * @return array{veraltet: array<int, array{id: int, bezeichnung: string, kanal: string, version: int, gilt_ab: string, alt_betreff: string, alt_text: string, betreff: string, text: string, umbenannt: bool}>, angepasst: int}
     */
    public function vergleich(): array
    {
        $muster = $this->alle();
        $bekannte = self::bekannte();
        $fassungen = DB::table('vorlage_fassung as f')->join('vorlage as v', 'v.id', '=', 'f.vorlage_id')->whereNull('v.abgeloest_am')->where('v.eigen', false)->orderBy('v.id')->orderByDesc('f.version')
            ->get(['v.id', 'v.zweck', 'v.kanal', 'f.version', 'f.gilt_ab', 'f.bezeichnung', 'f.betreff', 'f.text', 'f.aenderungsgrund', 'f.erstellt_von'])->groupBy('id');

        $veraltet = [];
        $angepasst = 0;
        foreach ($fassungen as $id => $reihe) {
            $neueste = $reihe->first();
            $m = $neueste === null ? null : ($muster[$neueste->zweck] ?? null);
            if ($neueste === null || $m === null || self::pruefsumme((string) $neueste->betreff, (string) $neueste->text) === self::pruefsumme($m['betreff'], $m['text'])) {
                continue;
            }
            $vomVerein = $reihe->first(self::vomVerein(...));
            $unveraendert = $vomVerein !== null && in_array(self::pruefsumme((string) $vomVerein->betreff, (string) $vomVerein->text), $bekannte[$neueste->zweck] ?? [], true);
            if (! $unveraendert) {
                $angepasst++;

                continue;
            }
            $veraltet[(int) $id] = ['id' => (int) $id, 'bezeichnung' => (string) $neueste->bezeichnung, 'kanal' => (string) $neueste->kanal, 'version' => (int) $neueste->version, 'gilt_ab' => (string) $neueste->gilt_ab,
                'alt_betreff' => (string) $neueste->betreff, 'alt_text' => (string) $neueste->text, 'betreff' => $m['betreff'], 'text' => $m['text'], 'umbenannt' => str_replace(' (Brief)', '', (string) $neueste->bezeichnung) !== str_replace(' (Brief)', '', $m['bezeichnung'])];
        }
        // Ordnung der Seite „Texte“
        $rang = array_flip(array_keys(Textthemen::zwecke()));
        $zweck = $fassungen->map(fn ($reihe): int => $rang[$reihe->first()->zweck ?? ''] ?? 999)->all();
        uksort($veraltet, fn (int $a, int $b): int => [$zweck[$a], $a] <=> [$zweck[$b], $b]);

        return ['veraltet' => $veraltet, 'angepasst' => $angepasst];
    }

    /**
     * Gewählte, nie geänderte Vorlagen auf den heutigen Mustertext heben: je eine neue Fassung, Bezeichnung und feste Anhänge
     * bleiben. Geprüft wird noch einmal im Dienst, alles oder nichts.
     *
     * @param  list<int>  $ids
     * @return int Zahl der neuen Fassungen
     */
    public function aktualisieren(array $ids, string $giltAb): int
    {
        return DB::transaction(function () use ($ids, $giltAb): int {
            // Nacheinander: Zwei Personen gleichzeitig sollen nicht zweimal dieselbe Fassung anlegen
            DB::select("select pg_advisory_xact_lock(hashtext('mustertexte_aktualisieren'))");
            $veraltet = $this->vergleich()['veraltet'];
            $vorlagen = app(Vorlagen::class);
            foreach (array_unique($ids) as $id) {
                $v = $veraltet[$id] ?? throw new \DomainException('Eine gewählte Vorlage ist inzwischen geändert oder schon aktuell. Bitte den Dialog neu öffnen.');
                if ($giltAb < $v['gilt_ab']) {
                    throw new \DomainException('„'.$v['bezeichnung'].'“ hat schon eine Fassung ab '.Anzeige::datum($v['gilt_ab']).'; die neue muss ab diesem Tag oder später gelten.');
                }
                $anhaenge = app(Anhaenge::class)->derFassung((int) DB::table('vorlage_fassung')->where('vorlage_id', $id)->where('version', $v['version'])->value('id'));
                $vorlagen->neueFassung($id, $giltAb, $v['bezeichnung'], $v['betreff'], $v['text'], 'Auf den aktuellen Mustertext gehoben', $anhaenge);
            }

            return count(array_unique($ids));
        });
    }
}
