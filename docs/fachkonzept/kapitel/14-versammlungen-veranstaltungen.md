## 14. Modul Versammlungen und Veranstaltungen

> **Kurzfassung** (zum Einlesen; verbindlich ist der Text darunter)
> - 14.1 Mitgliederversammlung: Einladung mit Fristprüfung, Tagesordnung ist Pflicht, Teilnehmerliste als Momentaufnahme der Stimmberechtigten, geborene Stimmberechtigte (I71), Vollmachten (höchstens 3 je Person), Stichentscheid.
> - Ein erfasstes Ergebnis ist unveränderlich; Fehler korrigiert eine Berichtigung, das alte Ergebnis bleibt sichtbar. Das Protokoll entsteht in Fassungen als PDF. Bei hybriden Versammlungen stimmen Online-Teilnehmer über ein externes Werkzeug ab, Fundus erfasst Teilnahme und Ergebnis.
> - 14.2 Veranstaltungen: bewusst minimal, nur Anmeldung und Helferplanung (Abgrenzung in Kapitel 20).

### 14.1 Mitgliederversammlung

Die Mitgliederversammlung hat zentrale Pflichten nach Satzung; das System unterstützt sie so:

- **Einladung** an alle Mitglieder mit Frist und Form laut Vereinsparameter (5.12, aus der Satzung). Das System prüft die Frist und dokumentiert den Versand je Mitglied. Das belegt die Absendung, nicht den Zugang. Ob die Frist ab Absendung oder ab Zugang läuft, legt die Satzung fest (Parameter; bei Briefen rechnet das System die übliche Postlaufzeit hinzu). Ist eine Einladungs-E-Mail unzustellbar, geht **sofort** ein Brief hinterher, und die Frist wird für dieses Mitglied neu geprüft; reicht sie nicht mehr, warnt das System vor der Versammlung.
- **Mitglieder ohne E-Mail** bekommen die Einladung per Brief (Einladungsnachlauf).
- **Pflichtinhalt der Einladung:** Ort, Zeit, Form (bei hybrider Teilnahme mit Zugangsweg) und die **Tagesordnung**; bei Satzungsänderungen der Wortlaut der Änderung, soweit die Satzung das verlangt **[A]**. Ohne Tagesordnung lässt sich die Einladung nicht freigeben.
- **Tagesordnung**, Anträge von Mitgliedern zur Versammlung im Portal (wenn eingeschaltet, 15.2; Einreichungsfrist `versammlung.antragsfrist_tage`, Vorgabe 7 Tage vor der Versammlung), Annahme durch die Versammlungsleitung
- **Teilnehmerliste**: Anmeldung über Portal; Anwesenheit am Tag (Liste zum Abhaken); stimmberechtigt ist, wer zum Stichtag Mitglied ist (Stichtagsabfrage auf der Gültigkeitszeit; die Liste wird zur Versammlung als Momentaufnahme gespeichert). Dazu kommen die **geborenen Stimmberechtigten** aus dem Vereinsparameter (5.12), beim Beispielverein Schulleitung und stellvertretende Schulleitung. Sie stehen mit ihrer Funktion auf der Liste, auch ohne Mitgliedschaft; sind sie zugleich Mitglied, haben sie trotzdem nur eine Stimme (I71)
- **Vollmachten**, falls zulässig (Vereinsparameter, 5.12): je Vollmacht Vollmachtgeber, Bevollmächtigter und Dokument; das System prüft die Höchstzahl fremder Stimmen je Person (beim Beispielverein 3) und dass die Vollmacht für diese Versammlung erteilt ist
- **Wahlen und Abstimmungen** mit Ergebniserfassung. Fundus selbst bietet keine Online-Abstimmung (20); Online-Teilnehmer stimmen über ein externes Werkzeug ab (unten).
- **Stimmengleichheit:** Ohne besondere Regel ist ein Antrag bei gleich vielen Ja- und Nein-Stimmen abgelehnt (§ 32 BGB). Sieht die Satzung einen **Stichentscheid der Versammlungsleitung** vor (Vereinsparameter, 5.12; beim Beispielverein der Vorsitz), hält das System bei Gleichstand fest, wie sie entschieden hat. Das gilt nur bei der einfachen Mehrheit der abgegebenen Stimmen, nicht bei qualifizierten Mehrheiten wie zwei Dritteln.
- **Berichtigung eines Ergebnisses:** Ein erfasstes Ergebnis ist unveränderlich. Ist es falsch erfasst (verzählt, vertippt), entsteht eine **Berichtigung** mit Pflichtbegründung: derselbe Antrag bzw. dieselbe Wahl und dieselbe Momentaufnahme der anwesenden Stimmen, nur mit den richtigen Stimmen, Mehrheitsregel und gegebenenfalls Stichentscheid. Das alte Ergebnis bleibt sichtbar, die Berichtigung gilt. Wird ein Antrag erst durch die Berichtigung angenommen, entsteht jetzt sein Beschluss; fällt er weg, bleibt der Beschluss mit seiner Nummer (lückenlose Folge) und gilt ab dem Versammlungstag als **aufgehoben** mit dem Vermerk der Berichtigung. Eine angenommene **Wahl** lässt sich nicht als „nicht gewählt“ berichtigen, weil die Person schon im Amt geführt wird; das klärt der Vorstand von Hand.
- **Protokoll** mit Beschlüssen (fließen in die Entscheidungsdatenbank, Präfix M), in Fassungen; jede weitere Fassung mit Begründung. Die geltende Fassung lässt sich als **PDF** mit Vereinskopf und Unterschriftszeilen für Versammlungsleitung und Protokollführung herunterladen; unterschrieben wird auf Papier, der Scan kommt in die Dokumentenablage (beim Beispielverein so in der Satzung)
- Wahlergebnisse aktualisieren automatisch die Gremienbesetzung (mit Gültigkeitsdatum)
- **Form der Versammlung** (Präsenz, hybrid, virtuell) als Vereinsparameter (5.12). Hybride Teilnahme kann bei der Einberufung vorgesehen werden (§ 32 Abs. 2 BGB); eine rein virtuelle Versammlung braucht eine Grundlage in Satzung oder MV-Beschluss.
- **Hybride Versammlung mit externem Abstimmungswerkzeug (Entscheidung des Beispielvereins, 17.11.2026).** Wer elektronisch teilnimmt, muss sein Stimmrecht auch ausüben können (§ 32 Abs. 2 BGB), sonst sind Beschlüsse anfechtbar. Deshalb:
  - Das Werkzeug ist ein Vereinsparameter; mit dem Anbieter schließt der Verein einen Auftragsverarbeitungsvertrag (17.6).
  - Fundus übergibt dem Werkzeug nur, was es braucht: die online teilnehmenden Stimmberechtigten mit Name und Kennung. Zugangscodes vergibt das Werkzeug selbst.
  - Fundus erfasst die Online-Teilnahme und je Abstimmung das Ergebnis aus dem Werkzeug (Ja, Nein, Enthaltung, Anzahl Stimmen) und legt dessen Ergebnisprotokoll als Dokument ab.
  - Präsenz- und Online-Ergebnis werden zusammengezählt. Die Summe der Stimmen darf die Zahl der anwesenden und online teilnehmenden Stimmberechtigten nicht übersteigen.
  - Geheime Wahlen online nur, wenn das Werkzeug das Wahlgeheimnis zusichert.

