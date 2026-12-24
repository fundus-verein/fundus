## 1. Ziel und Rahmen

> **Kurzfassung** (zum Einlesen; verbindlich ist der Text darunter)
> - Fundus ist eine Webanwendung für die ganze Verwaltungsarbeit des Fördervereins: Mitglieder, Beiträge, Lastschriften, Spenden, Kommunikation, Vorstandsarbeit und Förderanträge. Sie löst Excel-Listen, Postfächer und Papierordner ab.
> - Sechs Leitgedanken: nichts geht verloren (Kapitel 3), ehrenamtstauglich, datensparsam, Vorstand entscheidet transparent, selbstbestimmt (Daten beim Verein), einstellen statt programmieren (5.12).
> - Rahmen: selbst gehostet, Bedienung im Browser und am Smartphone, Oberfläche deutsch, eine Installation je Verein (5.11).
> - Rechtsrahmen: BGB-Vereinsrecht, AO und GoBD, EStG/EStDV, UStG, SEPA-Regelwerk, DSGVO/BDSG, TDDDG, DDG, UWG.

### 1.1 Ziel
Der Förderverein soll seine gesamte Verwaltungsarbeit in einer einzigen Webanwendung erledigen können: Mitglieder, Beiträge, Lastschriften, Spenden, Kommunikation, Vorstandsarbeit und die Bearbeitung von Förderanträgen. Heute verteilte Excel-Listen, E-Mail-Postfächer und Papierordner werden abgelöst. Die Anwendung heißt **Fundus**.

### 1.2 Leitgedanken
Diese Leitgedanken ziehen sich durch das ganze Konzept. Wenn später Detailfragen auftauchen, helfen sie bei der Entscheidung.

1. **Nichts geht verloren.** Jede Änderung an Stammdaten bleibt nachvollziehbar (siehe Kapitel 3). Es wird fachlich nie überschrieben, nur ergänzt.
2. **Ehrenamtstauglich.** Die Nutzer sind Ehrenamtliche mit wenig Zeit. Abläufe müssen ohne Schulung verständlich sein; das System führt durch Prozesse (z. B. Lastschriftlauf als Assistent).
3. **Datensparsam.** Es wird nur erfasst, was der Verein wirklich braucht, und jeder sieht nur, was er für seine Aufgabe braucht.
4. **Vorstand entscheidet transparent.** Beschlüsse sind auffindbar, begründet und mit Abstimmungsergebnis dokumentiert.
5. **Selbstbestimmt.** Die Daten bleiben beim Verein.
6. **Einstellen statt programmieren, so viel wie möglich.** Was ein Verein selbst regelt, stellt er selbst ein, mit Gültigkeitszeit („gilt ab“) und Grundlage (5.12): Beträge, Fristen, Schwellen, Rhythmen, Listen, Texte, Rollen, Rechte, Freigaben und Empfänger von Meldungen. Gesetzliche Werte kommen als Vereinsparameter mit den Updates, nie fest im Programmcode. Fest bleibt nur, was die Integrität der Daten oder eine Rechtspflicht verlangt; die Liste dazu steht mit Begründung in 5.12. So bleiben geänderte Regeln nachvollziehbar, und die Anwendung taugt auch für andere Fördervereine.

### 1.3 Rahmenbedingungen
- Die Anwendung wird **selbst gehostet** (z. B. auf einem eigenen Server als Container-Anwendung). Daraus folgt fachlich: Der Verein ist selbst für Betrieb, Datensicherung und Updates verantwortlich (siehe Kapitel 19).
- Bedienung über den Webbrowser, auch auf dem Smartphone (Vorstandsabstimmungen unterwegs, Mitgliederportal).
- Sprache der Oberfläche: Deutsch.
- **Eine Installation je Verein** (seit v0.12, 5.11): Fundus führt in einer Installation genau einen Verein. Andere Vereine betreiben eine eigene Installation aus demselben Paket. Alles Vereinsspezifische ist Einstellung (5.12), damit auch andere Fördervereine die Anwendung ohne Programmänderung nutzen können.
- Rechtlicher Rahmen: deutsches Vereinsrecht (BGB §§ 21 ff.), Abgabenordnung (Gemeinnützigkeit, Zuwendungsbestätigungen) und GoBD, EStG und EStDV (Zuwendungen, Pauschalen), UStG (Rechnungen, E-Rechnung), SEPA-Regelwerk, DSGVO/BDSG, TDDDG (Cookies, Endgeräte), DDG (Impressum), UWG (Werbung per E-Mail).

---

