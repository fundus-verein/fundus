-- Pandoc-Filter für scripts/pdf/doku-pdf.sh: macht aus einer Markdown-Datei der Doku Typst, das zusammen mit den
-- anderen Kapiteln in EIN Dokument passt.
--
--  * Anker bekommen den Dateinamen davor („kassenbuch--belege“), weil dieselbe Überschrift in mehreren Kapiteln
--    vorkommt. Links „kassenbuch.md#belege“ werden so zu Sprüngen im PDF.
--  * Links auf Dateien, die nicht im PDF stehen (Anleitungen für Mitwirkende), werden zu Text, Webadressen bleiben.
--  * <img> aus dem Handbuch wird ein Bild. Pandoc lässt rohes HTML sonst weg.
--  * Tabellen bekommen Spaltenbreiten nach ihrem Inhalt und eine Kopfzeile, die sich auf jeder Seite wiederholt.
--  * Die Navigation der Markdown-Fassung („← Startseite · Weiter →“, Trennlinien) entfällt.
--
-- Variablen (Umgebung): DOKU_DATEI = Name ohne .md, DOKU_DATEIEN = alle Namen im PDF, durch Leerzeichen getrennt,
-- DOKU_BILDER = Ordner der Bilder relativ zum Typst-Dokument, DOKU_EBENE = um wie viele Ebenen Überschriften steigen.

local datei = os.getenv('DOKU_DATEI')
local bilder = os.getenv('DOKU_BILDER') or ''
local ebene = tonumber(os.getenv('DOKU_EBENE') or '0')
local im_pdf = {}
for name in (os.getenv('DOKU_DATEIEN') or ''):gmatch('%S+') do im_pdf[name] = true end

local function typst(text) return pandoc.RawInline('typst', text) end
local function zeichenkette(text) return '"' .. text:gsub('\\', '\\\\'):gsub('"', '\\"') .. '"' end
local function marke(name, anker) return zeichenkette(name .. '--' .. anker) end
local function entschluesselt(text)
  return (text:gsub('%%(%x%x)', function(hex) return string.char(tonumber(hex, 16)) end))
end

