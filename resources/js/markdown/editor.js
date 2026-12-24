/* Der sichtbare Texteditor (ProseMirror). Wird erst geladen, wenn ein Markdown-Feld auf der Seite steht. */
import { EditorState, Plugin, TextSelection } from 'prosemirror-state';
import { EditorView } from 'prosemirror-view';
import { baseKeymap, chainCommands, exitCode, setBlockType, toggleMark } from 'prosemirror-commands';
import { history, redo, undo } from 'prosemirror-history';
import { InputRule, inputRules, textblockTypeInputRule, wrappingInputRule } from 'prosemirror-inputrules';
import { keymap } from 'prosemirror-keymap';
import { liftListItem, sinkListItem, splitListItem, wrapInList } from 'prosemirror-schema-list';
import { Fragment, Slice } from 'prosemirror-model';
import { istUmkehrbar, lesen, schema, schreiben } from './umwandlung.js';

const { nodes, marks } = schema;

const umbruch = chainCommands(exitCode, (state, dispatch) => {
    dispatch?.(state.tr.replaceSelectionWith(nodes.hard_break.create()).scrollIntoView());
    return true;
});

function liste(typ) {
    return (state, dispatch, view) => (inKnoten(state, nodes.list_item) ? liftListItem(nodes.list_item) : wrapInList(typ))(state, dispatch, view);
}

function inKnoten(state, typ) {
    const { $from } = state.selection;
    for (let t = $from.depth; t > 0; t--) {
        if ($from.node(t).type === typ) { return true; }
    }
    return false;
}

function ueberschrift(state, dispatch, view) {
    const istTitel = state.selection.$from.parent.type === nodes.heading;
    return (istTitel ? setBlockType(nodes.paragraph) : setBlockType(nodes.heading, { level: 2 }))(state, dispatch, view);
}

const BEFEHLE = {
    fett: toggleMark(marks.strong), kursiv: toggleMark(marks.em), titel: ueberschrift,
    punkte: liste(nodes.bullet_list), zahlen: liste(nodes.ordered_list), zurueck: undo, vor: redo,
};

export function oeffnen(ort, { text, beschriftung, geaendert, gewaehlt }) {
    const zustand = (t) => EditorState.create({
        doc: lesen(t),
        plugins: [
            inputRules({
                rules: [
                    wrappingInputRule(/^\s*[-*]\s$/, nodes.bullet_list),
                    wrappingInputRule(/^(\d+)\.\s$/, nodes.ordered_list, (m) => ({ order: +m[1] })),
                    textblockTypeInputRule(/^(#{1,3})\s$/, nodes.heading, (m) => ({ level: m[1].length })),
                    new InputRule(/\{\{[^{}\n]*\}\}$/, (state, m, a, b) => state.tr.replaceWith(a, b, nodes.platzhalter.create({ text: m[0] }))),
                ],
            }),
            keymap({
                'Mod-b': BEFEHLE.fett, 'Mod-i': BEFEHLE.kursiv, 'Mod-z': undo, 'Mod-y': redo, 'Shift-Mod-z': redo,
                'Shift-Enter': umbruch, Enter: splitListItem(nodes.list_item),
            }),
            // Einrücken mit Strg statt Tab: Tab springt wie überall ins nächste Feld
            keymap({ 'Mod-]': sinkListItem(nodes.list_item), 'Mod-[': liftListItem(nodes.list_item) }),
            keymap(baseKeymap),
            history(),
            new Plugin({
                props: {
                    // Eingefügter Klartext darf Markdown sein
                    clipboardTextParser: (t, $kontext, plain) => {
                        if (plain || !istUmkehrbar(t)) {
                            return new Slice(Fragment.from(t.split(/\n{2,}/).map((a) => nodes.paragraph.create(null, a ? schema.text(a.replace(/\n/g, ' ')) : null))), 1, 1);
                        }
                        const doc = lesen(t);
                        return new Slice(doc.content, 1, 1);
                    },
                    clipboardTextSerializer: (s) => schreiben(nodes.doc.create(null, s.content.firstChild?.isBlock ? s.content : nodes.paragraph.create(null, s.content))),
                },
            }),
        ],
    });

    const melden = (state) => gewaehlt({
        fett: !!marks.strong.isInSet(state.storedMarks ?? state.selection.$from.marks()),
        kursiv: !!marks.em.isInSet(state.storedMarks ?? state.selection.$from.marks()),
        link: !!marks.link.isInSet(state.selection.$from.marks()),
        titel: state.selection.$from.parent.type === nodes.heading,
        punkte: inKnoten(state, nodes.bullet_list), zahlen: inKnoten(state, nodes.ordered_list),
    });

    const view = new EditorView(ort, {
        state: zustand(text),
        attributes: { role: 'textbox', 'aria-multiline': 'true', 'aria-label': beschriftung, spellcheck: 'true', lang: 'de' },
        dispatchTransaction(tr) {
            view.updateState(view.state.apply(tr));
            melden(view.state);
            if (tr.docChanged) { geaendert(schreiben(view.state.doc)); }
        },
    });

    return {
        setzen: (t) => { view.updateState(zustand(t)); },
        befehl: (name) => { BEFEHLE[name](view.state, view.dispatch, view); view.focus(); },
        einfuegen: (t) => {
            const teile = (text) => text.split(/(\{\{[^{}\n]*\}\})/).filter((x) => x !== '')
                .map((x) => (/^\{\{/.test(x) ? nodes.platzhalter.create({ text: x }) : schema.text(x)));
            const { from, to } = view.state.selection;
            if (typeof t === 'string') {
                view.dispatch(view.state.tr.replaceWith(from, to, teile(t)).scrollIntoView());
            } else {
                // Bedingung: erst hinten, dann vorn, damit die Stellen stimmen
                const vorn = teile(t.vor);
                const tr = view.state.tr.insert(to, teile((from === to ? '…' : '') + t.nach)).insert(from, vorn);
                if (from === to) {
                    const a = from + vorn.reduce((n, k) => n + k.nodeSize, 0);
                    tr.setSelection(TextSelection.create(tr.doc, a, a + 1));   // „…“ markiert: einfach weiterschreiben
                }
                view.dispatch(tr.scrollIntoView());
            }
            view.focus();
        },
        hatLink: () => view.state.selection.$from.marks().find((m) => m.type === marks.link)?.attrs.href ?? '',
        link: (href) => {
            const { empty, $from, from, to } = view.state.selection;
            let tr = view.state.tr;
            if (empty && marks.link.isInSet($from.marks())) {
                // Schreibmarke in einem Link: den ganzen Link ändern oder lösen
                const i = $from.index(), start = $from.start();
                let a = start;
                for (let k = 0; k < i; k++) { a += $from.parent.child(k).nodeSize; }
                const b = a + ($from.parent.maybeChild(i)?.nodeSize ?? 0);
                tr = tr.removeMark(a, b, marks.link);
                if (href) { tr = tr.addMark(a, b, marks.link.create({ href })); }
            } else if (empty) {
                if (href) { tr = tr.replaceSelectionWith(schema.text(href, [marks.link.create({ href })]), false); }
            } else {
                tr = tr.removeMark(from, to, marks.link);
                if (href) { tr = tr.addMark(from, to, marks.link.create({ href })); }
            }
            view.dispatch(tr);
            view.focus();
        },
        schliessen: () => view.destroy(),
    };
}

export { istUmkehrbar };
