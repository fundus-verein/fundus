<?php

declare(strict_types=1);

namespace App\Partner;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragskorrekturen;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragsvereinbarungen;
use App\Beitraege\Guthaben;
use App\Datenschutz\Loeschliste;
use App\Kassenbuch\Betrag;
use App\Kommunikation\Anlassnachrichten;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsnummer;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Doppelt angelegte Partner zusammenführen (Fachkonzept 5.4.1, 6.4).
 *
 * Nichts wird umgehängt: Der übernommene Partner bleibt mit seiner Geschichte (Spenden, Anträge, Nachrichten, Buchungen)
 * erhalten und verweist auf das Ziel. Er verschwindet aus Suche und Auswahl. So ist das Aufheben nur ein Gegenereignis, und
 * festgeschriebene Daten ändern sich nie. Was noch läuft, steht vorher nur beim Ziel (hindernisse).
 *
 * Doppelte Mitgliedschaft (26.11.2026): Sind beide Einträge Mitglied, endet die Mitgliedschaft des übernommenen
 * Eintrags am Tag des Zusammenführens (Grund „Zusammenführung“, kein Austritt), mit ihren Beitragsvereinbarungen und
 * Beitragsmandaten. Der Beitrag des Ziels wird nach Wahl die Summe, der höhere oder bleibt (BEITRAG, nur beim freien
 * Beitragsmodell). Er gilt ab dem Tag, ab dem der Beitrag der Dublette entfällt (siehe unten, sonst ab heute), bei
 * „Summe“ also schon für das laufende Jahr (27.11.2026); hat dafür schon ein Beitragslauf Forderungen gestellt,
 * fordert Fundus den Unterschied beim Ziel nach (Beitragskorrekturen „Nachforderung“). War der übernommene Eintrag früher Mitglied, gilt sein Eintritt: „Eintritt verlegen“ beim
 * Ziel, eine Korrektur, die keine Forderungen anlegt. Eine Notiz am Ziel hält fest, was vorher galt. Der Beitrag der
 * doppelten Mitgliedschaft entfällt rückwirkend für jedes Beitragsjahr, in dem noch nichts eingezogen oder bezahlt ist
 * (27.11.2026): Die Vereinbarung ist ab dem Beginn des ersten solchen Jahres befreit, und schon gestellte Forderungen
 * dieser Jahre bekommen eine Erstattung als Gutschrift (Beitragskorrekturen, 7.6). Ist bezahlt, bleibt es dabei. Ist nur der
 * übernommene Eintrag Mitglied, bleibt es beim Hindernis: Die Richtung ist dann falsch herum.
 */
final class Zusammenfuehrung
{
    /** Kontaktdaten: Anker, Zustandstabelle, Fremdschlüssel */
    private const array KONTAKT = ['anschrift' => 'anschrift_zustand', 'email_adresse' => 'email_adresse_zustand', 'telefonnummer' => 'telefonnummer_zustand'];

    /** @var array<string, string> Welcher Beitrag nach dem Zusammenführen zweier Mitgliedschaften gilt (26.11.2026: wählbar, Summe vorbelegt) */
    public const array BEITRAG = ['summe' => 'Summe beider Beiträge', 'hoeher' => 'der höhere Beitrag', 'ziel' => 'Beitrag des bleibenden Eintrags'];

    /** Hindernisse, die das Zusammenführen selbst auflöst, wenn beide Einträge Mitglied sind (offene Beiträge: beitragErlassen) */
    private const array LOEST_AUF = ['laufende Mitgliedschaft', 'Mandat noch aktiv', 'offenes Mitgliedskonto'];

    public function __construct(private readonly Partnerverwaltung $partner) {}

    /** @return list<string> was beim zu übernehmenden Partner noch läuft; leer = zusammenführen geht */
    public function hindernisse(int $partnerId): array
    {
        $heute = now()->toDateString();
        $gibt = fn (string $tabelle): bool => DB::table($tabelle)->where('partner_id', $partnerId)->whereRaw('(upper_inf(gueltig) or upper(gueltig) > ?::date)', [$heute])->exists();

        $gruende = [];
        if (DB::table('mitgliedschaft as m')->join('mitgliedschaft_status as s', 's.mitgliedschaft_id', '=', 'm.id')->where('m.partner_id', $partnerId)
            ->whereIn('s.status', ['beantragt', 'aktiv', 'ruhend'])->whereRaw('(upper_inf(s.gueltig) or upper(s.gueltig) > ?::date)', [$heute])->exists()) {
            $gruende[] = 'laufende Mitgliedschaft';
        }
        // Mit Bezug und Betrag (30.11.2026): Was offen ist, überträgt das Zusammenführen (kontoUebertragen). Ein Posten in
        // einem Lastschriftlauf, der noch nicht eingereicht ist, sperrt: Der Lauf hängt am Mandat, das beim Zusammenführen endet.
        // Ist er eingereicht, ist der Einzug unterwegs; kommt er zurück, überträgt die Rücklastschrift ihn (offenePostenNachholen).
        $posten = $this->offenePosten($partnerId);
        $frei = array_filter($posten, fn (\stdClass $f): bool => $f->lauf === null);
        $imLauf = array_filter($posten, fn (\stdClass $f): bool => $f->lauf !== null && $f->lauf !== 'eingereicht');
        if ($frei !== []) {
            $gruende[] = 'offenes Mitgliedskonto ('.implode(', ', array_map(fn (\stdClass $f): string => $f->bezug.' '.Anzeige::euro((string) $f->rest), $frei)).')';
        }
        if ($imLauf !== []) {
            $gruende[] = 'Lastschriftlauf noch nicht eingereicht ('.implode(', ', array_map(fn (\stdClass $f): string => $f->bezug.' '.Anzeige::euro((string) $f->rest), $imLauf)).')';
        }
        foreach (['benutzer_partner' => 'Benutzerkonto', 'amt_besetzung' => 'Amt im Verein', 'gruppe_partner' => 'Mitglied einer Gruppe', 'versammlung_geborene_stimmberechtigte' => 'geborenes Stimmrecht'] as $tabelle => $text) {
            if ($gibt($tabelle)) {
                $gruende[] = $text;
            }
        }
        foreach (app(Loeschliste::class)->sperrgruende($partnerId, $heute) as $grund) {
            if (str_contains($grund, 'Mandat noch aktiv') || str_contains($grund, 'Auslagen') || str_contains($grund, 'Betroffenen')) {
                $gruende[] = $grund;
            }
        }
        if ($gibt('partner_verarbeitungssperre')) {
            $gruende[] = 'Verarbeitungssperre';
        }

        return array_values(array_unique($gruende));
    }

