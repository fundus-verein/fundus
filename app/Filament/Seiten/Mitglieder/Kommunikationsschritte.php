<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Filament\Concerns\SchreibtNachrichten;
use App\Filament\Dialogbreite;
use App\Filament\Gueltigkeitsfelder;
use App\Kommunikation\Einwilligungen;
use App\Kommunikation\Kanalwahl;
use App\Kommunikation\Kommunikationsvorgaben;
use App\Kommunikation\Korrespondenz;
use App\Kommunikation\Versandwege;
use App\Kommunikation\Zustellweg;
use App\Partner\Darstellung;
use App\Partner\Merkmalsgruppe;
use App\Support\Gueltigkeit\Folgezustaende;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;

/**
 * Kommunikation in der Partneransicht (Fachkonzept 11.2, 11.4): Kanal je Zweck mit Begründung,
 * Kommunikationsvorgaben und Einwilligungen. Ändern mit „Mitglied anlegen und ändern“.
 *
 * Später schon eingetragene Änderungen bleiben beim Setzen erhalten (Folgezustaende::Erhalten):
 * Eine geplante Umstellung „ab 01.01.2027 per E-Mail“ wird nicht still überschrieben.
 */
trait Kommunikationsschritte
{
    use SchreibtNachrichten;

    /**
     * Daten für den Abschnitt „Kommunikation“.
     *
     * @return array{kanaele: list<array{zweck: string, weg: Zustellweg}>, versand: array{grundweg: ?string, abweichungen: list<array{weg: string, grund: string, zwecke: list<string>, klaerung: bool}>}, vorgaben: list<\stdClass>, einwilligungen: list<\stdClass>, verlauf: list<\stdClass>}
     */
    protected function kommunikation(): array
    {
        $vorgaben = app(Kommunikationsvorgaben::class);
        $kanaele = [];
        foreach ($vorgaben->zwecke() as $schluessel => $bezeichnung) {
            if ($schluessel !== 'alle') {
                $kanaele[] = ['zweck' => $bezeichnung, 'weg' => app(Kanalwahl::class)->fuer((int) $this->partner, $schluessel, $this->tag())];
            }
        }
        $liste = $vorgaben->fuerPartner((int) $this->partner, $this->tag());
        foreach ($liste as $v) {
            $v->ziel = $this->zielText($v);
        }

        return [
            'kanaele' => $kanaele,
            // Grundweg und Abweichungen statt 31 gleicher Zeilen (V13, 6.12.2026)
            'versand' => Versandwege::zusammenfassen($kanaele),
            'vorgaben' => $liste,
            'einwilligungen' => app(Einwilligungen::class)->fuerPartner((int) $this->partner, $this->tag()),
            // Kommunikationsverlauf (11.3, 11.6): gesendete und eingegangene Mails gemeinsam (21.11.2026)
            'verlauf' => app(Korrespondenz::class)->verlauf((int) $this->partner, (int) auth()->id()),
        ];
    }

    /**
     * Persönliche Mail an diese Person (Kopfleiste). Argument „zweck“ wählt die Vorlage vor, z. B. die
     * Kündigungsbestätigung direkt nach dem Erfassen der Kündigung (Mitgliedschaftsschritte).
     */
    public function mailSchreibenAction(): Action
    {
        return $this->persoenlicheNachricht('mailSchreiben', 'email')->label('Mail')->icon('heroicon-o-envelope');
    }

    /**
     * Antwort auf eine Mail dieser Person mit einer Vorlage eines Zwecks (5.12.2026): Die Kündigungsbestätigung zu
     * einer Kündigung, die per Mail kam, geht als „Re: …“ im selben Faden hinaus. Argumente: mail (Eingangsmail), zweck.
     */
    public function mailBeantwortenAction(): Action
    {
        return $this->nachrichtendialog('mailBeantworten', 'email', fn (): int => (int) $this->partner,
            antwortAuf: fn (mixed $record, array $arguments): int => (int) $arguments['mail'])
            ->recht(Recht::NachrichtSchreiben)
            ->modalHeading(fn (): string => 'Antwort an '.$this->getTitle());
    }

