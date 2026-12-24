// Briefstapel (Fachkonzept 11.5): alle Briefe einer Aussendung in einer Datei, nach PLZ sortiert,
// vorne eine Liste zum Abhaken mit Name, Anschrift und Seite. Fundus schreibt die Daten nach
// daten.json; hier wird nur gelesen. Aufruf: typst compile --pdf-standard a-2b briefstapel.typ
#import "din5008.typ": seite, brief, anlagen
#let d = json("daten.json")

#set document(title: d.titel, author: d.verein)
#show: seite.with(kopf: d.kopf)

// Liste zum Abhaken (wird nicht verschickt)
#block(below: 1em, text(size: 14pt, strong(d.titel)))
#block(below: 1.5em, [#d.briefe.len() Briefe · erstellt am #d.erstellt])
#table(
  columns: (auto, 1fr, 2fr, auto, auto),
  stroke: 0.4pt + luma(160), inset: 4pt,
  table.header([*Nr.*], [*Name*], [*Anschrift*], [*Seite*], [*✓*]),
  ..d.briefe.enumerate().map(((i, b)) => (
    [#(i + 1)], [#b.anschrift.first()], [#b.anschrift.slice(1).join(", ")],
    context [#locate(label("brief-" + str(i))).page()], [],
  )).flatten(),
)

#for (i, b) in d.briefe.enumerate() {
  pagebreak(weak: true)
  [#metadata(i) #label("brief-" + str(i))]
  brief(absender: d.absender, ort-datum: b.datum, kopf: d.kopf, b)
  anlagen(b)
}
