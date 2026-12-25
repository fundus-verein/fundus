## 13. Modul Anträge

> **Kurzfassung** (zum Einlesen; verbindlich ist der Text darunter)
> - Förderanträge können auch Nichtmitglieder stellen. Antragsarten sind einstellbar.
> - 13.3: öffentliches Formular mit E-Mail-Bestätigung und persönlichem Zugang zum eigenen Antrag; dazu eine Schnittstelle, über die eine Förderideen-Plattform des Vereins bewilligte Anträge samt Beschluss schickt.
> - 13.4 bis 13.6: Lebenszyklus mit Rückfragen und Antragsversionen; interne Diskussion ist strukturell von der Kommunikation mit dem Antragsteller getrennt; Befangenheit; Abstimmung nach 12.3.
> - 13.7 und 13.8: Bescheid, Auszahlung (Bankverbindung erst nach Bewilligung), Verwendungsnachweis; Fördervolumen mit Haushaltsbezug.
> - 13.9 Vorschlag Förderrichtlinie: Stufen 300 € und 2.000 € als Regelliste (I30, I45); Empfängerart als Parameter, Beispielverein nur Körperschaften und öffentliche Hand (I40).

### 13.1 Zweck
Personen und Organisationen (Schulen, Kitas, Initiativen, Einzelpersonen) beantragen Förderung. Das Besondere: **Antragsteller müssen keine Mitglieder sein.** Wohin das Geld fließen darf, regelt das Gemeinnützigkeitsrecht; dafür gibt es die Empfängerart (13.9).

### 13.2 Antragsarten **[A]**, konfigurierbar
- Projektförderung (Geld)
- Sachförderung
- Kleinförderung (vereinfachtes Verfahren, Entscheidung durch eine berechtigte Person; Grenzen laut Förderrichtlinie, 13.9)
- Sonstige Anliegen

Alle Antragsarten nutzen dasselbe versionierte Antragsformular (12.5). Eigene Formulare, Pflichtanlagen und Regeln je Antragsart sind nicht gebaut; die Entscheidungsregeln folgen aus der Förderstufe (13.9). Jeder Antrag merkt sich die Formularfassung und die Fassung der Förderrichtlinie, die bei seinem Eingang galten.

### 13.3 Antragsstellung (öffentlich)
- Öffentliches Formular ohne Konto. Beim Absenden bestätigt der Antragsteller seine E-Mail-Adresse (Bestätigungslink), bevor der Antrag beim Vorstand erscheint. Das verhindert Spam und falsche Adressen.
- Danach bekommt der Antragsteller einen **persönlichen Zugang** (Link mit Code oder schlankes Konto, Zwei-Faktor optional, 17.5), über den er den Status sieht, Rückfragen beantwortet und Unterlagen nachreicht (15.3).
- Inhalte: Antragsteller (Person/Organisation, Ansprechpartner), Titel, Beschreibung, Zielgruppe, Zeitraum, Kosten- und Finanzierungsplan, beantragter Betrag, Anlagen, Datenschutzhinweis. Rechtsgrundlage der Bearbeitung ist der Antrag selbst, nicht eine Einwilligung (17.1). Das Formular weist darauf hin, keine Gesundheitsdaten oder andere besonders schützenswerte Angaben zu machen. Eine Einwilligung wird nur für Zusätzliches eingeholt, z. B. die Veröffentlichung des geförderten Vorhabens mit Namen.
- Zwischenspeichern als Entwurf möglich.
- Antragsteller wird als Person angelegt bzw. mit vorhandener Person verknüpft (Dublettenprüfung).

