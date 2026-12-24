## Was und warum

<!-- Was ändert sich, und warum? In ganzen Sätzen, so dass es auch ohne Code verständlich ist. -->

## Wie geprüft

<!-- Welche Tests, was von Hand ausprobiert? -->

- [ ] `composer bereit` ist nach dem letzten Commit grün (Pflicht, bevor der PR auf „bereit“ geht)

## Dokumentationspflichten (Fachkonzept 19.1)

- [ ] Changelog-Eintrag als eigene Datei in `changelog.d/` angelegt
- [ ] Handbuch (`docs/handbuch/`) samt neuer Screenshots, falls eine Maske oder ein Ablauf betroffen ist
- [ ] Fachkonzept (`docs/fachkonzept/`) samt Änderungshistorie, falls sich etwas Fachliches ändert
- [ ] Technische Doku (`docs/technik/`), z. B. Datenmodell bei Migrationen
- [ ] VVT-Bausteine / Schwellwertprüfung (`docs/vvt/`, `docs/datenschutz/`), falls personenbezogene Daten, Zwecke, Fristen oder Empfänger betroffen
- [ ] Verfahrensdokumentation (`docs/verfahrensdoku/`), falls steuerlich relevante Abläufe betroffen
- [ ] Abhängigkeiten geändert? Stückliste mit `composer sbom` neu erzeugt und committet; die CI prüft das und die Lizenzen.
- [ ] Nichts davon betroffen: Label `doku-nicht-betroffen` gesetzt und hier begründet
