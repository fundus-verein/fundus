# Fundus: Handbuch für den Verein

Dieses Handbuch erklärt Fundus für die Menschen, die im Verein damit arbeiten: Vorstand, Kasse, Schriftführung, Mitgliederverwaltung und Kassenprüfung. Es beschreibt die Arbeitsabläufe in der Reihenfolge, in der sie im Vereinsjahr vorkommen, und zeigt sie an Bildern.

> **Alle Namen, Anschriften, Kontonummern und Beträge in den Bildern sind erfunden.** Sie stammen aus den Handbuch-Daten (`database/seeders/HandbuchDatenSeeder.php`). Der Beispielverein heißt „Förderverein der Grundschule am Park e. V.“ und sitzt in Mannheim.

<img src="bilder/grundlagen-start.png" alt="Startseite von Fundus mit der Liste „Zu erledigen“">

## Inhalt

| Kapitel | Worum es geht | Wer damit arbeitet |
|---|---|---|
| [1. Grundlagen](grundlagen.md) | Anmelden, Startseite, Tabellen, Filter, Stichtag, Verlauf | alle |
| [2. Mitglieder](mitglieder.md) | Mitglieder aufnehmen, Partner pflegen, Kündigung, Gruppen, Merkmale | Mitgliederverwaltung, Schriftführung |
| [3. Beiträge & Lastschrift](beitraege-und-lastschrift.md) | Beitragssätze, Vereinbarungen und Mandate, Beitragslauf, SEPA-Lastschrift, Mahnungen | Kasse |
| [4. Kassenbuch](kassenbuch.md) | Kontoumsätze buchen, Belege, Festschreiben, Projekte, Jahresabschluss | Kasse, Kassenprüfung |
| [5. Spenden](spenden.md) | Spenden im Kassenbuch, Zuwendungsbestätigungen | Kasse |
| [6. Vorstand](vorstand.md) | Ämter und Wahlen, Checkliste nach der Wahl, Beschlüsse, Abstimmungen | Vorstand |
| [7. Anträge](antraege.md) | Förderanträge von Mitgliedern und Nichtmitgliedern, Rückfragen, Entscheidung, Auszahlung | Vorstand |
| [8. Mitgliederversammlung](versammlungen.md) | Versammlung planen, einladen, Teilnehmer, Ergebnisse, Protokoll | Vorsitz, Schriftführung |
| [9. Vereinsleben](vereinsleben.md) | Veranstaltungen, Anmeldungen, Helferplan, Inventar | Schriftführung, Kasse |
| [10. Post & Dokumente](post-und-dokumente.md) | Dokumente, Vorlagen, Aussendungen, Briefe | Schriftführung |
| [11. Einrichtung & Verwaltung](einrichtung-und-verwaltung.md) | Vereinsparameter, Benutzer, Rollen und Rechte, Sicherung | Administrator, Vorsitz |
| [12. Mitgliederportal & Formulare](portal.md) | Was Mitglieder selbst sehen und ändern, öffentliche Formulare | Mitglieder, Antragsteller |
| [13. Berichte](berichte.md) | Statistik, Steuer und Finanzen, Kassenprüfungspaket, Jahresbericht mit KI-Entwurf | Vorstand, Kasse, Kassenprüfung |

Für Mitwirkende: [Screenshots und Handbuch-Daten neu erzeugen](screenshots.md).

## Was Fundus ist

Fundus ist die Vereinssoftware des Fördervereins. Sie läuft auf einem Server des Vereins, nicht in einer fremden Cloud, und wird im Browser bedient. Sie verwaltet:

- **Mitglieder und Partner:** Personen, Familien und Organisationen mit Anschrift, Kontaktdaten, Bankverbindung und Mitgliedschaft.
- **Beiträge und Lastschrift:** Jedes Mitglied hat eine Beitragsvereinbarung. Einmal im Jahr erzeugt der Beitragslauf die Forderungen, die Lastschrift zieht sie ein.
- **Kassenbuch:** Jeder Kontoumsatz wird gebucht, bekommt einen Beleg und wird festgeschrieben. Das erfüllt die Pflichten aus GoBD und Abgabenordnung.
- **Vorstand, Anträge und Versammlungen:** Ämter mit Amtszeiten, Beschlüsse, Abstimmungen im Vorstand, Förderanträge und die Mitgliederversammlung.
- **Kommunikation:** Briefe und E-Mails aus Vorlagen, Dokumentenablage, Posteingang.
- **Vereinsleben:** Veranstaltungen mit Anmeldung und Helferplan, Inventar.

## Drei Grundsätze, die man kennen sollte

1. **Nichts geht verloren.** Ändert sich eine Anschrift, ein Name oder ein Beitrag, gilt der neue Wert *ab einem Datum*. Der alte Wert bleibt sichtbar. Über den **Stichtag** sieht man jede Liste so, wie sie an einem anderen Tag war. Jede Änderung steht außerdem im Änderungsprotokoll: wer, wann, warum.
2. **Gebuchtes wird nicht gelöscht.** Festgeschriebene Buchungen, versandte Briefe und gefasste Beschlüsse bleiben, wie sie sind. Fehler korrigiert man mit einem Storno oder einer Korrektur mit Begründung.
3. **Vier Augen, wo es um Geld und Rechte geht.** Rollen, Beitragssätze und andere wichtige Einstellungen beantragt eine Person und gibt eine zweite frei. Welche Vorgänge das betrifft, stellt der Verein ein.

## Rollen

Wer was darf, hängt an den Rollen. Eine Person kann mehrere Rollen haben; ihre Rechte sind dann die Summe.

| Rolle | Typische Aufgaben |
|---|---|
| Vorsitz, Stellvertretender Vorsitz | Freigaben, Rollen vergeben, Beschlüsse, Anträge |
| Vorstandsmitglied | Abstimmen, Anträge und Beschlüsse sehen |
| Kasse | Kassenbuch, Beiträge, Lastschrift, Bankdaten |
| Schriftführung | Mitglieder, Post, Vorlagen, Versammlungen, Veranstaltungen |
| Mitgliederverwaltung | Mitglieder aufnehmen und pflegen |
| Kassenprüfung | Kassenbuch lesen (alle Jahre), Berichte und Prüfungspaket nur für die zu prüfenden Zeiträume |
| Datenschutz, Betriebsprüfung, Steuerberatung | lesender Zugriff für ihren Zweck |
| Administrator, Betreiber | Benutzer, Einrichtung, Technik, aber keine Fachdaten |

Die vollständige Liste der Rechte je Rolle zeigt Fundus unter **Verwaltung › Rechte** (siehe [Kapitel 11](einrichtung-und-verwaltung.md#rechte)).

---

[Weiter: 1. Grundlagen →](grundlagen.md)
