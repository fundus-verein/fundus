[Handbuch](README.md) › 12. Mitgliederportal & Formulare

# 12. Mitgliederportal & Formulare

Neben der Verwaltung hat Fundus zwei Teile für Menschen außerhalb des Vorstands: das **Mitgliederportal**, in dem Mitglieder ihre eigenen Daten sehen und ändern, und die **öffentlichen Formulare** für Mitgliedsantrag, Förderantrag, Kontakt, Spende und die Anmeldung zu Veranstaltungen. Beide sind schlicht gehalten, laden nichts von fremden Servern und lassen sich in der Einrichtung einzeln ein- und ausschalten. Die Formulare öffnen erst, wenn Impressum und Datenschutzhinweise eingetragen sind.

## Mitgliederportal

Unten auf jeder Seite des Portals und der öffentlichen Formulare stehen **Impressum** und **Datenschutzhinweise** des Vereins. Die Texte pflegt man unter Post & Dokumente › Einstellungen › Vorlagen (Rechtliches). E-Mail-Adressen darin schreibt Fundus nicht als Klartext in die Seite, damit Adress-Sammler sie nicht finden: Besucher sehen und klicken sie ganz normal, ohne JavaScript erscheint „name [at] verein [punkt] de“. Beide Seiten erscheinen nicht in Suchmaschinen. Hat das Portal eine eigene Adresse (`PORTAL_URL`), stehen Impressum, Datenschutzhinweise und Satzung zusätzlich unter `/portal/impressum`, `/portal/datenschutz` und `/portal/satzung`; die Fußzeile im Portal und der Fuß der Mails verlinken dann diese Fassung, damit niemand auf der Adresse der Verwaltung landet.

