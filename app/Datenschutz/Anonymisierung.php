<?php

declare(strict_types=1);

namespace App\Datenschutz;

use App\Protokoll\FruehereTabellennamen;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Zugang\Recht;
use App\Zugang\Rechtspruefung;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Person nach Ablauf der Aufbewahrungsfrist anonymisieren (Fachkonzept 17.4 Nr. 2 bis 5; E-35).
 *
 * Nur wer heute auf der Löschliste steht und „jetzt löschbar“ ist. In einer Transaktion:
 *   1. Stammdaten über alle Zeitstände: Name wird zu „Anonymisiert / Partner <Nummer>“ (der Name ist
 *      Pflicht, I1), Geburts- und Sterbedatum, Anschriften, E-Mail-Adressen, Telefonnummern, Werte freier
 *      Merkmale (auch an den Mitgliedschaften), Einwilligungen, Kommunikationsvorgaben und Notizen werden gelöscht.
 *      Reine Portalkonten werden gesperrt und geleert.
 *   2. Im Änderungsprotokoll werden alle Einträge zu genau diesen Daten geschwärzt, auch die, die Schritt 1
 *      gerade erzeugt hat (sie enthalten die alten Werte). Die Schwärzung selbst ist protokolliert.
 * Bleiben (17.4 Nr. 3): Partnernummer, Mitgliedschaften mit Status, Mitgliedsart und Zeiträumen, Beiträge,
 * Forderungen und alles aus Kassenbuch und Lastschrift, weil dafür längere Fristen gelten (§ 147 AO).
 * Bankverbindungen werden mitgelöscht (Bankdatenloeschung): ohne Mandat immer, mit Mandat nur nach dessen
 * Frist; vorher sperrt die Löschliste. Dokumente folgen eigenen Fristen.
 */
final class Anonymisierung
{
    /** Tabellen, deren Zeilen die Spalte partner_id tragen und vollständig dazugehören */
    private const array AM_PARTNER = ['personenname', 'personendaten', 'organisationsname', 'einwilligung', 'kommunikationsvorgabe', 'notiz', 'betroffenenanfrage', 'partner_name_aenderung', 'wiedervorlage'];

    public function __construct(private readonly Loeschliste $liste) {}

    /** @return int Anzahl geschwärzter Protokolleinträge */
    public function anonymisieren(int $partnerId, string $grund, string $heute): int
    {
        Rechtspruefung::verlangen(Recht::LoeschlisteFreigeben, 'Dafür fehlt das Recht „Löschliste freigeben“.');
        if (trim($grund) === '') {
            throw new \DomainException('Bitte einen Grund angeben.');
        }
        $eintrag = collect($this->liste->am($heute))->firstWhere('partner_id', $partnerId);
        if ($eintrag === null) {
            throw new \DomainException('Diese Person steht nicht auf der Löschliste.');
        }
        if ($eintrag->gruende !== []) {
            throw new \DomainException('Gesperrt, weil '.implode('; ', $eintrag->gruende).'.');
        }

        return DB::transaction(function () use ($partnerId, $grund): int {
            Kontext::vorgang(Aenderungsart::Anonymisierung, Quelle::Verwaltung, 'Person anonymisieren', kommentar: $grund);
            $this->stammdatenLoeschen($partnerId);
            $bankdaten = app(Bankdatenloeschung::class);
            foreach ($bankdaten->derPerson($partnerId) as $b) {
                $bankdaten->ueberschreiben((int) $b->bankverbindung_id, (int) (Auth::id() ?? throw new \DomainException('Nur angemeldet.')), trim($grund));
            }

            $nrn = $this->protokolleintraege($partnerId);

            return (int) DB::scalar('select protokoll_schwaerzen(?, ?, ?::bigint[])', [$partnerId, trim($grund), '{'.implode(',', $nrn).'}']);
        });
    }

