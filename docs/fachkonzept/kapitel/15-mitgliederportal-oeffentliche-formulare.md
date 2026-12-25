## 15. Mitgliederportal und öffentliche Formulare

> **Kurzfassung** (zum Einlesen; verbindlich ist der Text darunter)
> - 15.1 öffentliche Seiten ohne Login: Mitgliedsantrag mit Beitragswahl und Online-Mandat, Förderantrag, Spenden- und Kontaktformular, Veranstaltungsanmeldung, „Post lieber per E-Mail?“ mit dem Code vom Brief, alle mit E-Mail-Bestätigung; dazu eine Schnittstelle mit Sicherheitstoken für bewilligte Förderanträge.
> - 15.2 Mitgliederportal: Zugang per Kennwort oder Anmeldelink, auch ohne Registrierung; Stammdaten ändern („Ab wann gilt das?“), Name und Bankverbindung nur als Änderungsantrag, Mitgliedskonto, Beitragshöhe, Bestätigungen, Einwilligungen, Kündigung, persönlicher Datenexport, Auslagen, Helferdienste. Jede Portalfunktion und der Anmeldeweg sind als Vereinsparameter einzeln schaltbar.
> - 15.3: Das Antragstellerportal ist getrennt; ein Antragsteller sieht nur eigene Anträge.
> - 15.4 Grundsätze: Impressum und Datenschutzhinweise je Verein, nur notwendige Cookies, keine Verfolgung in Mails, Spamschutz ohne Drittdienst, keine Fremdressourcen, keine Vorbelegung von Einwilligungen, vollständiges SEPA-Mandat, WCAG 2.1 AA; Pflichtseiten auch unter `/portal/…`, eigene Seite für abgelaufene Links; Zugriffsgrenzen je Zweck und deutsche Fehlerseiten.

### 15.1 Öffentliche Seiten (ohne Login)
- Mitgliedsantrag (inkl. Wahl der Beitragshöhe ab Mindestbeitrag und SEPA-Mandat online). Zur Wahl stehen nur die Mitgliedsarten, die der Verein dafür freigegeben hat (6.1); vorgewählt ist keine, und bei nur einer Art fragt das Formular nicht. Nach der Übernahme öffnet sich die Person; der gewünschte Beitrag ist beim Vereinbaren vorbelegt. Ein Mandat aus dem Antrag wartet auf die Kasse, wenn die übernehmende Person keine Bankdaten ändern darf (8.2).
- Förderantrag
- Spendenformular
- Kontaktformular; die Verwaltung beantwortet Anfragen direkt aus Fundus über den Ausgang, ohne Partner anzulegen. Die Antwort ist eine Nachricht ohne Partner und lässt sich vor der Freigabe bearbeiten (11.6).
- Anmeldung zu öffentlichen Veranstaltungen
- „Post lieber per E-Mail?“: mit dem persönlichen Code von einem Brief eine E-Mail-Adresse angeben und nach Bestätigung per Link künftig Post per E-Mail bekommen (11.4). Erreichbar auch über den Kurzweg `/p` (mit Code `/p/CODE`), der dorthin weiterleitet. Liegt das Portal unter der Adresse der Vereinswebsite (PORTAL_URL), leitet der Reverse-Proxy nur `/portal`, `/p`, `/build` und `/favicon.svg` an Fundus weiter.

Alle mit Bestätigung der E-Mail-Adresse, Spamschutz und Datenschutzhinweis; Grundsätze und Pflichtangaben in 15.4.

**Schnittstelle für fremde Anwendungen** (2.12.2026) unter `/portal/api/v1`: ohne Sitzung, nur mit einem **Sicherheitstoken je Quelle**. Einziger Zweck ist heute, bewilligte Förderanträge einzureichen und ihren Stand zu lesen (13.3).
- Das Token entsteht in Fundus (Verwaltung › Zugang › Schnittstellen; Administrator, Vorsitz). Es ist verschlüsselt gespeichert und lässt sich wieder anzeigen und kopieren; jedes Anzeigen steht im Zugriffsprotokoll.
- Ersetzen mit Übergangszeit (Vorgabe 7 Tage), damit die Anwendung ohne Ausfall wechseln kann; Sperren mit Grund.
- Auf Wunsch nur bestimmte Absenderadressen; höchstens 30 Aufrufe je Minute.

