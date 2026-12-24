<?php

declare(strict_types=1);

namespace App\Filament\Seiten\Mitglieder;

use App\Beitraege\Beitragsvereinbarungen;
use App\Filament\Bankfelder;
use App\Filament\Dialogbreite;
use App\Filament\Gueltigkeitsfelder;
use App\Filament\Rechtehinweis;
use App\Filament\Seiten\Kassenbuch\Kassenbuchformular;
use App\Kommunikation\Anlaesse;
use App\Kommunikation\Anlassnachrichten;
use App\Mitglieder\Aufnahme;
use App\Mitglieder\Aufnahmevorschlaege;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\Mitgliedsnummer;
use App\Models\Dokument;
use App\Models\Partner;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnertyp;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * „Neues Mitglied“ in einer Maske (20.11.2026, Variante A): Person, Anschrift, Mitgliedschaft, Beitrag,
 * Konto und SEPA-Mandat auf einer Seite, ohne Scrollen bei 1366×768 (UI-Leitbild). Die vorgeschaltete
 * Partnersuche entfällt; stattdessen zeigt die Maske beim Tippen des Nachnamens ähnliche Partner
 * (Dublettenhinweis). „Diesen Partner aufnehmen“ schaltet die Maske auf den vorhandenen Partner um.
 *
 * Gespeichert wird über App\Mitglieder\Aufnahme in einem Vorgang. Der Konto-Teil braucht zusätzlich
 * „Bankverbindung eines Mitglieds ändern“ und ist ohne das Recht ausgegraut (Leitbild: ausgrauen statt
 * verstecken); das Mitglied wird dann mit Lastschrift ohne Mandat aufgenommen und erscheint als Klärungsfall.
 */
trait Aufnahmedialog
{
    /**
     * Felder, die die KI-Vorbelegung gefüllt hat („anschrift.ort“ für die Anschrift). Sie bekommen in der Maske eine
     * Markierung, damit klar ist, was ein Mensch noch am Scan vergleichen muss (Fachkonzept 11.9). Leer beim
     * normalen „Neues Mitglied“.
     *
     * @var list<string>
     */
    public array $kiFelder = [];

    /** @var array<string, int> Sicherheit der KI je Feld in Prozent (Schlüssel wie; 23.11.2026) */
    public array $kiSicherheit = [];

    /** Zwischenüberschrift statt Fieldset: spart Höhe, und die kompakte Ansicht zwingt Fieldsets auf vier Spalten */
    private static function kopf(string $titel): Html
    {
        return Html::make('<div class="fu-abschnitt">'.e($titel).'</div>')->columnSpanFull();
    }

