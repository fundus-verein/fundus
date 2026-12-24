// Formular zum Ausdrucken und Ausfüllen (Fachkonzept 12.5). Alle Texte kommen als Daten (Strings), nie als Typst-Code.
#import "din5008.typ": hausschrift, akzent, logo, bloecke, umbruch
#let d = json("daten.json")
#let kopf = d.kopf

#set document(title: d.titel, author: d.verein)
#set page(paper: "a4", margin: (left: 22mm, right: 20mm, top: 30mm, bottom: 20mm),
  header: {
    set text(size: 8pt, fill: luma(90))
    grid(columns: (1fr, auto), align: (left + horizon, right + horizon),
      text(size: 12pt, weight: "bold", fill: akzent(kopf), kopf.name),
      if kopf.logo != none { logo(kopf, 12mm, 45mm) })
    v(-1mm)
    line(length: 100%, stroke: 0.5pt + akzent(kopf))
  },
  footer: context { set text(size: 7pt, fill: luma(90)); grid(columns: (1fr, auto), d.fuss, [Seite #counter(page).display() von #counter(page).final().first()]) })
#set text(lang: "de", region: "de", font: hausschrift, size: 9pt)
#set par(justify: false, spacing: 0.7em)
#show: umbruch

#let kasten = box(width: 3.2mm, height: 3.2mm, stroke: 0.6pt, baseline: 0.4mm)
#let feld(name) = block(width: 100%, above: 0pt, below: 0pt, { v(7mm); line(length: 100%, stroke: 0.5pt); block(above: 1.2mm, below: 0pt, text(size: 7pt, fill: luma(70), name)) })

#grid(columns: (1fr, auto), column-gutter: 6mm, align: (left + top, right + top),
  { text(size: 17pt, weight: "bold", d.titel); if d.einleitung.len() > 0 { block(above: 0.8em, bloecke(d.einleitung)) } },
  if d.qr != none { grid(columns: (auto, 22mm), column-gutter: 3mm, align: (right + horizon, right),
    box(width: 48mm, text(size: 7pt, fill: luma(70), [#d.qr.text#linebreak()#d.qr.adresse])), image(d.qr.datei, width: 22mm, alt: "QR-Code zum Online-Formular")) })

#for t in d.teile {
  block(above: 1.3em, below: 0.4em, breakable: false, sticky: true, text(size: 11.5pt, weight: "bold", fill: akzent(kopf), t.titel))
  for x in t.texte { block(below: 0.4em, x) }
  for w in t.wahl { block(above: 0.5em, below: 0.3em, [#kasten #h(1.5mm) #w]) }
  for f in t.felder { grid(columns: f.map(x => 1fr), column-gutter: 6mm, ..f.map(feld)) }
  if t.freitext > 0 { block(breakable: false, for i in range(t.freitext) { v(6.5mm); line(length: 100%, stroke: 0.4pt + luma(140)) }) }
}
#block(above: 1.6em, breakable: false, {
  for e in d.erklaerungen { block(above: 0.5em, grid(columns: (5mm, 1fr), kasten, e)) }
  v(6mm)
  grid(columns: (1fr, 1.6fr), column-gutter: 6mm, ..d.unterschrift.map(feld))
})
