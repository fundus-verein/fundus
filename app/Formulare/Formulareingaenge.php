<?php

declare(strict_types=1);

namespace App\Formulare;

use App\Altdaten\Bereinigung;
use App\Antraege\Antraege;
use App\Antraege\Antragstellerzugang;
use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Kommunikation\Anlaesse;
use App\Kommunikation\Systemnachricht;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Kontoaenderungen;
use App\Lastschrift\Mandate;
use App\Mitglieder\Mitgliederverwaltung;
use App\Partner\Partnerverwaltung;
use App\Regelwerke\Formularfassungen;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Veranstaltungen\Anmeldestatus;
use App\Veranstaltungen\Anmeldungen;
use App\Veranstaltungen\Veranstaltungen;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Eingänge aus den öffentlichen Formularen (Fachkonzept 15.1, 15.4, 11.6, 13.3).
 *
 * Der Weg eines Eingangs, jeder Schritt mit eigener Transaktion und Eintrag im Änderungsprotokoll:
 *
 *   einreichen()    Das Formular wurde abgeschickt. Fundus merkt sich die Angaben und schickt einen
 *                   Bestätigungslink an die angegebene Adresse. Noch ist nichts beim Verein eingegangen.
 *   bestaetigen()   Der Absender hat den Link benutzt: Die Adresse gehört ihm. Erst jetzt legt Fundus die
 *                   Angaben als unveränderliches Dokument ab (Eingangsweg „Portal“, Art „Förderantrag“).
 *   alsAntragUebernehmen() / ablehnen()   Ein Mensch entscheidet. Ein Eingang ändert nie von selbst
 *                   Fachdaten (11.6): Antrag und Antragsteller entstehen erst durch die Übernahme.
 *   aufraeumen()    Unbestätigte Eingänge, deren Link abgelaufen ist, verschwinden mit allen Angaben.
 *
 * Förderanträge können vorher als Entwurf mit Anlagen gespeichert werden ({@see Foerderantragsentwuerfe}); der Entwurf
 * führt ohne zweiten Link in einen bestätigten Eingang, weil schon sein Link die Adresse bestätigt hat.
 *
 * Schutz vor Missbrauch (15.4): je Adresse höchstens HOECHSTENS_UNBESTAETIGT offene Eingänge und im
 * ganzen Verein höchstens GESAMT_UNBESTAETIGT. Wer die Grenze reißt, bekommt dieselbe Antwort, aber keine
 * E-Mail. So lässt sich weder das Postfach Fremder mit Bestätigungsmails fluten noch die Tabelle füllen.
 */
final class Formulareingaenge
{
    public const int HOECHSTENS_UNBESTAETIGT = 3;

    public const int GESAMT_UNBESTAETIGT = 200;

    public function __construct(private readonly Vereinsparameter $parameter) {}

    /** Ist das Formular offen? Nur mit eingeschaltetem Schalter und mit Impressum und Datenschutzhinweisen (15.4). */
    public function offen(string $art): bool
    {
        $heute = now()->toDateString();
        $schalter = match ($art) {
            Foerderantragsformular::ART => 'formulare.foerderantrag_aktiv',
            Mitgliedsantragsformular::ART => 'formulare.mitgliedsantrag_aktiv',
            Anfrageformulare::KONTAKT => 'formulare.kontakt_aktiv',
            Anfrageformulare::SPENDE => 'formulare.spende_aktiv',
            Anfrageformulare::VERANSTALTUNG => 'formulare.veranstaltung_aktiv',
            default => throw new \InvalidArgumentException("Ein Formular „{$art}“ gibt es nicht."),
        };

        return $this->parameter->wert($schalter, $heute) === true
            && filled($this->parameter->wert('verein.impressum', $heute))
            && filled($this->parameter->wert('verein.datenschutzhinweise', $heute));
    }

