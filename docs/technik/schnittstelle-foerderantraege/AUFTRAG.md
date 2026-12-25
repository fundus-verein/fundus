[Technik](../architektur.md) › [Schnittstelle für Förderanträge](../schnittstelle-foerderantraege.md) › Auftrag für die Gegenseite

# Auftrag: Anbindung der Förderideen-Plattform an Fundus

Dieses Dokument ist ein **Arbeitsauftrag** für einen Menschen oder eine KI, der die Förderideen-Plattform an Fundus anbindet. Es ist so geschrieben, dass man es zusammen mit den Dateien in diesem Ordner einem Coding-Agenten geben kann, der im Code der Plattform arbeitet. Er setzt dann die Gegenseite ohne Rückfragen an Fundus um.

**Diese Dateien gehören dazu:**

| Datei | Inhalt | verbindlich? |
|---|---|---|
| [`openapi.yaml`](openapi.yaml) | OpenAPI 3.1 mit JSON-Schema (2020-12) für Anfragen und Antworten; Regeln über mehrere Felder unter `x-fundus-regeln` | ja, für Format und Statuscodes |
| [`../schnittstelle-foerderantraege.md`](../schnittstelle-foerderantraege.md) | ausführliche Beschreibung mit Begründungen | ja, für Verhalten und Bedeutung |
| [`beispiele/`](beispiele/) | drei gültige Anträge und eine Anlage; alle gegen Fundus geprüft (201) | Beispiele |
| dieses Dokument | was auf der Plattform zu bauen ist und wann es fertig ist | ja, für den Umfang |

Bei Widerspruch gilt das tatsächliche Verhalten von Fundus. Dann bitte melden, damit die Beschreibung berichtigt wird.

## 1. Ziel

Wenn der Vorstand auf der Plattform einen Antrag **bewilligt oder teilbewilligt** hat, übergibt die Plattform ihn mit allen Angaben und Anlagen genau einmal und verlässlich an Fundus. Danach zeigt sie den Stand aus Fundus an (übernommen, Zusage, Auszahlung, Verwendungsnachweis, erledigt). Abgelehnte Anträge bleiben auf der Plattform.

Fundus ruft die Plattform nie auf. Alles geht von der Plattform aus: einreichen, Stand abfragen, Antragsarten abfragen.

## 2. Was vor dem Bauen zu klären ist

Diese Punkte kann nur der Betreiber der Plattform oder der Verein beantworten. Der Agent fragt sie zuerst ab, statt etwas anzunehmen:

1. **Datenmodell der Plattform:** Wo stehen Antrag, Antragsteller (Schule/Fachschaft), Ansprechperson, Beträge, Abstimmung (Ergebnis, Stimmen, Zahl der Stimmberechtigten, Datum, Verfahren) und Anlagen? Daraus entsteht die Zuordnung in Abschnitt 5.
2. **Fehlende Angaben:** Welche Pflichtfelder von Fundus erfasst die Plattform heute nicht? Typisch: Empfängerart, Rolle der Ansprechperson, Kontoinhaber, IBAN, Auszahlungsweg. Die Plattform muss sie spätestens vor der Übergabe erfassen (Abschnitt 6).
3. **Adressen und Tokens:** Portaladresse der Testinstanz und der echten Instanz von Fundus. Die Tokens erzeugt der Verein in Fundus unter Verwaltung › Zugang › Schnittstellen und gibt sie auf sicherem Weg weiter.
4. **Ausgehende Adresse** der Plattform, falls der Verein in Fundus nur bestimmte Absender zulässt.
5. **Hintergrundjobs:** Womit führt die Plattform zeitgesteuerte Aufgaben aus (Cron, Queue, Scheduler)?

## 3. Konfiguration

| Einstellung | Beispiel | Regel |
|---|---|---|
| `FUNDUS_URL` | `https://verein.example.org/portal/api/v1` | ohne Schrägstrich am Ende |
| `FUNDUS_TOKEN` | `fundus_…` (50 Zeichen) | Geheimnis: aus Umgebung oder Geheimnisspeicher, nie im Repository, nie im Browser, nie im Log |
| `FUNDUS_AKTIV` | `true` | Schalter, um die Übergabe anzuhalten, ohne Daten zu verlieren |

