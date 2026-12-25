[Technik](architektur.md) › Schnittstelle für Förderanträge

# Schnittstelle für bewilligte Förderanträge

Diese Seite ist die Schnittstellenbeschreibung für den Betreiber der **Förderideen-Plattform**. Das ist eine Webseite, die der Verein betreibt: Schülerinnen, Schüler und Lehrkräfte bringen dort Förderideen ein, und der Vorstand stimmt im Umlauf darüber ab. Bewilligte Anträge schickt die Plattform an Fundus (Fachkonzept 13.3; 2.12.2026). In Fundus landen sie im Eingangskorb **Post & Dokumente › Formulare**. Dort übernimmt ein Mensch sie als Antrag mit Beschluss ([Handbuch](../handbuch/post-und-dokumente.md#förderanträge-der-förderideen-plattform)). Ein Eingang ändert nie von selbst Fachdaten (11.6).

Format und Verhalten sind gegen die Entwicklungsinstanz geprüft (2.12.2026). Die Beispiele unten sind echte Antworten, nur gekürzt.

**Für die Umsetzung auf der Plattform**, auch durch einen Coding-Agenten, gibt es im Ordner [schnittstelle-foerderantraege/](schnittstelle-foerderantraege/):

- [`AUFTRAG.md`](schnittstelle-foerderantraege/AUFTRAG.md): Arbeitsauftrag für die Gegenseite. Was zu klären, zu speichern und zu bauen ist, die Zustände einer Übergabe, Wiederholungen, Anzeige und 18 Abnahmetests.
- [`openapi.yaml`](schnittstelle-foerderantraege/openapi.yaml): OpenAPI 3.1 mit JSON-Schema für alle Anfragen und Antworten. Die Regeln über mehrere Felder stehen dort unter `x-fundus-regeln`.
- [`beispiele/`](schnittstelle-foerderantraege/beispiele/): drei gültige Anträge (vollständig mit Anlage, minimal, teilbewilligt als Sachförderung). Alle sind gegen das Schema und gegen Fundus geprüft.

Code: `routes/schnittstelle.php`, `app/Http/Controllers/Schnittstelle/Foerderantraege.php`, `app/Http/Middleware/SchnittstellenToken.php`, `app/Schnittstellen/` (`Foerderantragsformat` prüft die Felder, `Foerderantragseingang` nimmt an und meldet den Stand). Tabellen: `schnittstelle`, `formulareingang`, `formulareingang_anlage` ([Datenmodell](datenmodell.md)).

## Inhalt

1. [Grundsätze](#grundsätze)
2. [Zugang und Sicherheit](#zugang-und-sicherheit)
3. [Allgemeine Regeln für alle Aufrufe](#allgemeine-regeln-für-alle-aufrufe)
4. [Übersicht der Aufrufe](#übersicht-der-aufrufe)
5. [Antragsarten abfragen](#antragsarten-abfragen)
6. [Antrag einreichen](#antrag-einreichen)
7. [Das Format fundus.foerderantrag/1](#das-format-fundusfoerderantrag1)
8. [Anlagen](#anlagen)
9. [Wiederholen, Doppelte und Berichtigungen](#wiederholen-doppelte-und-berichtigungen)
10. [Stand abfragen](#stand-abfragen)
11. [Fehler und Statuscodes](#fehler-und-statuscodes)
12. [Empfohlener Ablauf auf der Plattform](#empfohlener-ablauf-auf-der-plattform)
13. [Beispiele mit curl](#beispiele-mit-curl)
14. [Testen](#testen)
15. [Versionen und Änderungen](#versionen-und-änderungen)
16. [Was Fundus daraus macht](#was-fundus-daraus-macht)
17. [Datenschutz](#datenschutz)

## Grundsätze

- **Nur bewilligte und teilbewilligte Anträge.** Der Beschluss im Umlauf auf der Plattform ist verbindlich. Fundus übernimmt ihn als Beschluss des Vorstands. Abgelehnte, vertagte oder noch offene Anträge schickt die Plattform nicht; die Schnittstelle weist sie ab.
- **Keine Schülerdaten.** Antragsteller ist immer die Schule oder Fachschaft (eine Organisation). Dazu kommt eine erwachsene Ansprechperson: Lehrkraft, Schulleitung, Eltern oder sonstige. Eine Rolle „Schüler“ gibt es nicht. Namen von Kindern, Klassenlisten und Fotos von Personen gehören weder in die Felder noch in die Anlagen.
- **Die IBAN kommt mit**, weil der Antrag schon bewilligt ist (13.7: Bankdaten erst nach der Bewilligung). Fundus speichert sie verschlüsselt. Die Bankverbindung legt Fundus erst an, wenn ein Mensch mit dem Recht dazu es bestätigt.
- **Fundus ruft die Plattform nie auf.** Die Plattform fragt den Stand selbst ab (Abfrage statt Webhook). So braucht Fundus keinen Zugang ins Internet und kein zweites Geheimnis, und nichts geht verloren, wenn die Plattform gerade nicht erreichbar ist.
- **Ein Aufruf, ein vollständiger Antrag.** Angaben und Anlagen kommen zusammen in einem Aufruf. Entweder Fundus nimmt alles an oder nichts. Halbe Anträge gibt es nicht.
- **Nach dem Eingang ändert die Plattform nichts mehr.** Korrekturen klärt sie mit dem Verein. Lehnt der Verein den Eingang ab, schickt die Plattform ihn berichtigt neu (siehe [Wiederholen](#wiederholen-doppelte-und-berichtigungen)).

## Zugang und Sicherheit

| | |
|---|---|
| Adresse | `https://<Portaladresse>/portal/api/v1/…`. Die Verwaltung bleibt von außen unerreichbar; darum liegt die Schnittstelle unter `/portal`, das der Reverse-Proxy der Vereinswebsite an Fundus weiterreicht. Nur HTTPS. |
| Anmeldung | Kopfzeile `Authorization: Bearer <Token>` bei **jedem** Aufruf. Kein Cookie, keine Sitzung, kein CSRF-Token. Das Token gehört nie in die Adresse, weil Adressen in Logs von Proxys landen. |
| Token | Fundus erzeugt das Token unter **Verwaltung › Zugang › Schnittstellen** (Rolle Administrator oder Vorsitz). Dort lässt es sich jederzeit anzeigen und kopieren. Aufbau: `fundus_` und 43 Zeichen Base64url (256 Zufallsbits), zusammen 50 Zeichen. Fundus speichert es verschlüsselt und sucht es über seinen SHA-256-Wert. Im Änderungsprotokoll steht es nie. |
| Zweck | Ein Token gilt nur für einen Zweck, hier `foerderantraege`. Ein Token für einen anderen Zweck bekommt `403`. |
| Token wechseln | **Neues Token erzeugen** in der Verwaltung. Das bisherige Token gilt danach noch die eingestellte Zahl Tage (Vorgabe 7, möglich 0 bis 90). In dieser Zeit funktionieren beide, damit die Plattform ohne Ausfall umstellt. Danach antwortet Fundus auf das alte mit `401`. |
| Sperren | Die Verwaltung kann eine Schnittstelle sperren, etwa wenn das Token abhandengekommen ist. Jeder Aufruf bekommt dann `403`, bis sie entsperrt wird. |
| Absender | Optional lässt Fundus nur bestimmte Adressen oder Netze zu (`203.0.113.5`, `203.0.113.0/24`, auch IPv6). Maßgeblich ist die Adresse, mit der die Plattform beim Reverse-Proxy des Vereins ankommt, also ihre ausgehende Adresse. Andere Absender bekommen `403`. |
| Drosselung | 30 Aufrufe je Minute und Absendernetz (IPv4: die einzelne Adresse, IPv6: das /64-Netz). Die Drosselung greift **vor** der Tokenprüfung und zählt darum auch abgewiesene Aufrufe mit, damit niemand Tokens durchprobieren kann. Über der Grenze kommt `429` mit `Retry-After` (Sekunden). |
| Sichtbarkeit | Jeder Aufruf mit gültigem Token setzt in der Verwaltung „Zuletzt benutzt“ (Zeitpunkt und Adresse). Die Verwaltung sieht auch die Zahl der Eingänge je Schnittstelle. |

Die Plattform bewahrt das Token wie ein Kennwort auf: nur auf dem Server, nie im Browser, nie in einem Repository.

## Allgemeine Regeln für alle Aufrufe

- **Zeichensatz:** UTF-8. Eingaben mit NUL-Byte oder ungültigem UTF-8 weist Fundus mit `400` ab, bevor es sie prüft.
- **Format:** Anfragen und Antworten sind JSON. Antworten haben `Content-Type: application/json` und `Cache-Control: no-store`. Die Plattform soll Antworten nicht zwischenspeichern; sie enthalten Stand und Beträge.
- **Beträge** sind Text mit Punkt und höchstens zwei Nachkommastellen: `"1240.00"`, `"50"`, `"12.5"`. Erlaubt sind bis zu neun Stellen vor dem Punkt. Nie Komma, nie Tausenderpunkt, nie Gleitkommazahl. Fundus nimmt im Moment auch JSON-Zahlen an, darauf soll sich die Plattform aber nicht verlassen: Zahlen verlieren Nachkommastellen (`1240.10` wird zu `1240.1`) und ändern die Prüfsumme für Wiederholungen. Antworten enthalten Beträge immer mit zwei Nachkommastellen.
- **Tage** im Format `JJJJ-MM-TT`. „Heute“ und „in der Zukunft“ beziehen sich auf die Uhrzeit des Vereins (Europe/Berlin).
- **Zeitpunkte** in Antworten nach ISO 8601 mit Zeitzone, z. B. `2026-12-02T13:31:59+01:00`.
- **Leere Werte:** Fehlt ein freiwilliges Feld, darf es weggelassen werden oder `null` sein. Ein leerer Text `""` zählt wie ein fehlender Wert; Leerzeichen am Anfang und Ende entfernt Fundus. Bei Pflichtfeldern führt beides zu `422`.
- **Unbekannte Felder** ignoriert Fundus. Sie gehen aber in die Prüfsumme für Wiederholungen ein (siehe unten).
- **Fehlermeldungen** sind deutsch und für Menschen geschrieben. Die Plattform wertet den Statuscode und die Feldnamen aus, nicht den Text der Meldung.

## Übersicht der Aufrufe

| Aufruf | Zweck | Erfolg |
|---|---|---|
| `GET /portal/api/v1/antragsarten` | erlaubte Werte für `antragsart` | `200` |
| `POST /portal/api/v1/foerderantraege` | bewilligten Antrag einreichen | `201` neu, `200` Wiederholung |
| `GET /portal/api/v1/foerderantraege/{externe_id}` | Stand eines eingereichten Antrags | `200` |

## Antragsarten abfragen

`GET /portal/api/v1/antragsarten`

Liefert die Antragsarten, die heute gelten, in der Reihenfolge, die der Verein eingestellt hat. Der Verein pflegt die Liste in Fundus; sie kann sich ändern. Die Plattform fragt sie darum regelmäßig ab (etwa täglich) oder vor dem Einreichen, statt sie fest einzubauen.

```json
{
  "antragsarten": [
    { "schluessel": "projektfoerderung", "bezeichnung": "Projektförderung" },
    { "schluessel": "sachfoerderung", "bezeichnung": "Sachförderung" },
    { "schluessel": "kleinfoerderung", "bezeichnung": "Kleinförderung" },
    { "schluessel": "sonstiges", "bezeichnung": "Sonstiges Anliegen" }
  ]
}
```

Ins Feld `antragsart` kommt der `schluessel`. Die `bezeichnung` ist nur zur Anzeige da.

## Antrag einreichen

`POST /portal/api/v1/foerderantraege`

Es gibt zwei Formen. Fundus erkennt sie an `Content-Type`:

| Form | `Content-Type` | Inhalt |
|---|---|---|
| ohne Anlagen | `application/json` | Der Rumpf ist das JSON-Objekt nach [fundus.foerderantrag/1](#das-format-fundusfoerderantrag1). |
| mit Anlagen | `multipart/form-data` | Der Teil `antrag` enthält dasselbe JSON als Text, die Dateien kommen als Teile `anlagen[]` (eine einzelne Datei darf auch `anlagen` heißen). |

Fehlt der richtige `Content-Type`, ist der Rumpf kein gültiges JSON oder ist das JSON kein Objekt (sondern z. B. eine Liste), antwortet Fundus mit `400`.

Fundus prüft in dieser Reihenfolge und hört beim ersten Schritt mit Fehlern auf:

1. Token, Zweck, Sperre, Absender (`401`, `403`)
2. die Einzelfelder (`422`)
3. die Regeln über mehrere Felder (`422`, siehe [Regeln über mehrere Felder](#regeln-über-mehrere-felder))
4. die Anlagen (`422`)
5. ob die Nummer schon eingegangen ist (`200` oder `409`)

Danach legt Fundus den Antrag an und antwortet mit `201`. Die Antwort hat denselben Aufbau wie beim [Stand](#stand-abfragen):

```json
{ "externe_id": "2026-K7M2-Q4TX", "eingang": 42, "eingegangen_am": "2026-12-02T13:31:59+01:00", "stand": "eingegangen" }
```

`eingang` ist die Nummer des Eingangs in Fundus. Die Plattform kann sie speichern und dem Verein bei Rückfragen nennen. `eingegangen_am` ist der Zeitpunkt, zu dem Fundus den Antrag angenommen hat, nicht das Feld `eingegangen_am` des Antrags.

## Das Format fundus.foerderantrag/1

### Vollständiges Beispiel

```json
{
  "schema": "fundus.foerderantrag/1",
  "externe_id": "2026-K7M2-Q4TX",
  "antragsart": "sachfoerderung",
  "titel": "Zwei Mikroskope für die Biologie-AG",
  "beschreibung": "Zwei zusätzliche Mikroskope für AG und Unterricht.",
  "begruendung": "Die AG wächst; ein Mikroskop reicht nicht mehr.",
  "eingegangen_am": "2026-11-20",
  "link": "https://ideen.example.org/antrag/2026-K7M2-Q4TX",
  "antragsteller": {
    "name": "Beispiel-Gymnasium, Fachschaft Biologie",
    "empfaengerart": "koerperschaft",
    "strasse": "Schulstraße", "hausnummer": "1", "plz": "68159", "ort": "Mannheim"
  },
  "ansprechpartner": {
    "vorname": "Rita", "nachname": "Beispiel", "email": "rita.beispiel@example.org",
    "telefon": "0621 000000", "rolle": "lehrkraft"
  },
  "betrag_beantragt": "1240.00",
  "kosten_gesamt": "1440.00",
  "zielgruppe": "Biologie-AG, Klassen 7 bis 10",
  "finanzierungsplan": "200 € aus dem Schuletat, Rest Förderverein",
  "zeitraum": { "ab": "2027-01-01", "bis": "2027-07-31" },
  "beschluss": {
    "ergebnis": "bewilligt",
    "betrag": "1240.00",
    "gefasst_am": "2026-12-01",
    "verfahren": "umlauf",
    "stimmen": { "ja": 5, "nein": 0, "enthaltung": 1, "stimmberechtigt": 6 },
    "auflagen": "Rechnungen bitte an den Verein.",
    "frist_verwendungsnachweis": "2027-09-30"
  },
  "auszahlung": {
    "weg": "ueberweisung",
    "kontoinhaber": "Stadt Mannheim",
    "iban": "DE89 3704 0044 0532 0130 00",
    "bic": "COBADEFFXXX",
    "verwendungszweck": "Beispiel-Gymnasium Biologie"
  },
  "anlagen": [
    { "name": "Angebot.pdf", "sha256": "3f0c…64 Hexzeichen…" }
  ]
}
```

Das kleinste gültige Objekt hat nur die Pflichtfelder: `schema`, `externe_id`, `antragsart`, `titel`, `beschreibung`, `eingegangen_am`, `antragsteller` (mit `name` und `empfaengerart`), `ansprechpartner` (mit `vorname`, `nachname`, `email`, `rolle`), `betrag_beantragt`, `beschluss` (mit `ergebnis`, `betrag`, `gefasst_am`, `verfahren` und allen vier `stimmen`) und `auszahlung.weg`. Bei einer Überweisung kommen `kontoinhaber` und `iban` dazu.

### Felder

„Text ≤ n“ heißt: Text mit höchstens n Zeichen.

**Kopf**

| Feld | Pflicht | Typ | Regel |
|---|---|---|---|
| `schema` | ja | Text | genau `fundus.foerderantrag/1` |
| `externe_id` | ja | Text | Nummer des Antrags auf der Plattform. 1 bis 100 Zeichen aus `A–Z a–z 0–9 . _ -`, das erste Zeichen ein Buchstabe oder eine Ziffer. Groß- und Kleinschreibung zählen. Je Schnittstelle eindeutig. |
| `antragsart` | ja | Text | ein `schluessel` aus [`GET …/antragsarten`](#antragsarten-abfragen) |
| `titel` | ja | Text ≤ 200 | |
| `beschreibung` | ja | Text ≤ 5000 | Zeilenumbrüche bleiben erhalten. |
| `begruendung` | | Text ≤ 5000 | Fundus hängt sie unter „Begründung:“ an die Beschreibung an. |
| `eingegangen_am` | ja | Tag | Tag, an dem der Antrag auf der Plattform einging. Nicht in der Zukunft. |
| `link` | | Text ≤ 500 | `https://`-Adresse des Antrags auf der Plattform. Sieht nur der Vorstand. |

**Antragsteller** (`antragsteller`, Pflicht): die Schule oder Fachschaft

| Feld | Pflicht | Typ | Regel |
|---|---|---|---|
| `name` | ja | Text ≤ 200 | Name der Organisation. Fundus schlägt bei der Übernahme eine vorhandene Organisation mit genau diesem Namen vor (Groß- und Kleinschreibung egal). Ein gleichbleibender Name hilft also. |
| `empfaengerart` | ja | Text | `koerperschaft` (Körperschaft oder öffentliche Hand, der Normalfall bei Schulen) oder `einzelperson_gruppe` (Fachkonzept 13.9) |
| `strasse` | | Text ≤ 120 | |
| `hausnummer` | | Text ≤ 20 | |
| `plz` | | Text ≤ 10 | |
| `ort` | wenn `strasse` | Text ≤ 100 | |

**Ansprechperson** (`ansprechpartner`, Pflicht): eine erwachsene Person

| Feld | Pflicht | Typ | Regel |
|---|---|---|---|
| `vorname`, `nachname` | ja | Text ≤ 100 | |
| `email` | ja | Text ≤ 254 | gültige E-Mail-Adresse. Fundus speichert sie in Kleinbuchstaben. An sie gehen später Zusage und Rückfragen. |
| `telefon` | | Text ≤ 40 | |
| `rolle` | ja | Text | `lehrkraft`, `schulleitung`, `eltern` oder `sonstige` |

**Vorhaben**

| Feld | Pflicht | Typ | Regel |
|---|---|---|---|
| `betrag_beantragt` | ja | Betrag | größer 0 |
| `kosten_gesamt` | | Betrag | Gesamtkosten des Vorhabens, wenn andere mitfinanzieren |
| `zielgruppe` | | Text ≤ 200 | |
| `finanzierungsplan` | | Text ≤ 3000 | |
| `zeitraum.ab` | wenn `zeitraum.bis` | Tag | |
| `zeitraum.bis` | | Tag | nicht vor `zeitraum.ab` |

**Beschluss** (`beschluss`, Pflicht)

| Feld | Pflicht | Typ | Regel |
|---|---|---|---|
| `ergebnis` | ja | Text | `bewilligt` oder `teilbewilligt`. Andere Werte (z. B. `abgelehnt`) weist Fundus ab. |
| `betrag` | ja | Betrag | bewilligter Betrag, größer 0 |
| `gefasst_am` | ja | Tag | nicht vor `eingegangen_am`, nicht in der Zukunft |
| `verfahren` | ja | Text | `umlauf` oder `sitzung` |
| `stimmen.ja` | ja | ganze Zahl | 1 bis 99 |
| `stimmen.nein` | ja | ganze Zahl | 0 bis 99 |
| `stimmen.enthaltung` | ja | ganze Zahl | 0 bis 99 |
| `stimmen.stimmberechtigt` | ja | ganze Zahl | 1 bis 99: Zahl der Vorstandsmitglieder, die abstimmen durften |
| `auflagen` | | Text ≤ 2000 | steht im Beschluss und in der Zusage |
| `frist_verwendungsnachweis` | | Tag | nicht vor `gefasst_am` |

**Auszahlung** (`auszahlung`, Pflicht)

| Feld | Pflicht | Typ | Regel |
|---|---|---|---|
| `weg` | ja | Text | `ueberweisung` (Geld an den Empfänger) oder `sachfoerderung` (der Verein kauft selbst; dann keine Bankdaten) |
| `kontoinhaber` | bei Überweisung | Text ≤ 70 | so wie bei der Bank hinterlegt (bei Schulen oft der Schulträger) |
| `iban` | bei Überweisung | Text ≤ 42 | gültige Prüfziffer und Länge. Leerzeichen sind erlaubt, Fundus entfernt sie. |
| `bic` | | Text | 8 oder 11 Zeichen. Fundus speichert sie in Großbuchstaben. |
| `verwendungszweck` | | Text ≤ 140 | |

Bei `weg` = `sachfoerderung` übernimmt Fundus mitgeschickte Bankdaten nicht.

**Anlagen-Ankündigung** (`anlagen`, freiwillig): siehe [Anlagen](#anlagen)

| Feld | Pflicht | Typ | Regel |
|---|---|---|---|
| `anlagen` | | Liste | höchstens 10 Einträge |
| `anlagen[].name` | ja | Text ≤ 200 | Dateiname zur Anzeige |
| `anlagen[].sha256` | ja | Text | SHA-256 der Datei, 64 Zeichen, nur Kleinbuchstaben `0–9 a–f` |

### Regeln über mehrere Felder

Diese Regeln prüft Fundus erst, wenn alle Einzelfelder stimmen. Ein Antrag mit Fehlern in beiden Stufen bekommt also zuerst nur die Meldungen zu den Einzelfeldern.

| Regel | Feld in der Fehlermeldung |
|---|---|
| Bei `bewilligt` ist `beschluss.betrag` höchstens `betrag_beantragt`. | `beschluss.betrag` |
| Bei `teilbewilligt` ist `beschluss.betrag` kleiner als `betrag_beantragt`. | `beschluss.betrag` |
| `ja` + `nein` + `enthaltung` ist höchstens `stimmberechtigt`. | `beschluss.stimmen` |
| Es gibt mehr Ja- als Nein-Stimmen. | `beschluss.stimmen` |

Ob der Beschluss nach der Satzung gültig ist (z. B. ob im Umlauf alle zustimmen müssen, § 32 Abs. 3 BGB), prüft die Schnittstelle **nicht**. Das prüft der Mensch bei der Übernahme in Fundus (siehe [Was Fundus daraus macht](#was-fundus-daraus-macht)). Ein Antrag, der hier angenommen wird, kann dort also noch zurückgehen.

## Anlagen

- **Erlaubte Typen:** PDF, JPEG und PNG. Fundus erkennt den Typ am Inhalt, nicht an der Endung oder am angegebenen `Content-Type`.
- **Grenzen:** höchstens 10 Dateien, je Datei höchstens 10 MB, zusammen höchstens 25 MB. Der Reverse-Proxy kann bei sehr großen Aufrufen schon vorher mit `413` abbrechen.
- **Dateinamen:** Fundus übernimmt den Dateinamen aus dem multipart-Teil ohne Pfad und ohne Steuerzeichen.
- **Ankündigung:** Steht im JSON die Liste `anlagen`, müssen die mitgeschickten Dateien genau dazu passen: gleiche Anzahl und gleiche SHA-256-Werte, die Reihenfolge ist egal. Sonst kommt `422`. Ohne Liste nimmt Fundus die mitgeschickten Dateien ungeprüft gegen die Ankündigung an. Die Plattform sollte die Liste mitschicken: Dann bemerkt Fundus, wenn unterwegs eine Datei verloren geht oder abgeschnitten wird.
- **Inhalt:** Anlagen sind Angebote, Kostenpläne, Skizzen. Keine Fotos von Kindern, keine Klassenlisten.

Fehler bei den Anlagen stehen in der `422`-Antwort unter dem Schlüssel `anlagen`, z. B. `"Die Datei „Skizze.pdf“ ist weder PDF noch JPEG- oder PNG-Bild."`.

## Wiederholen, Doppelte und Berichtigungen

Fundus bildet über jeden Antrag eine **Prüfsumme**: über das ganze JSON-Objekt (ohne die Liste `anlagen`) und die SHA-256-Werte der mitgeschickten Dateien.

- Die **Reihenfolge der Schlüssel** im JSON und die Reihenfolge der Dateien spielen keine Rolle.
- **Werte und ihre Typen** zählen: `"1240.00"`, `"1240"` und die Zahl `1240` sind drei verschiedene Inhalte. Unbekannte Felder zählen mit.
- Die Dateinamen zählen nicht, nur der Inhalt der Dateien.

Damit gilt für dieselbe `externe_id`:

| Lage | Antwort |
|---|---|
| Die Nummer ist neu. | `201`, Fundus legt den Eingang an. |
| Unter der Nummer liegt ein Eingang mit **derselben** Prüfsumme. | `200` mit dem aktuellen Stand. Fundus legt nichts doppelt an. Eine Wiederholung nach einer Zeitüberschreitung ist also harmlos. |
| Unter der Nummer liegt ein Eingang mit **anderer** Prüfsumme. | `409`. Fundus ändert nichts. |
| Der Verein hat den bisherigen Eingang **abgelehnt** (Stand `abgewiesen`). | Die Nummer ist wieder frei. Ein berichtigter Antrag unter derselben Nummer bekommt `201` und einen neuen `eingang`. |

Gleichzeitige Aufrufe mit derselben Nummer arbeitet Fundus nacheinander ab. Nur einer legt an, die anderen bekommen `200` oder `409`.

Die Plattform soll darum **denselben Antrag immer gleich erzeugen**: dieselben Felder, Beträge immer als Text im selben Format, dieselben Dateien. Ein Antrag, der sich nach dem Eingang auf der Plattform noch ändert (z. B. eine neue IBAN), geht nicht noch einmal über die Schnittstelle. Die Plattform meldet die Änderung dem Verein; der lehnt den Eingang ab oder trägt die Änderung selbst ein.

## Stand abfragen

`GET /portal/api/v1/foerderantraege/{externe_id}`

Die Plattform fragt den Stand ab, etwa stündlich für alle Anträge, die noch nicht erledigt sind, oder wenn jemand den Antrag auf der Plattform öffnet. Sie sieht nur Anträge, die über **ihr** Token eingingen. Gibt es mehrere Eingänge unter der Nummer (nach einer Ablehnung), zählt der laufende oder übernommene vor dem abgelehnten.

Die Antwort enthält nur, was die Plattform anzeigen soll: keine IBAN, keine internen Notizen, keine Namen von Vorstandsmitgliedern.

**Vor der Übernahme:**

```json
{ "externe_id": "2026-K7M2-Q4TX", "eingang": 42, "eingegangen_am": "2026-12-02T13:31:59+01:00", "stand": "eingegangen" }
```

**Abgelehnt:**

```json
{ "externe_id": "2026-K7M2-Q4TX", "eingang": 42, "eingegangen_am": "2026-12-02T13:31:59+01:00",
  "stand": "abgewiesen", "grund": "Die IBAN gehört nicht zur Schule; bitte mit korrigierter Bankverbindung neu schicken." }
```

**Nach der Übernahme:**

```json
{
  "externe_id": "2026-K7M2-Q4TX",
  "eingang": 42,
  "eingegangen_am": "2026-12-02T13:31:59+01:00",
  "stand": "teilweise_ausgezahlt",
  "antragsnummer": "A-2026-017",
  "bewilligt": "1240.00",
  "ausgezahlt": "700.00",
  "zuletzt_ausgezahlt_am": "2026-12-15",
  "verwendungsnachweis_bis": "2027-09-30",
  "geaendert_am": "2026-12-15T10:12:00+01:00"
}
```

| Feld | Wann | Inhalt |
|---|---|---|
| `externe_id`, `eingang`, `eingegangen_am`, `stand` | immer | wie beim Einreichen |
| `grund` | nur bei `abgewiesen` | Begründung des Vereins, für die Plattform lesbar |
| `antragsnummer` | ab `uebernommen` | Aktenzeichen des Antrags in Fundus. Damit kann sich die Plattform auf den Antrag beziehen, z. B. im Verwendungsnachweis. |
| `bewilligt` | ab `uebernommen` | bewilligter Betrag nach dem letzten Beschluss in Fundus. Kann vom geschickten Betrag abweichen, wenn der Vorstand ihn in Fundus geändert hat. |
| `ausgezahlt` | ab `uebernommen` | Summe der freigegebenen Auszahlungen, `"0.00"`, solange nichts geflossen ist |
| `zuletzt_ausgezahlt_am` | ab `uebernommen` | Tag der letzten Auszahlung oder `null` |
| `verwendungsnachweis_bis` | ab `uebernommen` | Frist für den Verwendungsnachweis oder `null` |
| `geaendert_am` | ab `uebernommen` | Zeitpunkt der letzten Statusänderung des Antrags in Fundus oder `null`. Ändert er sich nicht, hat sich am Stand nichts geändert. |

Die Felder ab `uebernommen` sind dann immer vorhanden, notfalls mit `null`.

**Werte von `stand`:**

| `stand` | Bedeutung | erledigt? |
|---|---|---|
| `eingegangen` | liegt im Eingangskorb, noch nicht übernommen | nein |
| `abgewiesen` | Der Verein hat den Eingang abgelehnt; `grund` sagt warum. Die Nummer ist wieder frei. | ja, bis zum berichtigten Neueingang |
| `uebernommen` | Antrag mit Beschluss in Fundus angelegt | nein |
| `zusage_versandt` | Zusage an die Ansprechperson verschickt | nein |
| `teilweise_ausgezahlt` | ein Teil des Geldes ist geflossen | nein |
| `ausgezahlt` | der ganze bewilligte Betrag ist geflossen | nein |
| `verwendungsnachweis_offen` | Fundus erwartet den Verwendungsnachweis | nein |
| `verwendungsnachweis_geprueft` | der Verwendungsnachweis ist geprüft | nein |
| `abgeschlossen` | der Antrag ist erledigt | ja |
| `zurueckgezogen` | der Antrag wurde zurückgezogen | ja |

Die Liste kann wachsen, weil Anträge in Fundus weitere Stände haben. Einen unbekannten Wert soll die Plattform ohne Fehler als „beim Verein in Bearbeitung“ anzeigen.

`404` heißt: Unter dieser Nummer ist über dieses Token nie etwas eingegangen. Ist die Nummer gar nicht nach dem Muster für `externe_id` gebaut, kommt ebenfalls `404`.

## Fehler und Statuscodes

Fehler aus der Schnittstelle selbst haben diesen Aufbau:

```json
{ "meldung": "Die Angaben sind unvollständig oder falsch.",
  "fehler": {
    "antragsart": ["Unbekannte Antragsart; die erlaubten Schlüssel liefert GET …/antragsarten."],
    "auszahlung.iban": ["Die IBAN stimmt nicht: Prüfziffer oder Länge passen nicht."]
  } }
```

`meldung` gibt es immer. `fehler` gibt es nur bei `422`: Der Schlüssel ist der Feldpfad mit Punkten (`beschluss.stimmen.ja`, `anlagen.0.sha256`, `anlagen`), der Wert eine Liste deutscher Meldungen.

| Status | Bedeutung | Was die Plattform tut |
|---|---|---|
| `200` | Stand, Antragsarten oder Wiederholung eines schon angenommenen Antrags | als Erfolg behandeln |
| `201` | Antrag angenommen | `eingang` speichern, Stand abfragen |
| `400` | kein JSON-Objekt, falscher `Content-Type` oder ungültige Zeichen | Fehler in der Plattform beheben, nicht wiederholen |
| `401` | Token fehlt, ist unbekannt oder abgelaufen (mit `WWW-Authenticate: Bearer realm="fundus"`) | Betreiber benachrichtigen, Token prüfen, nicht automatisch wiederholen |
| `403` | Schnittstelle gesperrt, Absenderadresse nicht erlaubt oder Token für einen anderen Zweck | Betreiber benachrichtigen, mit dem Verein klären |
| `404` | Nummer unbekannt (beim Stand) oder falsche Adresse | beim Stand: Antrag gilt als nicht eingegangen |
| `405` | falsche Methode (z. B. `PUT`) | Fehler in der Plattform |
| `409` | unter der Nummer liegt schon ein anderer Inhalt | nicht wiederholen, mit dem Verein klären |
| `413` | Aufruf zu groß (meist vom Reverse-Proxy) | Anlagen verkleinern |
| `422` | Angaben unvollständig oder falsch, Einzelheiten in `fehler` | Antrag auf der Plattform berichtigen, dann neu schicken |
| `429` | zu viele Aufrufe | nach `Retry-After` Sekunden wiederholen |
| `500`, `502`, `503`, `504` | Fehler in Fundus, Wartung oder Netz | später wiederholen, mit wachsendem Abstand (z. B. 1, 5, 30 Minuten, dann stündlich). Weil Wiederholungen harmlos sind, darf die Plattform genau denselben Antrag noch einmal schicken. |

Fehler, die vor der Schnittstelle entstehen (`404` für unbekannte Adressen, `405`, `413`, `429`, `5xx`), haben nicht den Aufbau mit `meldung`, sondern den allgemeinen von Laravel (`{"message": "…"}`) oder kommen als HTML vom Proxy. Die Plattform wertet darum zuerst den Statuscode aus.

## Empfohlener Ablauf auf der Plattform

1. **Beschluss gefasst:** Sobald der Umlauf auf der Plattform mit `bewilligt` oder `teilbewilligt` endet, baut die Plattform das JSON und hält es fest (gleiche Bytes für jede Wiederholung).
2. **Einreichen:** `POST …/foerderantraege`.
   - `201` oder `200`: Antrag als „an den Verein übergeben“ markieren, `eingang` speichern.
   - `422`: den Antrag als „Übergabe fehlgeschlagen“ markieren und die Meldungen anzeigen. Nach der Berichtigung neu schicken.
   - `409`: nicht wiederholen, Betreiber und Verein informieren.
   - `429`, `5xx`, Zeitüberschreitung: in eine Warteschlange legen und später genau so wiederholen.
   - `401`, `403`: anhalten und den Betreiber benachrichtigen. Weitere Versuche helfen nicht.
3. **Stand abfragen:** Für alle übergebenen Anträge, die noch nicht `abgeschlossen` oder `zurueckgezogen` sind, etwa stündlich `GET …/foerderantraege/{externe_id}`. Mit 30 Aufrufen je Minute reicht das für einige Hundert offene Anträge, wenn die Plattform die Abfragen über die Stunde verteilt.
4. **Abgewiesen:** `grund` anzeigen, den Antrag auf der Plattform berichtigen und unter derselben Nummer neu einreichen.
5. **Antragsarten:** einmal täglich `GET …/antragsarten` und die Auswahl auf der Plattform abgleichen.

## Beispiele mit curl

Das Token steht in einer Umgebungsvariablen, nicht in der Befehlszeile.

```bash
export FUNDUS=https://verein.example.org/portal/api/v1
export TOKEN=fundus_…   # aus Verwaltung › Zugang › Schnittstellen

# Antragsarten
curl -s -H "Authorization: Bearer $TOKEN" "$FUNDUS/antragsarten"

# Antrag ohne Anlagen
curl -s -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
     --data @antrag.json "$FUNDUS/foerderantraege"

# Antrag mit Anlagen: JSON als Teil „antrag“, Dateien als „anlagen[]“
curl -s -H "Authorization: Bearer $TOKEN" \
     --form-string "antrag=$(cat antrag.json)" \
     -F 'anlagen[]=@Angebot.pdf' -F 'anlagen[]=@Skizze.png' \
     "$FUNDUS/foerderantraege"

# SHA-256 für die Ankündigung in „anlagen“
sha256sum Angebot.pdf

# Stand
curl -s -H "Authorization: Bearer $TOKEN" "$FUNDUS/foerderantraege/2026-K7M2-Q4TX"
```

## Testen

- Für Tests legt der Verein in einer **Testinstanz** von Fundus eine eigene Schnittstelle an (z. B. „Förderideen-Plattform (Test)“). Testinstanz und echte Instanz haben verschiedene Tokens. Ein Testtoken funktioniert nie gegen die echte Instanz.
- Testanträge tragen erkennbare Nummern (z. B. `TEST-…`) und erfundene Daten. Als IBAN eignet sich die Beispiel-IBAN `DE89 3704 0044 0532 0130 00`.
- Was die Plattform prüfen sollte, bevor sie live geht: `201`, Wiederholung mit `200`, geänderter Inhalt mit `409`, ein `422` mit Feldmeldungen, Anlagen mit Ankündigung, Stand vor und nach der Übernahme, eine Ablehnung und das berichtigte Neueinreichen, `401` mit falschem Token, `429` bei vielen Aufrufen.
- In der Verwaltung sieht der Verein unter **Zuletzt benutzt**, ob die Aufrufe ankommen. Die Testanträge liegen im Eingangskorb und lassen sich dort ablehnen.

## Versionen und Änderungen

- Die Adresse trägt die Version der Schnittstelle (`/v1`), das JSON die Version des Formats (`schema`). Neue freiwillige Felder in Anfragen und neue Felder oder `stand`-Werte in Antworten kommen ohne neue Version. Die Plattform soll unbekannte Felder in Antworten darum ignorieren.
- Wird ein Feld Pflicht, entfällt eines oder ändert sich seine Bedeutung, gibt es eine neue Version (`fundus.foerderantrag/2` bzw. `/v2`). Die alte gilt dann noch eine angekündigte Übergangszeit weiter.
- Änderungen stehen im Änderungsverlauf von Fundus (`CHANGELOG.md`) und auf dieser Seite.

## Was Fundus daraus macht

1. Die Angaben landen als Dokument (XML, IBAN gekürzt) zusammen mit den Anlagen in der Ablage, Eingangsweg „Schnittstelle“. Der Eingang steht sofort als „bestätigt“ im Eingangskorb; statt des Bestätigungslinks der Formulare gilt das Token. Im Änderungsprotokoll steht die Quelle „Schnittstelle“ mit dem Namen der Plattform.
2. **Mit Beschluss übernehmen** legt Folgendes an: die Organisation (oder nimmt die vorhandene), den Antrag, eine Notiz mit Ansprechperson und Plattformnummer und den Beschluss des Vorstands mit Verfahren, Datum und Stimmen. Auf Wunsch legt Fundus auch die Bankverbindung an. Dabei prüft Fundus drei Dinge: die Regel für den Umlauf (Vereinsparameter `abstimmung.umlauf_alle_zustimmen`, § 32 Abs. 3 BGB), die Zahl der Stimmberechtigten gegen die Besetzung des Vorstands und das Fördervolumen. Weicht etwas ab, muss die übernehmende Person es ausdrücklich bestätigen; der Hinweis steht dann im Beschluss. Ist der Beschluss so nicht haltbar, lehnt sie den Eingang mit Grund ab (Stand `abgewiesen`).
3. Danach laufen Zusage, Auszahlung und Verwendungsnachweis wie bei jedem Antrag. Die Plattform sieht das über den Stand.

Harte Regeln in der Datenbank:
- Je Plattform ist die Nummer eindeutig, außer bei abgelehnten Eingängen.
- Herkunft und Prüfsumme eines Eingangs ändern sich nie.
- Token und Suchwerte stehen nie im Änderungsprotokoll, „zuletzt benutzt“ auch nicht (Rauschen).

## Datenschutz

Die Plattform betreibt der Verein selbst. Die Übergabe ist darum keine Übermittlung an Dritte, sondern ein weiterer Eingangsweg desselben Verantwortlichen ([VVT](../vvt/README.md), Baustein Förderanträge). Der Datenschutzhinweis auf der Plattform nennt die Weitergabe an die Vereinsverwaltung. Die Plattform überträgt nur, was oben steht, und keine Daten von Kindern. Sie löscht ihre Kopie nach eigener Frist; Fundus löscht nach den Fristen für Antragsunterlagen.
