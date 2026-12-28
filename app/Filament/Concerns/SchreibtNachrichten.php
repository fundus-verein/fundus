<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Anhangfelder;
use App\Filament\Auswahlfeld;
use App\Filament\Dialogbreite;
use App\Filament\Markdownfeld;
use App\Filament\TestmailKnopf;
use App\Kommunikation\Ausgang;
use App\Kommunikation\PersoenlicheNachrichten;
use App\Kommunikation\Platzhalter;
use App\Kommunikation\Testmail;
use App\Kommunikation\Textthemen;
use App\Kommunikation\Vorlagen;
use App\Postfach\Antworten;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Der eine Dialog zum Schreiben einer Mail oder eines Briefs an eine Person (Fachkonzept 11.3): Vorlage als Ausgangstext,
 * Betreff und Text frei bearbeitbar mit Anrede und Gruß, Platzhalter-Legende mit den Werten der Person, Anhänge,
 * „sofort versenden“, Vorschau und Testmail. Partneransicht (Mail, Brief) und Posteingang (Antworten) bauen ihn hier,
 * damit beide gleich aussehen und sich gleich verhalten (1.12.2026).
 *
 * Die Seite braucht dazu ZeigtMailvorschau, ZeigtPdf und MeldetRegelverstoesse. Ausgang, Postausgang und Aussendung nutzen nur die
 * Bausteine betreffUndText(), vorschauKnopf() und vorschauZeigen(), weil dort Empfänger und Vorlage schon feststehen.
 */