Testinstanz und echte Instanz haben verschiedene Adressen und Tokens. Die Konfiguration darf beide nicht vermischen.

## 4. Datenhaltung auf der Plattform

Je Antrag, der an Fundus geht, einen Datensatz **Übergabe** (Name frei). Vorschlag:

| Feld | Inhalt |
|---|---|
| `antrag_id` | Verweis auf den Antrag der Plattform |
| `externe_id` | Nummer für Fundus; einmal festgelegt, nie geändert. Muster `^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$` |
| `inhalt` | das JSON nach `fundus.foerderantrag/1`, **als fertiger Text eingefroren** |
| `anlagen` | Verweise auf die Dateien und ihre SHA-256-Werte, ebenfalls eingefroren |
| `zustand` | Zustand der Übergabe (Abschnitt 7) |
| `versuche`, `naechster_versuch` | für Wiederholungen |
| `letzter_status`, `letzte_meldung`, `fehler` | letzte Antwort von Fundus (Statuscode, `meldung`, `fehler` je Feld) |
| `fundus_eingang` | `eingang` aus der Antwort |
| `fundus_stand` | letzter `stand` |
| `fundus_daten` | letzte Stand-Antwort komplett (für Anzeige: `antragsnummer`, `bewilligt`, `ausgezahlt`, Fristen, `grund`) |
| `geaendert_am_fundus` | `geaendert_am` aus dem Stand |
| `zuletzt_abgefragt` | Zeitpunkt der letzten Stand-Abfrage |

**Warum einfrieren:** Fundus erkennt Wiederholungen an einer Prüfsumme über Inhalt und Dateien. Wer bei jedem Versuch das JSON neu baut, riskiert eine Abweichung (andere Zahl, neues Feld) und bekommt `409` statt `200`. Darum entsteht `inhalt` einmal beim Beschluss und geht bei jeder Wiederholung Byte für Byte gleich raus. Neu gebaut wird er nur nach `422` oder `abgewiesen`, nach einer Berichtigung.

## 5. Zuordnung der Felder

Der Agent legt eine Tabelle „Feld in Fundus ← Quelle auf der Plattform“ an und baut daraus genau eine Funktion, die aus einem Antrag das JSON erzeugt. Regeln:

- **Beträge** als Text mit Punkt und zwei Nachkommastellen erzeugen (`"1240.00"`), aus Cent-Werten oder Dezimaltypen. Nie über Gleitkommazahlen rechnen und nie JSON-Zahlen schicken.
- **Tage** als `JJJJ-MM-TT` in der Zeitzone Europe/Berlin.
- **Freiwillige Felder ohne Wert weglassen**, nicht als `""` schicken.
- **`externe_id`** ist die sichtbare Nummer des Antrags auf der Plattform, wenn sie zum Muster passt; sonst eine abgeleitete, feste Nummer.
- **`antragsteller.name`** immer gleich schreiben (z. B. „Beispiel-Gymnasium, Fachschaft Biologie“). Fundus erkennt Organisationen am genauen Namen wieder.
- **`ansprechpartner`** ist eine erwachsene Person. Gibt es auf der Plattform nur Schülerinnen oder Schüler als Einreichende, muss eine Lehrkraft als Ansprechperson erfasst werden.
- **`beschluss.stimmen.stimmberechtigt`** ist die Zahl der Vorstandsmitglieder, die abstimmen durften, nicht die Zahl der abgegebenen Stimmen.
- **`antragsart`** nur aus der zuletzt abgefragten Liste (Abschnitt 9). Die Plattform ordnet ihre eigenen Kategorien diesen Schlüsseln zu.
- **`link`** auf die Seite des Antrags auf der Plattform (`https://`), wenn es eine gibt.
- **`anlagen`** immer ankündigen (Name und SHA-256 jeder Datei), wenn Dateien mitgehen.

## 6. Prüfen vor dem Senden

Bevor die Plattform eine Übergabe anlegt, prüft sie den Antrag selbst:

