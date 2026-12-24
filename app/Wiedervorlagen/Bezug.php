<?php

declare(strict_types=1);

namespace App\Wiedervorlagen;

use App\Filament\Querverweise;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Filament\Seiten\Vereinsleben\Anmeldeliste;
use App\Filament\Seiten\Vereinsleben\Inventarliste;
use App\Filament\Seiten\Vereinsleben\Veranstaltungsliste;
use App\Filament\Seiten\Vorstand\Antragsakte;
use App\Filament\Seiten\Vorstand\Sitzungsakte;
use App\Filament\Seiten\Vorstand\Themenakte;
use App\Vorstand\Vorstandsmail;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Gate;

/**
 * Woran eine Wiedervorlage hängen kann (Fachkonzept 5b „Bezugsobjekt“, 1.12.2026). Je Art eine Verweisspalte in
 * `wiedervorlage`. sehen() sagt, ob die angemeldete Person diese Art von Akte überhaupt sehen darf: nur dann zeigt die
 * Liste eine fremde Wiedervorlage mit diesem Bezug (die eigene sieht man immer).
 */
enum Bezug: string
{
    case Partner = 'partner_id';
    case Antrag = 'antrag_id';
    case Thema = 'thema_id';
    case Beschluss = 'beschluss_id';
    case Sitzung = 'sitzung_id';
    case Dokument = 'dokument_id';
    case Buchung = 'buchung_id';
    case Veranstaltung = 'veranstaltung_id';
    case Inventar = 'inventargegenstand_id';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Partner => 'Partner', self::Antrag => 'Antrag', self::Thema => 'Thema', self::Beschluss => 'Beschluss',
            self::Sitzung => 'Sitzung', self::Dokument => 'Dokument', self::Buchung => 'Buchung',
            self::Veranstaltung => 'Veranstaltung', self::Inventar => 'Inventar',
        };
    }

    /** Vorstandssachen: Wiedervorlagen daran sind immer „nur Vorstand“ (CHECK wiedervorlage_vorstandssachen) */
    public function nurVorstand(): bool
    {
        return in_array($this, [self::Thema, self::Beschluss, self::Sitzung], true);
    }

    public function sehen(): bool
    {
        return match ($this) {
            self::Partner => Gate::allows(Recht::MitgliederSehen->value),
            self::Antrag => Gate::allows(Recht::AntraegeSehen->value),
            self::Thema, self::Sitzung => Vorstandsmail::darf(),
            self::Beschluss => Vorstandsmail::darf() || Gate::allows(Recht::BeschluesseSehen->value),
            self::Dokument => Dokumentliste::canAccess(),
            self::Buchung => Gate::allows(Recht::KassenbuchEinzelnSehen->value),
            self::Veranstaltung => Veranstaltungsliste::canAccess(),
            self::Inventar => Inventarliste::canAccess(),
        };
    }

    /** Link zur Akte oder null, wenn die Person sie nicht öffnen darf */
    public function url(int $id): ?string
    {
        return match ($this) {
            self::Partner => Querverweise::partner($id),
            self::Antrag => Antragsakte::canAccess() ? Antragsakte::getUrl(['antrag' => $id]) : null,
            self::Thema => Themenakte::canAccess() ? Themenakte::getUrl(['thema' => $id]) : null,
            self::Sitzung => Sitzungsakte::canAccess() ? Sitzungsakte::getUrl(['sitzung' => $id]) : null,
            self::Beschluss => Querverweise::beschluss($id),
            self::Dokument => Querverweise::dokument($id),
            self::Buchung => Querverweise::buchung($id),
            self::Veranstaltung => Anmeldeliste::canAccess() ? Anmeldeliste::getUrl(['veranstaltung' => $id]) : null,
            self::Inventar => Inventarliste::canAccess() ? Inventarliste::getUrl(['tableAction' => 'verlauf', 'tableActionRecord' => $id]) : null,
        };
    }

    /** SQL-Ausdruck für den Namen der Akte (w = wiedervorlage) */
    public function nameSql(): string
    {
        return match ($this) {
            self::Partner => '(select pn.anzeigename from partner_name_am(w.partner_id, current_date) pn)',
            self::Antrag => '(select a.nummer from antrag a where a.id = w.antrag_id)',
            self::Thema => '(select t.titel from thema t where t.id = w.thema_id)',
            self::Beschluss => "(select b.nummer || ' ' || b.titel from beschluss b where b.id = w.beschluss_id)",
            self::Sitzung => "(select 'vom ' || to_char(s.beginn, 'DD.MM.YYYY') from sitzung s where s.id = w.sitzung_id)",
            self::Dokument => '(select d.titel from dokument d where d.id = w.dokument_id)',
            self::Buchung => "(select to_char(b.buchungsdatum, 'DD.MM.YYYY') || ' ' || left(b.buchungstext, 40) from buchung b where b.id = w.buchung_id)",
            self::Veranstaltung => '(select v.bezeichnung from veranstaltung v where v.id = w.veranstaltung_id)',
            self::Inventar => "(select i.inventarnummer || ' ' || i.bezeichnung from inventargegenstand i where i.id = w.inventargegenstand_id)",
        };
    }

    /** Spaltenname des Namens in der Abfrage */
    public function nameSpalte(): string
    {
        return 'name_'.$this->value;
    }
}
