## 20. Abgrenzung (was das System nicht tut)

> **Kurzfassung** (zum Einlesen; verbindlich ist der Text darunter)
> - Was Fundus bewusst nicht tut: keine doppelte Buchführung, keine Umsatzsteuer-Voranmeldung, keine Zahlungsaufträge an die Bank (Umsatzabruf wahlweise, 10.7), kein CMS, kein Chat, keine Online-Abstimmung für die MV, kein Inkasso, kein DATEV-Export, keine Zahlungsdienste, kein eigener Mailserver, kein frei modellierbares Workflow-System, keine Abschreibungen.
> - Zweite Liste: was bewusst nicht aus der Altsoftware FIRMA&VEREIN übernommen wird (zum Beispiel Massenaktion auf die Anzeige, Löschen von Buchungen, Wiedervergabe von Nummern, Prüfläufe, die Daten selbst ändern).

Bewusste Grenzen, damit das Projekt beherrschbar bleibt. Die Liste ist mit dem Funktionsumfang gängiger Vereinssoftware abgeglichen ([abgleich-vereinssoftware.md](../abgleich-vereinssoftware.md)).

- **Keine doppelte Buchführung und keine Bilanz.** Das Kassenbuch (Kapitel 10) ist eine Einnahmen-Ausgaben-Aufzeichnung mit Belegen und Sphären. Die Steuererklärung erstellt der Verein selbst auf Basis der Jahresberichte (10.14).
- **Keine Umsatzsteuer-Voranmeldung.** Rechnungen unterstützen Kleinunternehmer und Regelbesteuerung (7.9); stellt sich heraus, dass der Verein regelbesteuert ist, liefert das System die Summen je Steuersatz, die Anmeldung selbst erfolgt außerhalb.
- **Keine Zahlungsaufträge an die Bank.** Fundus erzeugt Lastschrift- und Überweisungsdateien; ein Mensch reicht sie im Online-Banking ein. Kontoumsätze ruft Fundus auf Wunsch selbst ab (Bankabruf über einen eigenen Container, seit 8.12.2026, 10.7). Ohne ihn werden Kontoauszüge als Datei hochgeladen (Vorgabe CAMT.053, 5.12).
- **Keine Vereinshomepage / kein CMS.** Öffentliche Formulare können verlinkt oder eingebettet werden.
- **Kein Chat / Messenger-Ersatz und keine eigene Vereins-App.** Die Weboberfläche ist am Smartphone nutzbar (19). Dass sich die Verwaltung als Web-App installieren lässt (19), ändert daran nichts: Es ist dieselbe Weboberfläche in einem eigenen Fenster, ohne Offline-Betrieb und ohne eigene Datenhaltung auf dem Gerät.
- **Keine eigene Online-Abstimmung für Mitgliederversammlungen.** Bei hybriden oder virtuellen Versammlungen stimmen Online-Teilnehmer über ein externes Werkzeug ab; Fundus erfasst Teilnahme und Ergebnis (14.1).
- **Keine Veranstaltungsverwaltung über Anmeldung und Helferplanung hinaus** (14.2): keine Preise, Tickets, Kurse, Platz- oder Raumbuchung, kein Check-in.
- **Keine Arbeitsstunden- oder Pflichtstundenverwaltung, keine Abteilungen/Sparten, keine Verbandsmeldungen** (typisch für Sportvereine).
- **Kein Inkasso** und keine Anbindung an Inkassodienste.
- **Kein DATEV-Export** (keine Steuerberatung beauftragt); im Modell offengehalten (10.14).
- **Keine Zahlungsdienste wie PayPal** und keine Spendenplattformen; im Modell offengehalten (9.1).
- **Kein Mitgliedsausweis**; die Mitgliedsbescheinigung im Portal genügt.
- **Kein eigener Mailserver, kein SMS-Versand, keine Anbindung an Newsletter-Dienste**; Empfängerlisten können exportiert werden (18.3). Vorhandene Postfächer werden angebunden (11.6).
- **Kein frei modellierbares Workflow-System.** Dokumente werden beim Einordnen je Klasse weiterverarbeitet (11.8).
- **Keine Zwei-Wege-Abgleichung mit der externen Ablage.** Sie ist ein Spiegel; führend bleibt das System (18.5).
- **Keine Abschreibungen** auf Inventar (keine Bilanz).

**Bewusst nicht aus der Altsoftware übernommen** (FIRMA&VEREIN, Auswertung in [inspiration-fuvwin.md](../inspiration-fuvwin.md)):

- **Keine Massenaktion auf „das, was gerade angezeigt wird“.** Die Auswahl wird ausdrücklich gespeichert und in Klartext gezeigt (6.4, I69).
- **Kein „Alle Buchungen löschen“** und kein Löschen von Personen mit Geschichte. Korrekturen laufen über Storno (10.8), Personen werden nach Frist anonymisiert (17.4).
- **Keine Standardkonten ohne Kennwort** und keine starre Dreiteilung der Benutzer; Rollen und 2FA nach 4.2 und 17.5.
- **Keine Wiedervergabe frei gewordener Nummern** (I14).
- **Kein versteckter Schalter „Ausgetretene ausblenden“**, der Suchergebnisse still verändert; stattdessen der sichtbare Stichtag.
- **Keine Prüfläufe, die Daten selbst ändern** (BIC korrigieren, Mandate „automatisch erzeugen“, Zahlweise umstellen). Ein Mandat ohne Unterschrift oder Online-Nachweis ist keins. Prüflisten schlagen vor, ein Mensch ändert mit Kontext (7.4).
- **Kein stilles Abschneiden** von Verwendungszwecken und kein stilles Weglassen leerer Platzhalter (I67).
- **Kein Protokoll mit den Namen anonymisierter Personen** (17.4 Nr. 4).
- **Keine Anschrift als freie Textzeilen** und **keine Versandsteuerung über Zahlencodes**; Anschriften sind strukturiert (5.4.1, 18.7), Versand läuft über Gruppen und Kommunikationsvorgaben (6.4, 11.4).
- **Kein Aus- und Einchecken von Dokumenten** und keine Kopie gelöschter Dokumente in persönliche Ordner (11.7).
- **Keine Abhängigkeit von Fremdprogrammen** für Statistik oder Vorlagen; Berichte und Vorlagen pflegt der Verein in Fundus (11.3, 16).

---

