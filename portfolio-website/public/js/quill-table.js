/**
 * Table support for the admin blog editor (Quill 1.3.6).
 *
 * Quill 1 has no table format, so it used to flatten tables into one paragraph.
 * Here each table is one atomic block: the editor shows it read-only and keeps
 * its HTML exactly as written. Tables are inserted and edited in a small grid
 * editor (a modal), which rebuilds the table only when you save a change.
 *
 * Usage (before `new Quill`):
 *   modules: { clipboard: { matchers: QuillTable.matchers }, toolbar: { handlers: { table: () => QuillTable.insert(quill) } } }
 * then QuillTable.attach(quill) after it, and QuillTable.serialize(quill) on submit.
 */
(function () {
    'use strict';

    const BlockEmbed = Quill.import('blots/block/embed');
    const Delta = Quill.import('delta');

    const DANGEROUS = 'script,style,iframe,frame,frameset,object,embed,applet,form,input,button,textarea,select,link,meta,base,svg,math,template,noscript';

    /** Removes elements and attributes that can run code. Leaves everything else untouched. */
    function defuse(root) {
        root.querySelectorAll(DANGEROUS).forEach(el => el.remove());
        root.querySelectorAll('*').forEach(el => {
            [...el.attributes].forEach(attr => {
                const name = attr.name.toLowerCase();
                if (name.startsWith('on')) el.removeAttribute(attr.name);
                else if (['href', 'src', 'xlink:href', 'formaction', 'action'].includes(name) && /^(javascript|vbscript|data):/i.test(attr.value.replace(/[\u0000-\u0020]+/g, '')) && !(name === 'src' && /^\s*data:image\//i.test(attr.value))) el.removeAttribute(attr.name);
            });
        });
        return root;
    }

    class TableEmbed extends BlockEmbed {
        static create(html) {
            const node = super.create();
            node.setAttribute('contenteditable', 'false');
            node.setAttribute('data-table', html);
            node.innerHTML =
                '<div class="qt-bar">' +
                '<span class="qt-label"><i class="fas fa-table"></i> Table</span>' +
                '<button type="button" class="qt-btn" data-qt="edit"><i class="fas fa-pen"></i> Edit table</button>' +
                '<button type="button" class="qt-btn qt-danger" data-qt="remove"><i class="fas fa-trash"></i> Remove</button>' +
                '</div><div class="qt-scroll"></div>';
            const shown = document.createElement('template');
            shown.innerHTML = html;
            defuse(shown.content);
            node.querySelector('.qt-scroll').appendChild(shown.content);
            return node;
        }

        static value(node) {
            return node.getAttribute('data-table');
        }
    }
    TableEmbed.blotName = 'table-embed';
    // A custom element, so no ordinary tag in a post is mistaken for this blot.
    TableEmbed.tagName = 'quill-table';
    TableEmbed.className = 'ql-table-embed';
    Quill.register(TableEmbed);

    /** Loading or pasting a table makes one table block holding its HTML. */
    function matchTable(node) {
        // A table nested in a table cell is part of its outer table's HTML already.
        if (node.parentElement && node.parentElement.closest('table')) return new Delta();
        const copy = node.cloneNode(true);
        const holder = document.createElement('div');
        holder.appendChild(copy);
        defuse(holder);
        return new Delta().insert({ 'table-embed': copy.outerHTML });
    }

    /** The editor's HTML for saving: each table block becomes its table again. */
    function serialize(quill) {
        const clone = quill.root.cloneNode(true);
        clone.querySelectorAll('quill-table').forEach(el => {
            const t = document.createElement('template');
            t.innerHTML = el.getAttribute('data-table') || '';
            el.replaceWith(t.content);
        });
        return clone.innerHTML;
    }

    // ------------------------------------------------------------------
    // Grid editor (modal)
    // ------------------------------------------------------------------

    const CELL_INLINE = ['A', 'STRONG', 'B', 'EM', 'I', 'U', 'S', 'CODE', 'BR', 'SUB', 'SUP'];

    /** Cell content keeps simple inline formatting and safe links only. */
    function cleanCell(html) {
        const t = document.createElement('template');
        t.innerHTML = html;
        defuse(t.content);
        const walk = parent => {
            [...parent.childNodes].forEach(node => {
                if (node.nodeType === Node.TEXT_NODE) return;
                if (node.nodeType !== Node.ELEMENT_NODE) { node.remove(); return; }
                walk(node);
                if (!CELL_INLINE.includes(node.tagName)) {
                    // Block elements from Enter or paste become line breaks; others are unwrapped.
                    const block = /^(DIV|P|LI|H[1-6]|BLOCKQUOTE|PRE)$/.test(node.tagName);
                    if (block && node.previousSibling) parent.insertBefore(document.createElement('br'), node);
                    while (node.firstChild) parent.insertBefore(node.firstChild, node);
                    node.remove();
                    return;
                }
                [...node.attributes].forEach(attr => {
                    const keep = node.tagName === 'A' && (attr.name === 'href' && /^\s*(https?:|mailto:|\/|#)/i.test(attr.value) || attr.name === 'title' || (attr.name === 'target' && attr.value === '_blank'));
                    if (!keep) node.removeAttribute(attr.name);
                });
                if (node.tagName === 'A' && node.getAttribute('target') === '_blank') node.setAttribute('rel', 'noopener noreferrer');
            });
        };
        walk(t.content);
        const div = document.createElement('div');
        div.appendChild(t.content);
        return div.innerHTML.replace(/(<br>)+$/, '').trim();
    }

    let modal = null;
    let state = null; // { rows: [[html]], header: bool, onSave }
    let focused = { r: 0, c: 0 };

    function buildModal() {
        modal = document.createElement('div');
        modal.className = 'qt-modal';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-labelledby', 'qt-title');
        modal.hidden = true;
        modal.innerHTML =
            '<div class="qt-dialog">' +
            '<div class="qt-head"><h2 id="qt-title">Edit table</h2>' +
            '<label class="qt-check"><input type="checkbox" id="qt-header"> First row is a header</label></div>' +
            '<div class="qt-tools">' +
            '<button type="button" data-op="row-above">Row above</button>' +
            '<button type="button" data-op="row-below">Row below</button>' +
            '<button type="button" data-op="row-delete">Delete row</button>' +
            '<span class="qt-sep"></span>' +
            '<button type="button" data-op="col-left">Column left</button>' +
            '<button type="button" data-op="col-right">Column right</button>' +
            '<button type="button" data-op="col-delete">Delete column</button>' +
            '</div>' +
            '<p class="qt-hint">Click a cell to type. Row and column buttons act on the selected cell. Enter moves down; Shift+Enter adds a line break.</p>' +
            '<div class="qt-grid-wrap"><table class="qt-grid"></table></div>' +
            '<div class="qt-actions">' +
            '<button type="button" class="btn btn-secondary" data-op="cancel">Cancel</button>' +
            '<button type="button" class="btn btn-primary" data-op="save">Save table</button>' +
            '</div></div>';
        document.body.appendChild(modal);

        modal.addEventListener('click', e => {
            if (e.target === modal) { close(); return; }
            const btn = e.target.closest('[data-op]');
            if (!btn) return;
            capture();
            const { r, c } = focused;
            const cols = state.rows[0].length;
            switch (btn.dataset.op) {
                case 'row-above': state.rows.splice(r, 0, Array(cols).fill('')); break;
                case 'row-below': state.rows.splice(r + 1, 0, Array(cols).fill('')); focused.r = r + 1; break;
                case 'row-delete': if (state.rows.length > 1) { state.rows.splice(r, 1); focused.r = Math.min(r, state.rows.length - 1); } break;
                case 'col-left': state.rows.forEach(row => row.splice(c, 0, '')); break;
                case 'col-right': state.rows.forEach(row => row.splice(c + 1, 0, '')); focused.c = c + 1; break;
                case 'col-delete': if (cols > 1) { state.rows.forEach(row => row.splice(c, 1)); focused.c = Math.min(c, cols - 2); } break;
                case 'cancel': close(); return;
                case 'save': save(); return;
            }
            render();
        });
        modal.querySelector('#qt-header').addEventListener('change', e => { capture(); state.header = e.target.checked; render(); });
        modal.addEventListener('keydown', e => {
            if (e.key === 'Escape') { e.preventDefault(); close(); return; }
            const cell = e.target.closest && e.target.closest('.qt-grid [data-r]');
            if (cell && e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                const next = modal.querySelector(`[data-r="${+cell.dataset.r + 1}"][data-c="${cell.dataset.c}"]`);
                if (next) next.focus();
            }
        });
        modal.addEventListener('focusin', e => {
            const cell = e.target.closest && e.target.closest('.qt-grid [data-r]');
            if (cell) focused = { r: +cell.dataset.r, c: +cell.dataset.c };
        });
    }

    /** Reads what was typed in the grid back into state. */
    function capture() {
        modal.querySelectorAll('.qt-grid [data-r]').forEach(cell => {
            state.rows[+cell.dataset.r][+cell.dataset.c] = cell.innerHTML;
        });
    }

    function render() {
        const grid = modal.querySelector('.qt-grid');
        grid.innerHTML = state.rows.map((row, r) =>
            '<tr>' + row.map((html, c) => {
                const tag = state.header && r === 0 ? 'th' : 'td';
                return `<${tag} contenteditable="true" data-r="${r}" data-c="${c}" aria-label="Row ${r + 1}, column ${c + 1}">${cleanCell(html)}</${tag}>`;
            }).join('') + '</tr>'
        ).join('');
        modal.querySelector('#qt-header').checked = state.header;
        const target = grid.querySelector(`[data-r="${focused.r}"][data-c="${focused.c}"]`);
        if (target) target.focus();
    }

    function toHtml() {
        const rows = state.rows.map(row => row.map(cleanCell));
        const line = (row, tag) => '<tr>' + row.map(html => `<${tag}>${html}</${tag}>`).join('') + '</tr>';
        let html = '<table>';
        let body = rows;
        if (state.header) {
            html += '<thead>' + line(rows[0], 'th') + '</thead>';
            body = rows.slice(1);
        }
        if (body.length) html += '<tbody>' + body.map(row => line(row, 'td')).join('') + '</tbody>';
        return html + '</table>';
    }

    let opener = null;

    function open(html, onSave) {
        if (!modal) buildModal();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const table = doc.querySelector('table');
        if (table && table.querySelector('[colspan]:not([colspan="1"]), [rowspan]:not([rowspan="1"]), table table')) {
            window.alert('This table has merged cells or a nested table, which the table editor can\'t edit without losing them. It will be kept exactly as it is.');
            return;
        }
        const trs = table ? [...table.rows] : [];
        let rows = trs.map(tr => [...tr.cells].map(cell => cell.innerHTML));
        if (!rows.length) rows = [['', '', ''], ['', '', ''], ['', '', '']];
        const cols = Math.max(...rows.map(r => r.length), 1);
        rows = rows.map(r => r.concat(Array(cols - r.length).fill('')));
        const header = !table || !!table.tHead || (trs[0] && [...trs[0].cells].every(c => c.tagName === 'TH'));
        state = { rows, header, onSave };
        focused = { r: 0, c: 0 };
        opener = document.activeElement;
        modal.querySelector('#qt-title').textContent = table ? 'Edit table' : 'Insert table';
        modal.hidden = false;
        document.body.classList.add('qt-open');
        render();
    }

    function close() {
        modal.hidden = true;
        document.body.classList.remove('qt-open');
        state = null;
        if (opener && opener.focus) opener.focus();
    }

    function save() {
        capture();
        const html = toHtml();
        const onSave = state.onSave;
        close();
        onSave(html);
    }

    // ------------------------------------------------------------------
    // Wiring
    // ------------------------------------------------------------------

    function insert(quill) {
        const range = quill.getSelection(true);
        const index = range ? range.index : quill.getLength();
        open('', html => {
            quill.insertEmbed(index, 'table-embed', html, 'user');
            quill.setSelection(index + 1, 0, 'silent');
        });
    }

    function attach(quill) {
        const button = quill.getModule('toolbar').container.querySelector('button.ql-table');
        if (button) {
            button.innerHTML = '<i class="fas fa-table"></i>';
            button.title = 'Insert table';
            button.setAttribute('aria-label', 'Insert table');
        }
        quill.root.addEventListener('click', e => {
            const btn = e.target.closest('[data-qt]');
            if (!btn) return;
            e.preventDefault();
            const node = btn.closest('quill-table');
            const blot = node && Quill.find(node);
            if (!blot) return;
            if (btn.dataset.qt === 'remove') {
                if (window.confirm('Remove this table from the post?')) quill.deleteText(quill.getIndex(blot), 1, 'user');
                return;
            }
            open(node.getAttribute('data-table'), html => {
                const index = quill.getIndex(Quill.find(node) || blot);
                quill.updateContents(new Delta().retain(index).delete(1).insert({ 'table-embed': html }), 'user');
            });
        });
    }

    window.QuillTable = { matchers: [['TABLE', matchTable]], attach, insert, serialize };
})();