**Zweiter Eingangsweg: Förderideen-Plattform** (2.12.2026). Eine Webseite, die der Verein selbst betreibt, sammelt Förderideen von Schülerinnen, Schülern und Lehrkräften; der Vorstand stimmt dort im Umlauf ab. Diese Abstimmung ist der verbindliche Beschluss. Fundus bildet sie nicht nach, sondern übernimmt das Ergebnis.
- **Was kommt:** Die Plattform schickt über eine Schnittstelle (15.1) **nur bewilligte und teilbewilligte** Anträge, mit Beschluss (Datum, Verfahren, Stimmenzahlen), Zahlungsweg (Überweisung mit Kontoinhaber und IBAN oder Sachförderung) und Anlagen (PDF, JPG, PNG).
- **Antragsteller ist immer die Schule oder Fachschaft** (Organisation), dazu eine erwachsene Ansprechperson (Lehrkraft, Schulleitung, Eltern, sonstige). Schülerdaten kommen nicht nach Fundus.
- **Ein Mensch übernimmt:** Der Eingang liegt bestätigt im Eingangskorb (Post & Dokumente › Formulare) und ändert nichts von selbst (11.6). „Mit Beschluss übernehmen“ legt in einem Schritt Antragsteller, Antrag (bewilligt bzw. teilbewilligt) und den Beschluss des Vorstands an, auf Wunsch auch die Bankverbindung des Empfängers (13.7).
- **Prüfungen dabei:** die Umlaufregel des Vereins (Vereinsparameter `abstimmung.umlauf_alle_zustimmen`, § 32 Abs. 3 BGB) oder die Mehrheitsregel, die Zahl der Stimmberechtigten gegen die Besetzung des Vorstands und das Fördervolumen. Reichen die Stimmen nach den Regeln des Vereins nicht, muss die übernehmende Person das ausdrücklich bestätigen; der Hinweis steht dann im Beschluss.
- **Rückmeldung:** Die Plattform fragt den Stand selbst ab (eingegangen, übernommen, Zusage versandt, ausgezahlt, Verwendungsnachweis, abgewiesen mit Grund). Fundus ruft die Plattform nie auf. Nach einer Ablehnung, z. B. wegen einer falschen IBAN, darf sie den Antrag berichtigt neu schicken.
- Format und Fehlermeldungen: `docs/technik/schnittstelle-foerderantraege.md`.

### 13.4 Lebenszyklus eines Antrags

```
Entwurf → eingereicht → in Vorprüfung ─┬→ unvollständig (Rückfrage) ─→ zurück in Vorprüfung
                                       ├→ formal abgelehnt (z. B. nicht satzungsgemäß)
                                       └→ in Beratung ─┬→ Rückfrage offen ─→ in Beratung
                                                        └→ in Abstimmung → bewilligt / teilbewilligt / abgelehnt / vertagt
bewilligt → Zusage versandt → ausgezahlt (ggf. in Raten) → Verwendungsnachweis offen
          → Verwendungsnachweis geprüft → abgeschlossen
Jederzeit: zurückgezogen (durch Antragsteller)
```

Jeder Statuswechsel ist ein Ereignis mit Zeitpunkt, Person und Kommentar. „In Abstimmung“ lässt sich nicht von Hand setzen; der Status entsteht nur durch das Eröffnen einer Abstimmung (13.6).

**Filter der Antragsliste** (6.12.2026): Die Antragsliste hat die Filter Jahr, Entschieden, Ergebnis und Ausgezahlt (Ziel der Links aus der Statistik, 16).

### 13.5 Rückfragen an den Antragsteller
Das ist der Kern der Zusammenarbeit mit Externen:
- Ein Vorstandsmitglied formuliert eine Rückfrage. **[A]** Optional muss ein zweites Vorstandsmitglied sie freigeben oder sie läuft über eine zuständige Person (Antragsbetreuer), damit der Antragsteller nicht fünf verschiedene Fragen bekommt.
- Der Antragsteller wird per E-Mail benachrichtigt und antwortet **im Portal** (Text + Anlagen).
- Antwortfrist mit Erinnerung; nach Fristablauf Wiedervorlage beim Antragsbetreuer.
- Während eine Rückfrage offen ist, ruht die Abstimmung bzw. kann nicht eröffnet werden (fest).
- Ändert der Antragsteller Antragsinhalte (z. B. neuer Betrag), entsteht eine neue **Antragsversion**. Frühere Versionen bleiben sichtbar, der Vorstand sieht die Unterschiede. Abstimmungen beziehen sich immer auf eine bestimmte Version.

### 13.6 Beratung und Abstimmung
- **Interne Diskussion** am Antrag (für Antragsteller unsichtbar). Klare optische Trennung zwischen „intern“ und „an Antragsteller“, damit nichts versehentlich nach außen geht.
- **Antragsbetreuer** (ein Vorstandsmitglied) ist für den Antrag verantwortlich.
- **Befangenheit**: Wer persönlich betroffen ist (z. B. Lehrerin an der antragstellenden Schule), erklärt sich befangen; die Erklärung wird dokumentiert. Ist ein Stimmberechtigter selbst Antragsteller oder Begünstigter, sperrt das System seine Stimme (§ 34 BGB, I44).
- Abstimmung gemäß 12.3; ihr Eröffnen setzt den Antrag auf „in Abstimmung“. Ergebnis kann sein: bewilligt, teilbewilligt (mit Betrag und Auflagen), abgelehnt (mit Begründung), vertagt.
- Der Beschluss wird automatisch in der Entscheidungsdatenbank angelegt und mit dem Antrag verknüpft.