    protected function aufnahmeAktion(): Action
    {
        $heute = fn (): string => now()->toDateString();
        $aufnahme = fn (): Aufnahme => app(Aufnahme::class);
        $ohneBank = fn (): bool => ! self::mitBank();
        $neu = fn (Get $get): bool => blank($get('partner_id'));
        $pflichtig = fn (Get $get): bool => $aufnahme()->beitragspflichtig(filled($get('mitgliedsart')) ? (int) $get('mitgliedsart') : null, self::tagAus($get('ab')));
        $lastschrift = fn (Get $get): bool => $pflichtig($get) && $get('zahlweise') === 'lastschrift';
        $arten = fn (): array => array_filter(app(Mitgliedsarten::class)->auswahl($heute()),
            fn (int $id): bool => app(Mitgliedsarten::class)->erlaubt($id, Partnertyp::Person, $heute()), ARRAY_FILTER_USE_KEY);

        $anschrift = [];
        foreach (Partnerformular::felder(Merkmalsgruppe::Anschrift) as $feld) {
            $name = $feld->getName();
            if ($name === 'c_o') {
                continue; // c/o selten; später in der Partneransicht
            }
            $anschrift[] = match ($name) {
                'adresssuche' => $feld->columnSpanFull(),
                'strasse' => $feld->columnSpan(2),
                'ort' => $feld->required(false)->columnSpan(2),
                'hausnummer' => $feld->label('Nr.'),
                'adresszusatz' => $feld->label('Zusatz')->erlaeuterung('Adresszusatz, z. B. „2. OG“. Ein c/o lässt sich danach in der Partneransicht eintragen.'),
                'land' => $feld->label('Land'),
                default => $feld,
            };
            $this->kiMarkierung(end($anschrift), 'anschrift.'.$name);
        }

        return Action::make('neuesMitglied')->label('Neues Mitglied')->icon('heroicon-o-identification')
            ->recht(Recht::MitgliedAendern)
            ->modalHeading('Neues Mitglied aufnehmen')->modalWidth(Dialogbreite::BREIT)->modalSubmitActionLabel('Aufnehmen')
            ->schema([
                Hidden::make('partner_id')->live(),
                Hidden::make('dokument_id'),
                Hidden::make('aufnahmevorschlag_id'),
                Html::make(fn (Get $get): string => $this->kiKopf($get))->visible(fn (Get $get): bool => filled($get('dokument_id')))->columnSpanFull(),
                Html::make(fn (Get $get): string => $this->vorhandenerPartner($get))->visible(fn (Get $get): bool => ! $neu($get))->columnSpanFull(),
                Grid::make(8)->columnSpanFull()->visible($neu)->schema([
                    $this->kiMarkierung(Select::make('anrede'))->label('Anrede')->options(['Frau' => 'Frau', 'Herr' => 'Herr', 'Person' => 'Person'])->placeholder('keine'),
                    $this->kiMarkierung(TextInput::make('titel'))->label('Titel')->maxLength(50),
                    $this->kiMarkierung(TextInput::make('vorname'))->label('Vorname')->required($neu)->maxLength(100)->columnSpan(2)->live(debounce: 500),
                    $this->kiMarkierung(TextInput::make('nachname'))->label('Nachname')->required($neu)->maxLength(100)->columnSpan(2)->live(debounce: 500),
                    TextInput::make('namenszusatz')->label('Namenszusatz')->maxLength(50)->erlaeuterung('z. B. „von“, „jun.“'),
                    $this->kiMarkierung(DatePicker::make('geburtsdatum'))->label('Geburtsdatum')
                        // Mit Mindestalter (Vorgabe 18) scheitert die Aufnahme sonst erst beim Speichern (I70)
                        ->required(fn (): bool => (int) app(Vereinsparameter::class)->wert('mitgliedschaft.mindestalter', now()) > 0),
                    $this->kiMarkierung(TextInput::make('email'))->label('E-Mail-Adresse')->email()->maxLength(320)->columnSpan(3)->live(onBlur: true),
                    $this->kiMarkierung(TextInput::make('telefon'))->label('Telefon')->tel()->maxLength(50)->columnSpan(2),
                    TextInput::make('briefanrede')->label('Briefanrede (abweichend)')->maxLength(200)->columnSpan(3)
                        ->erlaeuterung('Nur, wenn sie anders sein soll als „Sehr geehrte Frau …“, z. B. „Liebe Familie Weber“.'),
                    Html::make(fn (Get $get): string => $this->dublettenHinweis($get))->columnSpanFull(),
                ]),
                Grid::make(1)->columnSpanFull()->visible($neu)->schema([
                    Grid::make(8)->columnSpanFull()->statePath('anschrift')->schema([self::kopf('Anschrift (optional)'), ...$anschrift]),
                ]),
                Grid::make(8)->columnSpanFull()->schema([
                    self::kopf('Mitgliedschaft und Beitrag'),
                    $this->kiMarkierung(Gueltigkeitsfelder::ab('Aufnahme ab'))->live()
                        ->erlaeuterung('Beginn der Mitgliedschaft und der Beitragsvereinbarung. Die Mitgliedsnummer vergibt Fundus.'),
                    Select::make('mitgliedsart')->label('Mitgliedsart')->required()->options($arten)->live()->columnSpan(2),
                    Select::make('beitragsart')->label('Beitragsart')->options(fn (Get $get): array => $aufnahme()->beitragsarten(self::tagAus($get('ab'))))
                        ->visible(fn (Get $get): bool => $pflichtig($get) && count($aufnahme()->beitragsarten(self::tagAus($get('ab')))) > 1)
                        ->required($pflichtig),
                    $this->kiMarkierung(Kassenbuchformular::betragFeld('jahresbetrag', 'Beitrag je Jahr'))->suffix('€')
                        ->visible($frei = fn (Get $get): bool => $pflichtig($get) && app(Vereinsparameter::class)->wert('beitrag.modell', self::tagAus($get('ab'))) === 'frei')
                        ->required($frei)
                        ->placeholder(fn (Get $get): ?string => $this->mindestbetrag($get))
                        ->erlaeuterung('Vom Mitglied gewählt, mindestens der Mindestbeitrag seiner Mitgliedsart (Beiträge & Lastschrift › Beitragssätze).'),
                    Select::make('rhythmus')->label('Rhythmus')->visible($pflichtig)->required($pflichtig)
                        ->options(fn (Get $get): array => array_intersect_key(Beitragsvereinbarungen::RHYTHMEN,
                            array_flip(app(Vereinsparameter::class)->wert('beitrag.rhythmen', self::tagAus($get('ab'))) ?? []))),
                    $this->kiMarkierung(Select::make('zahlweise'))->label('Zahlweise')->visible($pflichtig)->required($pflichtig)->options(Beitragsvereinbarungen::ZAHLWEISEN)->live(),
                    Checkbox::make('nur_beantragt')->label('erst als Antrag erfassen')->live()->columnSpan(2)
                        ->extraFieldWrapperAttributes(['class' => 'fu-checkbox-in-zeile'], merge: true)
                        ->erlaeuterung('Status „beantragt“; angenommen wird später im Reiter Mitgliedschaft der Partneransicht.'),
                ]),
                Grid::make(8)->columnSpanFull()->visible($lastschrift)->schema([
                    self::kopf('Konto und SEPA-Mandat'),
                    $this->kiMarkierung(Bankfelder::iban())->columnSpan(2)->live(onBlur: true)
                        ->disabled($ohneBank)->required(fn (Get $get): bool => $lastschrift($get) && ! $ohneBank())
                        ->erlaeuterung('Fundus prüft die Prüfziffer und speichert die IBAN verschlüsselt. Ohne IBAN wird das Mitglied mit Lastschrift ohne Mandat aufgenommen und erscheint als Klärungsfall.'),
                    $this->kiMarkierung(Bankfelder::bic())->disabled($ohneBank),
                    $this->kiMarkierung(Bankfelder::kontoinhaber('leer = das Mitglied selbst', 'Kontoinhaber'))->columnSpan(2)->disabled($ohneBank)
                        ->erlaeuterung('Nur, wenn jemand anderes das Konto führt (z. B. Eltern), so wie die Bank den Inhaber führt.'),
                    // Gleiches Konto schon bei jemand anderem (26.11.2026): nur Hinweis, bei Familien normal
                    Bankfelder::kontohinweis(fn (Get $get): ?int => filled($get('partner_id')) ? (int) $get('partner_id') : null)->visible(fn (): bool => ! $ohneBank()),
                    $this->kiMarkierung(DatePicker::make('erteilt_am'))->label('Mandat erteilt am')->disabled($ohneBank)
                        ->required(fn (Get $get): bool => $lastschrift($get) && ! $ohneBank()),
                    TextInput::make('fassung')->label('Mandatsformular')->maxLength(200)->columnSpan(2)->disabled($ohneBank)
                        ->required(fn (Get $get): bool => $lastschrift($get) && ! $ohneBank())
                        ->erlaeuterung('Welcher Vordruck, z. B. „Beitrittserklärung Fassung 03/2024“. Vorbelegt mit dem zuletzt erfassten.'),
                    Html::make(fn (): string => $ohneBank() ? '<div class="fu-hinweis">Konto und Mandat: '.e((string) (Rechtehinweis::hinweis(Recht::BankverbindungMitgliedAendern))()).' Die Kasse trägt sie später in der Partneransicht ein.</div>' : '')
                        ->visible($ohneBank)->columnSpanFull(),
                ]),
                // Begrüßung laut Anlass „aufnahme“ (Vereinsparameter, 23.11.2026): mit Mandat samt Mandatsbestätigung, sonst einfach
                Grid::make(8)->columnSpanFull()->visible(fn (Get $get): bool => ! $get('nur_beantragt') && app(Anlaesse::class)->modus('aufnahme') !== Anlaesse::AUS)->schema([
                    Checkbox::make('senden')->columnSpanFull()
                        ->visible(fn (): bool => app(Anlaesse::class)->haekchen('aufnahme'))
                        ->disabled(fn (Get $get): bool => $this->begruessungGrund($get) !== null)
                        ->label(fn (Get $get): string => $this->sendenText($get))
                        ->erlaeuterung(fn (Get $get): string => $this->mitMandat($get)
                            ? 'Nach der Vorlage „Begrüßung mit Mandatsbestätigung“: Mitgliedsnummer, Beitrag, Mandatsreferenz, Gläubiger-ID und der erste Einzugstag. Sie gilt nach der Freigabe als Dauer-Vorabankündigung; der Lastschriftlauf kündigt nur neu an, wenn sich Betrag, Termin oder Konto ändern. Sie liegt erst im Ausgang; ohne E-Mail-Adresse wird sie ein Brief.'
                            : 'Nach der Vorlage „Begrüßung“, ohne Angaben zum Einzug. Sie liegt erst im Ausgang; ohne E-Mail-Adresse wird sie ein Brief.'),
                    Html::make(fn (Get $get): string => '<div class="fu-hinweis">'.e(str_replace(' senden', '', $this->sendenText($get))).' kommt automatisch in den Ausgang (Vereinsparameter „Automatische Nachricht: Mitglied aufnehmen“).</div>')
                        ->visible(fn (): bool => app(Anlaesse::class)->automatisch('aufnahme'))->columnSpanFull(),
                ]),
            ])
            ->vorbelegen(function () use ($arten): array {
                $this->kiFelder = [];

                return $this->aufnahmeVorgaben($arten());
            })
            ->action(fn (array $data) => $this->aufnehmen($data));
    }