    /** @param  bool  $kontakt  fehlende Kontaktdaten (Anschrift, E-Mail, Telefon) ab heute beim Ziel ergänzen */
    public function zusammenfuehren(int $uebernommenId, int $zielId, string $grund, bool $kontakt = true): int
    {
        return $this->mitFolgen($uebernommenId, $zielId, $grund, $kontakt)['id'];
    }

    /**
     * Was der Dialog je Eintrag nebeneinander zeigt: laufende Mitgliedschaft mit Eintritt, Beiträge, Beitragsmandat
     *
     * @return array{mitgliedschaft_id: int|null, nummer: string|null, eintritt: string|null, status: string|null, beitraege: list<array{vereinbarung_id: int, beitragsart_id: int, art: string, betrag: string|null, zahlweise: string|null}>, mandat: string|null}
     */
    public function vergleich(int $partnerId, string $heute): array
    {
        $m = DB::selectOne(
            "select m.mitgliedschaft_id as id, m.mitgliedsnummer, m.status, mitgliedschaft_eintritt(m.mitgliedschaft_id)::text as eintritt
               from mitgliedschaft_am(?::date) m
              where m.partner_id = ? and m.status in ('beantragt', 'aktiv', 'ruhend') order by m.mitgliedschaft_id limit 1",
            [$heute, $partnerId],
        );
        $beitraege = [];
        if ($m !== null) {
            $vereinbarungen = app(Beitragsvereinbarungen::class);
            foreach (DB::select('select v.id, v.beitragsart_id, z.zahlweise from beitragsvereinbarung v join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = v.id
                                  where v.mitgliedschaft_id = ? and z.gueltig @> ?::date order by v.id', [$m->id, $heute]) as $v) {
                $beitraege[] = ['vereinbarung_id' => (int) $v->id, 'beitragsart_id' => (int) $v->beitragsart_id,
                    'art' => (string) (app(Beitragsarten::class)->am((int) $v->beitragsart_id, $heute)->bezeichnung ?? 'Beitrag'),
                    'betrag' => $vereinbarungen->jahresbetragAm((int) $v->id, $heute), 'zahlweise' => $v->zahlweise === null ? null : (string) $v->zahlweise];
            }
        }
        $mandat = DB::scalar(
            "select m.mandatsreferenz from sepa_mandat m join sepa_mandat_zustand z on z.sepa_mandat_id = m.id and z.gueltig @> ?::date
              where m.partner_id = ? and m.zweck = 'beitrag' and z.status = 'aktiv' order by m.id limit 1",
            [$heute, $partnerId],
        );

        return [
            'mitgliedschaft_id' => $m === null ? null : (int) $m->id,
            'nummer' => $m === null ? null : app(Mitgliedsnummer::class)->anzeigen((int) $m->mitgliedsnummer, $heute),
            'eintritt' => $m?->eintritt === null ? null : (string) $m->eintritt,
            'status' => $m === null ? null : (string) $m->status,
            'beitraege' => $beitraege,
            'mandat' => $mandat === null ? null : (string) $mandat,
        ];
    }

    /** Kann der Beitrag gewählt werden? Nur beim freien Beitragsmodell; beim festen gilt immer der Beitragssatz. */
    public function beitragWaehlbar(string $heute): bool
    {
        return app(Vereinsparameter::class)->wert('beitrag.modell', $heute) !== 'fest';
    }

    /**
     * Zusammenführen mit allen Folgen (Klassenkommentar); auf Wunsch mit Mitteilung an die Person über den Ausgang.
     *
     * @param  string  $beitrag  Schlüssel aus BEITRAG, wenn beide Einträge Mitglied mit Beitrag sind
     * @return array{id: int, hinweis: string|null} hinweis: warum keine Mitteilung entstand
     */
    public function mitFolgen(int $uebernommenId, int $zielId, string $grund, bool $kontakt = true, string $beitrag = 'summe', bool $mitteilen = false): array
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte angeben, warum die beiden dieselbe Person oder Organisation sind.');
        }
        if ($uebernommenId === $zielId) {
            throw new \DomainException('Bitte zwei verschiedene Partner wählen.');
        }