### 13.7 Bescheid, Auszahlung, Verwendungsnachweis
- Bescheid (Zusage/Ablehnung) aus Vorlage, mit Auflagen und Frist für den Verwendungsnachweis; Versand übers Portal und per E-Mail.
- Bankverbindung für die Auszahlung wird erst nach Bewilligung abgefragt (Datensparsamkeit). Sie wird als Bankverbindung des Empfängers geführt (5.4.4). Bei Anträgen der Förderideen-Plattform (13.3) kommt sie schon mit dem bewilligten Antrag; angelegt wird sie erst, wenn jemand mit dem Recht „Bankverbindung eines Mitglieds ändern“ sie geprüft hat (Schutz vor untergeschobenen Konten).
- Auszahlung erfassen (Datum, Betrag, Weg). Fundus überweist nicht selbst. Weg „per Überweisungsdatei“: Die Auszahlung verweist auf eine Bankverbindung des Empfängers (Antragsteller oder ein anderer Partner, z. B. der Schulträger; fehlt sie, wird sie im Auszahlungsdialog angelegt). Nach der Freigabe (I63) steht sie mit Auslagen und Guthaben-Rückzahlungen in der Überweisungsdatei der Kasse (10.13), Verwendungszweck mit der Antragsnummer. Weg „von Hand“: Überweisung im Online-Banking wie bisher. Die Auszahlung kopiert die IBAN nicht: Sie ist unveränderlich, die Bankverbindung dagegen folgt den Löschregeln der Bankdaten (17.4).
- Buchen: Den Kontoumsatz bucht die Kasse an der Auszahlung („Buchen …“) oder im Buchen-Dialog der Kontoumsätze; Fundus erkennt die Auszahlung an Betrag und Antragsnummer oder IBAN und belegt Buchungstext, Projekt (das Projekt, dessen Beschluss die Bewilligung ist, 5.4.11) und die Kategorie der letzten Förderung vor. Die Buchung wird an der Auszahlung vermerkt (einmal, erst nach der Freigabe; E-37).
- Verwendungsnachweis: Antragsteller lädt Belege/Bericht hoch; Prüfung durch Antragsbetreuer; ggf. Rückforderung.
- Fördermittelübersicht: bewilligte, ausgezahlte und noch offene Beträge je Jahr und Haushaltsposten.

### 13.8 Haushaltsbezug
Der Vorstand legt pro Jahr ein Fördervolumen fest (optional nach Töpfen; Vorschlag in der Förderrichtlinie, 13.9). Das System zeigt bei jeder Abstimmung, wie viel davon noch verfügbar ist. Gibt es einen Haushaltsplan (10.12), ist das Fördervolumen ein Planansatz daraus; Haushalt und Förderentscheidungen verwenden dann dieselben Zahlen.

### 13.9 Vorschlag für eine Förderrichtlinie
**Stand beim Verein:** Es gibt noch keine Förderrichtlinie. Der folgende Vorschlag ist eine Diskussionsgrundlage für den Vorstand; alle Beträge sind Annahmen **[A]**. Nach dem Beschluss wird die Richtlinie als Regelung mit Dauerwirkung in der Entscheidungsdatenbank geführt (12.4), und die Antragsarten (5.4.7) übernehmen ihre Werte zeitabhängig: Eine geänderte Richtlinie gilt ab ihrem Datum, laufende Anträge werden nach der Fassung entschieden, die bei Eingang galt. Die Förderstufen sind eine Regelliste je Verein (Katalog **Förderstufe**, 5.12); dieser Vorschlag ist ihre Plattform-Vorgabe.

**1. Grundsätze**
- Gefördert werden Vorhaben, die dem Satzungszweck dienen. Antragsberechtigt sind Einrichtungen, Gruppen und Personen im Satzungszweck, **auch Nichtmitglieder**.
- Die Förderung ergänzt, sie ersetzt keine Pflichtaufgaben Dritter (z. B. des Schulträgers).
- Bereits abgeschlossene Vorhaben werden nur ausnahmsweise und mit Begründung nachträglich gefördert.
- Ein Rechtsanspruch auf Förderung besteht nicht. Wer persönlich betroffen ist, ist befangen (13.6).

**2. Förderstufen und Zuständigkeit**

| Stufe | Betrag je Vorhaben | Entscheidet | Verfahren | Verwendungsnachweis |
|---|---|---|---|---|
| **Kleinförderung** | bis 300 € | **eine berechtigte Person** (Vorsitz, Stellvertretung oder Kasse) | sofort; die Auszahlung gibt eine **zweite Person** frei (I45); der Vorstand wird automatisch informiert und sieht alle Kleinförderungen in der nächsten Sitzung als Liste (Art der Information einstellbar, 5.12) | Beleg oder Quittung genügt |
| **Regelförderung** | über 300 € bis 2.000 € | **Vorstand**, einfache Mehrheit | Sitzung oder Umlaufverfahren | Kurzbericht und Belege binnen 3 Monaten nach Abschluss |
| **Großförderung** | über 2.000 € | **Vorstand**, einfache Mehrheit, Beschlussfähigkeit wie in der Sitzung | Sitzung oder Umlaufverfahren; Antragsteller kann zur Vorstellung eingeladen werden | Bericht und Belege; bei längeren Vorhaben Zwischenbericht |