    /** Persönlicher Brief an diese Person (Kopfleiste); er kommt zu den Einzelbriefen im Briefstapel */
    public function briefSchreibenAction(): Action
    {
        return $this->persoenlicheNachricht('briefSchreiben', 'brief')->label('Brief')->icon('heroicon-o-document-text');
    }

    /**
     * Dialog für Mail und Brief (20.11.2026), gebaut von SchreibtNachrichten wie die Antwort im Posteingang.
     * Argument „mandat“: Bitte um ein neues Mandat (Abkürzung A10); Mandatsreferenz und Portal-Link stehen gleich
     * im Text, ohne Portal-Link hängt die Papiervorlage an (Bankschritte::mandatsbitte).
     *
     * @param  'email'|'brief'  $kanal
     */
    private function persoenlicheNachricht(string $name, string $kanal): Action
    {
        return $this->nachrichtendialog($name, $kanal, fn (): int => (int) $this->partner,
            anlass: fn (array $arguments): array => is_numeric($arguments['mandat'] ?? null)
                ? $this->mandatsbitte((int) $arguments['mandat'], $kanal) : ['werte' => [], 'dateien' => []])
            ->recht(Recht::NachrichtSchreiben)
            ->modalHeading(fn (): string => ($kanal === 'email' ? 'Mail an ' : 'Brief an ').$this->getTitle());
    }

    /** Kommunikationsvorgabe ab einem Datum setzen (allgemein oder je Zweck) */
    public function vorgabeSetzenAction(): Action
    {
        return Action::make('vorgabeSetzen')->label('Vorgabe setzen …')->icon('heroicon-o-envelope')->link()
            ->recht(Recht::MitgliedAendern)
            ->modalDescription('Wie diese Person Nachrichten bekommen möchte, allgemein oder für einen Zweck. Ohne Vorgabe gilt der Standardkanal des Zwecks (meist E-Mail).')
            ->schema([Grid::make(3)->schema([
                Select::make('zweck')->label('Zweck')->required()->live()->default('alle')
                    ->options(fn (): array => app(Kommunikationsvorgaben::class)->zwecke()),
                Select::make('kanal')->label('Kanal')->required()->live()
                    ->options(fn (Get $get): array => $this->kanaeleFuer($get('zweck'))),
                Partnerformular::ab(),
                Select::make('anschrift')->label('An Anschrift')->placeholder('die übliche (Post-, sonst Wohnanschrift)')->columnSpan(2)
                    ->visible(fn (Get $get): bool => $get('kanal') === 'brief')
                    ->options(fn (): array => $this->zieleAm('anschrift')),
                Select::make('email')->label('An E-Mail-Adresse')->placeholder('die übliche (bestätigte, neueste)')->columnSpan(2)
                    ->visible(fn (Get $get): bool => $get('kanal') === 'email')
                    ->options(fn (): array => $this->zieleAm('email')),
                Gueltigkeitsfelder::anlass(platzhalter: 'z. B. Anruf vom …, Schreiben vom …')->columnSpanFull(),
            ])])
            ->action(fn (array $data) => $this->speichern(fn () => app(Kommunikationsvorgaben::class)->setzen(
                (int) $this->partner, (string) $data['zweck'], (string) $data['ab'], $data['kanal'],
                isset($data['anschrift']) ? (int) $data['anschrift'] : null, isset($data['email']) ? (int) $data['email'] : null,
                Folgezustaende::Erhalten, $data['kommentar'] ?? null,
            )));
    }