        if (! array_key_exists($beitrag, self::BEITRAG)) {
            throw new \DomainException('Bitte wählen, welcher Beitrag gelten soll.');
        }

        return DB::transaction(function () use ($uebernommenId, $zielId, $grund, $kontakt, $beitrag, $mitteilen): array {
            DB::select("select pg_advisory_xact_lock(hashtext('partner_zusammenfuehrung'))");
            $heute = now()->toDateString();
            $uebernommen = $this->vergleich($uebernommenId, $heute);
            $ziel = $this->vergleich($zielId, $heute);
            $beideMitglied = $uebernommen['mitgliedschaft_id'] !== null && $ziel['mitgliedschaft_id'] !== null;

            // Erst prüfen, ohne etwas zu ändern; was die doppelte Mitgliedschaft betrifft, löst das Zusammenführen selbst,
            // ein offenes Mitgliedskonto immer (kontoUebertragen, 30.11.2026)
            $vorher = array_filter($this->hindernisse($uebernommenId), fn (string $h): bool => ! self::loestAuf($h) || (! $beideMitglied && ! str_contains($h, 'offenes Mitgliedskonto')));
            if ($vorher !== []) {
                throw new \DomainException('Beim Partner, der übernommen wird, läuft noch: '.implode(', ', $vorher).'. Bitte zuerst beenden oder die Richtung tauschen.');
            }
            if ($beideMitglied) {
                $this->mitgliedschaftenZusammenfassen($uebernommen, $ziel, $zielId, $beitrag, trim($grund), $heute);
            }
            $uebertragen = $this->kontoUebertragen($uebernommenId, $zielId, trim($grund), $heute);
            if ($uebertragen !== []) {
                app(Notizen::class)->anlegen($zielId, $heute, implode(' ', $uebertragen), kommentar: trim($grund));
            }
            $danach = $this->hindernisse($uebernommenId);
            if ($danach !== []) {
                throw new \DomainException('Beim Partner, der übernommen wird, läuft noch: '.implode(', ', $danach).'. Bitte zuerst beenden; einen Lastschriftlauf erst einreichen.');
            }

            Kontext::vorgang(Aenderungsart::Zusammenfuehrung, Quelle::Verwaltung, 'Partner zusammenführen', kommentar: trim($grund), bezug: 'partner:'.$zielId);
            $ergaenzt = $kontakt ? $this->kontaktErgaenzen($uebernommenId, $zielId) : [];
            Kontext::vorgang(Aenderungsart::Zusammenfuehrung, Quelle::Verwaltung, 'Partner zusammenführen', kommentar: trim($grund), bezug: 'partner:'.$zielId);
            $id = (int) DB::table('partner_zusammenfuehrung')->insertGetId(['uebernommen_id' => $uebernommenId, 'ziel_id' => $zielId, 'grund' => trim($grund), 'durch' => Auth::id()]);

            $hinweis = null;
            if ($mitteilen) {
                $hinweis = app(Anlassnachrichten::class)->zusammenfuehrung((int) Auth::id(), $zielId, [
                    'bisherige_nummer' => $beideMitglied ? '' : $this->letzteNummer($uebernommenId, $heute),
                    'beendete_mitgliedschaft' => $beideMitglied ? (string) $uebernommen['nummer'] : '',
                    'ergaenzt' => self::aufzaehlen($ergaenzt),
                ], $heute)['hinweis'];
            }

            return ['id' => $id, 'hinweis' => $hinweis];
        });
    }

    /**
     * Die Mitteilung zur Zusammenführung nachholen (27.11.2026: beim Zusammenführen das Häkchen vergessen). Nimmt die
     * jüngste wirksame Zusammenführung in diesen Partner und rechnet die Werte nach, so gut es nachträglich geht: Die
     * Mitgliedsnummer des anderen Eintrags steht fest; was damals an Kontaktdaten ergänzt wurde, weiß Fundus danach nicht
     * mehr, darum bleibt {{ergaenzt}} leer. Die Nachricht liegt danach im Ausgang und lässt sich dort vor der Freigabe ändern.
     *
     * @return array{nachricht_id: ?int, hinweis: ?string}
     */
    public function mitteilungNachholen(int $zielId): array
    {
        $z = DB::table('partner_zusammenfuehrung')->where('ziel_id', $zielId)->whereNull('aufgehoben_am')->orderByDesc('id')->first()
            ?? throw new \DomainException('In diesen Partner ist kein anderer Eintrag zusammengeführt.');
        $am = substr((string) $z->am, 0, 10);
        $heute = now()->toDateString();
        // Endete eine Mitgliedschaft des anderen Eintrags am Tag der Zusammenführung, war es die doppelte (mitgliedschaftenZusammenfassen)
        $beendet = DB::table('mitgliedschaft as m')->where('m.partner_id', $z->uebernommen_id)
            ->whereExists(fn ($q) => $q->from('mitgliedschaft_status as s')->whereColumn('s.mitgliedschaft_id', 'm.id')->whereRaw('upper(s.gueltig) = ?::date', [$am]))
            ->orderByDesc('m.id')->value('m.mitgliedsnummer');
        $angaben = [
            'bisherige_nummer' => $beendet === null ? $this->letzteNummer((int) $z->uebernommen_id, $heute) : '',
            'beendete_mitgliedschaft' => $beendet === null ? '' : app(Mitgliedsnummer::class)->anzeigen((int) $beendet, $heute),
            'ergaenzt' => '',
        ];
        $e = app(Anlassnachrichten::class)->zusammenfuehrung((int) Auth::id(), $zielId, $angaben, $heute);

        return ['nachricht_id' => $e['nachricht_id'], 'hinweis' => $e['hinweis']];
    }

    public function aufheben(int $uebernommenId, string $grund): void
    {
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        DB::transaction(function () use ($uebernommenId, $grund): void {
            Kontext::vorgang(Aenderungsart::Zusammenfuehrung, Quelle::Verwaltung, 'Zusammenführung aufheben', kommentar: trim($grund), bezug: 'partner:'.$uebernommenId);
            $anzahl = DB::table('partner_zusammenfuehrung')->where('uebernommen_id', $uebernommenId)->whereNull('aufgehoben_am')
                ->update(['aufgehoben_am' => now(), 'aufgehoben_von' => Auth::id(), 'aufhebungsgrund' => trim($grund)]);
            if ($anzahl === 0) {
                throw new \DomainException('Dieser Partner ist nicht zusammengeführt.');
            }
        });
    }

    /** Der führende Partner, wenn dieser übernommen wurde */
    public function ziel(int $partnerId): ?int
    {
        $id = DB::table('partner_zusammenfuehrung')->where('uebernommen_id', $partnerId)->whereNull('aufgehoben_am')->value('ziel_id');

        return $id === null ? null : (int) $id;
    }

    /** @return list<int> Partner, die in diesem aufgegangen sind */
    public function uebernommene(int $partnerId): array
    {
        return array_values(DB::table('partner_zusammenfuehrung')->where('ziel_id', $partnerId)->whereNull('aufgehoben_am')->orderBy('id')->pluck('uebernommen_id')->map(intval(...))->all());
    }

    /**
     * Alle Zusammenführungen, an denen der Partner beteiligt ist, auch aufgehobene, mit Grund, wer und wann
     * (Abgleich „Daten ohne Anzeige“).
     *
     * @return list<\stdClass> id, uebernommen_id, ziel_id, grund, am, durch, aufgehoben_am, aufgehoben_von, aufhebungsgrund
     */
    public function verlauf(int $partnerId): array
    {
        return array_values(DB::table('partner_zusammenfuehrung')->where('ziel_id', $partnerId)->orWhere('uebernommen_id', $partnerId)
            ->orderBy('id')->get()->all());
    }

    /** @return list<int> alle Nummern derselben Person: führender Partner und übernommene */
    public function alle(int $partnerId): array
    {
        $ziel = $this->ziel($partnerId) ?? $partnerId;

        return [$ziel, ...$this->uebernommene($ziel)];
    }

    /** @return list<string> was ergänzt wurde, für die Mitteilung („Ihre E-Mail-Adresse“ …) */
    private function kontaktErgaenzen(int $von, int $nach): array
    {
        $heute = now()->toDateString();
        $ergaenzt = [];
        foreach (self::KONTAKT as $anker => $zustand) {
            $werte = fn (int $id): array => DB::table($anker.' as a')->join($zustand.' as z', 'z.'.$anker.'_id', '=', 'a.id')->where('a.partner_id', $id)->whereRaw('z.gueltig @> ?::date', [$heute])->get()->all();
            if ($werte($nach) !== []) {
                continue;
            }
            if ($werte($von) !== []) {
                $ergaenzt[] = ['anschrift' => 'Ihre Anschrift', 'email_adresse' => 'Ihre E-Mail-Adresse', 'telefonnummer' => 'Ihre Telefonnummer'][$anker];
            }
            foreach ($werte($von) as $w) {
                match ($anker) {
                    'anschrift' => $this->partner->anschriftHinzufuegen($nach, Anschriftenart::from((string) $w->art), $heute, array_intersect_key((array) $w, array_flip(['c_o', 'strasse', 'hausnummer', 'adresszusatz', 'plz', 'ort', 'land'])), 'Zusammenführung'),
                    'email_adresse' => $this->partner->emailHinzufuegen($nach, $heute, (string) $w->adresse, 'Zusammenführung'),
                    default => $this->partner->telefonHinzufuegen($nach, $heute, (string) $w->nummer, $w->art ?? null, 'Zusammenführung'),
                };
            }
        }

        return $ergaenzt;
    }

    /**
     * Beide Einträge sind Mitglied (Klassenkommentar): früheren Eintritt übernehmen, Beitrag nach Wahl, doppelte
     * Mitgliedschaft beenden, Notiz am Ziel.
     *
     * @param  array{mitgliedschaft_id: int|null, nummer: string|null, eintritt: string|null, status: string|null, beitraege: list<array{vereinbarung_id: int, beitragsart_id: int, art: string, betrag: string|null, zahlweise: string|null}>, mandat: string|null}  $uebernommen
     * @param  array{mitgliedschaft_id: int|null, nummer: string|null, eintritt: string|null, status: string|null, beitraege: list<array{vereinbarung_id: int, beitragsart_id: int, art: string, betrag: string|null, zahlweise: string|null}>, mandat: string|null}  $ziel
     */
    private function mitgliedschaftenZusammenfassen(array $uebernommen, array $ziel, int $zielId, string $beitrag, string $grund, string $heute): void
    {
        $verwaltung = app(Mitgliederverwaltung::class);
        $notiz = ['Zusammengeführt mit dem Eintrag von Partner '.$this->partnernummer($uebernommen['mitgliedschaft_id']).': Mitgliedschaft '.$uebernommen['nummer']
            .($uebernommen['eintritt'] === null ? '' : ' (Eintritt '.Anzeige::datum($uebernommen['eintritt']).')').' zum '.Anzeige::datum($heute).' beendet.'];

        // Früherer Eintritt gilt (26.11.2026): Korrektur ohne neue Forderungen (Mitgliederverwaltung::eintrittVerlegen)
        if ($uebernommen['eintritt'] !== null && $ziel['eintritt'] !== null && $uebernommen['eintritt'] < $ziel['eintritt']) {
            $verwaltung->eintrittVerlegen((int) $ziel['mitgliedschaft_id'], $uebernommen['eintritt'],
                'Zusammenführung: Eintritt der doppelten Mitgliedschaft '.$uebernommen['nummer'].' war früher. '.$grund);
            $notiz[] = 'Eintritt von '.Anzeige::datum($ziel['eintritt']).' auf '.Anzeige::datum($uebernommen['eintritt']).' vorverlegt.';
        }

        // Zuerst den Beitrag der Dublette rückwirkend erlassen; ab demselben Tag gilt der gewählte Beitrag beim Ziel
        // (27.11.2026: Summe schon für das laufende Jahr, mit Nachforderung beim bleibenden Eintrag)
        $abJe = [];
        $erlassen = $this->beitragErlassen($uebernommen, $grund, $heute, $abJe);

        // Beitrag je Beitragsart, die beide haben; nur beim freien Modell, sonst gilt ohnehin der Beitragssatz
        $nachfordern = [];
        if ($this->beitragWaehlbar($heute)) {
            foreach ($ziel['beitraege'] as $z) {
                $u = array_values(array_filter($uebernommen['beitraege'], fn (array $b): bool => $b['beitragsart_id'] === $z['beitragsart_id']))[0] ?? null;
                if ($u === null || $u['betrag'] === null || $z['betrag'] === null) {
                    continue;
                }
                $neu = match ($beitrag) {
                    'summe' => Betrag::euro(Betrag::cent($u['betrag']) + Betrag::cent($z['betrag'])),
                    'hoeher' => Betrag::cent($u['betrag']) > Betrag::cent($z['betrag']) ? $u['betrag'] : $z['betrag'],
                    default => $z['betrag'],
                };
                $beginn = (string) DB::scalar('select min(lower(gueltig))::text from beitragsvereinbarung_zustand where beitragsvereinbarung_id = ?', [$z['vereinbarung_id']]);
                $ab = max($abJe[$z['beitragsart_id']] ?? $heute, $beginn);
                $notiz[] = $z['art'].': bisher '.Anzeige::euro($z['betrag']).' und '.Anzeige::euro($u['betrag']).', ab '.Anzeige::datum($ab).' '.Anzeige::euro($neu).' ('.self::BEITRAG[$beitrag].').';
                if (Betrag::cent($neu) !== Betrag::cent($z['betrag'])) {
                    app(Beitragsvereinbarungen::class)->aendern($z['vereinbarung_id'], $ab, ['jahresbetrag' => $neu], $ab < $heute ? Folgezustaende::Ersetzen : null,
                        kommentar: 'Zusammenführung: '.self::BEITRAG[$beitrag].'. '.$grund);
                    $nachfordern[$z['beitragsart_id']] = $erlassen[$z['beitragsart_id']] ?? [];
                }
            }
        }

        // Lücke schließen (27.11.2026, Beitragslauf meldete „keine Beitragsvereinbarung“): Entfällt der Beitrag der
        // Dublette ab einem Tag, an dem die Vereinbarung des Ziels noch nicht lief (z. B. weil der Eintritt vorverlegt
        // wurde), beginnt sie schon dort. Ein Mandat, das erst später erteilt ist, trägt den Zeitraum nicht: dort Überweisung;
        // der Beitragslauf liest die Zahlweise ohnehin am Fälligkeitstag.
        foreach ($ziel['beitraege'] as $z) {
            $ab = $abJe[$z['beitragsart_id']] ?? null;
            $erster = DB::selectOne('select lower(z.gueltig)::text as beginn, z.zahlweise, m.erteilt_am::text as erteilt from beitragsvereinbarung_zustand z
                left join sepa_mandat m on m.id = z.sepa_mandat_id where z.beitragsvereinbarung_id = ? order by lower(z.gueltig) limit 1', [$z['vereinbarung_id']]);
            if ($ab === null || $erster === null || $ab >= $erster->beginn) {
                continue;
            }
            $ohneMandat = $erster->zahlweise === 'lastschrift' && $erster->erteilt !== null && $erster->erteilt > $ab;
            app(Beitragsvereinbarungen::class)->aendern($z['vereinbarung_id'], $ab, $ohneMandat ? ['zahlweise' => 'ueberweisung', 'sepa_mandat_id' => null] : [],
                Folgezustaende::Erhalten, 'Zusammenführung: Beitrag läuft ab '.Anzeige::datum($ab).' über diesen Eintrag statt über die doppelte Mitgliedschaft. '.$grund);
            $nachfordern[$z['beitragsart_id']] = $erlassen[$z['beitragsart_id']] ?? [];
            $notiz[] = $z['art'].': Vereinbarung beginnt jetzt am '.Anzeige::datum($ab).($ohneMandat ? ' (bis zur Erteilung des Mandats als Überweisung)' : '').'.';
        }

        $verwaltung->beendenWegenZusammenfuehrung((int) $uebernommen['mitgliedschaft_id'], $heute, 'partner:'.$zielId, $grund);
        $notiz = [...$notiz, ...$this->erstatten($uebernommen, $erlassen, $grund), ...$this->nachfordern($ziel, $nachfordern, $beitrag, $grund)];
        app(Notizen::class)->anlegen($zielId, $heute, implode(' ', $notiz), kommentar: $grund);
    }

    /**
     * Beitrag der doppelten Mitgliedschaft rückwirkend befreien (Klassenkommentar): je Vereinbarung ab dem Beginn des
     * frühesten Beitragsjahres, ab dem in keinem Jahr bis heute etwas bezahlt oder im Lastschrifteinzug ist.
     *
     * @param  array{mitgliedschaft_id: int|null, nummer: string|null, eintritt: string|null, status: string|null, beitraege: list<array{vereinbarung_id: int, beitragsart_id: int, art: string, betrag: string|null, zahlweise: string|null}>, mandat: string|null}  $uebernommen
     * @param  array<int, string>  $abJe  gefüllt: Beitragsart => Tag, ab dem der Beitrag entfällt
     * @return array<int, list<int>> Beitragsart => befreite Beitragsjahre (für die Erstattung)
     */
    private function beitragErlassen(array $uebernommen, string $grund, string $heute, array &$abJe = []): array
    {
        $lauf = app(Beitragslauf::class);
        $mitgliedschaftId = (int) $uebernommen['mitgliedschaft_id'];
        $jahre = [];
        foreach ($uebernommen['beitraege'] as $b) {
            $beginn = (string) DB::scalar('select min(lower(gueltig))::text from beitragsvereinbarung_zustand where beitragsvereinbarung_id = ?', [$b['vereinbarung_id']]);
            // Das Beitragsjahr, in dem heute liegt (Geschäftsjahr kann vom Kalenderjahr abweichen)
            $jahr = (int) substr($heute, 0, 4);
            if ($lauf->zeitraum($jahr)[0]->toDateString() > $heute) {
                $jahr--;
            }
            $ab = null;
            // Das laufende Jahr immer, frühere nur, solange sie noch offene Forderungen haben (sonst gab es nichts zu erlassen)
            $aktuell = $jahr;
            while (($von = $lauf->zeitraum($jahr)[0]->toDateString()) && $this->nichtsEingezogen($mitgliedschaftId, $b['beitragsart_id'], $jahr)
                && ($jahr === $aktuell || $this->forderungImJahr($mitgliedschaftId, $b['beitragsart_id'], $jahr))) {
                $jahre[$b['beitragsart_id']][] = $jahr;
                $ab = max($von, $beginn);
                if ($von <= $beginn) {
                    break;
                }
                $jahr--;
            }
            if ($ab !== null && $ab < $heute) {
                $abJe[$b['beitragsart_id']] = $ab;
                app(Beitragsvereinbarungen::class)->aendern($b['vereinbarung_id'], $ab, ['befreiungsgrund' => 'Zusammenführung: Beitrag läuft über den bleibenden Eintrag'],
                    Folgezustaende::Ersetzen, 'Zusammenführung: Beitrag der doppelten Mitgliedschaft '.$uebernommen['nummer'].' entfällt ab '.Anzeige::datum($ab).'. '.$grund);
            }
        }

        return $jahre;
    }

    private function forderungImJahr(int $mitgliedschaftId, int $beitragsartId, int $jahr): bool
    {
        [$von, $bis] = app(Beitragslauf::class)->zeitraum($jahr);

        return DB::table('forderung')->where('mitgliedschaft_id', $mitgliedschaftId)->where('beitragsart_id', $beitragsartId)
            ->whereRaw('leistungszeitraum && daterange(?::date, ?::date)', [$von->toDateString(), $bis->toDateString()])->exists();
    }

    /** Ist im Beitragsjahr für Mitgliedschaft und Beitragsart weder etwas bezahlt noch in einem Lastschriftlauf? */
    private function nichtsEingezogen(int $mitgliedschaftId, int $beitragsartId, int $jahr): bool
    {
        [$von, $bis] = app(Beitragslauf::class)->zeitraum($jahr);

        return DB::selectOne(
            "select not exists (select from forderung f
                                  where f.mitgliedschaft_id = ? and f.beitragsart_id = ? and f.leistungszeitraum && daterange(?::date, ?::date)
                                    and (exists (select from zahlung z where z.forderung_id = f.id and z.aufgehoben_am is null)
                                         or exists (select from lastschriftlauf_position p where p.forderung_id = f.id and lastschriftposition_bindet(p.id)
                                                      and lastschriftlauf_status(p.lastschriftlauf_id) <> 'verworfen'))) as ja",
            [$mitgliedschaftId, $beitragsartId, $von->toDateString(), $bis->toDateString()])?->ja === true;
    }

    /**
     * Schon gestellte Forderungen der befreiten Jahre erstatten (Gutschrift über Beitragskorrekturen, 7.6).
     *
     * @param  array{mitgliedschaft_id: int|null, nummer: string|null, eintritt: string|null, status: string|null, beitraege: list<array{vereinbarung_id: int, beitragsart_id: int, art: string, betrag: string|null, zahlweise: string|null}>, mandat: string|null}  $uebernommen
     * @param  array<int, list<int>>  $jahre  Beitragsart => befreite Beitragsjahre
     * @return list<string> Sätze für die Notiz
     */
    private function erstatten(array $uebernommen, array $jahre, string $grund): array
    {
        $korrekturen = app(Beitragskorrekturen::class);
        $saetze = [];
        foreach ($jahre as $artId => $liste) {
            foreach ($liste as $jahr) {
                $fall = $korrekturen->fall((int) $uebernommen['mitgliedschaft_id'], $artId, $jahr);
                if ($fall === null || Betrag::cent($fall['differenz']) >= 0) {
                    continue;
                }
                $korrekturen->entscheiden((int) Auth::id(), (int) $uebernommen['mitgliedschaft_id'], $artId, $jahr, 'erstattung',
                    'Zusammenführung: Beitrag der doppelten Mitgliedschaft '.$uebernommen['nummer'].' entfällt. '.$grund, $fall['differenz']);
                $saetze[] = 'Beitrag '.$jahr.' der Mitgliedschaft '.$uebernommen['nummer'].' über '.Anzeige::euro(Betrag::euro(-Betrag::cent($fall['differenz']))).' erstattet (noch nicht eingezogen).';
            }
        }

        return $saetze;
    }

    /**
     * Gilt der gewählte Beitrag beim Ziel rückwirkend, fordert Fundus für die Jahre mit Beitragslauf den Unterschied nach
     * (Beitragskorrekturen „Nachforderung“, 7.6), z. B. bei „Summe“ den Beitrag der Dublette für das laufende Jahr.
     *
     * @param  array{mitgliedschaft_id: int|null, nummer: string|null, eintritt: string|null, status: string|null, beitraege: list<array{vereinbarung_id: int, beitragsart_id: int, art: string, betrag: string|null, zahlweise: string|null}>, mandat: string|null}  $ziel
     * @param  array<int, list<int>>  $jahre  Beitragsart => Beitragsjahre
     * @return list<string> Sätze für die Notiz
     */
    private function nachfordern(array $ziel, array $jahre, string $beitrag, string $grund): array
    {
        $korrekturen = app(Beitragskorrekturen::class);
        $saetze = [];
        foreach ($jahre as $artId => $liste) {
            foreach ($liste as $jahr) {
                $fall = $korrekturen->fall((int) $ziel['mitgliedschaft_id'], $artId, $jahr);
                if ($fall === null || Betrag::cent($fall['differenz']) <= 0) {
                    continue;
                }
                $korrekturen->entscheiden((int) Auth::id(), (int) $ziel['mitgliedschaft_id'], $artId, $jahr, 'nachforderung',
                    'Zusammenführung: '.self::BEITRAG[$beitrag].' gilt schon für '.$jahr.'. '.$grund, $fall['differenz']);
                $saetze[] = 'Beitrag '.$jahr.' der Mitgliedschaft '.$ziel['nummer'].' um '.Anzeige::euro($fall['differenz']).' nachgefordert.';
            }
        }

        return $saetze;
    }

    /**
     * Offene Posten der Dublette auf den bleibenden Eintrag übertragen (30.11.2026, Karte „Automatisch übertragen“):
     * Erst verrechnet Fundus ein Guthaben der Dublette mit ihren eigenen offenen Forderungen (7.10). Was danach offen ist,
     * bekommt bei der Dublette eine Gutschrift und entsteht beim bleibenden Eintrag als neue Forderung über denselben Rest
     * (Entstehungsgrund „korrektur“), mit derselben Mitgliedschaft, Beitragsart und demselben Leistungszeitraum. So
     * ändert sich keine Forderung, und die Beitragskorrekturen (7.6) sehen im Jahr dieselbe Summe, also keinen neuen
     * Klärungsfall. Zahlweise und Mandat kommen aus der Beitragsvereinbarung des bleibenden Eintrags, sonst Überweisung.
     * Forderungen in einem offenen Lastschriftlauf bleiben stehen (keine Gutschrift möglich); sie sperren weiter.
     * Ein Guthaben, das danach übrig ist und von dem nichts verrechnet ist, geht als Guthaben auf den bleibenden Eintrag.
     *
     * @return list<string> Sätze für die Notiz am Ziel
     */
    private function kontoUebertragen(int $uebernommenId, int $zielId, string $grund, string $heute, ?int $userId = null): array
    {
        $userId ??= (int) Auth::id();
        $saetze = [];
        $guthaben = app(Guthaben::class);
        $anzahl = $guthaben->verrechnenNachVorschlag($userId, array_values(array_map(intval(...), DB::table('guthaben')->where('partner_id', $uebernommenId)->pluck('id')->all())));
        if ($anzahl > 0) {
            $saetze[] = 'Guthaben des anderen Eintrags mit seinen offenen Forderungen verrechnet.';
        }

        foreach ($this->offenePosten($uebernommenId) as $f) {
            if ($f->lauf !== null) {
                continue;
            }
            $rest = (string) $f->rest;
            $ziel = DB::selectOne('select z.zahlweise, z.sepa_mandat_id from beitragsvereinbarung v
                    join beitragsvereinbarung_zustand z on z.beitragsvereinbarung_id = v.id and z.gueltig @> ?::date
                    join mitgliedschaft m on m.id = v.mitgliedschaft_id
                   where m.partner_id = ? and v.beitragsart_id = ? order by v.id limit 1', [$heute, $zielId, $f->beitragsart_id]);
            $zahlweise = $ziel?->zahlweise === 'lastschrift' && $ziel->sepa_mandat_id !== null ? 'lastschrift' : 'ueberweisung';
            Kontext::vorgang(Aenderungsart::Zusammenfuehrung, Quelle::Verwaltung, 'Offenen Posten übertragen', "Forderung {$f->id}", $grund);
            DB::insert('insert into gutschrift (forderung_id, betrag, grund, erstellt_von) values (?, ?, ?, ?)',
                [$f->id, $rest, 'Zusammenführung: übertragen auf den bleibenden Eintrag. '.$grund, $userId]);
            DB::insert("insert into forderung (schuldner_partner_id, mitgliedschaft_id, beitragsart_id, leistungszeitraum, betrag, faellig_am, entstehungsgrund, zahlweise, sepa_mandat_id, bezug)
                        select ?, mitgliedschaft_id, beitragsart_id, leistungszeitraum, ?, ?::date, 'korrektur', ?, ?, ? from forderung where id = ?",
                [$zielId, $rest, $heute, $zahlweise, $zahlweise === 'lastschrift' ? $ziel->sepa_mandat_id : null,
                    'Übertrag aus Zusammenführung: '.$f->bezug, $f->id]);
            $saetze[] = 'Offener Posten „'.$f->bezug.'“ über '.Anzeige::euro($rest).' vom anderen Eintrag übernommen.';
        }

        // Übriges Guthaben, von dem nichts verrechnet ist: aufheben und beim Ziel neu vermerken (derselbe Eingang)
        foreach (DB::select('select g.id, g.kontoumsatz_id, g.betrag::text as betrag from guthaben g
                              where g.partner_id = ? and g.aufgehoben_am is null and guthaben_rest(g.id) > 0
                                and not exists (select from zahlung z where z.guthaben_id = g.id)', [$uebernommenId]) as $g) {
            $guthaben->aufheben($userId, (int) $g->id, 'Zusammenführung: geht auf den bleibenden Eintrag über. '.$grund);
            $guthaben->vermerken($userId, (int) $g->kontoumsatz_id, $zielId, (string) $g->betrag, 'Zusammenführung: Guthaben des anderen Eintrags. '.$grund);
            $saetze[] = 'Guthaben über '.Anzeige::euro((string) $g->betrag).' vom anderen Eintrag übernommen.';
        }

        return $saetze;
    }

    /**
     * Was ein Partner selbst noch schuldet, je Forderung (wie der Saldo im Mitgliedskonto: offen minus wirksam ausgebucht).
     *
     * @return list<\stdClass> id, beitragsart_id, bezug, rest, lauf (Status des Lastschriftlaufs, der sie noch hält, bis zur Gutschrift der Bank; sonst null)
     */
    private function offenePosten(int $partnerId): array
    {
        return array_values(array_filter(DB::select(
            'select f.id, f.beitragsart_id, f.bezug, greatest(0, s.offen)::text as rest, s.laufstatus as lauf
               from forderung f join forderung_stand s on s.forderung_id = f.id
              where f.schuldner_partner_id = ? and f.beitragsart_id is not null
              order by f.faellig_am, f.id', [$partnerId]), fn (\stdClass $f): bool => Betrag::cent((string) $f->rest) > 0));
    }

    /**
     * Rücklastschrift beim übernommenen Eintrag (30.11.2026): Ein Posten, der beim Zusammenführen schon eingereicht war,
     * ist danach wieder offen. Fundus überträgt ihn wie beim Zusammenführen auf den bleibenden Eintrag.
     *
     * @return list<string> Sätze der Notiz, leer wenn der Partner nicht übernommen ist oder nichts offen ist
     */
    public function offenePostenNachholen(int $partnerId, string $grund, int $userId): array
    {
        $zielId = $this->ziel($partnerId);
        if ($zielId === null) {
            return [];
        }
        $heute = now()->toDateString();
        $saetze = $this->kontoUebertragen($partnerId, $zielId, $grund, $heute, $userId);
        if ($saetze !== []) {
            app(Notizen::class)->anlegen($zielId, $heute, implode(' ', $saetze), kommentar: $grund);
        }

        return $saetze;
    }

    /** Die letzte Mitgliedsnummer eines Partners, dessen Mitgliedschaft schon geendet hat (für die Mitteilung) */
    private function letzteNummer(int $partnerId, string $heute): string
    {
        $nummer = DB::table('mitgliedschaft')->where('partner_id', $partnerId)->orderByDesc('id')->value('mitgliedsnummer');

        return $nummer === null ? '' : app(Mitgliedsnummer::class)->anzeigen((int) $nummer, $heute);
    }

    private function partnernummer(?int $mitgliedschaftId): string
    {
        return (string) DB::table('mitgliedschaft as m')->join('partner as p', 'p.id', '=', 'm.partner_id')->where('m.id', $mitgliedschaftId)->value('p.partnernummer');
    }

    private static function loestAuf(string $hindernis): bool
    {
        return array_any(self::LOEST_AUF, fn (string $teil): bool => str_contains($hindernis, $teil));
    }

    /** @param  list<string>  $teile */
    private static function aufzaehlen(array $teile): string
    {
        return count($teile) < 2 ? implode('', $teile) : implode(', ', array_slice($teile, 0, -1)).' und '.$teile[count($teile) - 1];
    }
}