    /**
     * „Als Mitglied aufnehmen“ an einer Beitrittserklärung (Dokumentliste): dieselbe Maske, vorbelegt mit dem
     * Vorschlag der KI-Vorbelegung (Fachkonzept 11.9, E-15), sofern es einen gibt. Gespeichert wird wie immer; danach
     * gehört das Dokument zur neuen Mitgliedschaft.
     */
    protected function aufnahmeAusDokumentAktion(): Action
    {
        return $this->aufnahmeAktion()->name('alsMitglied')->label('Als Mitglied aufnehmen')->icon('heroicon-o-identification')
            ->modalHeading('Neues Mitglied aus Beitrittserklärung aufnehmen')
            ->vorbelegen(function (Dokument $record): array {
                $heute = now()->toDateString();
                $arten = array_filter(app(Mitgliedsarten::class)->auswahl($heute),
                    fn (int $id): bool => app(Mitgliedsarten::class)->erlaubt($id, Partnertyp::Person, $heute), ARRAY_FILTER_USE_KEY);
                $werte = $this->aufnahmeVorgaben($arten) + ['dokument_id' => $record->id, 'aufnahmevorschlag_id' => null];
                $this->kiFelder = [];
                $vorschlag = app(Aufnahmevorschlaege::class)->zumDokument($record->id, self::mitBank());
                $this->kiSicherheit = $vorschlag['sicherheit'] ?? [];
                if ($vorschlag === null || $vorschlag['status'] !== 'fertig') {
                    return $werte;
                }
                $felder = $vorschlag['felder'];
                foreach ($felder as $feld => $wert) {
                    if ($feld === 'anschrift') {
                        $werte['anschrift'] = array_merge($werte['anschrift'], (array) $wert);
                        $this->kiFelder = [...$this->kiFelder, ...array_map(fn (string $f): string => 'anschrift.'.$f, array_keys((array) $wert))];
                    } else {
                        $werte[$feld] = $wert;
                        $this->kiFelder[] = $feld;
                    }
                }
                $werte['aufnahmevorschlag_id'] = $vorschlag['id'];

                return $werte;
            });
    }

