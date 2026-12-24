# XML-Schemas für Lastschriftdateien

Fundus prüft jede erzeugte Lastschriftdatei vor dem Speichern gegen das Schema ihres Formats (`App\Lastschrift\Pain008::pruefen`, Fachkonzept 8.3 Schritt 5). Die Dateien liegen hier unverändert, damit die Prüfung ohne Netz läuft (TOMs: nichts von fremden Servern laden).

| Datei | Format | Herausgeber | SHA-256 |
|---|---|---|---|
| `pain.008.001.08_GBIC_4.xsd` | pain.008.001.08 (Vorgabe) | Deutsche Kreditwirtschaft, DFÜ-Abkommen Anlage 3 Version 3.7, gültig ab November 2023, Technical Validation Subset GBIC_4 für SEPA-Basis- und Firmenlastschrift | `456e2a63f0d260378459c08d7714eb385af8cfb6dab556fb3a49a17c2ebe3b0b` |
| `pain.008.001.02.xsd` | pain.008.001.02 | ISO 20022, Nachrichtenarchiv (SWIFTStandards Workstation, 08.01.2009) | `09b13e91fcde87f3153a4a417c866008fbc3d8a91706c0b24ff2bf4a18b56429` |

**Warum GBIC_4 statt ISO für .08:** Die deutschen Banken prüfen gegen die DK-Fassung. Sie ist strenger als das ISO-Schema, zum Beispiel beim Zeichensatz von Nachrichten-ID, Ende-zu-Ende-Referenz und Mandatsreferenz. Was hier durchgeht, nimmt die Bank formal an. Für pain.008.001.02 gibt die DK keine eigene GBIC-Fassung mehr heraus, darum das ISO-Original.

**Quelle:** Original bei der DK unter ebics.de (Datenformate, Anlage 3) bzw. im ISO-20022-Nachrichtenarchiv unter iso20022.org. Bezogen am 19.11.2026 über zwei voneinander unabhängige Open-Source-Projekte, die die Dateien unverändert mitführen; beide Kopien waren byte-gleich (GBIC_4) bzw. inhaltsgleich (ISO .02).

**Nutzungsrecht:** ISO-20022-Nachrichtendefinitionen und die DK-Schemas sind zur freien Verwendung veröffentlicht, damit Software standardkonforme Dateien erzeugen und prüfen kann. Sie sind keine Abhängigkeit im Sinn der SBOM und stehen nicht unter der EUPL von Fundus.

**Aktualisieren:** Neue Fassung der DK (z. B. Anlage 3 Version 3.8) herunterladen, Datei ersetzen, Tabelle oben mit Version und Prüfsumme anpassen, `php artisan test tests/Unit/Lastschrift` laufen lassen. Ein neues Format braucht zusätzlich einen Eintrag in `Pain008::FORMATE` und `Pain008::SCHEMAS` und im Vereinsparameter `lastschrift.dateiformat`.