trait SchreibtNachrichten
{
    /**
     * @param  'email'|'brief'  $kanal
     * @param  \Closure(array<string, mixed>, mixed): int  $partner  die Person, aus Argumenten und Datensatz der Aktion
     * @param  (\Closure(mixed, array<string, mixed>): int)|null  $antwortAuf  die beantwortete Eingangsmail (nur E-Mail), aus Datensatz und Argumenten der Aktion; dann schreibt App\Postfach\Antworten
     * @param  (\Closure(array<string, mixed>): array{werte: array<string, string>, dateien: array<string, string>})|null  $anlass  Werte und Dateien eines Anlasses für den Entwurf (z. B. Bitte um ein neues Mandat)
     */
    protected function nachrichtendialog(string $name, string $kanal, \Closure $partner, ?\Closure $antwortAuf = null, ?\Closure $anlass = null): Action
    {
        $dienst = app(PersoenlicheNachrichten::class);
        $antworten = app(Antworten::class);
        $istAntwort = $antwortAuf !== null;
        $vorlage = fn (Get $get): ?int => filled($get('vorlage')) ? (int) $get('vorlage') : null;
        $person = fn (array $arguments, mixed $record): int => $partner($arguments, $record);
        // In Gruppen „Vorlagen“ und „Eigene Vorlagen“ (5.12.2026)
        $auswahl = fn (): array => $dienst->auswahlInGruppen($kanal, vorne: $istAntwort ? Antworten::ZWECK : PersoenlicheNachrichten::ZWECK);

        $vorschau = fn (Action $action): Action => self::vorschauKnopf($action, $kanal === 'email' ? 'Vorschau' : 'Vorschau (PDF)');

        return Action::make($name)->color('gray')
            ->modalWidth(Dialogbreite::BREIT)
            ->modalSubmitActionLabel($istAntwort ? 'Antwort erstellen' : ($kanal === 'email' ? 'Mail erstellen' : 'Brief erstellen'))
            ->schema(fn (array $arguments, mixed $record = null): array => [Grid::make(3)->schema([
                Grid::make(1)->columnSpan(2)->schema([
                    Select::make('vorlage')->label('Vorlage')->required()->live()->selectablePlaceholder(false)
                        ->options($auswahl)
                        ->afterStateUpdated(function (mixed $state, Set $set) use ($dienst, $antworten, $antwortAuf, $record, $arguments): void {
                            if (blank($state)) {
                                return;
                            }
                            if ($antwortAuf !== null) {
                                // Der Betreff bleibt „Re: …“ der beantworteten Mail
                                $set('text', $antworten->entwurf($antwortAuf($record, $arguments), (int) $state)['text']);
                            } else {
                                $entwurf = $dienst->entwurf((int) $state);
                                $set('betreff', $entwurf['betreff']);
                                $set('text', $entwurf['text']);
                            }
                            $set('anhaenge', $dienst->vorgeschlageneAnhaenge((int) $state));
                        })
                        ->erlaeuterung($istAntwort
                            ? 'Der Text der Vorlage erscheint unten und lässt sich frei ändern. Ein Wechsel der Vorlage ersetzt Text und feste Anhänge, der Betreff bleibt „Re: …“. Was nur ein Anlass weiß, steht als Lücke ‹…› im Text; gesendet wird erst, wenn alle Lücken ausgefüllt sind.'
                            : 'Der Text der Vorlage erscheint unten und lässt sich frei ändern. Ein Wechsel der Vorlage ersetzt Betreff, Text und die festen Anhänge. Was nur ein Anlass weiß (z. B. Betrag einer Mahnung), steht als Lücke ‹…› im Text; gesendet wird erst, wenn alle Lücken ausgefüllt sind.'),
                    // Weg hängt vom Zweck ab (Einwilligung, Sperren), darum hier statt in der Dialogbeschreibung
                    // Name als Link: öffnet die Person im Seitenpanel über dem Dialog (5.12.2026)
                    Text::make(fn (Get $get): HtmlString => new HtmlString(Auswahlfeld::partnerlink($person($arguments, $record))->toHtml().': '
                        .e($this->wegText($person($arguments, $record), $kanal, $this->zweckDerVorlage($vorlage($get), $istAntwort ? Antworten::ZWECK : PersoenlicheNachrichten::ZWECK))))),
                    ...self::betreffUndText(9, 'Platzhalter wie {{briefanrede}} setzt Fundus beim Erzeugen ein.'),
                    // Anhänge (20.11.2026): aus den Dokumenten wählen oder hochladen; beim Brief nur PDF
                    Anhangfelder::felder(nurPdf: $kanal === 'brief'),
                    // Sonst liegt die Nachricht erst im Ausgang (21.11.2026); mit zweiter Person geht das nicht
                    Checkbox::make('sofort')->label($kanal === 'email' ? 'Sofort versenden' : 'Sofort freigeben (kommt in den nächsten Briefstapel)')
                        ->disabled(fn (): bool => ! app(Ausgang::class)->sofortMoeglich())
                        ->erlaeuterung(app(Ausgang::class)->sofortMoeglich()
                            ? 'Ohne Haken liegt die Nachricht im Ausgang (Post & Dokumente › Postausgang) und geht erst nach der Freigabe hinaus.'
                            : 'Eine zweite Person gibt Nachrichten im Ausgang frei (Vereinsparameter „Ausgang: Freigabe durch eine zweite Person“).'),
                ]),
                View::make('filament.seiten.platzhalter-legende')->viewData(fn (): array => $this->platzhalterDerPerson($person($arguments, $record))),
            ])])
            ->vorbelegen(function (array $arguments, mixed $record = null) use ($dienst, $antworten, $antwortAuf, $kanal, $anlass): array {
                if ($antwortAuf !== null) {
                    // Mit Zweck, z. B. die Kündigungsbestätigung als Antwort auf die Kündigungsmail (5.12.2026)
                    $id = filled($arguments['zweck'] ?? null) ? $dienst->vorlageFuer('email', (string) $arguments['zweck']) : null;
                    $id ??= $antworten->vorlage() ?? array_key_first($antworten->auswahl());

                    return $id === null ? [] : ['vorlage' => $id, 'anhaenge' => $dienst->vorgeschlageneAnhaenge($id)] + $antworten->entwurf($antwortAuf($record, $arguments), $id);
                }
                $id = filled($arguments['zweck'] ?? null) ? $dienst->vorlageFuer($kanal, (string) $arguments['zweck']) : null;
                $id ??= $dienst->vorlage($kanal) ?? array_key_first($dienst->auswahl($kanal));
                if ($id === null) {
                    return [];
                }
                ['werte' => $werte, 'dateien' => $dateien] = $anlass !== null ? $anlass($arguments) : ['werte' => [], 'dateien' => []];

                return ['vorlage' => $id, 'anhaenge' => $dienst->vorgeschlageneAnhaenge($id)] + $dienst->entwurf($id, null, $werte)
                    + ($dateien === [] ? [] : ['anhang_dateien' => array_keys($dateien), 'anhang_dateinamen' => $dateien]);
            })
            // Vorschau neben der Testmail (27.11.2026): die Nachricht, wie sie hinausginge, über dem Dialog
            ->extraModalFooterActions(fn (Action $action): array => [
                $vorschau($action), ...($kanal === 'email' ? [TestmailKnopf::fuss($action)] : []), $this->alsVorlageSpeichern($kanal),
            ])
            ->registerModalActions([$kanal === 'email' ? $this->mailAnsichtAction() : $this->pdfAnsichtAction()])
            ->action(function (array $data, array $arguments, Action $action, mixed $record = null) use ($dienst, $antworten, $antwortAuf, $kanal, $person): void {
                $partnerId = $person($arguments, $record);
                $mailId = $antwortAuf !== null ? $antwortAuf($record, $arguments) : null;
                $vorlage = filled($data['vorlage'] ?? null) ? (int) $data['vorlage'] : null;
                [$betreff, $text] = [(string) $data['betreff'], (string) $data['text']];
                $mailVorschau = fn (): array => $mailId !== null ? $antworten->vorschau($mailId, $betreff, $text) : $dienst->mailVorschau($partnerId, $betreff, $text, $vorlage);

                if (TestmailKnopf::istTest($arguments)) {
                    try {
                        $v = $mailVorschau();
                        $anlagen = Anhangfelder::fuerTestmail($data, fn (array $ids): array => $dienst->anhaengePruefen($kanal, $vorlage, $ids));
                        $e = app(Testmail::class)->senden(TestmailKnopf::ich(), $v['betreff'], $v['html'], $v['text'], $anlagen);
                    } catch (\DomainException $ex) {
                        $e = ['ok' => false, 'text' => $ex->getMessage()];
                    }
                    TestmailKnopf::melden($e, $action);
                }
                $this->vorschauZeigen($arguments, $action, $kanal === 'email' ? $mailVorschau : fn (): array => ['pdf' => $dienst->briefVorschau(
                    $partnerId, $betreff, $text, $vorlage,
                    array_map(fn (\stdClass $v): int => $v->id, $dienst->anhaengePruefen($kanal, $vorlage, Anhangfelder::gewaehlt($data))),
                    Anhangfelder::fuerBriefvorschau($data),
                )]);

                $sofort = (bool) ($data['sofort'] ?? false);
                $was = $mailId !== null ? 'Antwort' : ($kanal === 'email' ? 'Mail' : 'Brief');
                $this->speichern(fn () => Anhangfelder::mitAnhaengen($data, $partnerId, fn (array $anhaenge, array $neu): int => $mailId !== null
                    ? $antworten->senden($mailId, $betreff, $text, $vorlage, $anhaenge, $neu, $sofort)
                    : $dienst->senden($partnerId, $kanal, $betreff, $text, $vorlage, $anhaenge, $neu, $sofort)), match (true) {
                        ! $sofort => $was.' liegt im Ausgang und wartet auf die Freigabe',
                        $kanal === 'email' => $was.' wird gesendet',
                        default => 'Brief liegt bei den Einzelbriefen',
                    });
                // Hinweis „im Ausgang“ in der Seitenleiste gleich nachzählen (App\Filament\Ausgangshinweis)
                $this->dispatch('ausgang-geaendert');
            });
    }

