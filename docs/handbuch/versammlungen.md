[Handbuch](README.md) › 8. Mitgliederversammlung

# 8. Mitgliederversammlung

Fundus begleitet die Mitgliederversammlung von der Planung über die Einladung und die Teilnehmerliste bis zu Ergebnissen und Protokoll. Abgestimmt wird vor Ort oder, bei einer hybriden oder virtuellen Versammlung, mit einem eigenen Werkzeug, das der Verein in den Vereinsparametern einträgt. Fundus hält die Ergebnisse fest.

## Versammlung planen

**Vorstand & Anträge › Versammlungen** listet die Versammlungen mit Termin, Art, Ort, Form, Stand, Zahl der Tagesordnungspunkte und Stimmberechtigten. Das **i** am Stand nennt, wer eingeladen hat und wann, und wann die Versammlung als durchgeführt festgehalten wurde.

<img src="bilder/versammlungen-liste.png" alt="Liste der Mitgliederversammlungen mit einer geplanten Versammlung">

**Neue Versammlung** fragt:

- **Art**: ordentliche oder außerordentliche Versammlung,
- **Termin, Beginn und Ort**,
- **Form**: Präsenz, hybrid (Präsenz und online) oder virtuell (nur online), bei hybrid und virtuell mit dem Zugangsweg,
- **Stichtag Stimmrecht**: Wer an diesem Tag stimmberechtigtes Mitglied ist, steht später auf der Teilnehmerliste.

Danach legt man die **Tagesordnung** an. Bis zur Einladung lässt sich alles ändern; danach nicht mehr, weil die Einladung verschickt ist.

## Versammlungsakte