    /**
     * Angaben entgegennehmen und den Bestätigungslink schicken.
     *
     * @param  array<string, string>  $angaben
     * @return bool ob ein Eingang angelegt und eine Mail verschickt wurde (false bei überschrittener Grenze)
     */
    public function einreichen(string $art, string $email, array $angaben, string $fassung): bool
    {
        $email = Str::lower(trim($email));
        $heute = now()->toDateString();
        // Texte der geltenden Formularfassung (12.5): Kennung und Wortlaut der bestätigten Erklärung gehen mit
        $fassung = app(Formularfassungen::class)->kennung($art, $fassung, $heute);
        $erklaerung = app(Formularfassungen::class)->am($art, $heute)?->erklaerung;
        if ($erklaerung !== null) {
            $angaben['erklaerung'] = (string) $erklaerung;
        }

        $stunden = (int) ($this->parameter->wert('formulare.bestaetigung_stunden', $heute) ?? 48);
        $token = Str::random(48);

        $angelegt = DB::transaction(function () use ($art, $email, $angaben, $fassung, $stunden, $token): bool {
            // Die Grenzen zählen unter einer Sperre, sonst schlüpfen gleichzeitige Anfragen durch
            DB::select("select pg_advisory_xact_lock(hashtext('formulareingang_einreichen'))");
            $offen = DB::table('formulareingang')->where('status', 'unbestaetigt')->where('gueltig_bis', '>', now());
            if ((clone $offen)->count() >= self::GESAMT_UNBESTAETIGT) {
                // Absender sehen trotzdem „gesendet“; der Betrieb soll merken, dass die Formulare gerade nichts annehmen
                // (Fuzzing 30.11.2026, F13). Höchstens einmal je Stunde, damit ein Angriff das Log nicht flutet.
                if (Cache::add('formulareingang_grenze_gemeldet', true, now()->addHour())) {
                    Log::warning('Öffentliche Formulare: '.self::GESAMT_UNBESTAETIGT.' unbestätigte Eingänge erreicht, neue Eingänge werden bis zum Ablauf der Links nicht angenommen.');
                }

                return false;
            }
            if ((clone $offen)->where('email', $email)->count() >= self::HOECHSTENS_UNBESTAETIGT) {
                return false;
            }

            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Formular, "Formular {$art} abgeschickt");
            DB::table('formulareingang')->insert([
                'art' => $art,
                'email' => $email,
                'formularfassung' => $fassung,
                'angaben' => json_encode(Iban::inAngabenVerschluesseln($angaben), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'bestaetigung_hash' => hash('sha256', $token),
                'eingegangen_am' => now(),
                'gueltig_bis' => now()->addHours($stunden),
            ]);

            return true;
        });
        if (! $angelegt) {
            return false;
        }

        // Nach dem Commit und mit Wiederholungen: Eine Störung des Mailservers darf den gespeicherten Eingang nicht
        // in eine Fehlerseite verwandeln, die zudem gegen die Grenze je Adresse zählt
        app(Systemnachricht::class)->eilig($email, 'Bitte bestätigen Sie Ihre E-Mail-Adresse ('.self::bezeichnung($art).')', 'formulare.mail.bestaetigen', [
            'link' => route('formulare.bestaetigen', ['token' => $token]),
            'stunden' => $stunden,
            'was' => self::bezeichnung($art),
        ]);

        return true;
    }

