// Briefbogen nach DIN 5008, Form B (technik/abwaegung-brief-mail-layout.md, E-14).
// Maße in Millimetern direkt aus der Norm, damit die Vorlage nachprüfbar bleibt:
//   Anschriftfeld 20 mm von links, 45 mm von oben, 85 × 45 mm; davon die oberen 17,7 mm
//   Zusatz- und Vermerkzone (Rücksendeangabe). Falzmarken 105 mm und 210 mm, Lochmarke 148,5 mm.
// Keine Pakete aus dem Netz: Die Vorlage gehört zum Projekt, die Typst-Version ist fest gepinnt.

// Textstücke aus Fundus (Briefsatz::bloecke) als Inhalt. Texte sind Daten (Strings), nie Typst-Code.
#let teile(liste) = {
  for t in liste {
    if t.at("umbruch", default: false) { linebreak() } else {
      let inhalt = [#t.text]
      if "link" in t { inhalt = link(t.link, inhalt) }
      if t.at("fett", default: false) { inhalt = strong(inhalt) }
      if t.at("kursiv", default: false) { inhalt = emph(inhalt) }
      inhalt
    }
  }
}

// Letzte zwei Wörter eines Absatzes zusammenhalten: kein einzelnes Wort auf der letzten Zeile
#let ohne-rest(liste) = if liste.len() == 0 or "text" not in liste.last() { liste } else {
  let t = liste.last()
  t.text = t.text.replace(regex(" (\\S{1,24})$"), m => "\u{a0}" + m.captures.at(0))
  (..liste.slice(0, -1), t)
}

#let bloecke(liste) = {
  for b in liste {
    if b.art == "liste" {
      let punkte = b.punkte.map(p => teile(ohne-rest(p)))
      if b.nummeriert { enum(start: b.start, ..punkte) } else { list(..punkte) }
    } else if b.art == "ueberschrift" {
      block(above: 1.2em, below: 0.8em, strong(teile(b.teile)))
    } else {
      par(teile(ohne-rest(b.teile)))
    }
  }
}

// Hausschrift aller Ausgaben (13.12.2026): Inter aus resources/schriften/inter, Typst bekommt den Ordner per
// --font-path (App\Kommunikation\Typst). Inter wirkt bei gleicher Punktgröße größer als die frühere Libertinus Serif;
// darum stehen Text und Kleintexte einen Punkt kleiner als vorher, Überschriften blieben.
#let hausschrift = "Inter"

// Farbe des Briefkopfs: Akzentfarbe des Vereins (Vereinsparameter), sonst ein ruhiges Grau.
#let akzent(kopf) = if kopf.akzent != none { rgb(kopf.akzent) } else { luma(90) }

// Vereinslogo höchstens hoehe × breite, ohne Rand daneben: bündig dort, wo es steht (rechts wie Kontakt und Datum,
// 27.11.2026). Mit Breite und Höhe zusammen setzt Typst ein schmales Logo mittig in die volle Breite; darum
// zuerst nur die Höhe, und nur ein breites Logo wird auf die Breite begrenzt.
#let logo(kopf, hoehe, breite) = context {
  let bild = image(kopf.logo, height: hoehe, alt: kopf.logo_alt)
  if measure(bild).width > breite { image(kopf.logo, width: breite, alt: kopf.logo_alt) } else { bild }
}

// Briefkopf (nur auf der ersten Seite eines Briefs), oberhalb von 45 mm, wo das Anschriftfeld beginnt:
// links der Vereinsname, rechts das Logo (höchstens 55 × 22 mm). Ohne Logo steht nur der Name.
#let briefkopf(kopf) = place(top + left, dx: -5mm, dy: -17mm, box(width: 170mm, height: 24mm, {
  place(top + left, dy: 4mm, box(width: 100mm,
    text(size: 15pt, weight: "bold", fill: akzent(kopf), kopf.name)))
  if kopf.logo != none { place(top + right, box(height: 24mm, align(right + horizon, logo(kopf, 22mm, 55mm)))) }
}))

// Rücksendeangabe einzeilig (DIN 5008): Passt sie in 7 pt nicht in die Breite des Anschriftfelds, wird sie bis 6 pt
// kleiner gesetzt; erst darunter bricht sie um. Kürzer geht es mit dem Vereinsparameter „Absenderzeile im Sichtfenster“.
#let absenderzeile(absender, breite) = context {
  let breit = measure(text(size: 7pt, absender)).width
  let groesse = if breit <= breite { 7pt } else { calc.max(6pt, 7pt * (breite / breit)) }
  text(size: groesse, underline(absender))
}