Klick auf eine Versammlung öffnet die Akte. Oben steht die [Schrittleiste](grundlagen.md#schrittleiste) (Planen, Einladen, Durchführen, Ergebnisse und Protokoll, Abschließen) mit dem nächsten Schritt, darunter Einladung und Tagesordnung, darunter der Teilnehmerliste.

<img src="bilder/versammlungen-akte.png" alt="Versammlungsakte mit Tagesordnung, noch ohne Teilnehmerliste">

### Einladen

Die Einladung ist eine [Aussendung](post-und-dokumente.md#aussendungen) mit dem Zweck „Einladung zur Mitgliederversammlung“. Die Akte nennt danach, wann und von wem eingeladen wurde. Fundus prüft vorher, ob die Einladungsfrist aus der Satzung eingehalten ist und ob Ort, Zeit und Tagesordnung in der Vorlage stehen. Platzhalter wie `{{versammlung_datum}}`, `{{versammlung_ort}}` und `{{tagesordnung}}` füllt Fundus selbst. Mitglieder ohne E-Mail-Adresse bekommen einen Brief.

Kommt eine Einladungs-Mail zurück, legt Fundus von selbst einen Brief mit derselben Vorlage und denselben Anhängen in den [Briefstapel](post-und-dokumente.md). Die Akte nennt diese Personen und warnt, wenn die Einladungsfrist für sie gefährdet ist, weil der Brief zu spät zur Post geht oder die Anschrift fehlt. Dieselbe Warnung steht in der Arbeitsliste.

### Anträge von Mitgliedern

Stimmberechtigte können bis zur Antragsfrist (Vereinsparameter, Vorgabe 7 Tage vor der Versammlung) Anträge stellen, im [Portal](portal.md#mitgliederversammlung) oder auf anderem Weg; dann erfasst sie **Antrag erfassen** mit dem Tag des Eingangs. **Antrag entscheiden** lässt einen Antrag zu oder nicht zu. Nicht zulassen geht nur mit Begründung, ebenso das Zulassen nach Fristende. Vor der Einladung wird ein zugelassener Antrag ein Punkt der Tagesordnung. Nach der Einladung ist die Tagesordnung fest; der Antrag steht dann nur in der Akte, und ob die Versammlung ihn behandelt, richtet sich nach der Satzung.

Im [Mitgliederportal](portal.md#mitgliederversammlung) sehen Mitglieder die Einladung und können sich anmelden.

### Teilnehmerliste

Am oder nach dem Stichtag erzeugt **Teilnehmerliste erzeugen** die Liste aller Stimmberechtigten. Dazu kommen:

- **Gäste** ohne Stimmrecht mit Grund (z. B. Schulleitung),
- **Vollmachten**: Ein Mitglied lässt sich von einem anderen vertreten, bis zur Höchstzahl laut Satzung,
- je Person, ob sie **angemeldet** war und ob sie **anwesend** ist, vor Ort oder online.

Daraus ergibt sich die **Beschlussfähigkeit**.

### Ergebnisse und Protokoll

Zu jedem Tagesordnungspunkt mit Abstimmung erfasst man mit **Ergebnis erfassen** den Wortlaut des Antrags, die erforderliche Mehrheit und die Stimmen (vor Ort und online getrennt), bei einer Wahl auch Amt, Person und Amtszeit. Ein angenommener Antrag wird zum Beschluss mit der Kennung M (z. B. M-2026-001), eine Wahl zur [Besetzung](vorstand.md#besetzung-der-ämter).

**Stimmengleichheit:** Ohne besondere Regel ist ein Antrag bei gleich vielen Ja- und Nein-Stimmen abgelehnt. Sieht die Satzung vor, dass dann die Stimme der Versammlungsleitung entscheidet, schaltet man den Vereinsparameter **Stichentscheid der Versammlungsleitung** ein. Dann zeigt der Dialog das Feld **Stichentscheid bei Stimmengleichheit**. Es gilt nur bei der einfachen Mehrheit der abgegebenen Stimmen, nicht etwa bei zwei Dritteln für eine Satzungsänderung.

**Ergebnis berichtigen:** Ein erfasstes Ergebnis lässt sich nicht ändern. Hat man sich verzählt oder vertippt, erfasst **Ergebnis berichtigen** die richtigen Stimmen mit einer Begründung. Das alte Ergebnis bleibt durchgestrichen in der Akte stehen, die Berichtigung gilt und steht mit Begründung im Protokollentwurf. Antrag, Wahl und die Zahl der damals anwesenden Stimmen bleiben gleich. Wird ein Antrag erst durch die Berichtigung angenommen, entsteht jetzt sein Beschluss. Fällt er durch die Berichtigung weg, bleibt der Beschluss mit seiner Nummer stehen und gilt ab dem Versammlungstag als aufgehoben. Eine angenommene Wahl lässt sich nicht auf „nicht gewählt“ berichtigen, weil die Person schon im Amt geführt wird; das klärt der Vorstand.

**Protokoll schreiben** erzeugt einen Entwurf mit Teilnehmern, Beschlussfähigkeit und allen geltenden Ergebnissen, den die Schriftführung ergänzt. Jede gespeicherte Fassung bleibt erhalten. **Protokoll als PDF** lädt die geltende Fassung mit Vereinskopf und Linien für die Unterschriften von Versammlungsleitung und Protokollführung herunter. Unterschrieben wird auf Papier; den Scan legt man unter [Post & Dokumente](post-und-dokumente.md) ab. **Versammlung abschließen** beendet die Akte.

## Stimmrecht der MV

Manche Satzungen geben Funktionen ein Stimmrecht in der Versammlung, auch ohne Mitgliedschaft, etwa der Schulleitung. Diese **geborenen Stimmberechtigten** trägt man unter **Stimmrecht der MV** ein (**Funktion besetzen**, mit Person und „seit“). Sie stehen dann mit auf der Teilnehmerliste. Ohne solche Regel bleibt die Liste leer.

---

[← 7. Anträge](antraege.md) · [Weiter: 9. Vereinsleben →](vereinsleben.md)
