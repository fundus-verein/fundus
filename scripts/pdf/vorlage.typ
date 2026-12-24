// Satzvorlage für Fachkonzept und Handbuch als PDF (scripts/pdf/doku-pdf.sh). Farben und Schrift wie in den Briefen
// (resources/typst): Hausschrift Inter (E-56).
#let akzent = rgb("#1f4e79")
#let grau = luma(90)

#let bild(pfad, text) = block(above: 1.2em, below: 1.4em, breakable: false,
  // Hohe Handy-Aufnahmen nicht größer als die halbe Seite, breite Fenster über die ganze Zeile
  layout(platz => {
    let natur = measure(image(pfad))
    let breite = calc.min(platz.width, 115mm * (natur.width / natur.height))
    align(center, box(stroke: 0.5pt + luma(200), image(pfad, width: breite, alt: text)))
  }))

#let tabelle(columns: (), align: (), kopf: true, ..zellen) = block(above: 1em, below: 1.3em, width: 100%, {
  set text(size: if columns.len() > 5 { 7pt } else { 8pt })
  set par(justify: false, leading: 0.5em)
  table(columns: columns, align: align, inset: (x: 4pt, y: 4pt), stroke: 0.4pt + luma(200),
    fill: (_, y) => if kopf and y == 0 { luma(238) },
    ..zellen)
})

#let doku(titel: "", untertitel: "", angaben: (), kopf: "", inhalt) = {
  set document(title: titel + ": " + untertitel, author: "Fundus")
  set text(lang: "de", region: "de", font: "Inter", size: 9.5pt)
  set par(justify: false, leading: 0.65em, spacing: 1em)
  set page(paper: "a4", margin: (x: 22mm, top: 25mm, bottom: 22mm))
  set list(indent: 0.4em, spacing: 0.75em)
  set enum(indent: 0.4em, spacing: 0.75em)
  show raw.where(block: true): b => block(width: 100%, fill: luma(245), inset: 8pt, radius: 2pt,
    text(size: 7.5pt, b))
  show raw.where(block: false): r => text(size: 1.05em, r)
  show link: l => text(fill: akzent, l)
  show quote.where(block: true): z => block(width: 100%, fill: rgb("#eef3f8"), stroke: (left: 2.5pt + akzent),
    inset: (x: 10pt, y: 8pt), text(size: 8.8pt, z.body))
  set heading(numbering: none)
  show heading: h => {
    let groesse = (18pt, 13pt, 11pt, 10pt).at(h.level - 1, default: 9.5pt)
    // Unter jeder Überschrift müssen 30 mm frei sein, sonst rückt sie auf die nächste Seite. „sticky“ allein genügt nicht:
    // Vor einer Tabelle blieben sonst Überschrift und Tabellenkopf allein am Seitenende stehen.
    let platz = 30mm
    block(above: if h.level == 1 { 0pt } else { 1.8em }, below: 0pt, breakable: false, sticky: true, {
      text(size: groesse, weight: "bold", fill: if h.level < 3 { akzent } else { black }, h.body)
      v(platz, weak: false)
    })
    v(0.9em - platz, weak: false)
  }
  // Jedes Kapitel beginnt auf einer neuen Seite
  show heading.where(level: 1): h => { pagebreak(weak: true); h }

  // Titelseite
  page(margin: (x: 25mm, top: 75mm), {
    text(size: 34pt, weight: "bold", fill: akzent, titel)
    v(2mm)
    text(size: 17pt, untertitel)
    v(12mm)
    line(length: 100%, stroke: 0.8pt + akzent)
    v(6mm)
    grid(columns: (32mm, 1fr), row-gutter: 4mm, ..angaben.map(a => (text(fill: grau, a.at(0)), a.at(1))).flatten())
  })

  set page(
    header: context {
      set text(size: 8pt, fill: grau)
      // Rechts das Kapitel, das auf dieser Seite gilt
      let hier = query(heading.where(level: 1)).filter(h => h.location().page() <= here().page())
      grid(columns: (auto, 1fr), align: (left, right), kopf, if hier.len() > 0 { hier.last().body })
      v(-1.5mm)
      line(length: 100%, stroke: 0.4pt + luma(200))
    },
    footer: context align(right, text(size: 8pt, fill: grau)[Seite #counter(page).display() von #counter(page).final().first()]))

  {
    show outline.entry.where(level: 1): e => block(above: 1.1em, strong(e))
    // Das Verzeichnis ist lang genug: keine blauen Links
    show link: l => text(fill: black, l.body)
    outline(title: "Inhalt", depth: 2, indent: 1.2em)
  }
  inhalt
}