    /**
     * Den Link der Bestätigungsmail einlösen: Die Angaben werden als Dokument abgelegt.
     *
     * @return int|null die ID des Eingangs, oder null, wenn der Link unbekannt, abgelaufen oder schon benutzt ist
     */
    public function bestaetigen(string $token): ?int
    {
        $hash = hash('sha256', $token);

        return DB::transaction(function () use ($hash): ?int {
            $eingang = DB::table('formulareingang')->where('bestaetigung_hash', $hash)->lockForUpdate()->first();
            if (! $eingang instanceof \stdClass || $eingang->status !== 'unbestaetigt' || now()->greaterThan($eingang->gueltig_bis)) {
                return null;
            }

            /** @var array<string, string> $angaben */
            $angaben = Iban::inAngabenEntschluesseln(json_decode((string) $eingang->angaben, true, 512, JSON_THROW_ON_ERROR));
            $jetzt = now();
            $dokumente = app(Dokumente::class);
            $titel = self::bezeichnung($eingang->art).' online: '.self::betreff($eingang->art, $angaben);

            // Die Beitrittserklärung enthält keine Bankdaten: Wer Mitgliederdaten sieht, soll nicht automatisch IBANs sehen
            $hauptangaben = array_diff_key($angaben, array_flip(Mitgliedsantragsformular::BANKFELDER));
            $dokumentId = $eingang->art === Anfrageformulare::VERANSTALTUNG ? null : $this->ablegen($dokumente, $eingang, $hauptangaben, $jetzt->toIso8601String(),
                self::bezeichnung($eingang->art).' online '.$eingang->id.'.xml', $titel, self::dokumentklasse($eingang->art));
            $mandatDokumentId = null;
            if (($angaben['mandat'] ?? null) === '1') {
                $mandatDokumentId = $this->ablegen($dokumente, $eingang, array_intersect_key($angaben, array_flip(Mitgliedsantragsformular::BANKFELDER)),
                    $jetzt->toIso8601String(), 'SEPA-Mandat online '.$eingang->id.'.xml', 'SEPA-Mandat online: '.self::betreff($eingang->art, $angaben), 'sepa_mandat');
            }

            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Formular, 'E-Mail-Adresse bestätigt, Formular eingegangen', bezug: 'formulareingang:'.$eingang->id);
            DB::table('formulareingang')->where('id', $eingang->id)->update([
                'status' => 'bestaetigt', 'bestaetigt_am' => $jetzt, 'dokument_id' => $dokumentId, 'mandat_dokument_id' => $mandatDokumentId,
            ]);

            // Eingangsbestätigung beim Mitgliedsantrag (Anlass „antrag_eingang“, 23.11.2026): eine Systemmail nach
            // dem Commit, weil es noch keinen Partner und damit keinen Ausgang gibt
            if ($eingang->art === Mitgliedsantragsformular::ART && app(Anlaesse::class)->automatisch('antrag_eingang', $jetzt->toDateString())) {
                app(Systemnachricht::class)->senden((string) $eingang->email, 'Ihr Mitgliedsantrag ist eingegangen', 'formulare.mail.eingang', [
                    'vorname' => (string) ($angaben['vorname'] ?? ''), 'nachname' => (string) ($angaben['nachname'] ?? ''),
                    'mandat' => ($angaben['mandat'] ?? null) === '1',
                ]);
            }

            return (int) $eingang->id;
        });
    }

    /**
     * Den Eingang als Antrag übernehmen. Der Antragsteller ist ein schon vorhandener Partner oder wird aus
     * den Angaben neu angelegt (Dublettenprüfung ist Sache des Menschen, der hier entscheidet, 13.3).
     *
     * @param  int|null  $antragstellerId  vorhandener Partner; null = neu aus den Angaben anlegen
     * @return int die ID des Antrags
     */
    public function alsAntragUebernehmen(int $eingangId, ?int $antragstellerId, string $empfaengerart): int
    {
        return DB::transaction(function () use ($eingangId, $antragstellerId, $empfaengerart): int {
            $eingang = $this->bestaetigten($eingangId);
            if ($eingang->art !== Foerderantragsformular::ART) {
                throw new \DomainException('Dieser Eingang ist kein Förderantrag.');
            }
            /** @var array<string, string> $a */
            $a = json_decode((string) $eingang->angaben, true, 512, JSON_THROW_ON_ERROR);
            $eingangAm = now()->parse($eingang->bestaetigt_am)->toDateString();

            if ($antragstellerId === null) {
                $antragstellerId = $this->antragstellerAnlegen($a, $eingangAm);
            } elseif (! DB::table('partner')->where('id', $antragstellerId)->exists()) {
                throw new \DomainException('Diesen Partner gibt es nicht.');
            }

            $antrag = app(Antraege::class);
            $antragId = $antrag->erfassen(
                $antragstellerId, (int) $a['antragsart_id'], $eingangAm, $empfaengerart, $a['titel'], $a['beschreibung'],
                betrag: $a['betrag'] ?? null, zielgruppe: $a['zielgruppe'] ?? null,
                zeitraumAb: $a['zeitraum_ab'] ?? null, zeitraumBis: $a['zeitraum_bis'] ?? null,
                finanzierungsplan: $a['finanzierungsplan'] ?? null,
            );
            // Wer sich gemeldet hat, steht nicht im Antrag, sondern in einer internen Notiz
            $antrag->notiz($antragId, self::kontaktnotiz($a, (string) $eingang->formularfassung));
            $dokumente = app(Dokumente::class);
            $dokumente->partnerBezug((int) $eingang->dokument_id, $antragstellerId, Bezugsrolle::Betrifft);
            // Der Antrag zeigt die Angaben-Datei und die Anlagen, die der Antragsteller hochgeladen hat (13.3)
            $dokumente->antragBezug((int) $eingang->dokument_id, $antragId, Bezugsrolle::Betrifft);
            foreach (DB::table('formulareingang_anlage')->where('eingang_id', $eingangId)->orderBy('id')->pluck('dokument_id') as $anlageDokument) {
                $dokumente->antragBezug((int) $anlageDokument, $antragId, Bezugsrolle::AnlageZu);
            }

            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Formulareingang als Antrag übernommen', bezug: 'formulareingang:'.$eingangId);
            DB::table('formulareingang')->where('id', $eingangId)->update([
                'status' => 'uebernommen', 'antrag_id' => $antragId, 'erledigt_am' => now(), 'erledigt_von' => Auth::id(), 'angaben' => null,
            ]);

            // Zugang zu Stand und Unterlagen (13.3), weil die Person online eingereicht hat
            app(Antragstellerzugang::class)->versenden($antragId);

            return $antragId;
        });
    }

    /**
     * Den Eingang als Aufnahmeantrag übernehmen: Die Person wird als Partner angelegt (oder mit einem vorhandenen
     * Partner verknüpft), die Mitgliedschaft entsteht mit Status „beantragt“. Angenommen wird wie immer später
     * (aufnahme_freigeben). Auf Wunsch wird aus den Bankdaten des Antrags Bankverbindung und SEPA-Mandat
     * (Erteilungsweg „online“, mit dem Wortlaut als Dokument). Sonst wartet das Mandat unter Beiträge & Lastschrift ›
     * Kontoänderungen auf die Kasse ({@see Kontoaenderungen::ausOnlineantrag()}). Die gewünschte Beitragshöhe bleibt im
     * Dokument und ist im Dialog „Beitrag vereinbaren“ vorbelegt ({@see self::beitragswunsch()}).
     *
     * @param  int|null  $partnerId  vorhandener Partner; null = neu aus den Angaben anlegen
     * @return int die ID der Mitgliedschaft
     */
    public function alsMitgliedUebernehmen(int $eingangId, ?int $partnerId, bool $mandatAnlegen): int
    {
        return DB::transaction(function () use ($eingangId, $partnerId, $mandatAnlegen): int {
            $eingang = $this->bestaetigten($eingangId);
            if ($eingang->art !== Mitgliedsantragsformular::ART) {
                throw new \DomainException('Dieser Eingang ist kein Mitgliedsantrag.');
            }
            /** @var array<string, string> $a */
            $a = Iban::inAngabenEntschluesseln(json_decode((string) $eingang->angaben, true, 512, JSON_THROW_ON_ERROR));
            $ab = now()->parse($eingang->bestaetigt_am)->toDateString();
            if ($mandatAnlegen && ($a['mandat'] ?? null) !== '1') {
                throw new \DomainException('Der Antrag enthält kein Lastschriftmandat.');
            }

            if ($partnerId === null) {
                $partnerId = app(Partnerverwaltung::class)->personAnlegen(
                    $ab, ['vorname' => $a['vorname'], 'nachname' => $a['nachname']], $a['geburtsdatum'],
                    ['strasse' => $a['strasse'], 'hausnummer' => $a['hausnummer'], 'plz' => $a['plz'], 'ort' => $a['ort']],
                    $a['email'], $a['telefon'] ?? null, Quelle::Verwaltung, 'Mitgliedsantrag laut öffentlichem Formular',
                );
            } elseif (! DB::table('partner')->where('id', $partnerId)->exists()) {
                throw new \DomainException('Diesen Partner gibt es nicht.');
            }

            $mitgliedschaftId = app(Mitgliederverwaltung::class)->aufnehmen(
                $partnerId, $ab, (int) $a['mitgliedsart_id'], nurBeantragt: true, bezug: 'formulareingang:'.$eingangId,
                kommentar: 'Mitgliedsantrag laut öffentlichem Formular',
            );

            if ($mandatAnlegen) {
                // Kontoinhaber nur als Text, wenn er vom Mitglied abweicht (Eltern zahlen); sonst bleibt das Feld leer (8.2)
                $abweichend = Bereinigung::kontoinhaberIstMitglied($a['kontoinhaber'], $a['vorname'], $a['nachname']) ? null : $a['kontoinhaber'];
                $bankverbindung = app(Bankverbindungen::class)->anlegen($partnerId, $ab, $abweichend, $a['iban'], $a['bic'] ?? null, 'Online-Mitgliedsantrag');
                app(Mandate::class)->erteilen(
                    $partnerId, $bankverbindung, $ab, $a['mandatstext_fassung'], erteilungsweg: 'online',
                    dokumentId: (int) $eingang->mandat_dokument_id, kommentar: 'Online-Mitgliedsantrag',
                );
            }
            $dokumente = app(Dokumente::class);
            // Das Mandat-Dokument gehört zur Person, auch wenn das Mandat selbst noch fehlt (Audit 22.12.2026, N2)
            if ($eingang->mandat_dokument_id !== null) {
                $dokumente->partnerBezug((int) $eingang->mandat_dokument_id, $partnerId, Bezugsrolle::Betrifft);
            }
            $dokumente->partnerBezug((int) $eingang->dokument_id, $partnerId, Bezugsrolle::Betrifft);
            $dokumente->mitgliedschaftBezug((int) $eingang->dokument_id, $mitgliedschaftId, Bezugsrolle::Betrifft);

            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Formulareingang als Aufnahmeantrag übernommen', bezug: 'formulareingang:'.$eingangId);
            DB::table('formulareingang')->where('id', $eingangId)->update([
                'status' => 'uebernommen', 'partner_id' => $partnerId, 'mitgliedschaft_id' => $mitgliedschaftId,
                'erledigt_am' => now(), 'erledigt_von' => Auth::id(), 'angaben' => null,
            ]);
            if (! $mandatAnlegen && ($a['mandat'] ?? null) === '1') {
                app(Kontoaenderungen::class)->ausOnlineantrag($eingang, $partnerId, $a, $ab);
            }

            return $mitgliedschaftId;
        });
    }

    /**
     * Was die Person im Online-Antrag zum Beitrag angegeben hat, für die Vorbelegung der Beitragsvereinbarung. Steht nur im
     * unveränderlichen Dokument; eine zweite Kopie in der Datenbank wäre überflüssig.
     *
     * @return array{jahresbeitrag: ?string, mandat: bool}|null null, wenn die Mitgliedschaft nicht aus einem Online-Antrag kommt
     */
    public function beitragswunsch(int $mitgliedschaftId): ?array
    {
        $eingang = DB::selectOne(
            'select f.mandat_dokument_id, (select v.sha256 from dokument_version v where v.dokument_id = f.dokument_id order by v.id limit 1) as sha256
               from formulareingang f where f.mitgliedschaft_id = ? and f.art = ?', [$mitgliedschaftId, Mitgliedsantragsformular::ART]);
        if ($eingang === null) {
            return null;
        }
        $inhalt = $eingang->sha256 === null ? null : Dokumente::ablage()->get(Dokumente::ablagepfad($eingang->sha256));
        $xml = $inhalt === null ? false : simplexml_load_string($inhalt, options: LIBXML_NONET);
        $betrag = $xml === false ? '' : trim((string) $xml->angaben->jahresbeitrag);

        return ['jahresbeitrag' => $betrag === '' ? null : $betrag, 'mandat' => $eingang->mandat_dokument_id !== null];
    }

    /**
     * Anmeldung eines Gastes übernehmen (14.2): Person anlegen oder verknüpfen, anmelden, Ergebnis mit Abmeldelink mailen.
     */
    public function alsAnmeldungUebernehmen(int $eingangId, ?int $partnerId): Anmeldestatus
    {
        return DB::transaction(function () use ($eingangId, $partnerId): Anmeldestatus {
            [$eingang, $a] = $this->anfrage($eingangId, Anfrageformulare::VERANSTALTUNG);
            $v = app(Veranstaltungen::class)->lesen((int) $a['veranstaltung_id']) ?? throw new \DomainException('Diese Veranstaltung gibt es nicht.');
            $partnerId = $this->personZurAnfrage($a, $partnerId, $eingang, 'Anmeldung laut öffentlichem Formular');
            $status = app(Anmeldungen::class)->anmelden((int) $v->id, $partnerId, (int) $a['personen']);
            $anmeldung = (int) DB::table('veranstaltung_anmeldung')->where('veranstaltung_id', $v->id)->where('partner_id', $partnerId)->value('id');
            $this->uebernommen($eingangId, $partnerId, 'Formulareingang als Anmeldung übernommen');
            app(Systemnachricht::class)->senden((string) $eingang->email, 'Ihre Anmeldung: '.$v->bezeichnung, 'formulare.mail.veranstaltung', [
                'name' => $a['vorname'].' '.$a['nachname'], 'veranstaltung' => (string) $v->bezeichnung, 'wann' => date('d.m.Y, H:i', (int) strtotime((string) $v->beginn)).' Uhr',
                'personen' => (int) $a['personen'], 'warteliste' => $status === Anmeldestatus::Warteliste,
                'link' => URL::temporarySignedRoute('formulare.abmelden', now()->parse($v->ende), ['anmeldung' => $anmeldung]),
            ], $partnerId);

            return $status;
        });
    }

    /** Spendenankündigung übernehmen: Person anlegen oder verknüpfen. Die Spende selbst bucht die Kasse beim Zahlungseingang. */
    public function alsSpendeUebernehmen(int $eingangId, ?int $partnerId): int
    {
        return DB::transaction(function () use ($eingangId, $partnerId): int {
            [$eingang, $a] = $this->anfrage($eingangId, Anfrageformulare::SPENDE);
            $partnerId = $this->personZurAnfrage($a, $partnerId, $eingang, 'Spendenankündigung laut öffentlichem Formular');
            app(Dokumente::class)->partnerBezug((int) $eingang->dokument_id, $partnerId, Bezugsrolle::Betrifft);
            $this->uebernommen($eingangId, $partnerId, 'Spendenankündigung übernommen');

            return $partnerId;
        });
    }

    /** Kontaktanfrage beantwortet oder weitergegeben */
    public function kontaktErledigen(int $eingangId): void
    {
        DB::transaction(function () use ($eingangId): void {
            $this->anfrage($eingangId, Anfrageformulare::KONTAKT);
            $this->uebernommen($eingangId, null, 'Kontaktanfrage erledigt');
        });
    }

    /** @return array{0: \stdClass, 1: array<string, string>} */
    private function anfrage(int $id, string $art): array
    {
        $eingang = $this->bestaetigten($id);
        if ($eingang->art !== $art) {
            throw new \DomainException('Dieser Eingang gehört zu einem anderen Formular.');
        }
        /** @var array<string, string> $a */
        $a = json_decode((string) $eingang->angaben, true, 512, JSON_THROW_ON_ERROR);

        return [$eingang, $a];
    }

    /** @param  array<string, string>  $a */
    private function personZurAnfrage(array $a, ?int $partnerId, \stdClass $eingang, string $kommentar): int
    {
        if ($partnerId !== null) {
            return DB::table('partner')->where('id', $partnerId)->exists() ? $partnerId : throw new \DomainException('Diesen Partner gibt es nicht.');
        }
        $anschrift = isset($a['ort'], $a['plz'], $a['strasse']) ? array_filter(['strasse' => $a['strasse'], 'hausnummer' => $a['hausnummer'] ?? null, 'plz' => $a['plz'], 'ort' => $a['ort']], fn (?string $w): bool => $w !== null) : null;

        return app(Partnerverwaltung::class)->personAnlegen(now()->parse($eingang->bestaetigt_am)->toDateString(), ['vorname' => $a['vorname'], 'nachname' => $a['nachname']], null, $anschrift,
            $a['email'], $a['telefon'] ?? null, Quelle::Verwaltung, $kommentar);
    }

    private function uebernommen(int $eingangId, ?int $partnerId, string $vorgang): void
    {
        Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, $vorgang, bezug: 'formulareingang:'.$eingangId);
        DB::table('formulareingang')->where('id', $eingangId)->update([
            'status' => 'uebernommen', 'partner_id' => $partnerId, 'erledigt_am' => now(), 'erledigt_von' => Auth::id(), 'angaben' => null,
        ]);
    }

    /** Den Eingang ablehnen (Spam, Irrtum, nicht zuständig). Das Dokument bleibt; die Kopie der Angaben wird gelöscht. */
    public function ablehnen(int $eingangId, string $grund): void
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        DB::transaction(function () use ($eingangId, $grund): void {
            $this->bestaetigten($eingangId);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Formulareingang abgelehnt', bezug: 'formulareingang:'.$eingangId);
            DB::table('formulareingang')->where('id', $eingangId)->update([
                'status' => 'abgelehnt', 'abgelehnt_grund' => trim($grund), 'erledigt_am' => now(), 'erledigt_von' => Auth::id(), 'angaben' => null,
            ]);
        });
    }

    /**
     * Unbestätigte Eingänge löschen, deren Link abgelaufen ist (Datensparsamkeit, 15.4).
     *
     * @return int Anzahl gelöschter Eingänge
     */
    public function aufraeumen(): int
    {
        return DB::transaction(function (): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::System, 'Abgelaufene unbestätigte Formulareingänge löschen');

            // Anmeldungen von Gästen nach kurzer Frist (14.2); die Anmeldung selbst steht an der Person, siehe Loeschliste
            $tage = (int) $this->parameter->wert('veranstaltungen.gaeste_loeschen_tage', now()->toDateString());

            return DB::table('formulareingang')->where('status', 'unbestaetigt')->where('gueltig_bis', '<', now())->delete()
                + DB::table('formulareingang')->where('art', Anfrageformulare::VERANSTALTUNG)->whereNotNull('erledigt_am')->where('erledigt_am', '<', now()->subDays($tage))->delete();
        });
    }

    public static function bezeichnung(string $art): string
    {
        return match ($art) {
            Foerderantragsformular::ART => 'Förderantrag',
            Mitgliedsantragsformular::ART => 'Mitgliedsantrag',
            default => Anfrageformulare::BEZEICHNUNG[$art] ?? $art,
        };
    }

    private static function dokumentklasse(string $art): string
    {
        return match ($art) {
            Foerderantragsformular::ART => 'foerderantrag',
            Mitgliedsantragsformular::ART => 'beitrittserklaerung',
            Anfrageformulare::KONTAKT, Anfrageformulare::SPENDE => 'schriftverkehr',
            default => throw new \InvalidArgumentException("Ein Formular „{$art}“ gibt es nicht."),
        };
    }

    /** @param  array<string, string>  $angaben */
    private static function betreff(string $art, array $angaben): string
    {
        $wer = $angaben['organisation'] ?? trim(($angaben['vorname'] ?? '').' '.($angaben['nachname'] ?? ''));

        return in_array($art, [Mitgliedsantragsformular::ART, Anfrageformulare::SPENDE], true) ? $wer : trim(($angaben['titel'] ?? '').' ('.$wer.')');
    }

    /** Eingang in Zustand „bestätigt“ sperren; sonst Fehler. */
    private function bestaetigten(int $id): \stdClass
    {
        $eingang = DB::table('formulareingang')->where('id', $id)->lockForUpdate()->first();
        if (! $eingang instanceof \stdClass) {
            throw new \DomainException('Diesen Formulareingang gibt es nicht.');
        }
        if ($eingang->status !== 'bestaetigt') {
            throw new \DomainException('Dieser Eingang ist schon erledigt oder noch nicht bestätigt.');
        }

        return $eingang;
    }

    /** @param  array<string, string>  $a */
    private function antragstellerAnlegen(array $a, string $eingangAm): int
    {
        $partner = app(Partnerverwaltung::class);
        $anschrift = isset($a['ort']) ? array_filter([
            'strasse' => $a['strasse'] ?? null, 'hausnummer' => $a['hausnummer'] ?? null, 'plz' => $a['plz'] ?? null, 'ort' => $a['ort'],
        ], fn (?string $w): bool => $w !== null) : null;
        $kommentar = 'Antragsteller laut öffentlichem Formular';

        if (($a['antragsteller_art'] ?? '') === 'organisation') {
            return $partner->organisationAnlegen($eingangAm, ['name' => $a['organisation']], $anschrift, $a['email'], $a['telefon'] ?? null, Quelle::Verwaltung, $kommentar);
        }

        return $partner->personAnlegen($eingangAm, ['vorname' => $a['vorname'], 'nachname' => $a['nachname']], null, $anschrift, $a['email'], $a['telefon'] ?? null, Quelle::Verwaltung, $kommentar);
    }

    /** @param  array<string, string>  $a */
    private static function kontaktnotiz(array $a, string $fassung): string
    {
        return "Über das öffentliche Formular (Fassung {$fassung}) eingereicht. Ansprechperson: {$a['vorname']} {$a['nachname']}, "
            .'E-Mail '.$a['email'].(isset($a['telefon']) ? ', Telefon '.$a['telefon'] : '').'.';
    }

    /**
     * Angaben als XML-Datei ablegen: unveränderliches Systemdokument im Posteingang (11.6).
     *
     * @param  array<string, string>  $angaben
     */
    private function ablegen(Dokumente $dokumente, \stdClass $eingang, array $angaben, string $bestaetigtAm, string $dateiname, string $titel, string $dokumentklasse): int
    {
        $datei = tempnam(sys_get_temp_dir(), 'formular');
        if ($datei === false) {
            throw new \RuntimeException('Keine Zwischendatei möglich.');
        }
        try {
            file_put_contents($datei, self::xml($eingang, $bestaetigtAm, $angaben));

            return $dokumente->ablegen($datei, $dateiname, $titel, Eingangsweg::Portal, now()->toDateString(), $dokumentklasse, quelle: Quelle::Formular);
        } finally {
            @unlink($datei);
        }
    }

    /**
     * Die Angaben als XML.
     *
     * @param  array<string, string>  $angaben
     */
    private static function xml(\stdClass $eingang, string $bestaetigtAm, array $angaben): string
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;
        $wurzel = $dom->createElement('formulareingang');
        $dom->appendChild($wurzel);
        foreach (['art' => $eingang->art, 'formularfassung' => $eingang->formularfassung, 'eingegangen_am' => (string) now()->parse($eingang->eingegangen_am)->toIso8601String(),
            'email_bestaetigt_am' => $bestaetigtAm, 'email' => $eingang->email] as $name => $wert) {
            $wurzel->appendChild($dom->createElement($name))->appendChild($dom->createTextNode((string) $wert));
        }
        $knoten = $dom->createElement('angaben');
        $wurzel->appendChild($knoten);
        foreach ($angaben as $feld => $wert) {
            $knoten->appendChild($dom->createElement((string) $feld))->appendChild($dom->createTextNode((string) $wert));
        }

        return (string) $dom->saveXML();
    }
}
