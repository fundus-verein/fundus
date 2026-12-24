// Ausgangsrechnung mit eingebetteten Rechnungsdaten (Fachkonzept 7.9). Alle Texte kommen als Daten (Strings), nie als Typst-Code.
#import "din5008.typ": hausschrift, akzent, logo, umbruch
#let d = json("daten.json")
#let kopf = d.kopf

#set document(title: d.titel, author: d.verein, date: datetime(year: d.jahr, month: d.monat, day: d.tag))
#pdf.attach(d.xmldatei, read(d.xmldatei, encoding: none), relationship: "alternative", mime-type: "text/xml", description: "Rechnungsdaten EN 16931")
#set page(paper: "a4", margin: (left: 25mm, right: 20mm, top: 20mm, bottom: 25mm),
  footer: context { set text(size: 7pt, fill: luma(90)); grid(columns: (1fr, auto), d.fuss, [Seite #counter(page).display()]) })
#set text(lang: "de", region: "de", font: hausschrift, size: 9.5pt)
#set par(justify: false, spacing: 0.8em)
#show: umbruch

#grid(columns: (1fr, auto), align: (left + top, right + top),
  text(size: 13pt, weight: "bold", fill: akzent(kopf), kopf.name),
  if kopf.logo != none { logo(kopf, 14mm, 45mm) })
#v(16mm)
#text(size: 7pt, fill: luma(90), d.absender)
#v(1mm)
#for z in d.empfaenger { z; linebreak() }
#v(10mm)
#grid(columns: (1fr, auto), text(size: 15pt, weight: "bold", d.titel),
  table(columns: 2, stroke: none, inset: 2pt, ..d.angaben.map(a => (text(fill: luma(70), a.at(0)), a.at(1))).flatten()))
#v(4mm)
#table(columns: (8mm, 1fr, 16mm, 26mm, 16mm, 28mm), stroke: (bottom: 0.4pt + luma(160)), inset: 4pt, align: (left, left, right, right, right, right),
  [*Nr.*], [*Leistung*], [*Menge*], [*Einzelpreis*], [*USt*], [*Netto*],
  ..d.positionen.flatten())
#align(right, table(columns: 2, stroke: none, inset: 3pt, align: (left, right), ..d.summen.map(s => (s.at(0), s.at(1))).flatten()))
#for t in d.texte { block(above: 0.8em, t) }
#if d.girocode {
  block(above: 1.2em, breakable: false, grid(columns: (auto, 1fr), column-gutter: 5mm, align: horizon,
    image("girocode.svg", width: 30mm, alt: "GiroCode für die Überweisung"), text(size: 8pt)[Mit der Banking-App scannen (GiroCode).]))
}