1. gegen das Schema `Foerderantrag` aus `openapi.yaml` (JSON Schema 2020-12, mit Formatprüfung),
2. gegen die Regeln unter `x-fundus-regeln` (Beträge, Stimmen, Daten, IBAN-Prüfziffer, Anlagen),
3. Anlagen: nur PDF, JPEG, PNG (am Inhalt erkennen), höchstens 10, je 10 MB, zusammen 25 MB.

Fehlt etwas, zeigt die Plattform dem Vorstand bzw. der Ansprechperson, was nachzutragen ist, und legt die Übergabe erst danach an. So kommen `422`-Antworten im Betrieb praktisch nicht vor. Kommen sie doch, gilt Fundus.

Die Plattform übergibt **keine Daten von Kindern**: keine Schülernamen in den Feldern, keine Klassenlisten, keine Fotos von Personen in den Anlagen. Wo die Plattform solche Inhalte hat, filtert sie sie vor der Übergabe heraus oder lässt sie vom Vorstand ausdrücklich bestätigen.

## 7. Zustände der Übergabe

```
Beschluss auf der Plattform
  └─► bereit ──senden──┬─ 201/200 ────────► uebergeben ──Stand abfragen──┬─ abgeschlossen/zurueckgezogen ─► erledigt
                       ├─ 429/5xx/Netz ───► warten ──(später)──► senden   └─ abgewiesen ─► abgewiesen ─┐
                       ├─ 400/413/422 ────► berichtigen ─┐                                              │
                       │                                 └─ Mensch berichtigt, neues JSON ─► bereit ◄───┘
                       │                                    (dieselbe externe_id)
                       ├─ 409 ────────────► konflikt ── Mensch klärt mit dem Verein
                       └─ 401/403 ────────► angehalten ── nach Behebung weiter wie vorher (gleiches JSON)
```

| Zustand | Bedeutung | weiter mit |
|---|---|---|
| `bereit` | JSON und Anlagen eingefroren, noch nicht gesendet | Senden |
| `warten` | vorübergehender Fehler, nächster Versuch geplant | Senden zu `naechster_versuch` |
| `uebergeben` | Fundus hat angenommen (`201` oder `200`) | Stand abfragen |
| `berichtigen` | `422` oder `400`: Angaben fehlerhaft | ein Mensch berichtigt; neues JSON einfrieren; `bereit` |
| `konflikt` | `409`: unter der Nummer liegt ein anderer Inhalt | ein Mensch klärt mit dem Verein; nicht automatisch weiter |
| `abgewiesen` | Stand `abgewiesen`; `grund` anzeigen | ein Mensch berichtigt; neues JSON einfrieren, **dieselbe** `externe_id`; `bereit` |
| `erledigt` | Stand `abgeschlossen` oder `zurueckgezogen` | keine Abfragen mehr |
| `angehalten` | `401` oder `403` | Betreiber benachrichtigen; nach Behebung alle angehaltenen Übergaben wieder `bereit` bzw. `uebergeben` |

## 8. Senden und Wiederholen

- **Senden:** ohne Anlagen `POST {FUNDUS_URL}/foerderantraege` mit `Content-Type: application/json` und dem eingefrorenen Text als Rumpf. Mit Anlagen `multipart/form-data`: Teil `antrag` (der eingefrorene Text), je Datei ein Teil `anlagen[]` mit Dateiname.
- **Zeitüberschreitung:** 60 Sekunden mit Anlagen, sonst 15. Eine Zeitüberschreitung heißt nicht, dass nichts angekommen ist. Darum einfach genauso wiederholen; Fundus antwortet dann `200`.
- **Statuscodes:**

| Antwort | Zustand | Handlung |
|---|---|---|
| `201`, `200` | `uebergeben` | `eingang` und `stand` speichern |
| `400` | `berichtigen` | Meldung speichern, Betreiber benachrichtigen (Programmfehler auf der Plattform) |
| `401`, `403` | `angehalten` | alle Aufrufe stoppen, Betreiber benachrichtigen |
| `409` | `konflikt` | Verein und Betreiber benachrichtigen |
| `413` | `berichtigen` | Anlagen zu groß |
| `422` | `berichtigen` | `fehler` je Feld anzeigen |
| `429` | `warten` | `naechster_versuch` = jetzt + `Retry-After` |
| `5xx`, Netzfehler, Zeitüberschreitung | `warten` | Abstand 1 min, 5 min, 30 min, danach stündlich; nach 24 Stunden zusätzlich den Betreiber benachrichtigen, aber weiter versuchen |

