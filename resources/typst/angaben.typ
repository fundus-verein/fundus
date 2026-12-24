// Schlichtes Blatt mit Angaben: Mitgliedsbescheinigung und Auskunft aus dem Portal (Fachkonzept 15.2, 18.4b).
// Alle Texte kommen als Daten (Strings), nie als Typst-Code.
#import "din5008.typ": hausschrift, akzent, logo, umbruch
#let d = json("daten.json")
#let kopf = d.kopf

#set document(title: d.titel, author: d.verein)
#set page(paper: "a4", margin: (left: 25mm, right: 20mm, top: 32mm, bottom: 25mm),
  header: {
    set text(size: 8pt, fill: luma(90))
    grid(columns: (1fr, auto), align: (left + horizon, right + horizon),
      text(size: 12pt, weight: "bold", fill: akzent(kopf), kopf.name),
      if kopf.logo != none { logo(kopf, 12mm, 45mm) })
    v(-1mm)
    line(length: 100%, stroke: 0.5pt + akzent(kopf))
  },
  footer: context { set text(size: 7pt, fill: luma(90)); grid(columns: (1fr, auto), d.fusszeile, [Seite #counter(page).display()]) })
#set text(lang: "de", region: "de", font: hausschrift, size: 10pt)
#set par(justify: false, spacing: 0.9em)
#show: umbruch

#block(below: 1.2em, text(size: 15pt, weight: "bold", d.titel))
#for a in d.abschnitte {
  if a.titel != "" { block(above: 1.4em, below: 0.6em, text(weight: "bold", a.titel)) }
  for t in a.texte { block(t) }
  if a.zeilen.len() > 0 {
    table(columns: (50mm, 1fr), stroke: none, inset: (x: 0pt, y: 3pt),
      ..a.zeilen.map(z => (text(fill: luma(70), z.at(0)), z.at(1))).flatten())
  }
}