    /**
     * „Als Vorlage speichern …“ im Fuß des Schreib-Dialogs (5.12.2026): Betreff und Text, wie sie gerade im Dialog
     * stehen, werden eine eigene Vorlage mit eigenem Namen. Sie steht danach in jedem Schreib-Dialog unter „Eigene Vorlagen“
     * und ändert keine Automatik. Lücken ‹…› im Text bleiben Lücken: Wer die Vorlage nimmt, muss sie vor dem Senden füllen.
     * Der Schreib-Dialog bleibt dabei offen.
     *
     * @param  'email'|'brief'  $kanal
     */
    protected function alsVorlageSpeichern(string $kanal): Action
    {
        $eltern = function (): array {
            $offen = $this->mountedActions;

            return (array) ($offen[count($offen) - 2]['data'] ?? []);
        };

        return Action::make('alsVorlageSpeichern')->label('Als Vorlage speichern …')->icon('heroicon-o-bookmark')->color('gray')
            ->recht(Recht::NachrichtSchreiben)
            ->modalHeading('Als eigene Vorlage speichern')->modalWidth(Dialogbreite::SCHMAL)->modalSubmitActionLabel('Speichern')
            ->modalDescription('Betreff und Text aus dem Dialog werden eine eigene Vorlage. Platzhalter wie {{briefanrede}} bleiben Platzhalter; '
                .'Namen oder Beträge, die nur für diese Person gelten, vorher durch Platzhalter oder eine Lücke ‹…› ersetzen.')
            ->schema([
                TextInput::make('bezeichnung')->label('Name der Vorlage')->required()->maxLength(100)
                    ->erlaeuterung('So erscheint sie in der Auswahl, z. B. „Erstattung: Kündigung nicht erfasst“.'),
                Select::make('zweck')->label('Zweck')->required()->live()->selectablePlaceholder(false)->options(fn (): array => Textthemen::zwecke())
                    ->afterStateUpdated(fn (mixed $state, Set $set) => $set('kanal', array_key_first(self::kanaeleDesZwecks((string) $state, $kanal))))
                    ->erlaeuterung('Bestimmt Sperren und Einwilligungen und wie die Nachricht im Verlauf heißt. Für eine allgemeine Nachricht „Persönliche Nachricht“.'),
                Select::make('kanal')->label('Für')->required()->selectablePlaceholder(false)
                    ->options(fn (Get $get): array => self::kanaeleDesZwecks((string) $get('zweck'), $kanal)),
            ])
            ->vorbelegen(fn (): array => ['bezeichnung' => (string) ($eltern()['betreff'] ?? ''), 'zweck' => PersoenlicheNachrichten::ZWECK, 'kanal' => Vorlagen::BEIDE])
            ->action(function (array $data) use ($eltern): void {
                $d = $eltern();
                $this->speichern(fn () => app(Vorlagen::class)->anlegen((string) $data['zweck'], (string) $data['kanal'], now()->toDateString(),
                    (string) $data['bezeichnung'], (string) ($d['betreff'] ?? ''), (string) ($d['text'] ?? ''), eigen: true),
                    'Eigene Vorlage „'.trim((string) $data['bezeichnung']).'“ gespeichert');
            });
    }

