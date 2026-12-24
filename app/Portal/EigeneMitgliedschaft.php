<?php

declare(strict_types=1);

namespace App\Portal;

use App\Beitraege\Beitragsvereinbarungen;
use App\Kommunikation\Anlaesse;
use App\Kommunikation\Anlassnachrichten;
use App\Kommunikation\Einwilligungen;
use App\Kommunikation\Erscheinungsbild;
use App\Kommunikation\Systemnachricht;
use App\Kommunikation\Typst;
use App\Mitglieder\Kuendigungsrechner;
use App\Mitglieder\Mitgliederauskunft;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Status;
use App\Models\User;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Support\Anzeige;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Portal › Meine Mitgliedschaft (Fachkonzept 15.2, 11.2): kündigen, Beitragshöhe ändern, Einwilligungen, Bescheinigung
 * und Antrag auf Namensänderung. Die Person kommt immer über ihr Konto. Alles läuft mit Quelle „Portal“ über dieselben
 * Dienste wie in der Verwaltung, damit dieselben Regeln gelten.
 */
final class EigeneMitgliedschaft
{
    /** Stunden, die der Bestätigungslink einer Einwilligung gilt: Schutzregel, darum fest (5.12) */
    public const int LINK_STUNDEN = 48;

    public function __construct(
        private readonly Mitgliederauskunft $auskunft,
        private readonly Mitgliederverwaltung $mitglieder,
        private readonly Kuendigungsrechner $rechner,
        private readonly Beitragsvereinbarungen $vereinbarungen,
        private readonly Einwilligungen $einwilligungen,
        private readonly Partnerverwaltung $partner,
        private readonly Systemnachricht $nachricht,
        private readonly Aenderungsmeldungen $meldungen,
        private readonly Vereinsparameter $parameter,
    ) {}

    /** @return array{id: int, nummer: string, status: Status, eintritt: ?string, gekuendigt_bis: ?string}|null laufende Mitgliedschaft */
    public function mitgliedschaft(int $partnerId): ?array
    {
        $heute = now()->toDateString();
        foreach ($this->auskunft->mitgliedschaften($partnerId) as $m) {
            $status = $this->auskunft->statusAm($m['id'], $heute);
            if ($status === Status::Aktiv || $status === Status::Ruhend) {
                $kuendigung = $this->mitglieder->kuendigung($m['id']);

                return ['id' => $m['id'], 'nummer' => (string) $m['nummer'], 'status' => $status, 'eintritt' => $this->auskunft->eintritt($m['id']),
                    'gekuendigt_bis' => $kuendigung === null ? null : date('Y-m-d', (int) strtotime($kuendigung->ab.' -1 day'))];
            }
        }

        return null;
    }

    /** Letzter Tag der Mitgliedschaft, wenn heute gekündigt wird */
    public function austrittBei(string $eingang): string
    {
        return date('Y-m-d', (int) strtotime($this->rechner->beendetAb($eingang).' -1 day'));
    }

    /** @return string letzter Tag der Mitgliedschaft */
    public function kuendigen(User $user, int $partnerId): string
    {
        $m = $this->mitgliedschaft($partnerId) ?? throw new \DomainException('Es gibt keine laufende Mitgliedschaft.');
        if ($m['gekuendigt_bis'] !== null) {
            throw new \DomainException('Ihre Mitgliedschaft ist schon gekündigt.');
        }
        $heute = now()->toDateString();
        $ab = DB::transaction(fn (): string => Kontext::vorrang(Aenderungsart::Fortschreibung, Quelle::Portal, 'Kündigung im Portal', null,
            fn (): string => $this->mitglieder->kuendigen($m['id'], $heute, bezug: 'Kündigung im Portal vom '.Anzeige::datum($heute), folgenErledigen: true)));
        $bis = date('Y-m-d', (int) strtotime($ab.' -1 day'));
        if (app(Anlaesse::class)->automatisch('kuendigung')) {
            app(Anlassnachrichten::class)->kuendigungsbestaetigung((int) $user->id, $partnerId);
        }
        $this->meldungen->melden($partnerId, 'Ihre Kündigung', ['Mitglied bis einschließlich '.Anzeige::datum($bis)]);

        return $bis;
    }