    /**
     * Vorgaben der leeren Maske.
     *
     * @param  array<int, string>  $arten  Mitgliedsarten, die eine Person haben darf
     * @return array<string, mixed>
     */
    private function aufnahmeVorgaben(array $arten): array
    {
        $heute = now()->toDateString();
        $aufnahme = app(Aufnahme::class);

        return [
            'ab' => $heute, 'land' => 'DE', 'anschrift' => ['land' => 'DE'],
            'mitgliedsart' => count($arten) === 1 ? array_key_first($arten) : (array_search('Mitglied', $arten, true) ?: null),
            'beitragsart' => array_key_first($aufnahme->beitragsarten($heute)),
            'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift', 'erteilt_am' => $heute,
            'fassung' => DB::table('sepa_mandat')->where('erteilungsweg', 'papier')->orderByDesc('id')->value('mandatstext_fassung'),
            'senden' => app(Anlaesse::class)->vorbelegt('aufnahme', $heute),
        ];
    }

    /** Darf die Person Konto und Mandat erfassen? Ohne das Recht bleibt der Konto-Teil leer und ausgegraut. */
    private static function mitBank(): bool
    {
        return Gate::allows(Recht::BankverbindungMitgliedAendern->value) && Gate::allows(Recht::BankdatenSehen->value);
    }