### 14.2 Veranstaltungen und Helferplanung
Fördervereine leben von Schulfest, Benefizabend, Einschulungscafé und Arbeitseinsätzen. Das System bietet dafür bewusst nur das Nötigste: keine Preise, keine Tickets, keine Platz- oder Raumbuchung (Kapitel 20).

- **Veranstaltung anlegen** (5.4.12): Titel, Datum, Ort, Zielgruppe (öffentlich, Mitglieder, Gruppe), Teilnehmergrenze, Verantwortliche, Projekt.
- **Einladung** als Aussendung (Zweck „Veranstaltungseinladung“); an Nichtmitglieder nur mit Einwilligung.
- **Anmeldung** über das Portal, in dem die Veranstaltungen stehen, oder einen öffentlichen Link mit E-Mail-Bestätigung; Warteliste bei erreichter Grenze; Abmeldung jederzeit.
- **Helferplanung**: Dienste mit Zeitfenster und Bedarf („Kuchenstand 14 bis 16 Uhr, 3 Personen“). Mitglieder einer Gruppe wie „Helferpool“ werden eingeladen und tragen sich selbst im Portal ein. Übersicht über unbesetzte Dienste, Erinnerung vor dem Dienst (Vorlauf einstellbar, Vorgabe 1 Tag), Liste zum Ausdrucken.
- **Abrechnung**: Einnahmen (Kassenzählprotokoll) und Ausgaben (Auslagen) laufen über das Projekt ins Kassenbuch; die Projektabrechnung (10.11) zeigt das Ergebnis.
- **Kalender**: Veranstaltungen, Sitzungen und Versammlungen in einer gemeinsamen Kalenderansicht; Abonnieren im eigenen Kalender als **ICS-Abo mit geheimem Link**, zu finden im Portal unter „Veranstaltungen“ und in der Verwaltung unter Vereinsleben › Kalender › Abonnieren. Das Abo zeigt Titel, Zeit, Ort und Absagen, **keine Namen**.
- **Filter der Veranstaltungsliste** (6.12.2026): Zeitraum und Abgesagt (Ziel der Links aus der Statistik, 16).
- **Datenschutz**: Anmeldedaten von Gästen werden nach einer kurzen Frist gelöscht (Aufbewahrungsfrist-Katalog) **[A]**.

---