Das Portal liegt unter `/portal`. Ab Werk gibt es zwei gleichwertige Wege hinein (welche angeboten werden, steht unter [Welche Funktionen das Portal anbietet](#welche-funktionen-das-portal-anbietet)):

- **Mit Kennwort anmelden**: Wer sich einmal registriert hat, meldet sich mit E-Mail-Adresse und Kennwort an.
- **Anmeldelink per E-Mail**: Fundus schickt einen Link, der 15 Minuten gilt und einmal funktioniert. Dafür muss man sich nicht registrieren; es genügt die E-Mail-Adresse, die beim Verein hinterlegt ist. Bei der ersten Anmeldung legt Fundus im Hintergrund einen Zugang an. Das geht auch, wenn man das Kennwort vergessen hat.

**Jetzt registrieren**: Mitglieder geben die E-Mail-Adresse ein, die beim Verein hinterlegt ist, und bekommen einen Link zum Festlegen des Kennworts. Wer schon einen Zugang hat, legt sein Kennwort auf der Übersicht unter **Kennwort** fest: Fundus schickt dafür einen Link, der 60 Minuten gilt. Ein neues Kennwort meldet alle anderen Geräte ab, und das Mitglied bekommt darüber eine E-Mail. Wer eine Aufgabe in der Verwaltung hat, setzt das Kennwort dort. Anmelde-, Kennwort- und Bestätigungslinks verschickt Fundus mit Vorrang, meist innerhalb weniger Sekunden, auch wenn gerade eine große Aussendung läuft. Eine Mitgliedsnummer braucht man dafür nicht. Hat jemand schon einen Zugang und gibt bei der Registrierung eine andere eigene Adresse ein, geht der Link trotzdem nur an die Adresse, mit der sich die Person im Portal anmeldet. Nutzen mehrere Personen dieselbe Adresse, etwa eine Familie, braucht jede Person für das Portal eine eigene.

<img src="bilder/portal-anmeldung.png" alt="Anmeldeseite des Mitgliederportals">

Wer die Anmeldeseite öffnet, während im selben Browser noch jemand im Portal angemeldet ist, wird zur Sicherheit abgemeldet; die Seite sagt das oben. So landet am gemeinsam genutzten Gerät, etwa einem Familien-Tablet, niemand in den Daten der Person davor. Eine Anmeldung in der Verwaltung im selben Browser bleibt bestehen.

### Übersicht

Nach der Anmeldung sieht das Mitglied seine Bereiche, aber nur die, die der Verein eingeschaltet hat. Unten unter **Kennwort** steht, dass man kein Kennwort braucht und sich jederzeit auch per Anmeldelink anmelden kann; jeder Link gilt 15 Minuten und nur einmal. Unter **Meine Angaben** pflegt es freie Merkmale selbst, die der Verein für das Portal freigegeben hat, etwa „Hilft bei Festen“.

<img src="bilder/portal-start.png" alt="Startseite des Mitgliederportals">

### Meine Kontaktdaten

Anschrift, E-Mail-Adresse und Bankverbindung ändern, jeweils mit „gilt ab“. Eine neue E-Mail-Adresse gilt erst, wenn das Mitglied sie über einen Link bestätigt hat; die bisherige Adresse erfährt davon. Eine neue Bankverbindung prüft die Kasse, bevor sie für die Lastschrift gilt.

<img src="bilder/portal-kontaktdaten.png" alt="Meine Kontaktdaten im Portal">

**Anschrift suchen**: Ist die [Adressprüfung](mitglieder.md#adressabgleich) eingeschaltet, steht über der Anschrift ein Suchfeld wie in der Verwaltung. Ab drei Zeichen erscheinen passende Anschriften aus dem Adressverzeichnis des Vereins (© OpenStreetMap-Mitwirkende); ein Klick oder Enter füllt Straße, Postleitzahl, Ort und, wenn die Karte sie kennt, die Hausnummer aus. Pfeiltasten wählen in der Liste, Escape schließt sie. Gespeichert wird erst mit **Anschrift speichern**; alles lässt sich auch ohne Vorschlag eintippen. Ohne eingeschaltete Adressprüfung, ohne geladenes Adressverzeichnis oder ohne JavaScript im Browser fehlt das Suchfeld, und die Seite funktioniert wie zuvor. Weicht eine gespeicherte Anschrift vom Adressverzeichnis ab, fragt das Portal danach wie bisher, was gelten soll.

<img src="bilder/portal-adresssuche.png" alt="Suchfeld Anschrift suchen mit Vorschlägen im Portal">

### Meine Mitgliedschaft

Hier stehen Mitgliedsnummer und Eintritt, dazu die Mitgliedsbescheinigung als PDF. Man ändert die Höhe des Beitrags (gilt ab dem nächsten Beitragszeitraum, mindestens Mindestbeitrag; die Seite nennt den Betrag von heute und eine schon vorgemerkte Änderung), erteilt oder widerruft Einwilligungen, beantragt einen neuen Namen (die Verwaltung prüft ihn unter „Namensänderungen prüfen“ auf der Startseite), lädt die eigenen Daten als ZIP mit PDF, CSV und JSON herunter und kündigt. Die Kündigung im Portal ist ab Werk ausgeschaltet; der Verein schaltet sie bei Bedarf ein. Vor dem Kündigen steht der letzte Tag der Mitgliedschaft laut Satzung; Beitrag und Mandat enden mit. Einwilligungen in Werbung und Vereinsinformation gelten erst, wenn der Link aus der Bestätigungsmail geöffnet und der Knopf gedrückt ist.

<img src="bilder/portal-mitgliedschaft.png" alt="Meine Mitgliedschaft im Portal">

### Meine Beiträge

Die Beitragsvereinbarung (Betrag, Rhythmus, Zahlweise) und die Beiträge mit Fälligkeit, offenem Betrag und Stand. Stimmt etwas nicht, meldet sich das Mitglied beim Verein.

- **Wer per Lastschrift zahlt**, liest „wird per Lastschrift eingezogen“, mit dem Termin, sobald der Lastschriftlauf freigegeben ist. „Überfällig“ steht dort nicht, auch wenn der Verein spät einzieht. Fehlt ein gültiges Mandat (etwa nach einer Rücklastschrift), steht der Beitrag als offen da, mit der Bitte, sich zu melden.
- **Noch zu zahlen** zählt nur, was das Mitglied selbst überweisen muss.
- **Nach einer Kündigung** verschwindet der Beitrag für die Zeit nach dem Austritt, auch wenn er schon berechnet war. Die Kasse nimmt ihn unter **Beiträge & Lastschrift › Beitrag geändert** zurück.

<img src="bilder/portal-beitraege.png" alt="Meine Beiträge im Portal">

### Meine Auslagen

Hier reicht man Auslagen ein: je Auslage Datum, Zweck, Betrag und ein Foto oder PDF des Belegs (je Beleg höchstens 10 MB, alle zusammen höchstens 25 MB); bei einer Fahrt genügen die Kilometer. Man wählt Erstattung oder Verzicht. Für die Erstattung bietet die Seite die schon erfassten Konten an (gekürzt, etwa „DE89 … 3000“); für ein anderes Konto gibt man die IBAN ein. Der Verein legt sie als Bankverbindung an, damit sie beim nächsten Mal zur Auswahl steht. Für Lastschriften gilt sie damit nicht; dafür gibt es weiter das Lastschriftmandat unter „Meine Kontaktdaten“. Darunter steht der Stand der bisherigen Anträge, bei einer Ablehnung mit Grund. Ab Werk ist die Seite aus: Sie erscheint, wenn der Verein sowohl die „Auslagenerstattung“ als auch „Auslagen einreichen“ im Portal einschaltet.

### Mitgliederversammlung

Ist eine Versammlung eingeladen, stehen hier Einladung und Tagesordnung, und das Mitglied kann sich an- und wieder abmelden. Die Anmeldung erscheint in der [Teilnehmerliste](versammlungen.md#teilnehmerliste).

Ist „Anträge stellen“ eingeschaltet (ab Werk aus), stellen Stimmberechtigte hier auch Anträge zu einer geplanten oder eingeladenen Versammlung. Die Seite nennt die Frist und unter **Meine Anträge** den Stand.

<img src="bilder/portal-versammlung.png" alt="Mitgliederversammlung im Portal">

### Dateien des Vereins

Hat der Verein PDF-Dateien veröffentlicht ([Portal-Dateien](post-und-dokumente.md#portal-dateien)), stehen sie hier zum Herunterladen. Ohne Dateien fehlt der Bereich.

<img src="bilder/portal-dateien.png" alt="Dateien des Vereins im Portal">

### Spenden und Bestätigungen

Das Mitglied sieht seine Spenden und Zuwendungsbestätigungen. Elektronische lädt es als PDF herunter, Papierbestätigungen kommen per Post.

<img src="bilder/portal-spenden.png" alt="Spenden und Bestätigungen im Portal">

### Veranstaltungen und Helferdienste

Die Seite zeigt die kommenden Veranstaltungen, zu deren Zielgruppe die Person gehört. Sie meldet sich mit der Zahl der Personen an und wieder ab, sieht die freien Plätze und übernimmt freie Helferdienste. Ein voll besetzter Dienst lässt sich nicht mehr übernehmen.

Unter **Kalender abonnieren** erzeugt sie einen geheimen Link für Handy oder Outlook. Der Kalender zeigt die Veranstaltungen ihrer Zielgruppe, ihre Helferdienste und, für Mitglieder, Versammlungen, zu denen eingeladen ist. Ein neuer Link macht den alten ungültig.

<img src="bilder/portal-veranstaltungen.png" alt="Veranstaltungen und Helferdienste im Portal">

### Welche Funktionen das Portal anbietet

Nicht jeder Verein möchte alles freischalten. Unter **Verwaltung › Einrichtung › Mitglieder & Portal** steht die Gruppe **Portal: was Mitglieder selbst tun können**. Jede Funktion hat dort einen eigenen Schalter mit „gilt ab“. Eine ausgeschaltete Funktion verschwindet aus dem Portal: Kachel, Abschnitt und Knopf fehlen, und ihre Adresse zeigt „nicht gefunden“. Was schon erfasst ist, bleibt erhalten.

| Schalter | Ab Werk |
|---|---|
| Anmeldung im Portal: Kennwort und Anmeldelink, nur Anmeldelink oder nur Kennwort | beides |
| Meine Beiträge; Beitragshöhe ändern; Namensänderung beantragen; Einwilligungen verwalten; Mitgliedsbescheinigung; eigene Daten herunterladen | an |
| Anschrift, E-Mail-Adresse und Bankverbindung ändern (je ein Schalter; „Meine Kontaktdaten“ fehlt erst, wenn alle drei aus sind) | an |
| Spenden und Zuwendungsbestätigungen; Dateien des Vereins | an |
| Veranstaltungen: Anmeldung; Helferdienste übernehmen (beide nur, wenn auch Veranstaltungen eingeschaltet sind) | an |
| Mitgliederversammlung: Einladung und Anmeldung | an |
| Kündigung einreichen; Auslagen einreichen; Mitgliederversammlung: Anträge stellen | **aus** |

Bei **nur Anmeldelink** gibt es keine Registrierung und kein Kennwort. Bei **nur Kennwort** fehlt der Anmeldelink; wer sein Kennwort vergessen hat, fordert unter „Link zum Kennwort anfordern“ einen Link zum Neusetzen an. Satzung und Ordnungen unter „Meine Mitgliedschaft“ sind immer sichtbar. Das Kalender-Abo hat seinen eigenen Schalter unter Funktionen an/aus.

<img src="bilder/verwaltung-einrichtung-portal.png" alt="Einrichtung: Schalter der Portalfunktionen">

## Öffentliche Formulare

Gegen Spam prüft Fundus ohne fremde Dienste, ob ein Mensch das Formular ausfüllt. Wer es ungewöhnlich schnell abschickt oder es über Stunden offen hatte, sieht „Bitte noch einmal absenden“; die Eingaben bleiben stehen. Nur Kontoinhaber, IBAN und BIC sind nach jeder Meldung neu einzutragen, weil Fundus sie nicht zwischenspeichert.

### Mitgliedsantrag

Unter `/formulare/mitgliedsantrag` kann jede Person den Beitritt beantragen, mit Beitrag, Zahlweise und auf Wunsch SEPA-Mandat. Zur Wahl stehen die Mitgliedsarten, bei denen **Im öffentlichen Antrag wählbar** eingeschaltet ist ([Mitgliedsarten](mitglieder.md#mitgliedsarten)); vorgewählt ist keine. Gibt es nur eine, fragt das Formular nicht danach. Nach dem Absenden bestätigt sie ihre E-Mail-Adresse über einen Link. Danach bekommt sie eine kurze Eingangsbestätigung per E-Mail („Ihr Mitgliedsantrag ist eingegangen“); abschalten lässt sie sich unter [Automatische Nachrichten](post-und-dokumente.md#automatische-nachrichten). Erst nach dem Link erscheint der Antrag in der Verwaltung unter **Post & Dokumente › Eingang › Formulare** und wird von dort als Aufnahmeantrag übernommen (siehe [Mitglieder](mitglieder.md#neues-mitglied-aufnehmen)). Beim Übernehmen legt Fundus den Aufnahmeantrag an und öffnet die Person. Den Beitrag vereinbart man dort unter „Beitrag & Bank“; Höhe und Zahlweise aus dem Antrag sind vorbelegt. Ein Lastschriftmandat aus dem Antrag wird gleich mit angelegt, oder es wartet bei der Kasse unter [Kontoänderungen](beitraege-und-lastschrift.md); das Dokument dazu hängt in jedem Fall an der Person.

<img src="bilder/portal-mitgliedsantrag.png" alt="Öffentliches Formular für den Mitgliedsantrag">

### Förderantrag

Nach der Übernahme bekommt die antragstellende Person einen persönlichen Link zu ihrem Antrag. Dort sieht sie den Stand ohne interne Zwischenstände, reicht Unterlagen nach und liest die Förderrichtlinie in der Fassung, nach der entschieden wird. In der Antragsakte schickt **Weitere › Zugang an Antragsteller schicken** den Link erneut.

Unter `/formulare/foerderantrag` stellen Schule, Lehrkräfte, Elterninitiativen und andere einen Förderantrag, auch ohne Mitglied zu sein. Ein Entwurf lässt sich speichern und über einen Link später fortsetzen. Nach der Bestätigung der E-Mail-Adresse wird daraus eine [Antragsakte](antraege.md#antragsakte). Rückfragen des Vorstands beantwortet die antragstellende Person über einen persönlichen Link, ohne Konto.

<img src="bilder/antraege-formular.png" alt="Öffentliches Formular für den Förderantrag">

### Kontakt, Spende und Anmeldung zu Veranstaltungen

Drei kurze Formulare, jedes mit eigenem Vereinsparameter und derselben Bestätigung der E-Mail-Adresse. Sie erscheinen unter **Post & Dokumente › Eingang › Formulare**.

<img src="bilder/portal-spendenformular.png" alt="Öffentliches Spendenformular">

| Formular | Adresse | Wer bearbeitet | Was passiert |
|---|---|---|---|
| Kontakt | `/formulare/kontakt` | Rollen mit „Dokumente bearbeiten“ | per E-Mail antworten, dann **Erledigt**; die Angaben bleiben als Dokument |
| Spende | `/formulare/spende` | Rollen mit „Kassenbuch buchen“ | nach der Bestätigung zeigt die Seite Vereinskonto und GiroCode; **Übernehmen** legt die Person an oder verknüpft sie. Gebucht wird erst der Zahlungseingang |
| Anmeldung | `/formulare/veranstaltung/<Nummer>`, verlinkt in der Anmeldeliste | Rollen mit „Veranstaltungen planen“ | **Übernehmen** meldet an, siehe [Anmeldungen](vereinsleben.md#anmeldungen) |

### Post lieber per E-Mail? Beitrag lieber per Lastschrift?

Jeder gedruckte Brief an eine Person, die nicht schon per E-Mail Post bekommt, trägt unten rechts einen QR-Code mit persönlichem Code (siehe [QR-Codes](post-und-dokumente.md#qr-codes-auf-briefen)). Der QR-Code öffnet über den Kurzweg `/p/CODE` die Seite `/portal/email-statt-brief` mit eingetragenem Code; wer die gedruckte Kurzadresse (`https://…/p`) abtippt, gibt den Code dort selbst ein (Groß- und Kleinschreibung, Leerzeichen und Bindestrich sind egal). Zu einem gültigen Code zeigt die Seite nur Initialen und Ort („L. P. in Mannheim“), damit die Person sieht, dass es ihr Code ist.

Die Seite zeigt nur, was für die Person passt: **Post per E-Mail**, wenn sie noch Briefe bekommt, und **Beitrag per Lastschrift**, wenn sie ihren Beitrag selbst zahlt und kein Antrag läuft. Ist beides erledigt, sagt die Seite das.

Beim Lastschriftmandat liest die Person den Mandatstext, setzt das Häkchen und gibt die IBAN an. Das Mandat liegt dann unter **Beiträge & Lastschrift › Kontoänderungen**; die Verwaltung prüft es immer, auch wenn sie bei Anträgen aus dem Portal darauf verzichtet, denn der Code beweist nur, dass jemand den Brief hat. **Übernehmen** legt Bankverbindung und Mandat an und stellt die selbst gezahlten Beiträge auf Lastschrift um.

Für die E-Mail gibt die Person ihre Adresse an und setzt das Häkchen. Sie bekommt einen Link an genau diese Adresse (24 Stunden gültig); erst mit dem Knopf auf der Seite hinter dem Link gilt die Umstellung, und zwar sofort:

- Die Adresse steht bestätigt an der Person, ab heute.
- Die allgemeine Kommunikationsvorgabe (Partneransicht › Kommunikation) ist ab heute „E-Mail“ an diese Adresse. Briefe kommen nur noch, wenn ein Zweck einen Brief verlangt.
- Die Person bekommt eine Bestätigung, auch an alle bisherigen E-Mail-Adressen und die Adresse ihres Portalzugangs; so fällt auf, wenn jemand anderes den Brief benutzt hat. Die Verwaltung bekommt eine Änderungsmeldung an die Adresse aus dem Vereinsparameter „Meldung über Änderungen im Portal an“.
- Im Änderungsprotokoll steht der Vorgang mit der Quelle „Formular“, weil die Seite ohne Anmeldung erreichbar ist.

Ist im selben Browser noch jemand im Portal angemeldet und gehört der Code nicht zu dieser Person (oder fehlt er oder gilt er nicht), meldet die Seite das Portal zur Sicherheit ab und sagt das oben. Wer den eigenen Brief scannt, bleibt angemeldet.

Wer dieselbe Seite in kurzer Zeit sehr oft abschickt, etwa mehr als fünfmal in einer Minute einen Anmeldelink anfordert, sieht **Zu viele Versuche** mit der Wartezeit. Gezählt wird je Seite und, wenn jemand angemeldet ist, je Zugang; mehrere Mitglieder am selben Internetanschluss bremsen sich dann nicht gegenseitig aus. Auch für unbekannte Adressen und fehlende Rechte gibt es verständliche Seiten auf Deutsch mit dem Vereinslogo.

Ist ein Link aus einer E-Mail des Portals oder der Formulare abgelaufen oder beim Kopieren abgeschnitten, zeigt Fundus statt einer technischen Fehlermeldung die Seite **Dieser Link ist abgelaufen** mit einem Knopf, um einen neuen anzufordern (etwa „Neuen Anmeldelink anfordern“).

<img src="bilder/portal-link-abgelaufen.png" alt="Seite Dieser Link ist abgelaufen im Portal">

Jeder Code gilt nur einmal und nur für die eingestellte Zeit (Vorgabe 12 Monate). Danach meldet die Seite, dass sie den Code nicht kennt; der nächste Brief bringt einen neuen. Die Seite gibt es nur, wenn das Mitgliederportal eingeschaltet ist.

<img src="bilder/portal-email-statt-brief.png" alt="Seite hinter dem QR-Code mit E-Mail und Lastschriftmandat">

---

[← 11. Einrichtung & Verwaltung](einrichtung-und-verwaltung.md) · [Weiter: 13. Berichte →](berichte.md)