    /**
     * Markierung für ein Feld, das die KI-Vorbelegung gefüllt hat (Klasse fu-ki, kompakt.blade.php).
     *
     * @template T of Field
     *
     * @param  T  $feld
     * @return T
     */
    private function kiMarkierung(Field $feld, ?string $schluessel = null): Field
    {
        $schluessel ??= $feld->getName();

        return $feld->extraFieldWrapperAttributes(function () use ($schluessel): array {
            if (! in_array($schluessel, $this->kiFelder, true)) {
                return [];
            }
            $sicherheit = $this->kiSicherheit[$schluessel] ?? null;
            $schwelle = (int) app(Vereinsparameter::class)->wert('dokumente.ki_sicherheit_schwelle', now()->toDateString());
            if ($sicherheit !== null && $sicherheit < $schwelle) {
                return ['class' => 'fu-ki fu-ki-unsicher', 'title' => 'KI: '.$sicherheit.' % sicher. Bitte genau am Scan prüfen'];
            }

            return ['class' => 'fu-ki', 'title' => 'Vorschlag aus der Beitrittserklärung'.($sicherheit !== null ? ' (KI: '.$sicherheit.' % sicher)' : '').': bitte am Scan prüfen'];
        }, merge: true);
    }

    /** Kopfzeile der Maske aus einer Beitrittserklärung: woher die Werte kommen, Hinweise der Prüfung, Link zum Scan */
    private function kiKopf(Get $get): string
    {
        $dokumentId = (int) $get('dokument_id');
        $version = DB::table('dokument_version')->where('dokument_id', $dokumentId)->orderByDesc('nummer')->value('id');
        $scan = $version === null ? '' : ' <a class="fu-dublette-link" target="_blank" href="'
            .e(route('filament.verwaltung.dokument.herunterladen', ['version' => $version])).'">Scan öffnen ↗</a>';
        $vorschlag = app(Aufnahmevorschlaege::class)->zumDokument($dokumentId, self::mitBank());
        $tag = now()->toDateString();

        $text = match (true) {
            $vorschlag !== null && $vorschlag['status'] === 'fertig' && $this->kiFelder !== [] => '<b>Vorbelegt aus der Beitrittserklärung</b> ('
                .e(str_replace(['tesseract+', 'mistral-ocr+'], ['', 'Mistral OCR, '], $vorschlag['verfahren'])).'). Markierte Felder hat das Sprachmodell gelesen: bitte jedes am Scan prüfen.',
            $vorschlag !== null && $vorschlag['status'] === 'fertig' => 'Das Sprachmodell hat auf dem Scan keine Angaben gefunden. Bitte von Hand erfassen.',
            $vorschlag !== null && $vorschlag['status'] === 'fehler' => 'Kein Vorschlag: '.e((string) $vorschlag['fehler']),
            $vorschlag !== null => 'Das Sprachmodell liest die Beitrittserklärung gerade. In ein paar Minuten liegt der Vorschlag bereit.',
            ! app(Aufnahmevorschlaege::class)->bereit($tag) => 'Die KI-Vorbelegung ist aus (Verwaltung › Einrichtung, „KI-Vorbelegung der Aufnahme“). Bitte von Hand erfassen.',
            default => 'Noch kein Vorschlag: Die Beitrittserklärung wird in den nächsten Minuten gelesen.',
        };
        $hinweise = $vorschlag === null || $vorschlag['hinweise'] === [] ? ''
            : '<ul>'.implode('', array_map(fn (string $h): string => '<li>'.e($h).'</li>', $vorschlag['hinweise'])).'</ul>';

        return '<div class="fu-dublette fu-ki-kopf" role="status">'.$text.$scan.$hinweise.'</div>';
    }