- **Nur einer sendet:** Der Job, der Übergaben sendet, darf dieselbe Übergabe nicht parallel zweimal senden (Sperre je Übergabe). Fundus würde zwar richtig antworten, aber das verbraucht Aufrufe.
- **Statuscode zuerst:** Fehler vor der eigentlichen Schnittstelle (Proxy, Wartung) haben nicht immer den Rumpf `{"meldung": …}`. Die Plattform wertet den Statuscode aus und liest `meldung` und `fehler` nur, wenn sie da sind.

## 9. Abfragen

- **Stand:** etwa stündlich `GET {FUNDUS_URL}/foerderantraege/{externe_id}` für alle Übergaben in `uebergeben` (auch mit gespeichertem Stand außer `abgeschlossen`/`zurueckgezogen`). Die Abfragen über die Stunde verteilen. Zusätzlich darf die Plattform den Stand sofort abfragen, wenn jemand die Antragsseite öffnet, höchstens einmal je Minute und Antrag.
  - `stand` `abgewiesen` → Zustand `abgewiesen`, `grund` anzeigen.
  - `stand` `abgeschlossen` oder `zurueckgezogen` → `erledigt`.
  - Unbekannter `stand` → speichern und als „beim Verein in Bearbeitung“ anzeigen, kein Fehler.
  - `404` für eine übergebene Nummer → Betreiber benachrichtigen (dürfte nicht vorkommen: falsches Token oder falsche Instanz).
- **Antragsarten:** einmal täglich `GET {FUNDUS_URL}/antragsarten`, Ergebnis zwischenspeichern. Fällt eine Antragsart weg, die die Plattform nutzt, den Betreiber benachrichtigen.
- **Budget:** Fundus erlaubt 30 Aufrufe je Minute und Absender. Alle Jobs der Plattform zusammen bleiben darunter, mit Abstand (z. B. höchstens 20 je Minute). Bei `429` den ganzen Abfrage-Job bis `Retry-After` pausieren.

## 10. Anzeige auf der Plattform

Beim Antrag sieht der Vorstand (und, wenn gewünscht, die Ansprechperson):

| Zustand / Stand | Anzeige |
|---|---|
| `bereit`, `warten` | „Wird an die Vereinsverwaltung übergeben“ |
| `berichtigen` | „Übergabe fehlgeschlagen – bitte ergänzen:“ und die Meldungen je Feld |
| `konflikt`, `angehalten` | „Übergabe gestört – der Betreiber ist informiert“ |
| `eingegangen` | „Bei der Vereinsverwaltung eingegangen“ |
| `abgewiesen` | „Von der Vereinsverwaltung zurückgegeben:“ und `grund` |
| `uebernommen` | „Übernommen, Aktenzeichen {antragsnummer}“ |
| `zusage_versandt` | „Zusage verschickt“ |
| `teilweise_ausgezahlt`, `ausgezahlt` | „{ausgezahlt} von {bewilligt} € ausgezahlt, zuletzt am {zuletzt_ausgezahlt_am}“ |
| `verwendungsnachweis_offen` | „Verwendungsnachweis bis {verwendungsnachweis_bis} erwartet“ |
| `verwendungsnachweis_geprueft`, `abgeschlossen` | „Abgeschlossen“ |
| `zurueckgezogen` | „Zurückgezogen“ |
| unbekannt | „Beim Verein in Bearbeitung“ |

## 11. Sicherheit und Protokolle