// Hinweistext neben einem Code: Fragen fett in der ersten Zeile, danach die übrigen Sätze. Ein Satz, der in eine Zeile passt,
// bleibt zusammen (geschützte Leerzeichen); nur längere umbricht Typst selbst, ausgeglichen und ohne einzelnes letztes Wort
// (25.11.2026). Ein geschütztes Leerzeichen im Text des Vereins wirkt ebenfalls.
#let hinweis(inhalt) = layout(platz => {
  let saetze = inhalt.replace(regex("([.?!]) +(\\p{Lu})"), m => m.captures.at(0) + "\u{1e}" + m.captures.at(1)).split("\u{1e}")
  // Zusammenhalten mit geschützten Leerzeichen statt mit box(): Nach einer Box schob Typst das trennende Leerzeichen
  // bei rechtsbündigem Satz ans Zeilenende („Porto.Code“, gefunden 13.12.2026)
  let halten(satz, stil) = if measure(stil(satz)).width <= platz.width { stil(satz.replace(" ", "\u{a0}")) } else { stil(satz) }
  let zeile(liste, stil) = liste.map(s => halten(s, stil)).join(" ")
  let fragen = saetze.filter(s => s.ends-with("?"))
  let rest = saetze.filter(s => not s.ends-with("?") and s != "")
  if fragen.len() > 0 { zeile(fragen, s => strong(s)) }
  if fragen.len() > 0 and rest.len() > 0 { linebreak() }
  if rest.len() > 0 { zeile(rest, s => [#s]) }
})

// Schriftgröße des Brieftextes (Vereinsparameter verein.schriftgroesse, 10.12.2026: 11 pt war gedruckt zu klein).
// Ohne Erscheinungsbild gilt die Vorgabe 11 pt (Inter 11 pt liest sich wie die frühere Libertinus Serif in 12 pt).
#let schriftgroesse(kopf) = if kopf != none and "schrift" in kopf { kopf.schrift * 1pt } else { 11pt }

// Anschrift im Sichtfenster einen Punkt kleiner als der Text, höchstens 10 pt (Inter; früher 11 pt Libertinus), etwas enger gezeilt als der Brieftext.
// Das Feld ist nur 27,3 mm hoch, und sechs Zeilen (Name, Zusatz, Straße, PLZ Ort, Land …) müssen hineinpassen
// (DIN 5008). Passt eine lange Anschrift trotzdem nicht, wird sie für diesen Brief kleiner gesetzt, bis 9 pt (in Inter so
// groß wie früher 10 pt Libertinus).
#let anschrift-groesse(kopf) = calc.min(10pt, schriftgroesse(kopf) - 1pt)
#let anschriftfeld(zeilen, kopf, hoehe) = context {
  let satz(g) = { set par(leading: 0.5em); text(size: g, zeilen.join(linebreak())) }
  let g = anschrift-groesse(kopf)
  while g > 9pt and measure(block(width: 85mm, satz(g))).height > hoehe { g -= 0.5pt }
  satz(g)
}