    /**
     * Vereinbarungen mit eigenem Betrag, die sich ändern lassen. Eine Änderung gilt ab dem nächsten Beitragszeitraum, darum
     * steht neben dessen Betrag der von heute: „Zurzeit“ nannte sonst schon den Beitrag des nächsten Jahres (Audit 22.12.2026, N14).
     * Wer bis dahin ausgetreten ist, hat nichts mehr zu ändern.
     *
     * @return list<array{id: int, beitragsart: string, heute: ?string, jahresbetrag: string}>
     */
    public function beitraege(int $partnerId): array
    {
        $liste = [];
        $ab = $this->rechner->geschaeftsjahresende(now()->toDateString());
        foreach (DB::table('beitragsvereinbarung as v')->join('mitgliedschaft as m', 'm.id', '=', 'v.mitgliedschaft_id')->where('m.partner_id', $partnerId)
            ->whereRaw("not exists (select from mitgliedschaft_status s where s.mitgliedschaft_id = m.id and s.status = 'beendet' and lower(s.gueltig) <= ?::date)", [$ab])
            ->pluck('v.id') as $id) {
            $z = $this->vereinbarungen->am((int) $id, $ab);
            if ($z !== null && $z->befreiungsgrund === null && $z->jahresbetrag !== null) {
                $art = (string) DB::table('beitragsart_zustand')->where('beitragsart_id', $z->beitragsart_id)->whereRaw('gueltig @> ?::date', [$ab])->value('bezeichnung');
                $heute = $this->vereinbarungen->am((int) $id, now()->toDateString())?->jahresbetrag;
                $liste[] = ['id' => (int) $id, 'beitragsart' => $art, 'heute' => $heute === null ? null : (string) $heute, 'jahresbetrag' => (string) $z->jahresbetrag];
            }
        }

        return $liste;
    }

    /** Erster Tag des nächsten Beitragszeitraums */
    public function naechsterBeitragszeitraum(): string
    {
        return $this->rechner->geschaeftsjahresende(now()->toDateString());
    }

    /** Mindestbeitrag und die übrigen Regeln prüft Beitragsvereinbarungen::aendern(). */
    public function beitragAendern(int $partnerId, int $vereinbarungId, string $betrag): void
    {
        if (! in_array($vereinbarungId, array_column($this->beitraege($partnerId), 'id'), true)) {
            throw new \DomainException('Diesen Beitrag können Sie hier nicht ändern.');
        }
        $ab = $this->naechsterBeitragszeitraum();
        DB::transaction(fn () => Kontext::vorrang(Aenderungsart::Fortschreibung, Quelle::Portal, 'Beitragshöhe im Portal geändert', null,
            fn () => $this->vereinbarungen->aendern($vereinbarungId, $ab, ['jahresbetrag' => $betrag], Folgezustaende::Erhalten, 'Im Portal geändert')));
        $this->meldungen->melden($partnerId, 'Ihr Mitgliedsbeitrag', ['Neuer Jahresbeitrag: '.Anzeige::euro($betrag), 'Gilt ab '.Anzeige::datum($ab)]);
    }

    public static function wortlaut(string $bezeichnung): string
    {
        return 'Ich willige ein: '.$bezeichnung.'. Die Einwilligung ist freiwillig, ich kann sie jederzeit mit Wirkung für die Zukunft widerrufen.';
    }

    public function einwilligen(User $user, int $partnerId, string $zweck): bool
    {
        $z = DB::table('einwilligungszweck')->where('schluessel', $zweck)->first() ?? throw new \DomainException('Diesen Zweck gibt es nicht.');
        $heute = now()->toDateString();
        DB::transaction(fn () => Kontext::vorrang(Aenderungsart::Fortschreibung, Quelle::Portal, 'Einwilligung im Portal', null,
            fn () => $this->einwilligungen->erteilen($partnerId, $zweck, $heute, 'portal', self::wortlaut((string) $z->bezeichnung), null, Folgezustaende::Erhalten)));
        if ($z->double_opt_in) {
            $link = URL::temporarySignedRoute('portal.einwilligung.bestaetigen', now()->addHours(self::LINK_STUNDEN), ['konto' => $user->id, 'zweck' => $zweck]);
            $this->nachricht->eilig((string) $user->email, 'Bitte bestätigen Sie Ihre Einwilligung', 'portal.mail.einwilligung',
                ['link' => $link, 'stunden' => self::LINK_STUNDEN, 'wortlaut' => self::wortlaut((string) $z->bezeichnung)], $partnerId);
        }

        return (bool) $z->double_opt_in;
    }

    /** Double-Opt-in (I53): erst der Link aus der Mail macht die Einwilligung wirksam */
    public function einwilligungBestaetigen(int $partnerId, string $zweck): void
    {
        DB::transaction(fn () => Kontext::vorrang(Aenderungsart::Fortschreibung, Quelle::Portal, 'Einwilligung im Portal bestätigt', null,
            fn () => $this->einwilligungen->bestaetigen($partnerId, $zweck, now()->toDateString(), 'Link aus der Bestätigungsmail')));
    }

    public function widerrufen(int $partnerId, string $zweck): void
    {
        DB::transaction(fn () => Kontext::vorrang(Aenderungsart::Fortschreibung, Quelle::Portal, 'Einwilligung im Portal widerrufen', null,
            fn () => $this->einwilligungen->widerrufen($partnerId, $zweck, now()->toDateString(), 'portal')));
    }

