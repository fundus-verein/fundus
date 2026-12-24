# Hinweise für GitHub Copilot

Für dieses Repository gelten die Regeln in [`AGENTS.md`](../AGENTS.md) im Hauptverzeichnis: GoBD und DSGVO, Gültigkeitszeit und Änderungsprotokoll, Vereinsparameter statt hart codierter Werte, deutsche Bezeichner und Dokumentationspflichten. Bitte lies sie vor jeder Änderung und halte dich daran.

Kurz die wichtigsten:
- Keine echten Vereinsdaten und keine Geheimnisse ins Repository.
- Das Änderungsprotokoll nie umgehen. Festgeschriebenes wird nie geändert, sondern storniert oder mit Begründung korrigiert.
- Fachliche Werte sind Vereinsparameter (`resources/katalog/vereinsparameter.json`).
- Jede Migration vergibt der Anwendung ihre Rechte und schließt die Tabelle ans Protokoll an.
- Zu jeder Änderung gehört die passende Doku (eine Datei in `changelog.d/`, nie `CHANGELOG.md` selbst, und `docs/…`), die CI prüft das. Eine geänderte Maske braucht das Handbuch samt Screenshots.
