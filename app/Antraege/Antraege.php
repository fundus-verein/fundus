<?php

declare(strict_types=1);

namespace App\Antraege;

use App\Models\Partner;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Beschluesse;
use App\Vorstand\Besetzungen;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Anträge intern bearbeiten (Fachkonzept 13.4 bis 13.6): erfassen, Versionen, Status, Rückfragen,
 * interne Notizen und die Entscheidung mit ihrem Beschluss.
 *
 * Antragsteller ist ein Partner, auch ohne Mitgliedschaft (13.1). Bis es das Portal gibt (15.3),
 * erfasst die Verwaltung, was der Antragsteller schickt: den Antrag, neue Versionen und Antworten
 * auf Rückfragen, jeweils mit dem Tag des Eingangs.
 */
final class Antraege
{
    /** Empfängerart (13.9), Pflichtangabe am Antrag */
    public const EMPFAENGERART = [
        'koerperschaft' => 'Körperschaft oder öffentliche Hand',
        'einzelperson_gruppe' => 'Einzelperson oder Gruppe',
    ];

    public const ERGEBNIS = [
        'bewilligt' => 'bewilligt',
        'teilbewilligt' => 'teilbewilligt',
        'abgelehnt' => 'abgelehnt',
        'vertagt' => 'vertagt',
    ];

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Beschluesse $beschluesse,
        private readonly Foerderrichtlinie $richtlinie,
        private readonly Foerderstufen $stufen,
        private readonly Berechtigungen $berechtigungen,
    ) {}

    /**
     * Antrag mit erster Version erfassen; er steht danach auf „eingereicht“.
     *
     * @param  string|null  $zeitraumBis  letzter Tag des Vorhabens (einschließlich)
     * @return int die ID des Antrags
     */
    public function erfassen(
        int $antragstellerId,
        int $antragsartId,
        string $eingangAm,
        string $empfaengerart,
        string $titel,
        string $beschreibung,
        ?string $betrag = null,
        ?string $zielgruppe = null,
        ?string $zeitraumAb = null,
        ?string $zeitraumBis = null,
        ?string $finanzierungsplan = null,
        ?int $betreuerId = null,
    ): int {
        self::pruefeEmpfaengerart($empfaengerart);

        return DB::transaction(function () use ($antragstellerId, $antragsartId, $eingangAm, $empfaengerart, $titel, $beschreibung,
            $betrag, $zielgruppe, $zeitraumAb, $zeitraumBis, $finanzierungsplan, $betreuerId): int {
            $jahr = (int) substr($eingangAm, 0, 4);
            // Die Anwendung darf `antrag` nur anfügen, also nicht sperren: Sperre je Jahr über die Nummer
            DB::select("select pg_advisory_xact_lock(hashtext('antrag_nummer'), ?)", [$jahr]);
            $lfd = 1 + (int) DB::table('antrag')->where('jahr', $jahr)->max('lfd');
            $nummer = Beschluesse::formatieren((string) $this->parameter->wert('antrag.nummer_format', $eingangAm), '', $jahr, $lfd);

            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, "Antrag {$nummer} erfassen");

            $id = (int) DB::selectOne(
                'insert into antrag (nummer, jahr, lfd, antragsteller_id, antragsart_id, eingang_am, angelegt_von, betreuer_id, empfaengerart)
                 values (?, ?, ?, ?, ?, ?, ?, ?, ?) returning id',
                [$nummer, $jahr, $lfd, $antragstellerId, $antragsartId, $eingangAm, Auth::id(), $betreuerId, $empfaengerart],
            )->id;
            $this->versionEinfuegen($id, 1, $titel, $beschreibung, $betrag, $zielgruppe, $zeitraumAb, $zeitraumBis, $finanzierungsplan, $eingangAm, null);
            $this->statusEinfuegen($id, Antragsstatus::Eingereicht, null);

            return $id;
        });
    }

    /**
     * Neue Version, wenn der Antragsteller Inhalte ändert (13.5). Frühere Versionen bleiben.
     *
     * @return int die neue Versionsnummer
     */
    public function neueVersion(
        int $id,
        string $eingereichtAm,
        string $aenderungsgrund,
        string $titel,
        string $beschreibung,
        ?string $betrag = null,
        ?string $zielgruppe = null,
        ?string $zeitraumAb = null,
        ?string $zeitraumBis = null,
        ?string $finanzierungsplan = null,
    ): int {
        if (! $this->status($id)->offen()) {
            throw new \DomainException('Ein entschiedener oder zurückgezogener Antrag bekommt keine neue Version.');
        }

        return DB::transaction(function () use ($id, $eingereichtAm, $aenderungsgrund, $titel, $beschreibung, $betrag, $zielgruppe,
            $zeitraumAb, $zeitraumBis, $finanzierungsplan): int {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Neue Antragsversion', kommentar: $aenderungsgrund);
            $version = 1 + (int) DB::table('antrag_version')->where('antrag_id', $id)->max('version');
            $this->versionEinfuegen($id, $version, $titel, $beschreibung, $betrag, $zielgruppe, $zeitraumAb, $zeitraumBis,
                $finanzierungsplan, $eingereichtAm, $aenderungsgrund);

            return $version;
        });
    }

    /**
     * Antragsbetreuer und Empfängerart ändern (z. B. Betreuerwechsel, Korrektur in der Vorprüfung). Es zählt nur der
     * heutige Stand, nichts gilt rückwirkend (2.12.2026); den Verlauf hält das Änderungsprotokoll.
     */
    public function zuordnen(int $id, ?int $betreuerId, string $empfaengerart, ?string $kommentar = null): void
    {
        self::pruefeEmpfaengerart($empfaengerart);
        DB::transaction(function () use ($id, $betreuerId, $empfaengerart, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Antrag zuordnen', kommentar: $kommentar);
            DB::table('antrag')->where('id', $id)->update(['betreuer_id' => $betreuerId, 'empfaengerart' => $empfaengerart]);
        });
    }

    /** Status direkt wechseln (Vorprüfung, Beratung, formal abgelehnt, Zusage, zurückgezogen). */
    public function statusWechseln(int $id, Antragsstatus $neu, ?string $kommentar = null): void
    {
        if (! $neu->direktWaehlbar()) {
            throw new \DomainException("„{$neu->bezeichnung()}“ entsteht aus einer Rückfrage, einer Abstimmung oder einer Entscheidung.");
        }
        if ($neu->begruendungPflicht() && trim((string) $kommentar) === '') {
            throw new \DomainException("Für „{$neu->bezeichnung()}“ ist eine Begründung Pflicht.");
        }
        DB::transaction(function () use ($id, $neu, $kommentar): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Antragsstatus: '.$neu->bezeichnung(), kommentar: self::leerAlsNull($kommentar));
            $this->statusEinfuegen($id, $neu, $kommentar);
        });
    }

    /**
     * „In Abstimmung“, wenn der Vorstand die Abstimmung eröffnet ({@see Abstimmungen::ueberAntragEroeffnen()}). Von Hand
     * gesetzt, führte der Status in eine Sackgasse: Es gab keine Abstimmung, und eröffnen ließ sich auch keine mehr
     * (Audit 22.12.2026, N10). Läuft in der Transaktion des Aufrufers.
     */
    public function abstimmungEroeffnet(int $id): void
    {
        if ($this->status($id) === Antragsstatus::InAbstimmung) {
            return; // von Hand gesetzt, bevor es diese Regel gab: Die Abstimmung wird nachgeholt
        }
        Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Antragsstatus: '.Antragsstatus::InAbstimmung->bezeichnung(), kommentar: 'Abstimmung eröffnet');
        $this->statusEinfuegen($id, Antragsstatus::InAbstimmung, 'Abstimmung eröffnet');
    }

    public function status(int $id): Antragsstatus
    {
        return Antragsstatus::from((string) DB::table('antrag_status')->where('antrag_id', $id)->orderByDesc('id')->value('status'));
    }

    /**
     * Die Status, auf die man von hier aus direkt wechseln kann (aus der Übergangstabelle).
     *
     * @return list<Antragsstatus>
     */
    public function naechsteStatus(int $id): array
    {
        $nach = DB::table('antrag_status_uebergang')->where('von', $this->status($id)->value)->pluck('nach')->all();

        return array_values(array_filter(Antragsstatus::cases(),
            fn (Antragsstatus $s): bool => $s->direktWaehlbar() && in_array($s->value, $nach, true)));
    }

    /**
     * Rückfrage an den Antragsteller (13.5). In der Vorprüfung wird der Antrag „unvollständig“, in der
     * Beratung „Rückfrage offen“; bis zur Antwort kann er nicht in die Abstimmung.
     *
     * @return int die ID der Rückfrage
     */
    public function rueckfrageStellen(int $id, string $frage, string $gestelltAm, ?string $frist = null): int
    {
        $status = $this->status($id);
        $neu = match ($status) {
            Antragsstatus::InVorpruefung => Antragsstatus::Unvollstaendig,
            Antragsstatus::InBeratung => Antragsstatus::RueckfrageOffen,
            Antragsstatus::Unvollstaendig, Antragsstatus::RueckfrageOffen => null,
            default => throw new \DomainException("Rückfragen gibt es in der Vorprüfung und in der Beratung, nicht im Status „{$status->bezeichnung()}“."),
        };
        $frist ??= date('Y-m-d', (int) strtotime($gestelltAm.' +'.(int) $this->parameter->wert('antrag.rueckfrage_frist_tage', $gestelltAm).' days'));

        return DB::transaction(function () use ($id, $frage, $gestelltAm, $frist, $neu): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Rückfrage an den Antragsteller');
            $rueckfrage = (int) DB::selectOne(
                'insert into rueckfrage (antrag_id, frage, gestellt_am, frist, gestellt_von) values (?, ?, ?, ?, ?) returning id',
                [$id, trim($frage), $gestelltAm, $frist, Auth::id()],
            )->id;
            if ($neu !== null) {
                $this->statusEinfuegen($id, $neu, 'Rückfrage gestellt');
            }

            return $rueckfrage;
        });
    }

    /**
     * Antwort des Antragstellers erfassen. Ist danach keine Rückfrage mehr offen, geht der Antrag
     * zurück in die Vorprüfung bzw. Beratung.
     *
     * @param  bool  $ueberPortal  Die antragstellende Person hat selbst geantwortet (Antwortlink, 15.3): keine Person der
     *                             Verwaltung als Erfasser, Quelle „Portal“
     * @return int die ID der Antwort
     */
    public function antwortErfassen(int $rueckfrageId, string $antwort, string $eingegangenAm, bool $ueberPortal = false): int
    {
        $id = (int) DB::table('rueckfrage')->where('id', $rueckfrageId)->value('antrag_id');
        if (DB::table('rueckfrage_antwort')->where('rueckfrage_id', $rueckfrageId)->exists()) {
            throw new \DomainException('Diese Rückfrage ist schon beantwortet.');
        }

        return DB::transaction(function () use ($id, $rueckfrageId, $antwort, $eingegangenAm, $ueberPortal): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, $ueberPortal ? Quelle::Portal : Quelle::Verwaltung, 'Antwort auf eine Rückfrage');
            $antwortId = (int) DB::selectOne(
                'insert into rueckfrage_antwort (rueckfrage_id, antwort, eingegangen_am, erfasst_von, ueber_portal) values (?, ?, ?, ?, ?) returning id',
                [$rueckfrageId, trim($antwort), $eingegangenAm, $ueberPortal ? null : Auth::id(), $ueberPortal ? 'true' : 'false'],
            )->id;

            if ($this->offeneRueckfragen($id) === 0) {
                $zurueck = match ($this->status($id)) {
                    Antragsstatus::Unvollstaendig => Antragsstatus::InVorpruefung,
                    Antragsstatus::RueckfrageOffen => Antragsstatus::InBeratung,
                    default => null,
                };
                if ($zurueck !== null) {
                    $this->statusEinfuegen($id, $zurueck, 'Rückfragen beantwortet', $ueberPortal);
                }
            }

            return $antwortId;
        });
    }

    public function offeneRueckfragen(int $id): int
    {
        return DB::table('rueckfrage as r')->where('r.antrag_id', $id)
            ->whereNotExists(fn ($q) => $q->from('rueckfrage_antwort as a')->whereColumn('a.rueckfrage_id', 'r.id'))->count();
    }

    /** Interne Notiz: nie für den Antragsteller sichtbar (13.6). */
    public function notiz(int $id, string $text): void
    {
        DB::transaction(function () use ($id, $text): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Interne Notiz zum Antrag');
            DB::insert('insert into antrag_notiz (antrag_id, text, autor) values (?, ?, ?)', [$id, trim($text), Auth::id()]);
        });
    }

    /**
     * Entscheidung eintragen (13.6). Sie bezieht sich auf die aktuelle Version und legt den Beschluss in
     * der Entscheidungsdatenbank an (12.4), auch wenn außerhalb von Fundus abgestimmt wurde.
     *
     * @param  string|null  $betrag  bewilligter Betrag; bei „bewilligt“ ohne Angabe der beantragte
     * @return int die ID des Beschlusses
     */
    public function entscheiden(
        int $id,
        string $ergebnis,
        int $gremiumId,
        string $gefasstAm,
        string $verfahren,
        ?string $betrag = null,
        ?string $auflagen = null,
        ?string $fristVerwendungsnachweis = null,
        ?string $begruendung = null,
        ?string $abstimmungsergebnis = null,
    ): int {
        if (! array_key_exists($ergebnis, self::ERGEBNIS)) {
            throw new \InvalidArgumentException("Unbekanntes Ergebnis: {$ergebnis}");
        }
        $antrag = $this->antrag($id);
        $version = $this->aktuelleVersion($id);
        $beantragt = $version->betrag === null ? null : (float) $version->betrag;

        $betrag = match ($ergebnis) {
            'bewilligt' => self::leerAlsNull($betrag) ?? $version->betrag
                ?? throw new \DomainException('Ohne beantragten Betrag bitte den bewilligten Betrag angeben.'),
            'teilbewilligt' => self::leerAlsNull($betrag) ?? throw new \DomainException('Bei einer Teilbewilligung ist der Betrag Pflicht.'),
            default => null,
        };
        if ($ergebnis === 'teilbewilligt' && $beantragt !== null && (float) $betrag >= $beantragt) {
            throw new \DomainException('Eine Teilbewilligung liegt unter dem beantragten Betrag ('.Anzeige::euro((string) $beantragt).').');
        }
        if ($ergebnis === 'abgelehnt' && trim((string) $begruendung) === '') {
            throw new \DomainException('Eine Ablehnung braucht eine Begründung.');
        }
        $status = $this->status($id);
        if (! in_array($status, [Antragsstatus::InBeratung, Antragsstatus::InAbstimmung], true)
            && ! ($verfahren === 'einzelentscheidung' && in_array($status, [Antragsstatus::Eingereicht, Antragsstatus::InVorpruefung], true))) {
            throw new \DomainException("Im Stand „{$status->bezeichnung()}“ kann nicht entschieden werden.");
        }

        // Förderrichtlinie (13.9): Stufe, Einzelentscheidung, Stückelung, Fördervolumen (13.8)
        $stufe = null;
        if ($verfahren === 'einzelentscheidung') {
            $this->einzelentscheidungPruefen($antrag, $ergebnis, $betrag ?? $version->betrag, $gefasstAm);
        }
        if ($betrag !== null) {
            $stufe = $this->stufen->fuer((string) $betrag, $antrag->eingang_am);
            $volumen = $this->richtlinie->volumen($gefasstAm);
            $bewilligt = $this->richtlinie->bewilligt((int) substr($gefasstAm, 0, 4));
            if ($volumen !== null && Foerderrichtlinie::cent($bewilligt) + Foerderrichtlinie::cent((string) $betrag) > Foerderrichtlinie::cent($volumen)) {
                throw new \DomainException('Das Fördervolumen '.substr($gefasstAm, 0, 4).' von '.Anzeige::euro($volumen).' reicht nicht: '
                    .'bewilligt sind schon '.Anzeige::euro($bewilligt).', verfügbar '.Anzeige::euro((string) $this->richtlinie->verfuegbar($gefasstAm)).'.');
            }
            $fristVerwendungsnachweis = self::leerAlsNull($fristVerwendungsnachweis)
                ?? $this->richtlinie->nachweisfrist((int) $stufe->nachweis_frist_monate, $version->zeitraum_bis, $gefasstAm);
        }

        $name = Partner::zumStichtag($antrag->eingang_am)->find((int) $antrag->antragsteller_id)->anzeigename ?? 'Antragsteller';
        $vorhaben = "Antrag {$antrag->nummer} „{$version->titel}“ von {$name} (Version {$version->version})";
        $wortlaut = match ($ergebnis) {
            'bewilligt' => "{$vorhaben} wird mit ".Anzeige::euro((string) $betrag).' bewilligt.',
            'teilbewilligt' => "{$vorhaben} wird teilweise bewilligt: ".Anzeige::euro((string) $betrag)
                .($beantragt === null ? '' : ' statt '.Anzeige::euro((string) $beantragt)).'.',
            'abgelehnt' => "{$vorhaben} wird abgelehnt.",
            default => "Die Entscheidung über {$vorhaben} wird vertagt.",
        };
        if (self::leerAlsNull($auflagen) !== null) {
            $wortlaut .= "\nAuflagen: ".trim((string) $auflagen);
        }
        if ($fristVerwendungsnachweis !== null && $betrag !== null) {
            $wortlaut .= "\nVerwendungsnachweis bis ".Anzeige::datum($fristVerwendungsnachweis).'.';
        }

        return DB::transaction(function () use ($id, $ergebnis, $gremiumId, $gefasstAm, $verfahren, $betrag, $auflagen,
            $fristVerwendungsnachweis, $begruendung, $abstimmungsergebnis, $antrag, $version, $wortlaut, $stufe, $status): int {
            $beschlussId = $this->beschluesse->erfassen(
                $gremiumId, $gefasstAm, $verfahren, "Antrag {$antrag->nummer}: {$version->titel}", $wortlaut,
                $abstimmungsergebnis, $begruendung,
                betrag: $betrag,
                schlagworte: ['Antrag', $antrag->antragsart],
                // Ablehnen und Vertagen sind mit dem Beschluss umgesetzt; eine Bewilligung erst mit der Auszahlung
                erledigt: in_array($ergebnis, ['abgelehnt', 'vertagt'], true),
            );

            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, "Entscheidung über Antrag {$antrag->nummer}");
            DB::insert(
                'insert into antrag_entscheidung (antrag_id, antrag_version_id, beschluss_id, ergebnis, betrag, auflagen,
                                                  frist_verwendungsnachweis, begruendung, foerderstufe_id)
                 values (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $version->id, $beschlussId, $ergebnis, $betrag, self::leerAlsNull($auflagen),
                    $betrag === null ? null : $fristVerwendungsnachweis, self::leerAlsNull($begruendung), $stufe?->id],
            );
            // Eine Kleinförderung wird sofort entschieden (13.9): Die Zwischenstände trägt Fundus nach,
            // damit der Verlauf lückenlos bleibt und der Trigger die Wechsel prüfen kann.
            $zwischen = match ($status) {
                Antragsstatus::Eingereicht => [Antragsstatus::InVorpruefung, Antragsstatus::InBeratung],
                Antragsstatus::InVorpruefung => [Antragsstatus::InBeratung],
                default => [],
            };
            foreach ($zwischen as $schritt) {
                $this->statusEinfuegen($id, $schritt, 'Einzelentscheidung nach Förderrichtlinie');
            }
            $this->statusEinfuegen($id, Antragsstatus::from($ergebnis), 'Beschluss '.DB::table('beschluss')->where('id', $beschlussId)->value('nummer'));

            return $beschlussId;
        });
    }

    /**
     * Einzelentscheidung nach Förderrichtlinie (13.9): nur mit dem Recht „Kleinförderung entscheiden“,
     * nur in einer Förderstufe, die das erlaubt, und nur bis zu deren Höchstzahl je Antragsteller und
     * Jahr (Stückelungsschutz). Vertagen kann nur ein Gremium. Maßgeblich ist bei einer Bewilligung
     * der bewilligte, bei einer Ablehnung der beantragte Betrag.
     */
    private function einzelentscheidungPruefen(\stdClass $antrag, string $ergebnis, ?string $betrag, string $gefasstAm): void
    {
        if ($ergebnis === 'vertagt') {
            throw new \DomainException('Vertagen kann nur ein Gremium, nicht eine Einzelentscheidung.');
        }
        $userId = Auth::id();
        if ($userId === null || ! $this->berechtigungen->darf((int) $userId, Recht::KleinfoerderungEntscheiden, now()->toDateString())) {
            throw new \DomainException('Eine Einzelentscheidung darf nur treffen, wer das Recht „Kleinförderung entscheiden“ hat.');
        }
        if ($betrag === null) {
            throw new \DomainException('Ohne Betrag entscheidet der Vorstand, nicht eine Einzelperson.');
        }
        $stufe = $this->stufen->fuer($betrag, $antrag->eingang_am);
        if (! $stufe->einzelentscheidung) {
            throw new \DomainException(Anzeige::euro($betrag)." ist eine {$stufe->bezeichnung}. Darüber entscheidet der Vorstand, nicht eine Einzelperson.");
        }
        $jahr = (int) substr($gefasstAm, 0, 4);
        if ($ergebnis !== 'abgelehnt' && $stufe->hoechstzahl_jahr !== null
            && $this->richtlinie->anzahl((int) $antrag->antragsteller_id, (int) $stufe->id, $jahr) >= (int) $stufe->hoechstzahl_jahr) {
            throw new \DomainException("Der Antragsteller hat {$jahr} schon {$stufe->hoechstzahl_jahr}-mal eine {$stufe->bezeichnung} bekommen. Jede weitere entscheidet der Vorstand.");
        }
    }

    /**
     * Hinweise zur Nähe zum Verein (13.9): Ist der Antragsteller am Eingangstag Mitglied oder hat er ein
     * Amt, warnt Fundus. Zuwendungen an Mitglieder sind nicht erlaubt (§ 55 AO), und wer selbst
     * Antragsteller ist, stimmt nicht mit ab (§ 34 BGB).
     *
     * @return list<string>
     */
    public function hinweise(int $id): array
    {
        $antrag = $this->antrag($id);
        $hinweise = [];

        $mitglied = (bool) DB::scalar('select ist_mitglied(?, ?::date)', [$antrag->antragsteller_id, $antrag->eingang_am]);
        if ($mitglied) {
            $hinweise[] = 'Der Antragsteller ist Mitglied. Zuwendungen an Mitglieder sind nicht erlaubt (§ 55 AO): '
                .'Bitte in einer Notiz begründen, warum die Förderung dem Satzungszweck dient und nicht dem Mitglied.';
        }

        foreach (app(Besetzungen::class)->am($antrag->eingang_am) as $besetzung) {
            if ((int) $besetzung->partner_id === (int) $antrag->antragsteller_id) {
                $hinweise[] = "Der Antragsteller hat das Amt „{$besetzung->amt}“ ({$besetzung->gremium}). "
                    .'Er ist von der Abstimmung über diesen Antrag ausgeschlossen (§ 34 BGB).';
            }
        }

        return $hinweise;
    }

    /** Der Antrag mit Antragsart, Betreuer und Empfängerart */
    public function antrag(int $id): \stdClass
    {
        $antrag = DB::selectOne(
            'select a.*, a.eingang_am::text as eingang_am, az.bezeichnung as antragsart
               from antrag a
               join antragsart_zustand az on az.antragsart_id = a.antragsart_id and az.gueltig @> a.eingang_am
              where a.id = ?',
            [$id],
        );
        if ($antrag === null) {
            throw new \DomainException('Den Antrag gibt es nicht.');
        }

        return $antrag;
    }

    public function aktuelleVersion(int $id): \stdClass
    {
        return DB::selectOne(
            'select v.*, lower(v.zeitraum)::text as zeitraum_ab, (upper(v.zeitraum) - 1)::text as zeitraum_bis
               from antrag_version v where v.antrag_id = ? order by v.version desc limit 1',
            [$id],
        );
    }

    private function versionEinfuegen(int $id, int $version, string $titel, string $beschreibung, ?string $betrag, ?string $zielgruppe,
        ?string $zeitraumAb, ?string $zeitraumBis, ?string $finanzierungsplan, string $eingereichtAm, ?string $aenderungsgrund): void
    {
        if ($zeitraumAb === null && $zeitraumBis !== null) {
            throw new \DomainException('Ein Zeitraum braucht einen Beginn.');
        }
        DB::insert(
            'insert into antrag_version (antrag_id, version, titel, beschreibung, zielgruppe, zeitraum, betrag, finanzierungsplan,
                                         eingereicht_am, aenderungsgrund, erfasst_von)
             values (?, ?, ?, ?, ?, case when ?::date is null then null else daterange(?::date, ?::date + 1) end, ?, ?, ?, ?, ?)',
            [$id, $version, trim($titel), trim($beschreibung), self::leerAlsNull($zielgruppe),
                $zeitraumAb, $zeitraumAb, $zeitraumBis, self::leerAlsNull($betrag), self::leerAlsNull($finanzierungsplan),
                $eingereichtAm, self::leerAlsNull($aenderungsgrund), Auth::id()],
        );
    }

    /**
     * Status, der aus einem Vorgang eines anderen Dienstes folgt (Auszahlung, Verwendungsnachweis).
     * Läuft in dessen Transaktion und unter dessen Kontext; den Wechsel prüft der Trigger.
     */
    public function statusFolgt(int $id, Antragsstatus $status, ?string $kommentar = null): void
    {
        $this->statusEinfuegen($id, $status, $kommentar);
    }

    private function statusEinfuegen(int $id, Antragsstatus $status, ?string $kommentar, bool $ohnePerson = false): void
    {
        DB::insert('insert into antrag_status (antrag_id, status, durch, kommentar) values (?, ?, ?, ?)',
            [$id, $status->value, $ohnePerson ? null : Auth::id(), self::leerAlsNull($kommentar)]);
    }

    private static function pruefeEmpfaengerart(string $empfaengerart): void
    {
        if (! array_key_exists($empfaengerart, self::EMPFAENGERART)) {
            throw new \InvalidArgumentException("Unbekannte Empfängerart: {$empfaengerart}");
        }
    }

    private static function leerAlsNull(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : trim($text);
    }
}
