<?php

declare(strict_types=1);

namespace App\Kommunikation;

use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Berechtigungen;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Briefstapel (Fachkonzept 11.5): Der Verein druckt selbst. Alle noch nicht gestapelten Briefe einer
 * Aussendung (bzw. alle offenen Einzelbriefe) werden nach PLZ sortiert in eine druckfertige PDF/A-Datei
 * gesetzt, vorne eine Liste zum Abhaken. PDF-Anhänge folgen hinter ihrem Brief; dann ist die Datei ein normales
 * PDF (Typst::pdf). Danach bestätigt die verantwortliche Person „gedruckt“ und
 * „zur Post gegeben am …“ (optional mit Porto). Erst „zur Post“ gilt als versendet.
 *
 * Der Satz läuft mit Typst (E-14) und der Vorlage aus resources/typst; die Briefe kommen als JSON
 * aus `nachricht.inhalt_satz` (Momentaufnahme). Die Datei bleibt mit Prüfsumme im Speicher.
 *
 * Bis „zur Post“ lässt sich ein Stapel ersetzen (E-51): neu setzen (Vereinsdaten und Layout von heute, Text bleibt) oder
 * gewählte Briefe neu aus der Vorlage fassen (neue Freigabe nötig). Der ersetzte Stapel bleibt mit Datei als Nachweis.
 */
final class Briefstapel
{
    public function __construct(
        private readonly Berechtigungen $berechtigungen,
    ) {}

    /**
     * Neuer Stapel aus allen offenen Briefen einer Aussendung (oder, ohne Aussendung, allen offenen
     * Einzelbriefen). Bei Aussendungen erst ab ihrer Freigabe, Einzelbriefe ab ihrer Freigabe im Ausgang (App\Kommunikation\Ausgang).
     *
     * @param  int|null  $nur  nur dieser eine Einzelbrief (25.11.2026: einen Brief gleich drucken)
     * @return int die ID des Stapels
     */
    public function erstellen(?int $aussendungId, ?int $nur = null): int
    {
        $userId = $this->darf();

        return DB::transaction(function () use ($aussendungId, $userId, $nur): int {
            // Zwei gleichzeitige Klicks sollen nicht zwei Stapel mit denselben Briefen versuchen
            DB::select('select pg_advisory_xact_lock(hashtext(?), ?)', ['briefstapel', $aussendungId ?? 0]);
            $briefe = array_values(array_filter($this->offen($aussendungId), fn (\stdClass $b): bool => $nur === null || (int) $b->id === $nur));
            if ($briefe === []) {
                throw new \DomainException('Es gibt keine offenen Briefe.');
            }

            $titel = $aussendungId === null ? 'Einzelbriefe vom '.date('d.m.Y')
                : 'Briefe: '.DB::table('aussendung')->where('id', $aussendungId)->value('titel');
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Briefstapel erstellen: '.$titel);

            return $this->stapeln($titel, $aussendungId, $briefe, $userId, null);
        });
    }

    /**
     * Setzt einen Stapel neu (26.11.2026, E-51): dieselben Briefe mit dem Text, wie er freigegeben ist, aber mit
     * Briefkopf, Fußzeile und Logo von heute und neuen QR-Codes. Der alte Stapel gilt danach als ersetzt; seine Datei
     * bleibt als Nachweis. Geht bis „zur Post“. War er schon gedruckt, sind die Blätter zu vernichten (Hinweis in der Maske).
     *
     * @return int die ID des neuen Stapels
     */
    public function neuSetzen(int $stapelId): int
    {
        $userId = $this->darf();

        return DB::transaction(function () use ($stapelId, $userId): int {
            $alt = $this->ersetzbar($stapelId);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Briefstapel neu setzen: '.$alt->bezeichnung, bezug: 'briefstapel:'.$stapelId);
            $this->ersetzen($stapelId, $userId);

            return $this->stapeln((string) $alt->bezeichnung, $alt->aussendung_id === null ? null : (int) $alt->aussendung_id,
                $this->briefeDes($stapelId), $userId, $stapelId);
        });
    }

