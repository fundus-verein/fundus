/*
 * Markdown ⇄ Dokument des Texteditors. Gespeichert wird weiter reines Markdown (Fachkonzept 11.3); der Editor kennt nur,
 * was E-Mail, Brief und Formularseiten auch setzen: Absätze, Zeilenumbrüche, fett, kursiv, Links, Listen, Überschriften.
 * Platzhalter und Bedingungen ({{…}}) sind eigene, unteilbare Bausteine und bleiben Zeichen für Zeichen erhalten.
 */
import MarkdownIt from 'markdown-it';
import { Schema } from 'prosemirror-model';
import { MarkdownParser, MarkdownSerializer, MarkdownSerializerState } from 'prosemirror-markdown';

export const schema = new Schema({
    nodes: {
        doc: { content: 'block+' },
        paragraph: { content: 'inline*', group: 'block', parseDOM: [{ tag: 'p' }], toDOM: () => ['p', 0] },
        heading: {
            attrs: { level: { default: 2 } }, content: 'inline*', group: 'block', defining: true,
            parseDOM: [1, 2, 3, 4, 5, 6].map((level) => ({ tag: `h${level}`, attrs: { level } })),
            toDOM: (n) => [`h${n.attrs.level}`, 0],
        },
        bullet_list: { content: 'list_item+', group: 'block', parseDOM: [{ tag: 'ul' }], toDOM: () => ['ul', 0] },
        ordered_list: {
            attrs: { order: { default: 1 } }, content: 'list_item+', group: 'block',
            parseDOM: [{ tag: 'ol', getAttrs: (d) => ({ order: d.hasAttribute('start') ? +d.getAttribute('start') : 1 }) }],
            toDOM: (n) => (n.attrs.order === 1 ? ['ol', 0] : ['ol', { start: n.attrs.order }, 0]),
        },
        list_item: { content: 'paragraph block*', defining: true, parseDOM: [{ tag: 'li' }], toDOM: () => ['li', 0] },
        hard_break: { inline: true, group: 'inline', selectable: false, parseDOM: [{ tag: 'br' }], toDOM: () => ['br'] },
        platzhalter: {
            attrs: { text: {} }, inline: true, group: 'inline', atom: true,
            parseDOM: [{ tag: 'span[data-platzhalter]', getAttrs: (d) => ({ text: d.getAttribute('data-platzhalter') }) }],
            toDOM: (n) => ['span', { 'data-platzhalter': n.attrs.text, class: /^\{\{\s*[#/]/.test(n.attrs.text) ? 'md-bedingung' : 'md-platzhalter' }, n.attrs.text],
            leafText: (n) => n.attrs.text,
        },
        text: { group: 'inline' },
    },
    marks: {
        link: {
            attrs: { href: {}, title: { default: null } }, inclusive: false,
            parseDOM: [{ tag: 'a[href]', getAttrs: (d) => ({ href: d.getAttribute('href'), title: d.getAttribute('title') }) }],
            toDOM: (m) => ['a', { href: m.attrs.href, title: m.attrs.title, rel: 'noopener' }, 0],
        },
        em: { parseDOM: [{ tag: 'i' }, { tag: 'em' }], toDOM: () => ['em', 0] },
        strong: { parseDOM: [{ tag: 'strong' }, { tag: 'b' }], toDOM: () => ['strong', 0] },
    },
});

const PLATZHALTER = /^\{\{[^{}\n]*\}\}/;

function tokenizer() {
    const md = new MarkdownIt('commonmark', { html: false });
    // Platzhalter in Linkzielen nicht umschreiben ({{portal_link}})
    md.normalizeLink = (ziel) => ziel;
    // Nur was der Editor kann; alles andere erkennt istUmkehrbar() und lässt den Text als Quelltext stehen
    md.inline.ruler.before('escape', 'platzhalter', (state, still) => {
        const treffer = PLATZHALTER.exec(state.src.slice(state.pos));
        if (!treffer) { return false; }
        if (!still) { state.push('platzhalter', '', 0).content = treffer[0]; }
        state.pos += treffer[0].length;
        return true;
    });
    return md;
}

/*
 * „text“ hört nur an bestimmten Zeichen auf; { gehört bei markdown-it dazu, darum greift die Regel auch mitten im Satz.
 */
const md = tokenizer();

const parser = new MarkdownParser(schema, md, {
    paragraph: { block: 'paragraph' },
    heading: { block: 'heading', getAttrs: (t) => ({ level: +t.tag.slice(1) }) },
    bullet_list: { block: 'bullet_list' },
    ordered_list: { block: 'ordered_list', getAttrs: (t) => ({ order: +(t.attrGet('start') || 1) }) },
    list_item: { block: 'list_item' },
    hardbreak: { node: 'hard_break' },
    softbreak: { node: 'hard_break' },
    platzhalter: { node: 'platzhalter', getAttrs: (t) => ({ text: t.content }) },
    em: { mark: 'em' },
    strong: { mark: 'strong' },
    link: { mark: 'link', getAttrs: (t) => ({ href: t.attrGet('href'), title: t.attrGet('title') || null }) },
});

/** Sparsam maskieren: Der Textteil einer E-Mail ist das Markdown selbst, unnötige „\“ stünden dort sichtbar */
class Zustand extends MarkdownSerializerState {
    esc(str, zeilenanfang = false) {
        str = str.replace(/[`*\\~\[\]_<]/g, (m, i) => {
            if (m === '_' && i > 0 && i + 1 < str.length && /\w/.test(str[i - 1]) && /\w/.test(str[i + 1])) { return m; }
            if (m === '~') { return m; }
            if (m === '[' && !/^\[[^\]]*\]\(/.test(str.slice(i))) { return m; }
            if (m === ']') { return m; }
            if (m === '<' && !/^<[A-Za-z/!?]/.test(str.slice(i))) { return m; }
            if (m === '*' && /^$|\s/.test(str[i - 1] ?? '') && /^$|\s/.test(str[i + 1] ?? '')) { return m; }
            return '\\' + m;
        });
        if (zeilenanfang) {
            str = str.replace(/^(\+ |[-*>] |>)/, '\\$&').replace(/^(\s*)(#{1,6})(\s|$)/, '$1\\$2$3').replace(/^(\s*\d{1,9})([.)])(\s|$)/, '$1\\$2$3')
                .replace(/^(-{2,}|={1,})\s*$/, '\\$&');
        }
        return str;
    }
}

const serializer = new MarkdownSerializer({
    paragraph(state, node) { state.renderInline(node); state.closeBlock(node); },
    heading(state, node) { state.write(state.repeat('#', node.attrs.level) + ' '); state.renderInline(node, false); state.closeBlock(node); },
    bullet_list(state, node) { state.renderList(node, '  ', () => '- '); },
    ordered_list(state, node) {
        const start = node.attrs.order || 1;
        state.renderList(node, '   ', (i) => `${start + i}. `);
    },
    list_item(state, node) { state.renderContent(node); },
    // Einfacher Umbruch: Brief, E-Mail und Formularseite setzen ihn als neue Zeile. Seit prosemirror-markdown 1.14
    // sammelt der Serialisierer einen Absatz erst als Ganzes; ein write() mitten darin setzte den Absatzwechsel davor
    // an die falsche Stelle („GrüßenIhr Vorstand“). Darum der Umbruch als roher Text im Absatz.
    hard_break(state, node, parent, index) {
        for (let i = index + 1; i < parent.childCount; i++) {
            if (parent.child(i).type !== node.type) { state.text('\n', false); state.zeilenanfang = true; return; }
        }
    },
    platzhalter(state, node) { state.text(node.attrs.text, false); },
    // „Zeilenanfang“ auch nach einem einfachen Umbruch, sonst würde „- “ dort zur Liste
    text(state, node) { state.text(state.esc(node.text, state.zeilenanfang === true)); state.zeilenanfang = false; },
}, {
    em: { open: '*', close: '*', mixable: true, expelEnclosingWhitespace: true },
    strong: { open: '**', close: '**', mixable: true, expelEnclosingWhitespace: true },
    link: { open: '[', close: (_s, m) => `](${m.attrs.href.replace(/[()"\s]/g, encodeURIComponent)})` },
}, { hardBreakNodeName: 'hard_break' });

export function lesen(text) {
    return parser.parse(text ?? '') ?? schema.topNodeType.createAndFill();
}

export function schreiben(doc) {
    const state = new Zustand(serializer.nodes, serializer.marks, { tightLists: true, hardBreakNodeName: 'hard_break' });
    const urText = state.text.bind(state);
    // Absatzanfang maskieren wie die Bibliothek, danach zurücksetzen
    state.text = (t, escape = false) => urText(t, escape);
    const absatz = state.renderInline.bind(state);
    state.renderInline = (p, vomBlockstart = true) => { state.zeilenanfang = vomBlockstart; absatz(p, vomBlockstart); state.zeilenanfang = false; };
    state.renderContent(doc);
    return state.out.replace(/[ \t]+$/gm, '').trim();
}

function bausteine(text) {
    return md.parse(text, {}).flatMap((t) => [t.type + t.tag + (t.attrGet?.('start') ?? ''),
        ...(t.children ?? []).map((c) => `${c.type === 'hardbreak' ? 'softbreak' : c.type}:${c.content}:${c.attrGet?.('href') ?? ''}`)]);
}

/** Kommt der Text aus dem Editor gleichwertig zurück? Wenn nicht (Tabelle, Zitat, Code …), bleibt er Quelltext. */
export function istUmkehrbar(text) {
    if (!text) { return true; }
    try {
        const glatt = (l) => l.join('|').replace(/(\|softbreak::)+\|?$/, '');
        return glatt(bausteine(schreiben(lesen(text)))) === glatt(bausteine(text.trim()));
    } catch {
        return false;
    }
}
