[Handbuch](README.md) › 9. Vereinsleben

# 9. Vereinsleben

Der Bereich **Vereinsleben** umfasst Veranstaltungen mit Anmeldung und Helferplan sowie das Inventar des Vereins. Beides sind Funktionen, die der Verein in der Einrichtung ein- und ausschalten kann.

## Veranstaltungen

**Vereinsleben › Veranstaltungen** listet Feste, Infoabende, Arbeitseinsätze und andere Termine mit Zeit, Art, Ort, Zielgruppe, Anmeldungen und fehlenden Helfern. Voreingestellt sind die kommenden Termine. Mit den Filtern **Zeitraum** (von–bis) und **Abgesagt** findet man etwa alle Veranstaltungen eines Jahres, die stattgefunden haben.

<img src="bilder/vereinsleben-veranstaltungen.png" alt="Liste der kommenden Veranstaltungen">

**Veranstaltung anlegen** fragt Bezeichnung, Art, Beginn und Ende, Ort, Verantwortliche, Zielgruppe (öffentlich, Mitglieder oder eine Gruppe) und ob eine Anmeldung nötig ist, gegebenenfalls mit Teilnehmergrenze. Eine Veranstaltung kann zu einem [Projekt](kassenbuch.md#projekte) gehören; dann laufen ihre Einnahmen und Ausgaben dort zusammen. Ein noch fehlendes Projekt legt das **+** neben dem Feld an, mit dem Beginn der Veranstaltung als Laufzeitbeginn.

- **Verschieben**: Beginn und Ende einfach ändern. Die alte Planung bleibt im Verlauf sichtbar.
- **Absagen** mit Grund. Die Veranstaltung bleibt in der Liste, als abgesagt markiert.

## Anmeldungen

Bei Veranstaltungen mit Anmeldung zeigt Klick auf die Zeile die Anmeldeliste: Name, Zahl der Personen, Status und Zeitpunkt der Anmeldung. Ist die Teilnehmergrenze erreicht, kommen weitere auf die **Warteliste**; sagt jemand ab, entscheidet die Verwaltung, wer nachrückt. Nach der Veranstaltung vermerkt man, wer **teilgenommen** hat. **Liste drucken** erzeugt eine Teilnehmerliste zum Abhaken.

<img src="bilder/vereinsleben-anmeldungen.png" alt="Anmeldeliste des Elternabends mit Teilnehmergrenze">

Mitglieder melden sich selbst im [Portal](portal.md#veranstaltungen-und-helferdienste) an, wenn sie zur Zielgruppe gehören. Für öffentliche Veranstaltungen öffnet **Öffentliche Anmeldung** das [Formular für Gäste](portal.md#kontakt-spende-und-anmeldung-zu-veranstaltungen) (Vereinsparameter „Öffentliches Formular „Anmeldung zur Veranstaltung““). Der Eingang erscheint unter **Post & Dokumente › Eingang › Formulare**. **Übernehmen** meldet die Person an, bei vollen Plätzen auf die Warteliste; sie bekommt das Ergebnis per E-Mail mit einem Link zum Abmelden.

Personen, die Fundus nur von einer Anmeldung kennt, kommen nach kurzer Frist (Vorgabe 90 Tage nach der letzten Veranstaltung) auf die [Löschliste](einrichtung-und-verwaltung.md).

## Kalender

**Vereinsleben › Kalender** zeigt Veranstaltungen und Mitgliederversammlungen eines Monats. Ein Klick öffnet die Anmeldeliste oder die Versammlungsakte. Abgesagtes ist durchgestrichen.

**Abonnieren** erzeugt einen geheimen Link, den man in Handy oder Outlook als Abo (Internetkalender) einträgt. Er zeigt Titel, Zeit, Ort und Absagen der Termine, die das Konto gerade sehen darf, und wird etwa alle sechs Stunden geholt. Der Link steht nur einmal da; ein neuer macht den alten ungültig, **Abo beenden** schaltet ihn ab. Mitglieder finden dasselbe im Portal. Der Vereinsparameter „Kalender-Abo“ schaltet die Funktion für alle aus.

<img src="bilder/vereinsleben-kalender.png" alt="Monatskalender mit Terminen">

## Helferplan

Für Feste plant man **Dienste**: Aufbau, Kuchenstand, Kasse, Abbau, jeweils mit Zeit und der Zahl der benötigten Personen. Der Helferplan zeigt je Dienst, wie viele zugesagt haben; rot heißt, es fehlen noch Leute. Die Liste der Veranstaltungen zählt die fehlenden Helfer mit.

<img src="bilder/vereinsleben-helferplan.png" alt="Helferplan des Winterbasars mit vier Diensten">

- **Helfer eintragen**: eine Person einem Dienst zusagen lassen; mit Bemerkung, etwa „bringt zwei Kuchen“. Ist die Person noch nicht in Fundus, legt das **+** neben dem Feld *Wer* sie gleich an ([Partner direkt im Dialog anlegen](mitglieder.md#partner-direkt-im-dialog-anlegen)).
- **Absage oder erschienen**: Absagen vermerken und am Tag abhaken, wer da war (✓).
- **Im Portal** tragen sich Mitglieder selbst für freie Dienste ein und bis zum Beginn wieder aus.
- **Erinnerung**: Einen Tag vorher (Vereinsparameter, 0 schaltet ab) bekommt jede Person mit Zusage eine E-Mail. Wird der Dienst verschoben, kommt sie neu. Das **i** in der Spalte „Helfer“ zeigt, wer wann erinnert wurde.
- **Liste drucken**: Helferliste für den Aushang.

Wer Helfer sucht: In der Mitgliederliste findet der Filter „Freies Merkmal“ alle mit dem [Merkmal](mitglieder.md#merkmale) „Hilft bei Festen“. Als gespeicherter Filter wird daraus eine regelbasierte [Gruppe](mitglieder.md#gruppen), die sich als Empfängerkreis für eine Aussendung eignet.

## Inventar

Das **Inventarverzeichnis** führt Gegenstände, die dem Verein gehören: Pavillon, Waffeleisen, Beamer, Bierzeltgarnituren. Geschenke an die Schule sind Sachförderung und kein Inventar.

<img src="bilder/vereinsleben-inventar.png" alt="Inventarverzeichnis mit vier Gegenständen">

Jeder Gegenstand hat eine Inventarnummer, Anschaffungsdatum und -wert, gegebenenfalls die Buchung im Kassenbuch, und einen **Verbleib**:

| Verbleib | Bedeutung |
|---|---|
| in Nutzung | beim Verein, mit Standort |
| überlassen | dauerhaft einem Partner überlassen, meist der Schule mit Leihvertrag |
| verliehen | kurz verliehen, mit Rückgabedatum |
| ausgesondert, verkauft, verschenkt | Abgang, mit Datum und Begründung, bei Wert über der Grenze mit Beschluss |

Alle Änderungen gelten **ab einem Tag** (Standort ändern ab …, Überlassen …, Zurücknehmen …, Abgang …); der Verlauf zeigt jeden früheren Stand. **Verzeichnis drucken** erzeugt das Inventarverzeichnis zum Stichtag, etwa für die Kassenprüfung.

- **Anschaffungen**: Buchungen im Kassenbuch, die nach Inventar aussehen (Kategorie und Betrag), landen hier als Vorschlag zum Aufnehmen oder zum Vermerk „kein Inventar“.
- **Bestandsbestätigung**: Wer Gegenstände des Vereins hat, bestätigt einmal im Jahr, dass sie noch da sind.

---

[← 8. Mitgliederversammlung](versammlungen.md) · [Weiter: 10. Post & Dokumente →](post-und-dokumente.md)