// Ein Brief. Mehrseitige Briefe zählen ihre Seiten selbst („Seite 2“).
// Rechts oben im Informationsblock (DIN 5008: 125 mm von links, 50 mm von oben): Kontakt, dann Ort und Datum.
#let brief(absender: "", ort-datum: "", kopf: none, b) = {
  counter(page).update(1)
  if kopf != none { briefkopf(kopf) }
  // Anschriftfeld (Seitenrand links 25 mm, das Feld beginnt bei 20 mm)
  place(top + left, dx: -5mm, dy: 45mm - 27mm, box(width: 85mm, height: 45mm, {
    place(top + left, box(height: 16.5mm, width: 85mm,
      align(bottom, absenderzeile(absender, 85mm))))
    place(top + left, dy: 17.7mm, box(width: 85mm, height: 27.3mm, clip: true,
      anschriftfeld(b.anschrift, kopf, 27.3mm)))
  }))
  place(top + right, dy: 50mm - 27mm, box(width: 75mm, align(right, {
    if kopf != none and kopf.kontakt.len() > 0 {
      text(size: 7.5pt, fill: luma(70), kopf.kontakt.join(linebreak()))
      v(4mm)
    }
    ort-datum
  })))
  // „Post lieber per E-Mail?“ (Fachkonzept 11.4; 24.11.2026: unten rechts auf Seite 1, über der Fußzeile).
  // Schwebend am Fuß der Seite: Typst hält den Platz frei, der Brieftext läuft darüber und weiter auf Seite 2.
  // Im Briefstapel steht hier der echte Code als Grafik; in Vorschau und Verlauf ein graues Feld (kein Code).
  // Links daneben der GiroCode (7.9) für Selbstzahler; beide Codes sind beschriftet (25.11.2026).
  let qr = b.at("qr", default: false)
  let giro = b.at("giro", default: false)
  let mit-qr = type(qr) == dictionary
  let mit-giro = type(giro) == dictionary
  if mit-qr or mit-giro {
    let code-feld = if mit-qr {
      grid(columns: (1fr, 18mm), column-gutter: 3mm, align: (right + bottom, right + bottom),
        text(size: 7pt, fill: luma(60), { hinweis(qr.text); block(above: 0.65em, [#qr.kurzlink#linebreak()Code: #strong(qr.code)]) }),
        if qr.at("datei", default: none) != none {
          image(qr.datei, width: 18mm, height: 18mm, alt: "QR-Code zur Umstellung von Post und Beitrag")
        } else {
          rect(width: 18mm, height: 18mm, fill: luma(225), stroke: none,
            align(center + horizon, text(size: 6pt, fill: luma(80), [QR-Code nur im gedruckten Brief])))
        })
    }
    let giro-feld = if mit-giro {
      grid(columns: (22mm, 1fr), column-gutter: 3mm, align: (left + bottom, left + bottom),
        image(giro.datei, width: 22mm, height: 22mm, alt: "GiroCode für die Überweisung"),
        text(size: 7pt, fill: luma(60), [#strong[Beitrag überweisen]#linebreak()Mit der Banking-App scannen,#linebreak()alles ist schon ausgefüllt.]))
    }
    place(bottom + right, float: true, clearance: 5mm, dy: -2mm,
      if mit-qr and mit-giro { box(width: 100%, grid(columns: (62mm, 1fr), column-gutter: 8mm, align: bottom, giro-feld, code-feld)) }
      else if mit-qr { box(width: 125mm, code-feld) }
      else { box(width: 100%, align(left, box(width: 90mm, giro-feld))) })
  }
  v(98.4mm - 27mm)
  block(below: 2em, strong(b.betreff))
  bloecke(b.bloecke)
  // Anlagenvermerk (DIN 5008): die Anhänge, die hinter dem Brief folgen
  let beilagen = b.at("anlagen", default: ())
  if beilagen.len() > 0 {
    block(above: 2em, [#if beilagen.len() == 1 [Anlage] else [Anlagen]#linebreak()#beilagen.map(a => a.name).join(linebreak())])
  }
}

// PDF-Anhänge eines Briefs, Seite für Seite hinter dem Brief, ohne Ränder, Fußzeile und Falzmarken (Fachkonzept 11.5).
// Typst übernimmt die Seiten als Vektorgrafik; das geht nur ohne PDF/A, darum setzt Fundus einen Stapel mit
// Anlagen als normales PDF (Typst::pdf, Briefstapel).
#let anlagen(b) = {
  for a in b.at("anlagen", default: ()) {
    for s in range(1, a.seiten + 1) {
      page(margin: 0pt, footer: none, background: none,
        image(a.datei, page: s, width: 100%, height: 100%, fit: "contain"))
    }
  }
}

// Fußzeile der ersten Seite: dünne Linie in der Akzentfarbe, darunter bis zu drei Spalten
// (Verein und Anschrift, Bank, Register und Steuer), darunter die Vertretung. Folgeseiten: nur die Seitenzahl.
#let fusszeile(kopf) = context {
  set text(size: 6.5pt, fill: luma(90))
  let seite = counter(page).get().first()
  if seite > 1 or kopf == none {
    align(right, [Seite #counter(page).display()])
  } else {
    line(length: 100%, stroke: 0.5pt + akzent(kopf))
    v(1.5mm)
    if kopf.spalten.len() > 0 {
      // Spalten so breit wie ihr Inhalt, der Rest als Abstand dazwischen: gleich breite Drittel brachen die IBAN um
      grid(columns: kopf.spalten.map(_ => auto), column-gutter: 1fr,
        ..kopf.spalten.map(z => z.join(linebreak())))
    }
    if kopf.vertretung != "" { v(1mm); kopf.vertretung }
  }
}

// Gute Zeilenumbrüche für alle Ausgaben (25.11.2026): über den ganzen Absatz abgewogen (wie TeX), möglichst kein
// einzelnes Wort auf der letzten Zeile, Abkürzungen nie getrennt („… e. V.“ im Briefkopf).
#let umbruch(body) = {
  set par(linebreaks: "optimized")
  set text(costs: (runt: 400%, hyphenation: 200%))
  show regex("e\\. V\\.|z\\. B\\.|d\\. h\\.|i\\. V\\.|u\\. a\\."): box
  body
}

#let seite(kopf: none, body) = {
  set page(paper: "a4", margin: (left: 25mm, right: 20mm, top: 27mm, bottom: 25mm),
    background: {
      place(top + left, dx: 5mm, dy: 105mm, line(length: 4mm, stroke: 0.3pt))
      place(top + left, dx: 5mm, dy: 148.5mm, line(length: 6mm, stroke: 0.3pt))
      place(top + left, dx: 5mm, dy: 210mm, line(length: 4mm, stroke: 0.3pt))
    },
    footer: fusszeile(kopf), footer-descent: 0pt)
  set text(lang: "de", region: "de", font: hausschrift, size: schriftgroesse(kopf))
  set par(justify: false, spacing: 1em)
  show: umbruch
  body
}