### 15.2 Mitgliederportal (mit Login)
- Zugang (E-36): Selbstregistrierung mit Kennwort und Anmeldelink per E-Mail sind gleichberechtigt. Der Anmeldelink (15 Minuten, einmal verwendbar) geht auch ohne vorherige Registrierung, wenn die Adresse heute genau einer Person ohne Konto gehört; das Konto entsteht erst beim Einlösen. **Hat die Person schon ein Portalkonto, geht der Anmelde- oder Kennwortlink immer an die Adresse des Kontos, nie an die eingegebene**. Gesperrte Konten bekommen keinen Link, bei mehreren Personen kommt ein Hinweis ohne Namen. Die Antwort verrät nie, ob eine Adresse bekannt ist. Ein Kennwort setzt die Person über einen Link an die eigene Adresse (60 Minuten); Konten mit Verwaltungsrolle nur in der Verwaltung. Ein neues Portal-Kennwort beendet alle anderen Portalsitzungen des Kontos; einen Hinweis darauf bekommt das Mitglied, nicht die Verwaltung.
- **Abmelden an geteilten Geräten**: Wer die Anmeldeseite öffnet, während im selben Browser noch jemand im Portal angemeldet ist, wird zur Sicherheit abgemeldet, mit Hinweis auf der Seite. Die Seite hinter dem Brief-Code („Post lieber per E-Mail?“, Kurzweg `/p/CODE`) tut dasselbe, wenn der Code nicht zur angemeldeten Person gehört, fehlt oder nicht gilt; wer den eigenen Brief scannt, bleibt angemeldet. Abgemeldet wird nur das Portal; eine Anmeldung in der Verwaltung im selben Browser bleibt. Bewusst in Kauf genommen: Eine fremde Webseite kann so eine Abmeldung auslösen, aber nichts sonst.
- Eigene Stammdaten ansehen; Änderungen (Adresse, E-Mail, Telefon) direkt, eine neue E-Mail-Adresse aber erst nach Bestätigung per Link. Kommt sie im Portal oder über den Code auf einem Brief dazu, bekommen alle bisherigen zustellbaren Adressen und die Kontoadresse eine Meldung mit der neuen Adresse; Änderungen an Name und Bankverbindung als **Änderungsantrag**, der von der Verwaltung bestätigt wird **[A]**
- **Anschrift suchen**: Wie in der Verwaltung schlägt ein Suchfeld beim Tippen Anschriften aus dem Kartenauszug vor (18.7, Punkt 1). Ein gewählter Vorschlag füllt Straße, Postleitzahl, Ort und, wenn bekannt, die Hausnummer; gespeichert wird erst mit „Anschrift speichern“, die Prüfung danach bleibt. Ohne eingeschaltete Adressprüfung, ohne JavaScript oder bei Störung fehlt das Feld.
- Bei jeder Änderung fragt das Portal einfach „Ab wann gilt das?“ (Gültigkeitszeit), der Rest passiert automatisch
- Seite **„Meine Mitgliedschaft“**
- Mitgliedskonto (Forderungen, Zahlungen):
  - **Lastschriftzahler** lesen „wird per Lastschrift eingezogen“, mit Termin ab der Freigabe des Laufs, nie „überfällig“. Ohne nutzbares Mandat steht der Beitrag als offen da, mit der Bitte, sich zu melden.
  - **Nach dem Austritt:** Beiträge für die Zeit danach zeigt das Portal nicht mehr, solange nichts gezahlt ist und kein freigegebener Lauf sie einzieht.
