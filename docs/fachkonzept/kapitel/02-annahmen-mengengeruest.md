## 2. Annahmen und Mengengerüst

> **Kurzfassung** (zum Einlesen; verbindlich ist der Text darunter)
> - Mengengerüst: rund 1.000 Mitglieder, je 50 bis 100 Ein- und Austritte und 300 bis 500 Stammdatenänderungen im Jahr, etwa 95 % E-Mail, etwa 85 % Lastschriftzahler, ein Hauptlauf im Jahr plus Nachläufe.
> - Kassenbuch mit 400 bis 800 Kontoumsätzen im Jahr, 200 bis 400 Spender, 20 bis 60 Förderanträge, 1.500 bis 3.000 eingehende Dokumente, Vorstand 5 bis 9 Personen, 10 bis 15 Verwaltungsnutzer.
> - Annahmen zum Beispielverein (Startwerte, keine festen Eigenschaften): gemeinnützig mit Zuwendungsbestätigungen, Girokonto, Kündigungsgeld und Barkasse, keine Steuerberatung, 2FA Pflicht für Verwaltungskonten, Betrieb durch den Kassenwart (17.6).

### 2.1 Mengengerüst
Ausgangswert vom Verein: **ca. 1.000 Mitglieder.** Die übrigen Zahlen sind daraus abgeleitet **[A]** und dienen dazu, Abläufe realistisch zu planen.

| Größe | Annahme | Fachliche Folge |
|---|---|---|
| Aktive Mitglieder | ~1.000 | Listen müssen filter- und suchbar sein; Massenaktionen (Lastschrift, Rundmail) sind Standard. |
| Neueintritte / Austritte pro Jahr | je ~50–100 | Ein- und Austritt brauchen einen geführten Ablauf, nicht nur ein Formular. |
| Stammdatenänderungen pro Jahr | ~300–500 (Adresse, Bankverbindung, Name) | Die Gültigkeitszeit zahlt sich hier aus: viele Änderungen mit Rückwirkung. |
| Kommunikationskanal | ~95 % E-Mail, wenige Briefe **[A]** (einige Rechnungen, wenige MV-Einladungen) | Brief ist Ausnahme, muss aber sauber gesteuert und nachweisbar sein (11.4, 11.5). |
| Kassenbuch | ~400–800 Kontoumsätze / Jahr auf Girokonto, Kündigungsgeld, Barkasse **[A]** | Lastschriftläufe als Sammelbuchung; Belegpflicht für jede Buchung (10.6). |
| Anteil Lastschriftzahler | ~85 % (~850) **[A]** | Ein Lastschriftlauf hat mehrere hundert Positionen; Rücklastschriften (typisch 1–3 %) sind ein Regelprozess, keine Ausnahme. |
| Lastschriftläufe | 1 Hauptlauf pro Jahr + einige Nachläufe **[A]** | Abhängig von Beitragsrhythmus (jährlich/halbjährlich/quartalsweise wählbar). |
| Spender (auch Nichtmitglieder) | ~200–400 / Jahr **[A]** | Spender sind eigene Personen ohne Mitgliedschaft. |
| Förderanträge | ~20–60 / Jahr **[A]** | Überschaubar, aber jeder Antrag hat einen eigenen Verlauf mit Rückfragen. |
| Eingehende Dokumente (Post, E-Mail, Belege) | ~1.500–3.000 / Jahr **[A]** | Ein gemeinsamer Posteingang mit Klassifizierung lohnt sich; Vorschläge sparen spürbar Arbeit (11.6 bis 11.9). |
| Vorstand | 5–9 Personen **[A]** | Abstimmungen müssen ohne Präsenzsitzung möglich sein. |
| Aktive Systemnutzer (Verwaltung) | ~10–15 **[A]** | Vorstand, Kassenwart, Schriftführung, Kassenprüfer. |

### 2.2 Weitere Annahmen
Die folgenden Punkte beschreiben den ersten Verein, für den das System gebaut wird (**Beispielverein**). Sie sind seine Startwerte und keine festen Eigenschaften des Systems (5.12).

- **[A]** Der Verein ist gemeinnützig und stellt Zuwendungsbestätigungen aus.
- **[A]** Mitgliedsbeiträge werden überwiegend per SEPA-Basislastschrift eingezogen; Überweiser gibt es auch.
- **[A]** Mitglieder können natürliche und juristische Personen (Firmen, andere Vereine) sein. Eine Familienmitgliedschaft ist beschrieben, aber nicht gebaut (6.6); eine Familie lässt sich als Partner führen (5.4.1).
- Der Verein führt Girokonto, Kündigungsgeldkonto (90 Tage) und Barkasse. Eine Steuerberatung ist nicht beauftragt; das System liefert die Jahresberichte für Finanzamt und Kassenprüfung selbst (10.14).
- Login: Zwei-Faktor-Anmeldung wird allen angeboten; Pflicht ist sie für alle Verwaltungskonten (17.5, seit v0.13).
- Eine Datenschutzordnung und ein Verzeichnis von Verarbeitungstätigkeiten sind vorhanden (17.2).
- Die Installation betreibt der Kassenwart im Auftrag des Vorstands (17.6).

---