- **Umlaufverfahren:** Wird im Umlauf entschieden, gilt immer die Umlaufregel aus der Satzung (12.3, 5.12), nicht die Mehrheit aus dieser Tabelle.
- **Stückelungsschutz**: Mehrere Anträge desselben Antragstellers für dasselbe Vorhaben zählt der Vorstand zusammen; Fundus zeigt dafür nur die Anzahl je Antragsteller, Stufe und Jahr (I30). Je Antragsteller höchstens drei Kleinförderungen pro Jahr **[A]**.
- Auch eine Kleinförderung erzeugt einen **Beschluss** in der Entscheidungsdatenbank, mit Verfahren „Einzelentscheidung nach Förderrichtlinie“ und der entscheidenden Person. So bleibt jede Förderung gleich nachvollziehbar.
- Das System prüft beim Entscheiden, ob die Person berechtigt ist, ob der Betrag in die Stufe passt und ob das Jahresvolumen noch reicht.

**3. Fördervolumen**
- Der Vorstand legt zu Jahresbeginn ein Fördervolumen fest (`foerderung.jahresvolumen`, ein Betrag für das Jahr, oder das Fördervolumen aus dem geltenden Haushaltsplan, 10.12). Ohne neue Festlegung gilt der bisherige Wert weiter. Töpfe sind nicht gebaut.

**4. Auszahlung, Nachweis, Rückforderung**
- Ausgezahlt wird nach Bewilligung auf ein Konto des Antragstellers; bei Sachförderung kauft der Verein selbst (dann ggf. Inventar, 10.15).
- Wird der Nachweis nicht fristgerecht erbracht oder das Geld nicht zweckentsprechend verwendet, kann der Verein die Förderung zurückfordern; das System hält Betrag und Grund am Nachweis fest. Eine Forderung legt es dafür nicht an, die Rückzahlung bucht die Kasse beim Eingang.
- Bewilligte Förderungen werden im Jahresbericht an die Mitgliederversammlung zusammengefasst (Fördermittelbericht, 16).

**Empfängerart und Zulässigkeit** (gemeinnützigkeitsrechtlich):
- Jeder Antrag trägt eine **Empfängerart** als Pflichtangabe: *steuerbegünstigte Körperschaft oder juristische Person des öffentlichen Rechts* (z. B. Schule bzw. Schulträger, gemeinnütziger Verein) oder *Einzelperson bzw. Gruppe ohne eigene Rechtsform* (z. B. Lehrkraft, Elterninitiative).
- **Wer Geld bekommen darf, ist ein Vereinsparameter** (5.12). **Entscheidung des Beispielvereins (17.11.2026): Fördergeld fließt nur an Körperschaften und die öffentliche Hand**, also an Schule bzw. Schulträger oder gemeinnützige Körperschaften (Mittelweitergabe nach § 58 Nr. 1 AO); der Nachweis des Status wird am Antrag abgelegt. Einzelpersonen und Gruppen dürfen Anträge stellen, das Geld fließt aber **nie an sie** (I40). Ihr Vorhaben wird entweder über die Schule abgewickelt oder als Sachförderung umgesetzt: Der Verein kauft selbst und bezahlt die Rechnung des Lieferanten direkt (10.15). *Nicht gebaut:* Fundus speichert die Empfängerart, sperrt die Auszahlung aber nicht.
- Andere Vereine können zusätzlich Zahlungen an Einzelpersonen gegen Beleg zulassen (eigene Zweckverwirklichung, mit Verwendungsnachweis).
- In der **Vorprüfung** (13.4) prüft eine berechtigte Person „Empfänger und Zweck zulässig?“ und hält das Ergebnis fest.
- **Nähe zum Verein:** Ist der Antragsteller oder Begünstigte Mitglied, Vorstand oder Angehöriger eines Vorstandsmitglieds, warnt das System (Verbot von Zuwendungen an Mitglieder, § 55 AO) und verlangt eine Begründung. Stimmberechtigte, die selbst begünstigt sind, sind von der Abstimmung ausgeschlossen (§ 34 BGB).
- Die Förderrichtlinie wird vor dem Beschluss mit dem Finanzamt abgestimmt (21.2, E10).

---