    /**
     * „Alles per Brief“ / „Alles per E-Mail“ (V13, 6.12.2026): der häufigste Wunsch als ein Knopf, gespeichert als
     * allgemeine Vorgabe (Zweck „alle“) ab heute. Zwecke, die den Kanal nicht zulassen, bleiben bei ihrem Weg (5.6).
     * Argument: kanal
     */
    public function versandAllesAction(): Action
    {
        return Action::make('versandAlles')->link()->size('sm')
            ->label(fn (array $arguments): string => 'Alles per '.Kommunikationsvorgaben::KANAELE[(string) ($arguments['kanal'] ?? 'brief')])
            ->icon(fn (array $arguments): string => ($arguments['kanal'] ?? 'brief') === 'email' ? 'heroicon-o-envelope' : 'heroicon-o-document-text')
            ->recht(Recht::MitgliedAendern)
            ->modalHeading(fn (array $arguments): string => 'Alles per '.Kommunikationsvorgaben::KANAELE[(string) ($arguments['kanal'] ?? 'brief')])
            ->modalSubmitActionLabel('Umstellen')
            ->modalDescription('Allgemeine Vorgabe für diese Person. Zwecke, die diesen Weg nicht zulassen, und eigene Vorgaben je Zweck bleiben, wie sie sind.')
            ->modalWidth(Dialogbreite::SCHMAL)
            ->schema([Partnerformular::ab(), Gueltigkeitsfelder::anlass(platzhalter: 'z. B. Anruf vom …, Schreiben vom …')])
            ->vorbelegen(fn (): array => ['ab' => $this->tag()])
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => app(Kommunikationsvorgaben::class)->setzen(
                (int) $this->partner, 'alle', (string) $data['ab'], ($arguments['kanal'] ?? null) === 'email' ? 'email' : 'brief', null, null,
                Folgezustaende::Erhalten, $data['kommentar'] ?? null,
            )));
    }

    /** Vorgabe ab einem Datum aufheben. Argument: zweck */
    public function vorgabeAufhebenAction(): Action
    {
        return Action::make('vorgabeAufheben')->label('Aufheben …')->icon('heroicon-o-x-mark')->link()->color('danger')
            ->recht(Recht::MitgliedAendern)
            ->modalDescription('Letzter Tag mit der Vorgabe; danach gilt wieder der Standardkanal. Die bisherige Vorgabe bleibt im Verlauf.')
            ->schema([Gueltigkeitsfelder::letzterTag(), Gueltigkeitsfelder::anlass(beenden: true)])
            ->vorbelegen(fn (): array => ['ab' => $this->tag()])
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => app(Kommunikationsvorgaben::class)->beenden(
                (int) $this->partner, (string) $arguments['zweck'], (string) $data['ab'], $data['kommentar'] ?? null,
            )));
    }

    /** Einwilligung erfassen. Argument: zweck */
    public function einwilligungErteilenAction(): Action
    {
        return Action::make('einwilligungErteilen')->label('Erteilt …')->modalSubmitActionLabel('Einwilligung vermerken')->icon('heroicon-o-check')->link()
            ->recht(Recht::MitgliedAendern)
            ->modalHeading(fn (array $arguments): string => 'Einwilligung: '.$this->einwilligungszweck((string) $arguments['zweck'])->bezeichnung)
            ->modalDescription(fn (array $arguments): string => $this->einwilligungszweck((string) $arguments['zweck'])->double_opt_in
                ? 'Wirksam erst mit der Bestätigung (Double-Opt-in, z. B. Klick auf den Link in der Bestätigungs-E-Mail). Bis dahin bekommt die Person nichts.'
                : 'Wirksam ab dem Datum.')
            ->schema([Grid::make(3)->schema([
                Partnerformular::ab('Erteilt am'),
                Select::make('weg')->label('Weg')->required()->options(Einwilligungen::WEGE)->default('formular'),
                DatePicker::make('bestaetigt_am')->label('Bestätigt am')
                    // Feld-Closures kennen $arguments nicht; die Argumente stehen an der geöffneten Action
                    ->visible(fn (): bool => $this->einwilligungszweck((string) ($this->getMountedAction()?->getArguments()['zweck'] ?? ''))->double_opt_in),
                Textarea::make('wortlaut')->label('Wortlaut, dem zugestimmt wurde')->required()->rows(2)->columnSpanFull(),
                Gueltigkeitsfelder::anlass()->columnSpanFull(),
            ])])
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => app(Einwilligungen::class)->erteilen(
                (int) $this->partner, (string) $arguments['zweck'], (string) $data['ab'], (string) $data['weg'], (string) $data['wortlaut'],
                $data['bestaetigt_am'] ?? null, Folgezustaende::Erhalten, $data['kommentar'] ?? null,
            )));
    }

    /** Double-Opt-in nachtragen. Argument: zweck */
    public function einwilligungBestaetigenAction(): Action
    {
        return Action::make('einwilligungBestaetigen')->label('Bestätigt …')->modalSubmitActionLabel('Bestätigung vermerken')->icon('heroicon-o-check-badge')->link()
            ->recht(Recht::MitgliedAendern)
            ->schema([DatePicker::make('am')->label('Bestätigt am')->required()])
            ->vorbelegen(fn (): array => ['am' => now()->toDateString()])
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => app(Einwilligungen::class)->bestaetigen(
                (int) $this->partner, (string) $arguments['zweck'], (string) $data['am'],
            )));
    }

    /** Widerruf ab einem Datum. Argument: zweck */
    public function einwilligungWiderrufenAction(): Action
    {
        return Action::make('einwilligungWiderrufen')->label('Widerrufen …')->icon('heroicon-o-x-mark')->link()->color('danger')
            ->recht(Recht::MitgliedAendern)
            ->modalDescription('Erster Tag ohne Einwilligung. Die erteilte Einwilligung bleibt als Nachweis im Verlauf.')
            ->schema([Grid::make(2)->schema([
                Partnerformular::ab('Widerrufen ab'),
                Select::make('weg')->label('Weg')->required()->options(Einwilligungen::WEGE)->default('email'),
                Gueltigkeitsfelder::anlass()->columnSpanFull(),
            ])])
            ->vorbelegen(fn (): array => ['ab' => $this->tag(), 'weg' => 'email'])
            ->action(fn (array $data, array $arguments) => $this->speichern(fn () => app(Einwilligungen::class)->widerrufen(
                (int) $this->partner, (string) $arguments['zweck'], (string) $data['ab'], (string) $data['weg'], $data['kommentar'] ?? null,
            )));
    }

    /** @return array<string, string> */
    private function kanaeleFuer(mixed $zweck): array
    {
        if (! is_string($zweck) || $zweck === '') {
            return [];
        }
        /** @var list<string> $kanaele */
        $kanaele = app(Kommunikationsvorgaben::class)->zweck($zweck)->kanaele;

        return array_intersect_key(Kommunikationsvorgaben::KANAELE, array_flip($kanaele));
    }

    /**
     * Anschriften bzw. E-Mail-Adressen des Partners, die am Stichtag gelten.
     *
     * @param  'anschrift'|'email'  $art
     * @return array<int, string>
     */
    private function zieleAm(string $art): array
    {
        $gruppe = $art === 'anschrift' ? Merkmalsgruppe::Anschrift : Merkmalsgruppe::Email;
        [$anker, $zustand, $spalte] = $art === 'anschrift'
            ? ['anschrift', 'anschrift_zustand', 'anschrift_id']
            : ['email_adresse', 'email_adresse_zustand', 'email_adresse_id'];
        $ziele = [];
        foreach (DB::select(
            "select z.*, a.id as anker_id from {$anker} a join {$zustand} z on z.{$spalte} = a.id and z.gueltig @> ?::date
              where a.partner_id = ? order by a.id",
            [$this->tag(), (int) $this->partner],
        ) as $z) {
            $ziele[(int) $z->anker_id] = Darstellung::text($gruppe, $z);
        }

        return $ziele;
    }

    private function zielText(\stdClass $vorgabe): ?string
    {
        if ($vorgabe->anschrift_id !== null) {
            return $this->zieleAm('anschrift')[(int) $vorgabe->anschrift_id] ?? 'Anschrift gilt am Stichtag nicht';
        }
        if ($vorgabe->email_adresse_id !== null) {
            return $this->zieleAm('email')[(int) $vorgabe->email_adresse_id] ?? 'E-Mail-Adresse gilt am Stichtag nicht';
        }

        return null;
    }

    private function einwilligungszweck(string $schluessel): \stdClass
    {
        return DB::table('einwilligungszweck')->where('schluessel', $schluessel)->first() ?? abort(404);
    }
}