-- Zeichen, die für Typst eine Bedeutung haben („~“ ist dort ein Leerzeichen, „//“ ein Kommentar, „- “ eine Liste).
-- Pandoc 3.1 maskiert nur einen Teil davon, neuere Fassungen mehr; so ist das Ergebnis überall gleich.
local function maskiert(s)
  local text = s.text:gsub('[\\*_`$#@~<>%[%]/=+"\']', '\\%0'):gsub('%-%-', '\\-\\-'):gsub('%.%.%.', '\\.\\.\\.')
  text = text:gsub('^%-$', '\\-'):gsub('^(%d+)%.$', '%1\\.')
  return typst(text)
end

-- Erste Runde: Überschriften, Links, Bilder -----------------------------------------------------------------------
local function ueberschrift(h)
  local anker = h.identifier
  h.level = math.max(1, h.level - ebene)
  h.identifier = datei .. '--' .. anker
  return h
end

local function link(l)
  if l.target:match('^https?://') or l.target:match('^mailto:') then return nil end
  local name, anker = l.target:match('^([^#]*)#?(.*)$')
  name = name == '' and datei or name:match('^([%w%-%.]+)%.md$')
  if not name or not im_pdf[name] then return l.content end
  -- Ohne Anker: an den Anfang der Datei, den doku-pdf.sh mit „datei--“ markiert
  local ziel = pandoc.Inlines({ typst('#link(label(' .. marke(name, entschluesselt(anker)) .. '))[') })
  ziel:extend(l.content)
  ziel:insert(typst(']'))
  return ziel
end

local function bild(html)
  local quelle = html:match('src="([^"]+)"')
  if not html:match('^%s*<img') or not quelle then return nil end
  -- Ohne Leerzeile nach dem Bild gehört der folgende Text zum HTML-Block und verschwände, auch auf GitHub und in Fundus
  if not html:match('^%s*<img[^>]*>%s*$') then error('Leerzeile nach dem Bild fehlt: ' .. quelle) end
  local text = pandoc.utils.stringify(pandoc.read(html:match('alt="([^"]*)"') or '', 'html'))
  return '#bild(' .. zeichenkette(bilder .. quelle) .. ', ' .. zeichenkette(text) .. ')'
end

local function navigation(block)
  local text = pandoc.utils.stringify(block)
  return text:match('^← ') or text:match('^Weiter: ') or text:match('^Handbuch › ')
end

local function absatz(p)
  if navigation(p) then return {} end
end

-- Pandoc schreibt je nach Fassung #blockquote oder #quote; die Vorlage kennt nur das eingebaute quote
local function zitat(z)
  local bloecke = pandoc.Blocks({ pandoc.RawBlock('typst', '#quote(block: true)[') })
  bloecke:extend(z.content)
  bloecke:insert(pandoc.RawBlock('typst', ']'))
  return bloecke
end

-- Zweite Runde: Tabellen ------------------------------------------------------------------------------------------
local function zelle(c)
  return '[' .. pandoc.write(pandoc.Pandoc(c.contents):walk({ Str = maskiert }), 'typst', { wrap_text = 'none' }):gsub('%s+$', '') .. ']'
end

-- Breite der Spalten: Jede bekommt zuerst Platz für ihr längstes Wort (sonst ragt es in die Nachbarspalte), der Rest
-- verteilt sich nach der Textmenge. Die Wurzel sorgt dafür, dass zehnmal so viel Text nicht zehnmal so breit wird.
-- Gerechnet wird in Zeichen; ZEILE passen bei 8 pt nebeneinander (bei mehr als 5 Spalten ist die Schrift kleiner).
local function spaltenbreiten(zeilen, anzahl)
  local wort, laengste, summe = {}, {}, {}
  for s = 1, anzahl do wort[s], laengste[s], summe[s] = 1, 1, 0 end
  for _, zeile in ipairs(zeilen) do
    for s, c in ipairs(zeile.cells) do
      local text = pandoc.utils.stringify(pandoc.Pandoc(c.contents))
      local laenge = utf8.len(text) or #text
      laengste[s] = math.max(laengste[s], laenge)
      summe[s] = summe[s] + laenge
      for w in text:gmatch('[^%s%-/]+') do wort[s] = math.max(wort[s], utf8.len(w) or #w) end
    end
  end
  local ZEILE = anzahl > 5 and 118 or 103
  local breiten, gesamt, belegt, wunsch = {}, 0, 0, 0
  for s = 1, anzahl do gesamt = gesamt + laengste[s] end
  if gesamt <= 85 then -- kleine Tabelle: so breit wie ihr Text
    for s = 1, anzahl do breiten[s] = 'auto' end
    return breiten
  end
  local mindestens, mehr = {}, {}
  for s = 1, anzahl do
    mindestens[s] = math.min(wort[s], 28) * 1.1 + 2.5
    mehr[s] = math.max(math.min(laengste[s], 6 * math.sqrt(summe[s] / #zeilen)) - mindestens[s], 0)
    belegt, wunsch = belegt + mindestens[s], wunsch + mehr[s]
  end
  local rest = math.max(ZEILE - belegt, 0)
  for s = 1, anzahl do
    breiten[s] = string.format('%.1ffr', mindestens[s] + (wunsch > 0 and rest * mehr[s] / wunsch or 0))
  end
  return breiten
end

-- Beziehungsdiagramm (Mermaid „erDiagram“, 5.5) als Tabelle: GitHub zeichnet es, Typst kann das nicht, und als Quelltext
-- liest es niemand. „PARTNER ||--o{ SPENDE : spendet“ wird zu: PARTNER | spendet | SPENDE | 1 : beliebig viele
local anzahl_je_zeichen = { ['||'] = '1', ['o|'] = '0 oder 1', ['|o'] = '0 oder 1', ['o{'] = 'beliebig viele', ['}o'] = 'beliebig viele',
  ['|{'] = '1 oder mehr', ['}|'] = '1 oder mehr' }
local function diagramm(c)
  if not (c.classes:includes('mermaid') and c.text:match('^%s*erDiagram')) then return nil end
  local zeilen = { '| Von | Beziehung | Zu | Anzahl |', '|---|---|---|---|' }
  for zeile in c.text:gmatch('[^\n]+') do
    local von, links, rechts, zu, text = zeile:match('^%s*(%S+) (..)%-%-(..) (%S+) : (.+)$')
    if von then
      table.insert(zeilen, string.format('| %s | %s | %s | %s : %s |', von, (text:gsub('"', ''):gsub('_', ' ')), zu,
        anzahl_je_zeichen[links], anzahl_je_zeichen[rechts]))
    elseif not zeile:match('^%s*erDiagram') and zeile:match('%S') then
      error('Diagrammzeile nicht verstanden: ' .. zeile)
    end
  end
  return pandoc.read(table.concat(zeilen, '\n'), 'gfm').blocks
end

local ausrichtung = { AlignLeft = 'left', AlignRight = 'right', AlignCenter = 'center', AlignDefault = 'left' }

local function tabelle(t)
  local zeilen = pandoc.List(t.head.rows)
  for _, koerper in ipairs(t.bodies) do zeilen:extend(koerper.body) end
  local seiten = {}
  for s, spec in ipairs(t.colspecs) do seiten[s] = ausrichtung[spec[1]] or 'left' end
  local aus = { '#tabelle(', '  columns: (' .. table.concat(spaltenbreiten(zeilen, #t.colspecs), ', ') .. ',),',
    '  align: (' .. table.concat(seiten, ', ') .. ',),' }
  local mit_kopf = 'false'
  for nr, zeile in ipairs(zeilen) do
    local zellen = {}
    for _, c in ipairs(zeile.cells) do table.insert(zellen, zelle(c)) end
    local text = table.concat(zellen, ', ')
    if nr <= #t.head.rows then
      -- Kopfzeile ohne Text (Tabelle „Name | Wert“) weglassen
      if pandoc.utils.stringify(pandoc.Pandoc(pandoc.List(zeile.cells):map(function(c) return pandoc.Div(c.contents) end))) ~= '' then
        table.insert(aus, '  table.header(' .. text .. '),')
        mit_kopf = 'true'
      end
    else
      table.insert(aus, '  ' .. text .. ',')
    end
  end
  table.insert(aus, '  kopf: ' .. mit_kopf .. ')')
  return pandoc.RawBlock('typst', table.concat(aus, '\n'))
end

return {
  {
    Header = ueberschrift,
    Link = link,
    RawInline = function(r) local b = r.format == 'html' and bild(r.text); return b and typst(b) or nil end,
    RawBlock = function(r) local b = r.format == 'html' and bild(r.text); return b and pandoc.RawBlock('typst', b) or nil end,
    HorizontalRule = function() return {} end,
    Para = absatz,
    BlockQuote = zitat,
  },
  { CodeBlock = diagramm },
  { Table = tabelle },
  { Str = maskiert },
}