    public function bescheinigung(int $partnerId): string
    {
        $m = $this->mitgliedschaft($partnerId) ?? throw new \DomainException('Eine Bescheinigung gibt es nur für eine laufende Mitgliedschaft.');
        $heute = now()->toDateString();
        $verein = (string) $this->parameter->wert('verein.name', $heute);
        $satz = $this->name($partnerId).' ist '.($m['eintritt'] === null ? '' : 'seit dem '.Anzeige::datum($m['eintritt']).' ').'Mitglied im '.$verein.' (Mitgliedsnummer '.$m['nummer'].').';

        return Typst::pdf('angaben.typ', ['titel' => 'Mitgliedsbescheinigung', 'verein' => $verein, 'kopf' => Erscheinungsbild::daten($heute),
            'abschnitte' => [['titel' => '', 'texte' => array_values(array_filter([$satz,
                $m['gekuendigt_bis'] === null ? null : 'Die Mitgliedschaft endet mit dem '.Anzeige::datum($m['gekuendigt_bis']).'.',
                'Diese Bescheinigung wurde am '.Anzeige::datum($heute).' maschinell erstellt und gilt ohne Unterschrift. Sie ist keine Zuwendungsbestätigung.'])), 'zeilen' => []]],
            'fusszeile' => 'Erstellt von Fundus am '.Anzeige::datum($heute)], Erscheinungsbild::dateien($heute));
    }

    public function nameBeantragen(int $partnerId, string $vorname, string $nachname, string $ab, ?string $begruendung): void
    {
        DB::transaction(function () use ($partnerId, $vorname, $nachname, $ab, $begruendung): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Portal, 'Namensänderung beantragt');
            if (DB::table('partner_name_aenderung')->where('partner_id', $partnerId)->where('status', 'offen')->exists()) {
                throw new \DomainException('Ein Antrag wird schon geprüft.');
            }
            DB::table('partner_name_aenderung')->insert(['partner_id' => $partnerId, 'vorname' => trim($vorname), 'nachname' => trim($nachname), 'gilt_ab' => $ab,
                'begruendung' => blank($begruendung) ? null : trim((string) $begruendung)]);
        });
    }

    /** Die Verwaltung bestätigt den Antrag: Der Name gilt ab dem gewünschten Tag (Fortschreibung). */
    public function nameUebernehmen(int $antragId, int $userId): void
    {
        DB::transaction(function () use ($antragId, $userId): void {
            $a = $this->offenerAntrag($antragId);
            $this->partner->fortschreiben(Merkmalsgruppe::Personenname, (int) $a->partner_id, (string) $a->gilt_ab,
                ['vorname' => $a->vorname, 'nachname' => $a->nachname], Folgezustaende::Erhalten, 'Antrag aus dem Portal');
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Namensänderung übernommen');
            DB::table('partner_name_aenderung')->where('id', $antragId)->update(['status' => 'uebernommen', 'erledigt_am' => now(), 'erledigt_von' => $userId]);
        });
    }

    public function nameAblehnen(int $antragId, int $userId, string $grund): void
    {
        DB::transaction(function () use ($antragId, $userId, $grund): void {
            $this->offenerAntrag($antragId);
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Namensänderung abgelehnt');
            DB::table('partner_name_aenderung')->where('id', $antragId)->update(['status' => 'abgelehnt', 'erledigt_am' => now(), 'erledigt_von' => $userId, 'ablehnungsgrund' => trim($grund)]);
        });
    }

    /** @return list<\stdClass> */
    public function offeneNamensantraege(): array
    {
        return array_values(DB::select(
            "select a.*, (select concat_ws(' ', n.vorname, n.nachname) from personenname n where n.partner_id = a.partner_id and n.gueltig @> current_date) as bisher
               from partner_name_aenderung a where a.status = 'offen' order by a.id"));
    }

    private function offenerAntrag(int $id): \stdClass
    {
        return DB::table('partner_name_aenderung')->where('id', $id)->where('status', 'offen')->lockForUpdate()->first() ?? throw new \DomainException('Über diesen Antrag ist schon entschieden.');
    }

    public function name(int $partnerId): string
    {
        $n = DB::table('personenname')->where('partner_id', $partnerId)->whereRaw('gueltig @> ?::date', [now()->toDateString()])->first(['vorname', 'nachname']);
        $o = $n === null ? DB::table('organisationsname')->where('partner_id', $partnerId)->whereRaw('gueltig @> ?::date', [now()->toDateString()])->value('name') : null;

        return $n === null ? (string) $o : trim($n->vorname.' '.$n->nachname);
    }
}