    /** @param  array<string, mixed>  $data */
    private function aufnehmen(array $data): void
    {
        $bank = self::mitBank();
        $partnerId = filled($data['partner_id'] ?? null) ? (int) $data['partner_id'] : null;
        $anschrift = array_filter(Partnerformular::werte(Merkmalsgruppe::Anschrift, (array) ($data['anschrift'] ?? [])), fn ($w): bool => filled($w));
        // Nur „Land“ ausgefüllt (Vorgabe DE) heißt: keine Anschrift angegeben
        $anschrift = array_diff_key($anschrift, ['land' => true]) === [] ? null : $anschrift;
        $ergebnis = null;

        $this->regelnBeachten(function () use ($data, $bank, $partnerId, $anschrift, &$ergebnis): void {
            if ($partnerId === null && $anschrift !== null && blank($anschrift['ort'] ?? null)) {
                throw new \DomainException('Zu einer Anschrift gehört mindestens der Ort.');
            }
            $ergebnis = app(Aufnahme::class)->aufnehmen((int) Auth::id(), [
                'partner_id' => $partnerId,
                'name' => Partnerformular::werte(Merkmalsgruppe::Personenname, $data),
                'geburtsdatum' => $data['geburtsdatum'] ?? null, 'anschrift' => $anschrift,
                'email' => $data['email'] ?? null, 'telefon' => $data['telefon'] ?? null,
                'ab' => (string) $data['ab'], 'mitgliedsart_id' => (int) $data['mitgliedsart'], 'nur_beantragt' => (bool) ($data['nur_beantragt'] ?? false),
                // Gibt es nur eine regelmäßige Beitragsart, ist das Feld ausgeblendet und kommt nicht mit
                'beitragsart_id' => filled($data['beitragsart'] ?? null) ? (int) $data['beitragsart']
                    : array_key_first(app(Aufnahme::class)->beitragsarten((string) $data['ab'])),
                'jahresbetrag' => filled($data['jahresbetrag'] ?? null) ? Kassenbuchformular::betragLesen($data['jahresbetrag']) : null,
                'rhythmus' => $data['rhythmus'] ?? null, 'zahlweise' => $data['zahlweise'] ?? null,
                // Ohne Recht keine Bankdaten, auch wenn jemand das Formular umgeht
                'iban' => $bank ? ($data['iban'] ?? null) : null, 'bic' => $bank ? ($data['bic'] ?? null) : null,
                'kontoinhaber' => $bank ? ($data['kontoinhaber'] ?? null) : null,
                'erteilt_am' => $data['erteilt_am'] ?? null, 'fassung' => $data['fassung'] ?? null,
                'senden' => (bool) ($data['senden'] ?? false),
                'dokument_id' => filled($data['dokument_id'] ?? null) ? (int) $data['dokument_id'] : null,
                'aufnahmevorschlag' => filled($data['aufnahmevorschlag_id'] ?? null)
                    ? ['id' => (int) $data['aufnahmevorschlag_id'], 'werte' => array_diff_key($data, $bank ? [] : array_flip(Aufnahmevorschlaege::BANK))] : null,
            ]);
        });
        if ($ergebnis === null) {
            return;
        }

        $text = match (true) {
            $ergebnis['angekuendigt'] => 'Die Begrüßung mit Mandatsbestätigung liegt im Ausgang. Nach der Freigabe gilt sie als Vorabankündigung.',
            $ergebnis['nachricht_id'] !== null && $ergebnis['mandat_id'] !== null => 'Die Begrüßung mit Mandatsbestätigung liegt im Ausgang und wartet auf die Freigabe.',
            $ergebnis['nachricht_id'] !== null => 'Die Begrüßung liegt im Ausgang und wartet auf die Freigabe.',
            default => null,
        };
        Notification::make()->success()->title('Mitglied aufgenommen')->body($text)->send();
        if ($ergebnis['hinweis'] !== null) {
            Notification::make()->warning()->title($ergebnis['hinweis'])->persistent()->send();
        }
        $this->redirect(PartnerAnsicht::getUrl(['partner' => $ergebnis['partner_id']]));
    }

