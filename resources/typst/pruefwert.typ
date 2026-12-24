// Prüfwert des Änderungsprotokolls als Archivdokument (Fachkonzept 5.3, E-05).
// Bewusst schlicht: eine Seite mit dem Ergebnis der Prüfung, ohne Briefkopf und ohne Inhalte aus dem Protokoll.
// Alle Werte kommen als Daten (Strings) aus Fundus, nie als Typst-Code.
#import "din5008.typ": hausschrift
#let d = json("daten.json")

#set document(title: d.titel, author: d.verein)
#set page(paper: "a4", margin: (x: 25mm, y: 25mm))
#set text(lang: "de", region: "de", font: hausschrift, size: 10pt)

#text(size: 15pt, weight: "bold", d.titel)

#v(4mm)
#d.verein

#v(8mm)
#if d.intakt [
  Das Änderungsprotokoll ist geprüft worden und ist *intakt*: Die Prüfkette ist vom ersten bis zum letzten
  Eintrag geschlossen.
] else [
  #text(weight: "bold")[Das Änderungsprotokoll ist NICHT intakt.] Die Prüfkette bricht bei Eintrag
  #d.abweichung. Das kann bedeuten, dass ein Eintrag nachträglich geändert oder gelöscht wurde.
]

#v(6mm)
#table(
  columns: (45mm, 1fr),
  stroke: 0.4pt + luma(160),
  inset: 2.5mm,
  [Zeitpunkt der Prüfung], d.zeitpunkt,
  [Einträge im Protokoll], d.eintraege,
  // 64 Zeichen Hash passen in 7,5 pt in eine Zeile (vorher ragte der Wert über den Rand)
  [Prüfwert (letzter Hash)], text(font: "DejaVu Sans Mono", size: 7.5pt, d.pruefwert),
)

#v(8mm)
#text(size: 8.5pt)[
  Dieses Dokument belegt, welchen Stand das Änderungsprotokoll an diesem Tag hatte. Ändert jemand später
  einen älteren Eintrag, passt dieser Prüfwert nicht mehr zur Kette (Fachkonzept 5.3). Es enthält keine
  Inhalte aus dem Protokoll. Erzeugt von Fundus mit `fundus:protokoll-pruefen`.
]