    /**
     * Kanäle, die der Zweck vorsieht; „E-Mail und Brief“ zuerst, wenn er beide kennt
     *
     * @return array<string, string>
     */
    private static function kanaeleDesZwecks(string $zweck, string $kanal): array
    {
        $erlaubt = json_decode((string) (DB::selectOne('select array_to_json(kanaele) as k from kommunikationszweck where schluessel = ?', [$zweck])->k ?? '[]'), true);
        $erlaubt = is_array($erlaubt) ? $erlaubt : [$kanal];
        $arten = array_intersect_key(Vorlagen::KANAL, array_flip($erlaubt));

        return count($arten) === 2 ? [Vorlagen::BEIDE => Vorlagen::ARTEN[Vorlagen::BEIDE]] + $arten : $arten;
    }

    /**
     * Betreff und Text einer Nachricht, gleich in jedem Schreib-Dialog: neue Nachricht, Nachricht im Ausgang
     * bearbeiten, eigener Text eines Empfängers einer Aussendung (Analyse Dialoge 1.12.2026).
     *
     * @return array{TextInput, Markdownfeld}
     */
    protected static function betreffUndText(int $zeilen = 11, ?string $erlaeuterung = null): array
    {
        $text = Markdownfeld::make('text')->label('Text')->required()->rows($zeilen);

        return [
            TextInput::make('betreff')->label('Betreff')->required()->maxLength(200),
            $erlaeuterung === null ? $text : $text->erlaeuterung($erlaeuterung),
        ];
    }