    /**
     * Ähnliche Partner zum eingegebenen Namen (ab drei Buchstaben Nachname), höchstens fünf. Wer schon
     * Mitglied ist, bekommt keinen Knopf „aufnehmen“, sondern nur den Verweis auf die Partneransicht.
     */
    private function dublettenHinweis(Get $get): string
    {
        $nachname = trim((string) $get('nachname'));
        if (mb_strlen($nachname) < 3) {
            return '';
        }
        $tag = now()->toDateString();
        $vorname = mb_strtolower(trim((string) $get('vorname')));
        $treffer = Partner::suche(Partner::zumStichtag($tag), $nachname)->limit(20)->get()
            // Gleicher Vorname zuerst
            ->sortByDesc(fn (Partner $p): bool => $vorname !== '' && str_contains(mb_strtolower((string) $p->anzeigename), $vorname))->take(5);
        if ($treffer->isEmpty()) {
            return '';
        }
        $mitglieder = DB::query()->fromRaw('mitgliedschaft_am(?::date) m', [$tag])
            ->whereIn('m.partner_id', $treffer->pluck('id'))
            ->whereIn('m.status', ['beantragt', 'aktiv', 'ruhend'])->pluck('m.mitgliedsnummer', 'm.partner_id');
        $nummer = app(Mitgliedsnummer::class);

        $zeilen = '';
        foreach ($treffer as $p) {
            $nr = $mitglieder[$p->id] ?? null;
            $zeilen .= '<li><span><b>'.e((string) $p->anzeigename).'</b> · Partner '.e((string) $p->partnernummer)
                .($p->ort ? ' · '.e((string) $p->ort) : '')
                .($nr !== null ? ' · <span class="fu-dublette-mitglied">schon Mitglied Nr. '.e($nummer->anzeigen((int) $nr, $tag)).'</span>' : '').'</span>'
                .($nr === null && $p->typ === 'person'
                    ? '<button type="button" class="fu-dublette-knopf" x-on:click="$wire.set(\'mountedActions.0.data.partner_id\', '.(int) $p->id.')">Diesen Partner aufnehmen</button>'
                    : '')
                .'<a href="'.e(PartnerAnsicht::getUrl(['partner' => $p->id])).'" class="fu-dublette-link">ansehen</a></li>';
        }

        // Partnerlinks öffnen die Seitenleiste, das Fenster mit den Eingaben bleibt offen (Linkregel V11, 6.12.2026)
        return '<div class="fu-dublette" role="status" data-partnerpanel-liste data-partnerpanel-bereich><div class="fu-dublette-titel">Ähnliche Partner gibt es schon. Bitte prüfen, damit niemand doppelt angelegt wird:</div><ul>'.$zeilen.'</ul></div>';
    }

