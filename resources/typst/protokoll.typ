// Protokoll einer Mitgliederversammlung zum Ausdrucken und Unterschreiben (Fachkonzept 14.1;
// Satzung des Beispielvereins: Schriftführung hält fest, Versammlungsleitung unterschreibt).
// Kein Briefbogen: keine Falzmarken, kein Anschriftfeld. Kopf mit Vereinsname und Logo wie im Brief,
// Fußzeile mit Fassung und Seitenzahl auf jeder Seite. Alle Texte kommen als Daten (Strings), nie als Typst-Code.
#import "din5008.typ": hausschrift, teile, akzent, logo, umbruch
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
  footer: context {
    set text(size: 7pt, fill: luma(90))
    grid(columns: (1fr, auto), d.fassung, [Seite #counter(page).display() von #counter(page).final().first()])
  })
#set text(lang: "de", region: "de", font: hausschrift, size: 10pt)
#set par(justify: false, spacing: 0.9em)
#show: umbruch

// Der Protokolltext (Markdown aus Fundus, Briefsatz::bloecke). Die erste Überschrift ist der Titel.
#let erste = true
#for b in d.bloecke {
  if b.art == "liste" {
    let punkte = b.punkte.map(p => teile(p))
    if b.nummeriert { enum(start: b.start, ..punkte) } else { list(..punkte) }
  } else if b.art == "ueberschrift" {
    if erste {
      block(below: 1.2em, text(size: 15pt, weight: "bold", teile(b.teile)))
    } else {
      block(above: 1.4em, below: 0.7em, text(size: 12pt, weight: "bold", teile(b.teile)))
    }
    erste = false
  } else {
    par(teile(b.teile))
  }
}

// Unterschriften: Ort und Datum, darunter je eine Linie mit der Rolle (Satzung)
#block(breakable: false, above: 3em, {
  grid(columns: (1fr, 1fr), column-gutter: 15mm, row-gutter: 3mm,
    ..d.unterschriften.map(u => [
      #v(14mm)
      #line(length: 100%, stroke: 0.4pt)
      #text(size: 8pt)[Ort, Datum, Unterschrift #linebreak() #u]
    ]))
})
