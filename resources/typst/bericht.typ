// Bericht zum Einreichen und Ablegen (Fachkonzept 16, 10.14): Statistik, Jahresbericht Finanzen, Jahresbericht.
// Kein Briefbogen. Kopf mit Vereinsname und Logo wie im Protokoll, Fußzeile mit Stand und Seitenzahl.
// Alle Texte kommen als Daten (Strings), nie als Typst-Code; Zahlen sind schon formatiert (App\Berichte\Tabelle).
#import "din5008.typ": hausschrift, teile, bloecke, akzent, logo, umbruch
#let d = json("daten.json")
#let kopf = d.kopf

#set document(title: d.titel, author: d.verein)
#set page(paper: "a4", flipped: d.at("quer", default: false), margin: (left: 20mm, right: 18mm, top: 30mm, bottom: 22mm),
  header: {
    set text(size: 8pt, fill: luma(90))
    grid(columns: (1fr, auto), align: (left + horizon, right + horizon),
      text(size: 12pt, weight: "bold", fill: akzent(kopf), kopf.name),
      if kopf.logo != none { logo(kopf, 11mm, 40mm) })
    v(-1mm)
    line(length: 100%, stroke: 0.5pt + akzent(kopf))
  },
  footer: context {
    set text(size: 7pt, fill: luma(90))
    grid(columns: (1fr, auto), d.stand, [Seite #counter(page).display() von #counter(page).final().first()])
  })
#set text(lang: "de", region: "de", font: hausschrift, size: 9pt)
#set par(justify: false, spacing: 0.8em)
#show: umbruch

#block(below: 0.9em, text(size: 15pt, weight: "bold", d.titel))
#if d.untertitel != "" { block(below: 1em, text(size: 9pt, fill: luma(60), d.untertitel)) }

// Hinweise (z. B. „vorläufig“, Grenzwerte erreicht) als Kasten
#if d.hinweise.len() > 0 {
  block(width: 100%, inset: 6pt, radius: 2pt, stroke: 0.5pt + rgb("#b45309"), fill: rgb("#fffbeb"), below: 1em,
    list(..d.hinweise.map(h => [#h])))
}

// Freitext (Jahresbericht), als Blöcke aus Markdown (Briefsatz::bloecke)
#if d.bloecke.len() > 0 {
  bloecke(d.bloecke)
  v(1em)
}

// Diagramme (Vermögensstatistik): SVG, von Fundus selbst gezeichnet (App\Berichte\Diagramm)
#for b in d.at("diagramme", default: ()) {
  block(breakable: false, above: 1.2em, below: 0.6em, {
    text(size: 11.5pt, weight: "bold", b.titel)
    v(0.3em)
    image(b.datei, width: 100%)
  })
}

#for t in d.tabellen {
  block(breakable: true, above: 1.2em, below: 0.4em, sticky: true, text(size: 11.5pt, weight: "bold", t.titel))
  let n = t.spalten.len()
  // erste Spalte breit, Zahlenspalten schmal
  // Listen bringen ihre Breiten mit (Anteile nach Textlänge): mit „auto“ bliebe der ersten Spalte sonst nichts übrig
  let breiten = if "breiten" in t and t.breiten.len() == n { t.breiten.map(b => b * 1fr) } else { range(n).map(i => if i == 0 { 1fr } else { auto }) }
  table(
    columns: breiten,
    stroke: (x, y) => (bottom: if y == 0 { 0.6pt } else { 0.2pt + luma(180) }),
    inset: (x: 4pt, y: 2.6pt),
    align: (x, y) => if t.rechts.at(x) { right } else { left },
    table.header(..t.spalten.map(s => text(weight: "bold", size: if "breiten" in t { 7.5pt } else { 9pt }, s))),
    ..t.zeilen.enumerate().map(((i, z)) => z.map(c => if t.fett.contains(i) { strong(c) } else if "breiten" in t { text(size: 7.5pt, c) } else { c })).flatten()
  )
  if t.hinweis != "" { block(above: 0.3em, text(size: 7pt, fill: luma(80), t.hinweis)) }
}