    private function stammdatenLoeschen(int $p): void
    {
        $nummer = (string) DB::table('partner')->where('id', $p)->value('partnernummer');
        DB::update(
            "update personenname set anrede = null, titel = null, vorname = 'Anonymisiert', nachname = ?, namenszusatz = null, briefanrede = null
              where partner_id = ?",
            ['Partner '.$nummer, $p],
        );
        DB::update(
            'update organisationsname set name = ?, namenszusatz = null, rechtsform = null, registernummer = null, briefanrede = null where partner_id = ?',
            ['Anonymisiert (Partner '.$nummer.')', $p],
        );
        DB::delete('delete from personendaten where partner_id = ?', [$p]);
        DB::delete('delete from adressabgleich_ergebnis where anschrift_id in (select id from anschrift where partner_id = ?)', [$p]);
        DB::delete('delete from anschrift_zustand where anschrift_id in (select id from anschrift where partner_id = ?)', [$p]);
        DB::delete('delete from email_adresse_zustand where email_adresse_id in (select id from email_adresse where partner_id = ?)', [$p]);
        DB::delete('delete from telefonnummer_zustand where telefonnummer_id in (select id from telefonnummer where partner_id = ?)', [$p]);
        DB::delete(
            'delete from merkmalswert_zustand where merkmalswert_id in (
                select id from merkmalswert where partner_id = ? or mitgliedschaft_id in (select id from mitgliedschaft where partner_id = ?))',
            [$p, $p],
        );
        DB::delete('delete from einwilligung where partner_id = ?', [$p]);
        DB::delete('delete from kommunikationsvorgabe where partner_id = ?', [$p]);
        // Auslagen: Betrag und Belege bleiben (§ 147 AO), das Auszahlungskonto nicht
        DB::update('update auslagenantrag set kontoinhaber = null, iban_verschluesselt = case when iban_verschluesselt is null then null else ? end where partner_id = ?', [Crypt::encryptString('Anonymisiert'), $p]);
        DB::update("update partner_name_aenderung set vorname = 'Anonymisiert', nachname = 'Anonymisiert', begruendung = null where partner_id = ?", [$p]);
        // Register der Anfragen: Art, Fristen und Ergebnis bleiben als Nachweis (17.3), der Name nicht
        DB::update("update betroffenenanfrage set person = 'Anonymisiert', identitaet_wie = 'Anonymisiert', massnahmen = null, empfaenger_informiert = null, ergebnis = 'Anonymisiert',
                           verlaengerungsgrund = case when verlaengerungsgrund is null then null else 'Anonymisiert' end
                     where partner_id = ?", [$p]);
        // Ausschlussverfahren: Der Ablauf bleibt (Nachweis I54), die Texte über die Person nicht
        DB::update(
            "update mitgliedschaft_ausschluss set begruendung = 'Anonymisiert', stellungnahme = case when stellungnahme is null then null else 'Anonymisiert' end,
                    einstellungsgrund = case when einstellungsgrund is null then null else 'Anonymisiert' end
              where mitgliedschaft_id in (select id from mitgliedschaft where partner_id = ?)",
            [$p],
        );
        DB::update('update massenaenderung_position set alt = null, neu = null, fehler = case when fehler is null then null else \'Anonymisiert\' end where partner_id = ?', [$p]);
        DB::update("update wiedervorlage set titel = 'Anonymisiert', bemerkung = null, grund = case when grund is null then null else 'Anonymisiert' end where partner_id = ?", [$p]);
        DB::delete('delete from notiz where partner_id = ?', [$p]);
        // Systemmails mit vollem Inhalt (Backlog 17): keine Momentaufnahme mit Nachweiszweck, gehen mit der Person
        DB::delete('delete from systemmail where partner_id = ?', [$p]);
        $this->portalkontenLeeren($p);
    }

    /**
     * Reine Portalkonten der Person (nie eine Rolle in der Verwaltung): sperren, Name, E-Mail und Kennwort entfernen, Sitzungen
     * und Kalender-Abo beenden. Die Zeile bleibt, weil Vorgänge auf sie verweisen.
     */
    private function portalkontenLeeren(int $p): void
    {
        foreach ($this->portalkonten($p) as $id) {
            $email = (string) DB::table('users')->where('id', $id)->value('email');
            DB::table('password_reset_tokens')->where('email', $email)->delete();
            DB::table('sessions')->where('user_id', $id)->delete();
            DB::table('kalender_abo')->where('user_id', $id)->whereNull('beendet_am')->update(['beendet_am' => now()]);
            DB::table('users')->where('id', $id)->update([
                'name' => 'Anonymisiert', 'email' => "anonymisiert-{$id}@anonymisiert.invalid", 'email_verified_at' => null, 'password' => Hash::make(Str::random(64)),
                'remember_token' => null, 'app_authentication_secret' => null, 'app_authentication_recovery_codes' => null,
                'gesperrt_ab' => DB::raw('coalesce(gesperrt_ab, now())'), 'updated_at' => now(),
            ]);
        }
    }

    /** @return list<int> */
    private function portalkonten(int $p): array
    {
        return array_values(array_map(intval(...), DB::table('benutzer_partner as b')->where('b.partner_id', $p)->where('b.zweitkonto', false)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('rolle_zuweisung as r')->whereColumn('r.user_id', 'b.user_id'))->distinct()->pluck('b.user_id')->all()));
    }

    /**
     * Protokolleinträge mit Inhalten der gelöschten Daten (alt oder neu gehört zum Partner bzw. zu einem
     * seiner Anker). Schon geschwärzte Einträge tragen keine Spalten mehr und fallen von selbst heraus.
     *
     * @return list<int>
     */
    private function protokolleintraege(int $p): array
    {
        // Ältere Einträge tragen frühere Tabellennamen (E-46, z. B. partner_namensantrag)
        $tabellen = '{'.implode(',', FruehereTabellennamen::mit(...self::AM_PARTNER)).'}';

        return array_values(array_map('intval', DB::table('aenderungsprotokoll')->whereRaw(
            "(tabelle = any (?::text[]) and ?::text in (alt ->> 'partner_id', neu ->> 'partner_id'))
             or (tabelle = 'users' and datensatz = any (?::text[]))
             or exists (
                select 1 from (
                    select 'anschrift_zustand' as t, 'anschrift_id' as k, id from anschrift where partner_id = ?
                    union all select 'adressabgleich_ergebnis', 'anschrift_id', id from anschrift where partner_id = ?
                    union all select 'email_adresse_zustand', 'email_adresse_id', id from email_adresse where partner_id = ?
                    union all select 'telefonnummer_zustand', 'telefonnummer_id', id from telefonnummer where partner_id = ?
                    union all select 'merkmalswert_zustand', 'merkmalswert_id', id from merkmalswert
                               where partner_id = ? or mitgliedschaft_id in (select id from mitgliedschaft where partner_id = ?)
                    union all select 'mitgliedschaft_ausschluss', 'mitgliedschaft_id', id from mitgliedschaft where partner_id = ?
                ) a
                where a.t = aenderungsprotokoll.tabelle and a.id::text in (aenderungsprotokoll.alt ->> a.k, aenderungsprotokoll.neu ->> a.k))",
            [$tabellen, (string) $p, '{'.implode(',', $this->portalkonten($p)).'}', $p, $p, $p, $p, $p, $p, $p],
        )->orderBy('lfd_nr')->pluck('lfd_nr')->all()));
    }
}