- Beitragshöhe ändern (mindestens Mindestbeitrag, wirksam ab dem nächsten Beitragszeitraum, also dem nächsten Geschäftsjahr). „Zurzeit“ nennt den Betrag von heute und daneben eine vorgemerkte Änderung
- Spenden und Zuwendungsbestätigungen herunterladen (9.2)
- Portal-Dateien des Vereins herunterladen (nur PDF ohne Personenbezug)
- Einwilligungen verwalten (Newsletter, Foto, Veröffentlichung)
- Mitgliedsbescheinigung herunterladen
- Kündigung einreichen (mit berechnetem Wirksamkeitsdatum)
- Persönlicher Datenexport (Auskunft nach Art. 15 und Datenübertragbarkeit nach Art. 20 DSGVO) als Download (18.4)
- Auslagen einreichen, Belege fotografieren (je Beleg höchstens 10 MB, je Antrag 25 MB; 10.13)
- Helferdienste übernehmen (14.2)
- Freie Merkmale pflegen, soweit der Verein sie dafür freigegeben hat
- Anmeldung zu Versammlungen und Veranstaltungen, Anträge zur Mitgliederversammlung (14)
- Ob eine Person Zugang hat, sieht die Verwaltung in der Partneransicht und in der Mitgliederliste (6.4).

**Portalfunktionen einzeln schaltbar**. Jede Funktion des Portals ist ein Vereinsparameter mit „gilt ab“ (Gruppe „Portal: was Mitglieder selbst tun können“, 5.12). Ausgeschaltet verschwinden Kachel, Abschnitt und Knopf; die Adresse antwortet mit „nicht gefunden“. Erfasstes bleibt erhalten.

| Funktion | Vorgabe |
|---|---|
| Anmeldung: „Kennwort und Anmeldelink“, „nur Anmeldelink“, „nur Kennwort“ (eine Auswahl, damit nie beide Wege aus sind) | beides |
| Meine Beiträge; Beitragshöhe ändern; Namensänderung beantragen; Einwilligungen verwalten; Mitgliedsbescheinigung; eigene Daten herunterladen (Art. 15/20 DSGVO) | an |
| Anschrift, E-Mail-Adresse, Bankverbindung ändern (je ein Schalter) | an |
| Spenden und Zuwendungsbestätigungen; Dateien des Vereins | an |
| Veranstaltungen: Anmeldung; Helferdienste übernehmen (zusätzlich nur mit eingeschalteten Veranstaltungen) | an |
| Mitgliederversammlung: Einladung und Anmeldung | an |
| Kündigung einreichen; Auslagen einreichen (zusätzlich nur mit eingeschalteter Auslagenerstattung); Anträge zur Mitgliederversammlung | aus |

Bei „nur Kennwort“ ist die Registrierung zugleich „Kennwort vergessen“: Für ein bestehendes Konto kommt ein Link zum Neusetzen statt eines Anmeldelinks. Satzung und Ordnungen bleiben immer sichtbar; das Kalender-Abo behält seinen eigenen Schalter (14.2). QR-Codes auf Papiervorlagen (Änderungsmitteilung, Mandat, Kündigung, Auslagen) führen nur dann ins Portal, wenn die passende Funktion eingeschaltet ist.

Hinweis auf der Startseite: Ein Kennwort ist nicht nötig; man kann sich jederzeit auch per Anmeldelink anmelden, jeder Link gilt 15 Minuten und nur einmal.

**Links mit Vorrang**: Anmelde-, Kennwort- und Bestätigungsmails gehen über die Warteschlange „eilig“ (11.3) und kommen in der Regel binnen Sekunden.

**Lastschrift-Hinweis und Rücksprung**: Der Link „Hier Mandat erteilen“ aus dem Mail-Fuß (11.3) führt auf Meine Kontaktdaten › Bankverbindung. Allgemein gilt: Wer einem Link ins Portal folgt und sich erst anmelden muss, landet nach der Anmeldung auf der angeklickten Seite.

### 15.3 Antragstellerportal
Siehe 13.3 und 13.5. Bewusst getrennter Bereich: Ein Antragsteller sieht nur seine eigenen Anträge.

### 15.4 Pflichtangaben und Grundsätze der öffentlichen Oberfläche
Alles, was ohne Anmeldung erreichbar ist (Formulare, Portal-Anmeldung, Bestätigungsseiten), und alle E-Mails des Systems folgen diesen Regeln:

