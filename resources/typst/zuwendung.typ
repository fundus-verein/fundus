// Zuwendungsbestätigung nach amtlichem Muster (Fachkonzept 9.2). Alle Texte kommen als Daten (Strings), nie als Typst-Code.
#import "din5008.typ": hausschrift, akzent, logo, umbruch
#let d = json("daten.json")
#let kopf = d.kopf

#set document(title: d.titel, author: d.verein)
#set page(paper: "a4", margin: (left: 25mm, right: 20mm, top: 25mm, bottom: 20mm),
  footer: context { set text(size: 7pt, fill: luma(90)); grid(columns: (1fr, auto), [#d.verein · #d.nummer], [Seite #counter(page).display()]) })
#set text(lang: "de", region: "de", font: hausschrift, size: 9.5pt)
#set par(justify: false, spacing: 0.8em)
#show: umbruch

#grid(columns: (1fr, auto), align: (left + top, right + top),
  [#text(size: 7pt, fill: luma(90))[Aussteller (Bezeichnung und Anschrift der steuerbegünstigten Einrichtung)] #linebreak() #d.aussteller],
  if kopf.logo != none { logo(kopf, 12mm, 40mm) })
#v(4mm)
#text(size: 14pt, weight: "bold", d.titel)
#block(below: 0.8em, text(size: 8pt, d.untertitel))
#text(size: 8pt)[Nummer: #d.nummer]

#table(columns: (60mm, 1fr), stroke: 0.4pt + luma(160), inset: 5pt,
  ..d.angaben.map(a => (text(fill: luma(70), a.at(0)), a.at(1))).flatten())

#for t in d.texte { block(above: 0.9em, t) }

#if d.elektronisch { block(above: 2em)[#d.ort #linebreak() Diese Bestätigung wurde maschinell erstellt und ist ohne eigenhändige Unterschrift gültig.] } else [#block(breakable: false, above: 2em, {
  v(14mm)
  line(length: 90mm, stroke: 0.4pt)
  text(size: 8pt)[#d.ort #linebreak() (Ort, Datum und Unterschrift des Zuwendungsempfängers)]
})]
#block(above: 1.5em, { set text(size: 7pt); [*Hinweis:*]; for h in d.hinweise { block(h) } })

#if d.anlage.len() > 0 {
  pagebreak()
  text(size: 13pt, weight: "bold")[Anlage zur Sammelbestätigung #d.nummer]
  table(columns: (30mm, 1fr, 1fr, 30mm), stroke: 0.4pt + luma(160), inset: 5pt, align: (left, left, left, right),
    [*Datum der Zuwendung*], [*Art der Zuwendung*], [*Verzicht auf Erstattung von Aufwendungen*], [*Betrag*],
    ..d.anlage.flatten())
}