    /**
     * Fasst die gewählten Briefe eines Stapels neu aus der heute gültigen Fassung ihrer Vorlage (26.11.2026, E-51).
     * Die Werte des Zwecks (Betrag, Fälligkeit …) kommen aus der Nachricht, die allgemeinen (Name, Anrede …) von heute.
     * Anschriftfeld, GiroCode und Anhänge bleiben. Die Freigabe dieser Briefe ist damit zurückgenommen: Sie warten auf
     * eine neue Freigabe (neufassungFreigeben) und kommen danach in den nächsten Stapel. Die übrigen Briefe werden wie bei
     * neuSetzen() sofort neu gesetzt. Der alte Stapel gilt als ersetzt.
     *
     * @param  list<int>  $neuFassen  Nachrichten-IDs der Briefe, die neu aus der Vorlage kommen
     * @return int|null die ID des neuen Stapels mit den übrigen Briefen, null wenn alle neu gefasst werden
     */
    public function neuAusVorlage(int $stapelId, array $neuFassen): ?int
    {
        $userId = $this->darf();
        $neuFassen = array_values(array_unique(array_map(intval(...), $neuFassen)));
        if ($neuFassen === []) {
            throw new \DomainException('Bitte mindestens einen Brief wählen, der neu aus der Vorlage kommen soll.');
        }

        return DB::transaction(function () use ($stapelId, $neuFassen, $userId): ?int {
            $alt = $this->ersetzbar($stapelId);
            $briefe = $this->briefeDes($stapelId);
            $fremd = array_diff($neuFassen, array_map(fn (\stdClass $b): int => (int) $b->id, $briefe));
            if ($fremd !== []) {
                throw new \DomainException('Mindestens ein gewählter Brief steht nicht in diesem Stapel.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Briefe neu aus der Vorlage fassen: '.$alt->bezeichnung, bezug: 'briefstapel:'.$stapelId);
            $this->ersetzen($stapelId, $userId);

            $heute = now()->toDateString();
            foreach ($neuFassen as $nachrichtId) {
                $inhalt = $this->neuGefasst($nachrichtId, $heute);
                // Erst der Vermerk, dann der Inhalt: Der Trigger lässt die Änderung nur mit Neufassung derselben Transaktion zu
                DB::table('nachricht_neufassung')->insert(['nachricht_id' => $nachrichtId, 'briefstapel_id' => $stapelId, 'neu_von' => $userId]);
                DB::table('nachricht')->where('id', $nachrichtId)->update($inhalt);
            }

            $uebrige = array_values(array_filter($briefe, fn (\stdClass $b): bool => ! in_array((int) $b->id, $neuFassen, true)));

            return $uebrige === [] ? null : $this->stapeln((string) $alt->bezeichnung, $alt->aussendung_id === null ? null : (int) $alt->aussendung_id,
                $uebrige, $userId, $stapelId);
        });
    }

    /**
     * Setzt einen noch nicht gedruckten Stapel ohne einen seiner Briefe neu (28.12.2026, E-57), weil dessen Freigabe
     * zurückgenommen wird (Freigaberuecknahme). Der alte Stapel gilt danach als ersetzt.
     *
     * @return int|null die ID des neuen Stapels, null wenn der Brief der einzige war
     */
    public function ohneBrief(int $stapelId, int $nachrichtId): ?int
    {
        $userId = $this->darf();

        return DB::transaction(function () use ($stapelId, $nachrichtId, $userId): ?int {
            $alt = $this->ersetzbar($stapelId);
            if ($alt->gedruckt_am !== null) {
                throw new \DomainException('Dieser Stapel ist schon gedruckt.');
            }
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Brief aus dem Briefstapel nehmen: '.$alt->bezeichnung, bezug: 'briefstapel:'.$stapelId);
            $this->ersetzen($stapelId, $userId);
            $uebrige = array_values(array_filter($this->briefeDes($stapelId), fn (\stdClass $b): bool => (int) $b->id !== $nachrichtId));

            return $uebrige === [] ? null : $this->stapeln((string) $alt->bezeichnung, $alt->aussendung_id === null ? null : (int) $alt->aussendung_id,
                $uebrige, $userId, $stapelId);
        });
    }

    /**
     * Die Briefe eines Stapels für die Auswahl „Neu aus Vorlage“, in der Reihenfolge des Stapels.
     * „bearbeitet“: eigener Text oder im Ausgang von Hand geändert (nach der letzten Neufassung); „unbekannt“: älterer
     * Brief, bei dem Fundus das nicht weiß. „hindernis“: warum der Brief nicht neu gefasst werden kann, sonst null.
     *
     * @return list<\stdClass> id, nr, empfaenger, betreff, bearbeitet (bool), unbekannt (bool), hindernis (?string)
     */
    public function briefeZurAuswahl(int $stapelId): array
    {
        $zeilen = array_values(DB::select(
            "select n.id, b.nr, n.betreff, n.zweck, n.eigener_text, n.platzhalterwerte is not null as mit_werten,
                    coalesce((select concat_ws(' ', pn.vorname, pn.nachname) from personenname pn where pn.partner_id = n.partner_id and pn.gueltig @> current_date),
                             (select o.name from organisationsname o where o.partner_id = n.partner_id and o.gueltig @> current_date), '') as empfaenger,
                    exists (select 1 from nachricht_bearbeitung x where x.nachricht_id = n.id
                             and x.bearbeitet_am > coalesce((select max(f.neu_am) from nachricht_neufassung f where f.nachricht_id = n.id), '-infinity')) as von_hand
               from briefstapel_brief b join nachricht n on n.id = b.nachricht_id
              where b.briefstapel_id = ? order by b.nr",
            [$stapelId],
        ));
        foreach ($zeilen as $z) {
            $z->bearbeitet = $z->eigener_text === true || $z->von_hand === true;
            $z->unbekannt = $z->eigener_text === null && ! $z->bearbeitet;
            $z->hindernis = ($z->mit_werten !== true && (Platzhalter::JE_ZWECK[$z->zweck] ?? []) !== [])
                ? 'Älterer Brief ohne gespeicherte Werte (z. B. Betrag): bitte im Ausgang bzw. im Lauf neu erzeugen.' : null;
        }

        return $zeilen;
    }

    /**
     * Neu gefasste Briefe, die auf ihre Freigabe warten, älteste zuerst.
     *
     * @return list<\stdClass> nachricht_id, partner_id, empfaenger, betreff, stapel, neu_von, neu_von_name, neu_am
     */
    public function neufassungen(): array
    {
        return array_values(DB::select(
            "select f.nachricht_id, n.partner_id, n.betreff, s.bezeichnung as stapel, f.neu_von, u.name as neu_von_name, f.neu_am,
                    coalesce((select concat_ws(' ', pn.vorname, pn.nachname) from personenname pn where pn.partner_id = n.partner_id and pn.gueltig @> current_date),
                             (select o.name from organisationsname o where o.partner_id = n.partner_id and o.gueltig @> current_date), '') as empfaenger
               from nachricht_neufassung f
               join nachricht n on n.id = f.nachricht_id
               join briefstapel s on s.id = f.briefstapel_id
               join users u on u.id = f.neu_von
              where f.freigegeben_am is null
              order by f.neu_am, f.nachricht_id"));
    }

    /**
     * Gibt neu gefasste Briefe frei; danach kommen sie in den nächsten Stapel ihrer Aussendung bzw. der Einzelbriefe.
     * Es gilt dasselbe Gegenlesen wie im Ausgang: Mit „Freigabe durch eine zweite Person“ gibt nicht frei, wer neu gefasst hat.
     *
     * @param  list<int>  $nachrichtIds
     */
    public function neufassungFreigeben(array $nachrichtIds): int
    {
        $userId = $this->darf();
        $nachrichtIds = array_values(array_unique(array_map(intval(...), $nachrichtIds)));
        if ($nachrichtIds === []) {
            throw new \DomainException('Bitte mindestens einen Brief wählen.');
        }
        $ausgang = app(Ausgang::class);

        return DB::transaction(function () use ($nachrichtIds, $userId, $ausgang): int {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Neu gefasste Briefe freigeben'.(count($nachrichtIds) > 1 ? ' ('.count($nachrichtIds).')' : ''));
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['nachricht_ausgang']);
            $offen = DB::table('nachricht_neufassung')->whereIn('nachricht_id', $nachrichtIds)->whereNull('freigegeben_am')->get(['id', 'nachricht_id', 'neu_von']);
            if ($offen->count() !== count($nachrichtIds)) {
                throw new \DomainException('Mindestens einer der Briefe wartet nicht (mehr) auf die Freigabe.');
            }
            if ($offen->contains(fn (\stdClass $f): bool => (int) $f->neu_von === $userId) && $ausgang->zweitePersonNoetig()) {
                throw new \DomainException('Wer Briefe neu gefasst hat, gibt sie nicht selbst frei (Vereinsparameter „Ausgang: Freigabe durch eine zweite Person“).');
            }
            if (($ueberholt = $ausgang->ueberholt($nachrichtIds)) !== []) {
                throw new \DomainException(implode(' ', array_unique($ueberholt)));
            }
            foreach ($offen as $f) {
                DB::table('nachricht_neufassung')->where('id', $f->id)->whereNull('freigegeben_am')
                    ->update(['freigegeben_am' => now()->toIso8601String(), 'freigegeben_von' => $userId]);
            }

            return $offen->count();
        });
    }

    /** Inhalt der Druckdatei, nach Prüfung der Prüfsumme */
    public function datei(int $stapelId): string
    {
        $s = DB::table('briefstapel')->where('id', $stapelId)->first() ?? throw new \DomainException('Unbekannter Briefstapel.');
        $pdf = Storage::disk('local')->get((string) $s->datei)
            ?? throw new \DomainException('Die Druckdatei fehlt im Speicher.');
        if (! hash_equals((string) $s->sha256, hash('sha256', $pdf))) {
            throw new \DomainException('Die Druckdatei passt nicht zu ihrer Prüfsumme.');
        }

        return $pdf;
    }

    public function gedruckt(int $stapelId, string $am): void
    {
        $this->ereignis($stapelId, 'gedruckt', $am, null);
    }

    public function zurPost(int $stapelId, string $am, ?int $portoCent = null): void
    {
        $this->ereignis($stapelId, 'zur_post', $am, $portoCent);
    }

    /**
     * Stapel mit Briefzahl und Ereignissen, neueste zuerst.
     *
     * @return list<\stdClass>
     */
    public function liste(): array
    {
        return array_values(DB::select(
            'select s.id, s.bezeichnung, s.aussendung_id, s.erstellt_am, u.name as erstellt_von_name,
                    (select count(*) from briefstapel_brief b where b.briefstapel_id = s.id) as briefe,
                    s.gedruckt_am::text as gedruckt_am, s.zur_post_am::text as zur_post_am, s.porto_cent, s.gedruckt_von, s.zur_post_von,
                    s.ersetzt_am, s.vorgaenger_id
               from briefstapel s
               join users u on u.id = s.erstellt_von
              order by s.id desc',
        ));
    }

    /**
     * Wo noch Briefe ohne Stapel liegen: je Aussendung (null = Einzelbriefe) die Anzahl.
     *
     * @return array<int|string, array{titel: string, briefe: int}> Schlüssel: Aussendungs-ID oder „einzel“
     */
    public function offeneQuellen(): array
    {
        $quellen = [];
        foreach (DB::select(
            "select n.aussendung_id, a.titel, count(*) as briefe
               from nachricht n
               left join aussendung a on a.id = n.aussendung_id
              where n.kanal = 'brief' and not nachricht_gestapelt(n.id)
                and nachricht_freigegeben(n.id)
              group by n.aussendung_id, a.titel
              order by n.aussendung_id nulls first",
        ) as $q) {
            $quellen[$q->aussendung_id ?? 'einzel'] = ['titel' => $q->aussendung_id === null ? 'Einzelbriefe' : (string) $q->titel, 'briefe' => (int) $q->briefe];
        }

        return $quellen;
    }

    /** @return list<\stdClass> freigegebene Einzelbriefe ohne Stapel: id, partner_id, empfaenger, betreff, erzeugt_am; älteste zuerst */
    public function wartend(): array
    {
        return array_values(DB::select(
            "select n.id, n.partner_id, n.betreff, n.erzeugt_am, coalesce((select concat_ws(' ', pn.vorname, pn.nachname) from personenname pn where pn.partner_id = n.partner_id and pn.gueltig @> current_date),
                    (select o.name from organisationsname o where o.partner_id = n.partner_id and o.gueltig @> current_date), '') as empfaenger
               from nachricht n
              where n.kanal = 'brief' and n.aussendung_id is null and n.inhalt_satz is not null
                and not nachricht_gestapelt(n.id) and nachricht_freigegeben(n.id)
              order by n.id"));
    }

    /** @return list<\stdClass> offene Briefe, nach PLZ sortiert */
    private function offen(?int $aussendungId): array
    {
        return array_values(DB::select(
            "select n.id, n.partner_id, n.inhalt_satz
               from nachricht n
              where n.kanal = 'brief' and n.aussendung_id is not distinct from ?
                and n.inhalt_satz is not null
                and not nachricht_gestapelt(n.id)
                and nachricht_freigegeben(n.id)
              order by n.inhalt_satz->>'plz', n.id",
            [$aussendungId],
        ));
    }

    /**
     * Legt den Stapel an, setzt die Datei und hält die Briefe mit ihrer Reihenfolge fest. Läuft in der Transaktion des Aufrufers.
     *
     * @param  list<\stdClass>  $briefe  id, partner_id, inhalt_satz; in Stapelreihenfolge
     */
    private function stapeln(string $titel, ?int $aussendungId, array $briefe, int $userId, ?int $vorgaengerId): int
    {
        $pdf = $this->setzen($titel, $briefe, now()->toDateString());
        $pruefsumme = hash('sha256', $pdf);
        // Ablage unter der Prüfsumme: Der Pfad steht vor dem Eintrag fest, und die Zeile bleibt unverändert
        $datei = "briefstapel/{$pruefsumme}.pdf";
        Storage::disk('local')->put($datei, $pdf);
        $id = (int) DB::table('briefstapel')->insertGetId([
            'bezeichnung' => $titel, 'aussendung_id' => $aussendungId, 'datei' => $datei, 'sha256' => $pruefsumme, 'erstellt_von' => $userId,
            'vorgaenger_id' => $vorgaengerId,
        ]);
        foreach ($briefe as $nr => $brief) {
            DB::table('briefstapel_brief')->insert(['nachricht_id' => $brief->id, 'briefstapel_id' => $id, 'nr' => $nr + 1]);
        }

        return $id;
    }

    /** Der Stapel, gesperrt gegen gleichzeitiges Bestätigen; nur solange er gilt und nicht zur Post ging */
    private function ersetzbar(int $stapelId): \stdClass
    {
        $s = DB::selectOne('select * from briefstapel where id = ? for update', [$stapelId])
            ?? throw new \DomainException('Unbekannter Briefstapel.');
        if ($s->ersetzt_am !== null) {
            throw new \DomainException('Dieser Stapel ist schon ersetzt.');
        }
        if ($s->zur_post_am !== null) {
            throw new \DomainException('Dieser Stapel ist schon zur Post gegeben. Versendete Briefe bleiben, wie sie sind; eine Korrektur geht nur mit einem neuen Brief.');
        }

        return $s;
    }

    private function ersetzen(int $stapelId, int $userId): void
    {
        DB::table('briefstapel')->where('id', $stapelId)->whereNull('ersetzt_am')
            ->update(['ersetzt_am' => now()->toIso8601String(), 'ersetzt_von' => $userId]);
    }

    /** @return list<\stdClass> die Briefe des Stapels (id, partner_id, inhalt_satz), nach PLZ sortiert wie beim Erstellen */
    private function briefeDes(int $stapelId): array
    {
        return array_values(DB::select(
            "select n.id, n.partner_id, n.inhalt_satz from briefstapel_brief b join nachricht n on n.id = b.nachricht_id
              where b.briefstapel_id = ? order by n.inhalt_satz->>'plz', n.id",
            [$stapelId],
        ));
    }

    /**
     * Der neue Inhalt eines Briefs aus der heute gültigen Fassung seiner Vorlage. Anschriftfeld, PLZ, GiroCode und
     * QR-Angebot bleiben aus der Momentaufnahme, Ort und Datum werden von heute.
     *
     * @return array<string, mixed> Spalten für nachricht
     */
    private function neuGefasst(int $nachrichtId, string $heute): array
    {
        $n = DB::selectOne('select n.*, f.vorlage_id from nachricht n join vorlage_fassung f on f.id = n.vorlage_fassung_id where n.id = ?', [$nachrichtId])
            ?? throw new \DomainException('Unbekannter Brief.');
        $zusatz = $n->platzhalterwerte === null ? [] : (array) json_decode((string) $n->platzhalterwerte, true, flags: JSON_THROW_ON_ERROR);
        if ($n->platzhalterwerte === null && (Platzhalter::JE_ZWECK[$n->zweck] ?? []) !== []) {
            throw new \DomainException('„'.$n->betreff.'“ ist ein älterer Brief ohne gespeicherte Werte und lässt sich nicht neu aus der Vorlage fassen.');
        }
        $vorlagen = app(Vorlagen::class);
        $fassung = $vorlagen->fassung((int) $n->vorlage_id, $heute)
            ?? throw new \DomainException('Die Vorlage von „'.$n->betreff.'“ hat heute keine gültige Fassung.');
        $inhalt = $vorlagen->nachFassung((int) $fassung->id, $heute, (int) $n->partner_id, 'brief', array_map('strval', $zusatz), null, (string) $n->zweck);

        $alt = (array) json_decode((string) $n->inhalt_satz, true, flags: JSON_THROW_ON_ERROR);
        $ort = trim((string) app(Vereinsparameter::class)->wert('verein.ort', $heute));
        $datum = Anzeige::datum($heute);
        $satz = ['betreff' => $inhalt['betreff'], 'bloecke' => $inhalt['bloecke'], 'datum' => $ort === '' ? $datum : "{$ort}, {$datum}"] + $alt;

        return [
            'betreff' => $inhalt['betreff'], 'inhalt_text' => $inhalt['text'], 'quelltext' => $inhalt['quelltext'],
            'inhalt_satz' => json_encode($satz, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'vorlage_fassung_id' => $fassung->id, 'eigener_text' => false,
        ];
    }

    /**
     * Setzt die Briefe mit Typst in ein PDF/A-2b (mit PDF-Anhängen: normales PDF). Die Daten gehen als JSON-Datei hinein, nie als Quelltext.
     *
     * @param  list<\stdClass>  $briefe
     */
    private function setzen(string $titel, array $briefe, string $heute): string
    {
        $anhaenge = app(Anhaenge::class);
        $dateien = Briefsatz::dateien($heute);
        $mitAnlagen = false;
        $saetze = [];
        foreach ($briefe as $b) {
            $satz = (array) json_decode((string) $b->inhalt_satz, true, flags: JSON_THROW_ON_ERROR);
            // PDF-Anhänge der Nachricht folgen hinter dem Brief (11.5); jede Datei nur einmal im Arbeitsordner
            $beilagen = $anhaenge->fuerBrief($anhaenge->derNachricht((int) $b->id));
            $satz['anlagen'] = $beilagen['satz'];
            $dateien += $beilagen['dateien'];
            $dateien += Briefsatz::girodatei($satz, "giro-{$b->id}.svg");
            $mitAnlagen = $mitAnlagen || $beilagen['satz'] !== [];
            // „Post lieber per E-Mail?“ (11.4): Der Code entsteht erst jetzt, mit dem Druck, und nur als Hash in der Datenbank
            if (($satz['qr'] ?? false) === true) {
                $code = app(Umstellcodes::class)->erzeugen((int) $b->id, (int) $b->partner_id, $heute);
                $datei = "qr-{$b->id}.svg";
                $dateien[$datei] = $code['svg'];
                $satz['qr'] = [...$code['satz'], 'datei' => $datei];
            } else {
                $satz['qr'] = false;
            }
            $saetze[] = $satz;
        }

        return Typst::pdf('briefstapel.typ', ['titel' => $titel, ...Briefsatz::rahmen($heute), 'briefe' => $saetze], $dateien, pdfA: ! $mitAnlagen);
    }

    private function ereignis(int $stapelId, string $ereignis, string $am, ?int $portoCent): void
    {
        $userId = $this->darf();
        if ($am > now()->toDateString()) {
            throw new \DomainException('Das Datum liegt in der Zukunft.');
        }
        DB::transaction(function () use ($stapelId, $ereignis, $am, $portoCent, $userId): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $ereignis === 'gedruckt' ? 'Briefstapel gedruckt' : 'Briefstapel zur Post gegeben',
                bezug: 'briefstapel:'.$stapelId);
            if (DB::table('briefstapel')->where('id', $stapelId)->whereNotNull('ersetzt_am')->exists()) {
                throw new \DomainException('Dieser Stapel ist ersetzt. Bitte den neuen Stapel drucken.');
            }
            // Einmal setzbare Spalten am Stapel (E-37); das WHERE fängt den zweiten Klick ab
            $werte = $ereignis === 'gedruckt'
                ? ['gedruckt_am' => $am, 'gedruckt_von' => $userId]
                : ['zur_post_am' => $am, 'zur_post_von' => $userId, 'porto_cent' => $portoCent];
            if (DB::table('briefstapel')->where('id', $stapelId)->whereNull($ereignis.'_am')->update($werte) !== 1) {
                throw new \DomainException('Das ist für diesen Stapel schon bestätigt.');
            }
        });
    }

    private function darf(): int
    {
        $userId = (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.'));
        if (! $this->berechtigungen->darf($userId, Recht::NachrichtSchreiben, now()->toDateString())) {
            throw new \DomainException('Briefstapel erstellt und bestätigt, wer Nachrichten an einzelne Personen schreiben und Briefe drucken darf.');
        }

        return $userId;
    }
}