- **Impressum je Verein** (§ 5 DDG, § 18 MStV) und **Datenschutzhinweise je Verein** (Art. 13 und 14 DSGVO), versioniert. Beide sind Pflichtpunkte der Einrichtung (21.2, E1 und E13) und auf jeder öffentlichen Seite sowie in jeder E-Mail verlinkt.
- **E-Mail-Adressen gegen Adress-Sammler:** Im Impressum und in den Datenschutzhinweisen stehen E-Mail-Adressen nicht als Klartext im HTML. Ein eigenes Skript macht im Browser daraus einen anklickbaren mailto-Link; ohne JavaScript erscheint „name [at] verein [punkt] de“. Bewusst keine Bilder: Ein Bild braucht einen Alternativtext, den Sammler genauso lesen (Barrierefreiheit), und die Anbieterkennzeichnung verlangt eine schnelle elektronische Kontaktaufnahme (§ 5 DDG). Namen und Postanschrift bleiben Text (Pflichtangaben). Beide Seiten tragen noindex.
- **Pflichtseiten unter der Portaladresse**: Impressum, Datenschutzhinweise und Satzung gibt es auch unter `/portal/…`. Bei eingeschaltetem Portal verlinken die Fußzeile im Portal und der Fuß der Mails an Personen diese Fassung, damit die Adresse der Verwaltung nicht öffentlich auftaucht. Der Nachweis „Datenschutzhinweise per Mail erhalten“ (17.3) zählt beide Links.
- **Abgelaufene Links**: Ein abgelaufener oder veränderter Link aus einer E-Mail des Portals oder der Formulare zeigt statt einer technischen Fehlermeldung die Seite „Dieser Link ist abgelaufen“ mit einem Knopf, um einen neuen anzufordern. Die Verwaltung behält ihre Fehlerseite.
- **Nur technisch notwendige Cookies** (§ 25 Abs. 2 TDDDG), z. B. für Anmeldung und Formular-Schutz. Deshalb ist kein Einwilligungsbanner nötig.
- **Keine Öffnungs- oder Klickverfolgung** in E-Mails, keine Zählpixel, keine Analysewerkzeuge.
- **Spamschutz ohne Drittdienst** (z. B. Bestätigungslink, verstecktes Feld, Begrenzung je Absender), kein externes Captcha. Nur das unsichtbare Köderfeld verwirft eine Einsendung still. Wer zu schnell oder erst nach langer Zeit absendet, bekommt das Formular mit seinen Eingaben zurück; IBAN und Kontoinhaber sind neu einzutragen.
- **Zugriffsgrenzen je Zweck**: Anmeldung, Anmeldelink, Registrierung, jedes Formular und jede Portalaktion haben einen eigenen Zähler mit fester Grenze. Gezählt wird im angemeldeten Portal und in der Verwaltung je Konto, sonst je Absender (IPv6 je /64-Netz). Mehrere Mitglieder am selben Anschluss bremsen sich so nicht gegenseitig aus.
- **Fehlerseiten** für „kein Zugriff“ (403), „nicht gefunden“ (404) und „zu viele Versuche“ (429) sind deutsch, zeigen das Vereinslogo und einen Weg zurück; 429 nennt die Wartezeit.
- **Größe je Anfrage:** Außerhalb der Verwaltung nimmt der Webserver höchstens 30 MB je Anfrage an; darüber erscheint eine deutsche Fehlerseite.
- **Anrede:** Portal und Formulare siezen, die Verwaltung duzt (19.2).
- **Keine Fremdressourcen:** Schriften, Skripte, Bilder und Karten kommen vom eigenen Server. So werden keine IP-Adressen der Besucher an Dritte übertragen.
- **Adressvorschläge** in Formularen und Portal kommen aus dem eigenen Adressverzeichnis und werden über Fundus abgefragt, nie direkt aus dem Browser (18.7).
- **Keine Vorbelegung** von Einwilligungen oder Mandaten; jede Erklärung braucht eine aktive Auswahl.
- **SEPA-Mandat im Beitrittsformular** vollständig: Kontoinhaber, IBAN, Mandatstext, Gläubiger-ID, Hinweis auf Vorabankündigung und Erstattungsrecht. Ein Mandat entsteht nur, wenn es ausdrücklich gewählt ist. Erteilungsweg, Textfassung und Bestätigungsmail werden gespeichert, weil ein Online-Mandat ohne Unterschrift ein Risiko des Vereins bleibt (8.1).
- **Barrierefreiheit:** WCAG 2.1 Stufe AA ist Abnahmekriterium für Portal und öffentliche Formulare (19).

---