- Das Token nur in der Kopfzeile `Authorization: Bearer …`, nie in Adressen, nie in Logs, nie in Fehlermeldungen an Nutzer.
- In Logs keine IBAN und keine kompletten Anfragen. Es genügen `externe_id`, Statuscode, `eingang`, `stand` und Feldnamen aus `fehler`.
- Nur HTTPS; Zertifikate prüfen, nie abschalten.
- Ein Token-Wechsel in Fundus lässt das alte Token einige Tage weiter gelten. Die Plattform muss ein neues Token ohne Neuinstallation übernehmen können (Konfiguration neu laden).

## 12. Abnahmetests

Gegen die **Testinstanz** von Fundus mit einem Testtoken, Nummern mit `TEST-` und erfundenen Daten (Beispiel-IBAN `DE89 3704 0044 0532 0130 00`). Jeder Test hat ein erwartetes Ergebnis; fertig ist die Anbindung, wenn alle grün sind. Wo ein Mensch in Fundus etwas tun muss (übernehmen, ablehnen), steht das dabei.

| Nr. | Test | erwartet |
|---|---|---|
| 1 | `GET /antragsarten` | `200`, Liste mit `schluessel`/`bezeichnung`; Plattform speichert sie |
| 2 | `beispiele/antrag-minimal.json` (neue `externe_id`) als JSON senden | `201`, `stand` = `eingegangen`; Zustand `uebergeben` |
| 3 | Test 2 noch einmal mit genau demselben Text | `200`, gleicher `eingang` |
| 4 | Test 2 mit derselben `externe_id`, aber anderem `titel` | `409`; Zustand `konflikt`; Benachrichtigung |
| 5 | `beispiele/antrag-vollstaendig.json` mit `beispiele/Angebot.pdf` als multipart | `201` |
| 6 | wie 5, aber in `anlagen` eine falsche SHA-256 | `422`, Fehler unter `anlagen` |
| 7 | wie 5, aber eine Textdatei als `Angebot.pdf` | `422`, Fehler unter `anlagen` |
| 8 | Antrag mit `beschluss.ergebnis` = `teilbewilligt` und Betrag = beantragter Betrag | `422`, Fehler unter `beschluss.betrag` |
| 9 | Antrag mit ungültiger IBAN | `422`, Fehler unter `auszahlung.iban` |
| 10 | Betrag als JSON-Zahl | darf die Plattform gar nicht erzeugen; ihre eigene Prüfung (Abschnitt 6) schlägt an |
| 11 | Aufruf mit falschem Token | `401`; Zustand `angehalten`; keine weiteren Aufrufe |
| 12 | Verein sperrt die Schnittstelle in Fundus, Plattform sendet | `403`; `angehalten`. Verein entsperrt, Plattform setzt fort |
| 13 | Netz trennen oder `FUNDUS_URL` auf eine nicht erreichbare Adresse, senden | `warten`, Wiederholung nach Plan; nach Wiederherstellung `201` oder `200` |
| 14 | 35 Aufrufe in einer Minute | spätestens ab dem 31. `429`; Plattform hält `Retry-After` ein |
| 15 | Verein lehnt einen Testeingang in Fundus mit Grund ab; Plattform fragt Stand ab | `stand` = `abgewiesen` mit `grund`; Zustand `abgewiesen`; nach Berichtigung gleiche `externe_id` erneut gesendet → `201` mit neuem `eingang` |
| 16 | Verein übernimmt einen Testeingang in Fundus; Plattform fragt Stand ab | `stand` = `uebernommen`, `antragsnummer` gesetzt, `bewilligt` = Betrag, `ausgezahlt` = `"0.00"` |
| 17 | `GET /foerderantraege/TEST-GIBTS-NICHT` | `404` |
| 18 | Logs der Plattform nach allen Tests durchsuchen | kein Token, keine IBAN |

## 13. Nicht tun

- Keine abgelehnten oder offenen Anträge senden.
- Keine Daten von Kindern senden.
- Den Inhalt nach dem Senden nicht ändern und unter derselben Nummer neu senden (außer nach `422` oder `abgewiesen`).
- Keine Aufrufe vom Browser aus; nur vom Server der Plattform.
- Keine Annahmen über Felder, die nicht in `openapi.yaml` stehen. Fundus ignoriert unbekannte Felder; sie kommen beim Verein nicht an.
