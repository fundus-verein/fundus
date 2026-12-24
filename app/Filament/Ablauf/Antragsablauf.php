<?php

declare(strict_types=1);

namespace App\Filament\Ablauf;

use App\Antraege\Antraege;
use App\Antraege\Antragsstatus;
use App\Antraege\Verwendungsnachweise;
use App\Vorstand\Abstimmungen;
use Illuminate\Support\Facades\DB;

/**
 * Der Antrag als Ablauf (Fachkonzept 13.4 bis 13.7, Baukasten „Ablauf“): acht Schritte vom Eingang
 * bis zum Abschluss nach dem Verwendungsnachweis. Welche Wechsel erlaubt sind, prüft weiter die
 * Datenbank (antrag_status_uebergang); hier steht nur, wo der Antrag steht und was als Nächstes kommt.
 */
final class Antragsablauf
{
    public const array SCHRITTE = ['Eingang', 'Vorprüfung', 'Beratung', 'Entscheidung', 'Zusage', 'Auszahlung', 'Verwendungsnachweis', 'Abschluss'];

    /** Der Stand des Antrags mit dem, was schon erfasst ist: Der Status allein sagt nicht, ob eine Auszahlung auf Freigabe wartet. */
    public static function fuer(int $antragId): Ablaufstand
    {
        return self::stand(app(Antraege::class)->status($antragId),
            freizugeben: DB::table('antrag_auszahlung')->where('antrag_id', $antragId)->whereNull('freigabe_am')->exists(),
            nachweisDa: app(Verwendungsnachweise::class)->eingaenge($antragId) !== [],
            abstimmungLaeuft: app(Abstimmungen::class)->laeuftUeberAntrag($antragId));
    }

    public static function stand(Antragsstatus $status, bool $freizugeben = false, bool $nachweisDa = false, bool $abstimmungLaeuft = true): Ablaufstand
    {
        if ($freizugeben && in_array($status, [Antragsstatus::ZusageVersandt, Antragsstatus::Ausgezahlt], true)) {
            return Ablaufstand::linear(self::SCHRITTE, 5, wartet: Ablaufstand::wartetAufZweitePerson(),
                naechster: 'Auszahlung freigeben (zweite Person): unten bei den Auszahlungen „Freigeben“ oder „Ablehnen“.');
        }
        if ($status === Antragsstatus::InAbstimmung && ! $abstimmungLaeuft) {
            return Ablaufstand::linear(self::SCHRITTE, 3,
                naechster: 'Es läuft keine Abstimmung: „Abstimmung eröffnen“ oder die Entscheidung aus der Sitzung eintragen.');
        }
        if ($status === Antragsstatus::NachweisOffen && $nachweisDa) {
            return Ablaufstand::linear(self::SCHRITTE, 6,
                naechster: 'Der Verwendungsnachweis ist erfasst: „Nachweis prüfen“. Nachgereichtes lässt sich vorher noch erfassen.');
        }
        $antragsteller = 'Wartet auf die Antwort des Antragstellers auf die Rückfrage.';

        return match ($status) {
            Antragsstatus::Eingereicht => Ablaufstand::linear(self::SCHRITTE, 1,
                naechster: '„Status ändern“ › in Vorprüfung: Empfänger, Zweck und Unterlagen prüfen.'),
            Antragsstatus::InVorpruefung => Ablaufstand::linear(self::SCHRITTE, 1,
                naechster: 'Empfänger und Zweck prüfen; bei Lücken „Rückfrage stellen“, sonst „Status ändern“ › in Beratung (oder formal ablehnen).'),
            Antragsstatus::Unvollstaendig => Ablaufstand::linear(self::SCHRITTE, 1, wartet: $antragsteller,
                naechster: 'Die Antwort erfassen, sobald sie da ist; über das Portal kommt sie von selbst.'),
            Antragsstatus::InBeratung => Ablaufstand::linear(self::SCHRITTE, 2,
                naechster: 'Im Vorstand beraten: Rückfrage stellen, Abstimmung starten oder die Entscheidung aus der Sitzung eintragen.'),
            Antragsstatus::RueckfrageOffen => Ablaufstand::linear(self::SCHRITTE, 2, wartet: $antragsteller,
                naechster: 'Die Antwort erfassen, sobald sie da ist; über das Portal kommt sie von selbst.'),
            Antragsstatus::Vertagt => Ablaufstand::linear(self::SCHRITTE, 2,
                naechster: 'Vertagt: in der nächsten Sitzung erneut beraten.'),
            Antragsstatus::InAbstimmung => Ablaufstand::linear(self::SCHRITTE, 3, wartet: 'Wartet auf das Ergebnis der Abstimmung im Vorstand.',
                naechster: 'Unter „Abstimmungen“ schließen; damit steht auch die Entscheidung.'),
            Antragsstatus::Bewilligt, Antragsstatus::Teilbewilligt => Ablaufstand::linear(self::SCHRITTE, 4,
                naechster: 'Die Zusage an den Antragsteller schicken und „Status ändern“ › Zusage versandt.'),
            Antragsstatus::ZusageVersandt => Ablaufstand::linear(self::SCHRITTE, 5,
                naechster: '„Auszahlung erfassen“; eine zweite Person gibt sie frei.'),
            Antragsstatus::Ausgezahlt => Ablaufstand::linear(self::SCHRITTE, 5,
                naechster: 'Die weiteren Raten auszahlen; danach folgt der Verwendungsnachweis.'),
            Antragsstatus::NachweisOffen => Ablaufstand::linear(self::SCHRITTE, 6, wartet: 'Wartet auf den Verwendungsnachweis des Antragstellers.',
                naechster: 'Sobald er da ist: „Verwendungsnachweis erfassen“, danach prüfen.'),
            Antragsstatus::NachweisGeprueft => Ablaufstand::linear(self::SCHRITTE, 7,
                naechster: '„Status ändern“ › abgeschlossen.'),
            Antragsstatus::Abgeschlossen => Ablaufstand::linear(self::SCHRITTE, count(self::SCHRITTE)),
            Antragsstatus::Abgelehnt => Ablaufstand::linear(self::SCHRITTE, 4, ende: 'Abgelehnt. Der Antrag ist damit beendet.'),
            Antragsstatus::FormalAbgelehnt => Ablaufstand::linear(self::SCHRITTE, 2, ende: 'Formal abgelehnt. Der Antrag ist damit beendet; der Grund steht im Verlauf.'),
            Antragsstatus::Zurueckgezogen => Ablaufstand::linear(self::SCHRITTE, 1, ende: 'Zurückgezogen. Der Antrag ist damit beendet; der Grund steht im Verlauf.'),
        };
    }
}
