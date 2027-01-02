{{--
    Linke Hälfte des Dialogs „Ansehen und einordnen“ (Fachkonzept 11.7, 23.11.2026): die neueste Version im
    Rahmen (PDF-Betrachter oder Bild des Browsers). Eine E-Rechnung (XML) zeigt sich lesbar, eine Datei ohne Vorschau bekommt einen Hinweis.
    Erwartet: $adresse (Adresse der Datei oder null), $auszuege (eingelesene Kontoauszüge, Kontoauszugansicht::zumDokument()),
    $hinweis (Text, wenn es keine Vorschau gibt), $mail (bei einer .eml: Daten der Eingangsmail und ihre ID, sonst null),
    $rechnung (bei einer E-Rechnung als XML: App\Kassenbuch\Erkennung\Erechnung, sonst null).
    Ein eingelesener Kontoauszug (camt) zeigt seine Umsätze, eine E-Mail sich selbst wie im Maileingang (24.11.2026).
    Alles kommt aus App\Filament\Dokumentvorschau::daten(). Höhe so, dass der Dialog auf 1366×768 nicht scrollt.
--}}
@if (($mail ?? null) !== null)
    @include('filament.teile.eingangsmail-ansicht', ['daten' => $mail['daten'], 'id' => $mail['id']])
@elseif ($adresse !== null && $auszuege !== [])
    {{-- PDF-Kontoauszug (10.7): oben das Papier der Bank, darunter die Umsätze seines Zeitraums aus Fundus --}}
    <iframe name="dokumentvorschau" src="{{ $adresse }}" title="Vorschau"
            style="width: 100%; height: calc(65vh - 9rem); min-height: 14rem; border: 1px solid rgb(0 0 0 / .1); border-radius: .5rem; background: #fff; margin-bottom: .5rem;"></iframe>
    @include('filament.teile.kontoauszug-umsaetze', ['auszuege' => $auszuege, 'hoehe' => 'height: calc(35vh - 4.5rem); min-height: 8rem;'])
@elseif ($adresse !== null)
    <iframe name="dokumentvorschau" src="{{ $adresse }}" title="Vorschau"
            style="width: 100%; height: calc(100vh - 13rem); min-height: 20rem; border: 1px solid rgb(0 0 0 / .1); border-radius: .5rem; background: #fff;"></iframe>
@elseif ($auszuege !== [])
    @include('filament.teile.kontoauszug-umsaetze', ['auszuege' => $auszuege, 'hoehe' => 'height: calc(100vh - 13rem); min-height: 20rem;'])
@elseif (($rechnung ?? null) !== null)
    @include('filament.teile.erechnung-ansicht', ['rechnung' => $rechnung, 'hoehe' => 'height: calc(100vh - 13rem); min-height: 20rem;'])
@else
    <div style="height: calc(100vh - 13rem); min-height: 20rem; display: flex; align-items: center; justify-content: center; text-align: center;
                border: 1px dashed rgb(0 0 0 / .2); border-radius: .5rem; padding: 1rem; font-size: .875rem; opacity: .8;">
        {{ $hinweis }}
    </div>
@endif