    /** Knopf „Vorschau“ im Fuß eines Schreib-Dialogs; die Aktion zeigt sie mit vorschauZeigen() */
    protected static function vorschauKnopf(Action $action, string $label = 'Vorschau'): Action
    {
        return $action->makeModalSubmitAction($action->getName().'Vorschau', ['vorschau' => true])->label($label)->color('gray')->icon('heroicon-o-eye');
    }

    /**
     * Wurde „Vorschau“ gedrückt, zeigt das die Nachricht über dem Dialog und hält die Aktion an: ein Brief als PDF,
     * eine Mail in der Mailansicht. Ein Fehler (Lücke im Text, unbekannter Platzhalter) kommt als Meldung, der Dialog
     * bleibt offen. Die Seite registriert dazu pdfAnsichtAction() und mailAnsichtAction().
     *
     * @param  array<string, mixed>  $arguments
     * @param  \Closure(): array{pdf?: string, betreff?: string, html?: string, text?: string}  $erzeugen
     */
    protected function vorschauZeigen(array $arguments, Action $action, \Closure $erzeugen): void
    {
        if (! ($arguments['vorschau'] ?? false)) {
            return;
        }
        try {
            $v = $erzeugen();
            if (isset($v['pdf'])) {
                $this->pdfZeigen($v['pdf'], 'Vorschau Brief', 'brief-vorschau.pdf', ueberDemDialog: true);
            } else {
                $this->mailZeigen((string) ($v['betreff'] ?? ''), (string) ($v['html'] ?? ''), (string) ($v['text'] ?? ''));
            }
        } catch (\DomainException|\RuntimeException $ex) {
            Notification::make()->title($ex->getMessage())->danger()->send();
        }
        $action->halt();
    }

    private function zweckDerVorlage(?int $vorlage, string $allgemein = PersoenlicheNachrichten::ZWECK): string
    {
        $zweck = $vorlage === null ? null : DB::table('vorlage')->where('id', $vorlage)->value('zweck');

        // Eine allgemeine Vorlage (persönlich, Antwort) gibt der Nachricht ihren eigenen Zweck nicht
        return is_string($zweck) && ! in_array($zweck, [PersoenlicheNachrichten::ZWECK, Antworten::ZWECK], true) ? $zweck : $allgemein;
    }

    /** Wohin Mail oder Brief ginge, oder warum nicht */
    private function wegText(int $partnerId, string $kanal, string $zweck): string
    {
        $weg = app(PersoenlicheNachrichten::class)->weg($partnerId, $kanal, zweck: $zweck);
        if (! $weg->wirdVersendet()) {
            return 'Kann so nicht gehen: '.$weg->ausgeschlossen.'.';
        }

        return $kanal === 'email'
            ? "Geht an {$weg->email}, nach der Freigabe im Ausgang."
            : 'Geht an '.str_replace("\n", ', ', (string) $weg->anschrift).'. Nach der Freigabe im Ausgang kommt der Brief zu den Einzelbriefen (Post & Dokumente › Postausgang › Briefstapel).';
    }

    /**
     * Legende neben dem Textfeld: die allgemeinen Platzhalter mit den Werten dieser Person
     *
     * @return array{platzhalter: array<string, array{erklaerung: string, beispiel: string}>, zweck: string, nurAllgemeine: bool, beispielLabel: string}
     */
    private function platzhalterDerPerson(int $partnerId): array
    {
        $werte = app(Platzhalter::class)->werte($partnerId, now()->toDateString());
        $platzhalter = [];
        foreach (Platzhalter::KATALOG as $name => $erklaerung) {
            $platzhalter[$name] = ['erklaerung' => $erklaerung, 'beispiel' => $werte[$name] ?? ''];
        }

        return ['platzhalter' => $platzhalter, 'zweck' => '', 'nurAllgemeine' => true, 'beispielLabel' => 'hier:'];
    }
}
