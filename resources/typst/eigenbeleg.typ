// Eigenbeleg zum Ablegen und Ausdrucken (Fachkonzept 10.6): Fundus erzeugt ihn beim Anlegen und
// legt bei Bestätigung oder Berichtigung eine neue Version ab. Kein Briefbogen, Kopf wie im Protokoll.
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
  footer: {
    set text(size: 7pt, fill: luma(90))
    d.fusszeile
  })
#set text(lang: "de", region: "de", font: hausschrift, size: 10pt)
#set par(justify: false, spacing: 0.9em)
#show: umbruch

#block(below: 1.2em, text(size: 15pt, weight: "bold", d.titel))

#table(columns: (45mm, 1fr), stroke: none, inset: (x: 0pt, y: 3pt),
  ..d.angaben.map(a => (text(fill: luma(70), a.at(0)), a.at(1))).flatten())

#block(above: 1.2em, below: 0.5em, text(weight: "bold", "Begründung (warum es keinen Fremdbeleg gibt)"))
#block(width: 100%, inset: 3mm, stroke: 0.4pt + luma(160), d.begruendung)

#block(above: 1.2em, below: 0.5em, text(weight: "bold", "Bestätigung"))
#d.bestaetigung

// Unterschriften für die Papierablage, nur wenn der Verein sie will (Vereinsparameter
// kassenbuch.eigenbeleg_unterschriftsfelder). Verbindlich ist in jedem Fall die Bestätigung in Fundus (I63).
#if d.unterschriften.len() > 0 {
  block(breakable: false, above: 3em, {
    grid(columns: (1fr, 1fr), column-gutter: 15mm,
      ..d.unterschriften.map(u => [
        #v(14mm)
        #line(length: 100%, stroke: 0.4pt)
        #text(size: 8pt)[Ort, Datum, Unterschrift #linebreak() #u]
      ]))
  })
} else {
  block(above: 1.5em, text(size: 8pt, fill: luma(70), d.ohne_unterschrift))
}