    private function vorhandenerPartner(Get $get): string
    {
        $p = Partner::zumStichtag(now()->toDateString())->find((int) $get('partner_id'));
        if ($p === null) {
            return '';
        }

        return '<div class="fu-dublette fu-dublette-gewaehlt">Aufnahme für den vorhandenen Partner <b>'.e((string) $p->anzeigename).'</b> · Partner '.e((string) $p->partnernummer)
            .($p->ort ? ' · '.e((string) $p->ort) : '').'. Name, Anschrift und Kontakt bleiben, wie sie sind.'
            .' <button type="button" class="fu-dublette-knopf" x-on:click="$wire.set(\'mountedActions.0.data.partner_id\', null)">Doch neu anlegen</button></div>';
    }

    private function mindestbetrag(Get $get): ?string
    {
        if (blank($get('beitragsart')) || blank($get('mitgliedsart'))) {
            return null;
        }
        $satz = app(Aufnahme::class)->satz((int) $get('beitragsart'), (int) $get('mitgliedsart'), self::tagAus($get('ab')));

        return $satz['mindestbetrag'] === null ? null : 'mind. '.str_replace('.', ',', $satz['mindestbetrag']);
    }

    /** Wird mit dieser Eingabe ein Mandat angelegt? Dann geht die Begrüßung mit Mandatsbestätigung, sonst die einfache. */
    private function mitMandat(Get $get): bool
    {
        return self::mitBank() && $get('zahlweise') === 'lastschrift' && filled($get('iban'))
            && app(Aufnahme::class)->beitragspflichtig(filled($get('mitgliedsart')) ? (int) $get('mitgliedsart') : null, self::tagAus($get('ab')));
    }

    /** Warum die passende Begrüßung nicht gehen kann, oder null */
    private function begruessungGrund(Get $get): ?string
    {
        $heute = now()->toDateString();

        return $this->mitMandat($get)
            ? app(Aufnahme::class)->begruessungNichtMoeglich($heute)
            : app(Anlassnachrichten::class)->nichtMoeglich(Anlassnachrichten::BEGRUESSUNG);
    }

    private function sendenText(Get $get): string
    {
        $was = $this->mitMandat($get) ? 'Begrüßung mit Mandatsbestätigung' : 'Begrüßung';
        $grund = $this->begruessungGrund($get);
        if ($grund !== null) {
            return $was.' senden (dafür '.$grund.')';
        }
        if (! $this->mitMandat($get)) {
            $email = filled($get('partner_id'))
                ? DB::scalar('select e.adresse from partner_email(?, ?::date) e where e.rang = 1 and e.zustellbar', [(int) $get('partner_id'), now()->toDateString()])
                : $get('email');

            return filled($email) ? 'Begrüßung an '.$email.' senden' : 'Begrüßung als Brief senden (keine E-Mail-Adresse)';
        }
        $email = filled($get('partner_id'))
            ? DB::scalar('select e.adresse from partner_email(?, ?::date) e where e.rang = 1 and e.zustellbar', [(int) $get('partner_id'), now()->toDateString()])
            : $get('email');

        return filled($email)
            ? 'Begrüßung mit Mandatsbestätigung und Vorabankündigung an '.$email.' senden'
            : 'Begrüßung mit Mandatsbestätigung und Vorabankündigung als Brief senden (keine E-Mail-Adresse)';
    }

    private static function tagAus(mixed $wert): string
    {
        return is_string($wert) && $wert !== '' ? substr($wert, 0, 10) : now()->toDateString();
    }
}
