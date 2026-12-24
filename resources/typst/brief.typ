// Ein einzelner Brief, z. B. die Vorschau einer Briefvorlage mit Beispielwerten (Vorlagen › Vorschau).
// Gleiche Vorlage wie im Briefstapel, nur ohne Liste zum Abhaken.
#import "din5008.typ": seite, brief, anlagen
#let d = json("daten.json")

#set document(title: d.titel, author: d.verein)
#show: seite.with(kopf: d.kopf)
#brief(absender: d.absender, ort-datum: d.brief.datum, kopf: d.kopf, d.brief)
#anlagen(d.brief)
