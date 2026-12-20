/**
 * A small formatting editor (bold, italic, underline, bullets, numbering) for
 * the x-rich-text component. Built on the browser's contenteditable, with no
 * packages.
 *
 * What is typed is saved as plain text with markers, never as HTML: see
 * app/Support/RichText.php for the format. toHtml() below mirrors that class;
 * keep the two in step. Pasted text loses its formatting and nothing can be
 * dropped in, so images, links and outside HTML never enter a message.
 */

const MARKS = { '**': 'strong', __: 'em', '++': 'u' };
const ESCAPABLE = '\\*_+-.';
const FORMATS = [
    ['u', '++'],
    ['b', '**'],
    ['i', '__'],
];

const escapeHtml = (text) => text
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');

function lines(text) {
    return String(text ?? '').replace(/\r\n?/g, '\n').split('\n');
}

function classify(line) {
    if (line.startsWith('- ')) return ['ul', line.slice(2)];

    const numbered = line.match(/^\d+\. ([\s\S]*)$/);

    return numbered ? ['ol', numbered[1]] : ['p', line];
}

function tokens(content) {
    const result = [];
    let text = '';

    for (let i = 0; i < content.length; i++) {
        const char = content[i];

        if (char === '\\' && i + 1 < content.length && ESCAPABLE.includes(content[i + 1])) {
            text += content[++i];
            continue;
        }

        const pair = content.slice(i, i + 2);

        if (MARKS[pair]) {
            if (text !== '') result.push({ text, role: 'text' });
            text = '';
            result.push({ text: pair, role: 'mark' });
            i++;
            continue;
        }

        text += char;
    }

    if (text !== '') result.push({ text, role: 'text' });

    return result;
}

function resolve(list) {
    const open = [];

    list.forEach((token, index) => {
        if (token.role !== 'mark') return;

        const previous = list[index - 1];
        const next = list[index + 1];
        const top = open[open.length - 1];

        if (top !== undefined && list[top].text === token.text && previous && !(previous.role === 'text' && /\s$/u.test(previous.text))) {
            list[top].role = 'open';
            token.role = 'close';
            open.pop();
            return;
        }

        const alreadyOpen = open.some((i) => list[i].text === token.text);

        if (!alreadyOpen && next && !(next.role === 'text' && /^\s/u.test(next.text))) {
            open.push(index);
            token.role = 'pending';
            return;
        }

        token.role = 'text';
    });

    return list.map((token) => (token.role === 'mark' || token.role === 'pending' ? { text: token.text, role: 'text' } : token));
}

function inline(content) {
    return resolve(tokens(content)).map((token) => ({
        open: `<${MARKS[token.text]}>`,
        close: `</${MARKS[token.text]}>`,
        text: escapeHtml(token.text),
    })[token.role]).join('');
}

/**
 * Blocks of the text: paragraph lines and runs of list items.
 */
function blocks(text) {
    const result = [];

    for (const line of lines(text)) {
        const [type, content] = classify(line);
        const last = result[result.length - 1];

        if (type !== 'p' && last?.type === type) {
            last.items.push(inline(content));
        } else {
            result.push(type === 'p' ? { type, html: inline(content), blank: content.trim() === '' } : { type, items: [inline(content)] });
        }
    }

    return result;
}

/** HTML for reading, the same as RichText::toHtml() on the server. */
function toHtml(text) {
    let html = '';
    let paragraph = [];
    const flush = () => {
        if (paragraph.length) html += `<p>${paragraph.join('<br>')}</p>`;
        paragraph = [];
    };

    for (const block of blocks(text)) {
        if (block.type === 'p') {
            if (block.blank) flush();
            else paragraph.push(block.html);
            continue;
        }

        flush();
        html += `<${block.type}>${block.items.map((item) => `<li>${item}</li>`).join('')}</${block.type}>`;
    }

    flush();

    return html;
}

/** HTML for the editor: one block per line, so saving it again gives the same text. */
function toEditorHtml(text) {
    if (String(text ?? '') === '') return '';

    return blocks(text).map((block) => block.type === 'p'
        ? `<div>${block.html || '<br>'}</div>`
        : `<${block.type}>${block.items.map((item) => `<li>${item || '<br>'}</li>`).join('')}</${block.type}>`).join('');
}

const BLOCK_TAGS = new Set(['DIV', 'P', 'LI', 'UL', 'OL', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'BLOCKQUOTE', 'PRE', 'SECTION', 'ARTICLE']);

function formatOf(element, inherited) {
    const format = { ...inherited };
    const style = element.style;

    if (['B', 'STRONG'].includes(element.tagName)) format.b = true;
    if (['I', 'EM'].includes(element.tagName)) format.i = true;
    if (element.tagName === 'U') format.u = true;

    if (style?.fontWeight) format.b = style.fontWeight === 'bold' || style.fontWeight === 'bolder' || Number(style.fontWeight) >= 600;
    if (style?.fontStyle) format.i = style.fontStyle === 'italic' || style.fontStyle === 'oblique';
    const decoration = `${style?.textDecoration ?? ''} ${style?.textDecorationLine ?? ''}`;
    if (decoration.includes('underline')) format.u = true;

    return format;
}

const escapeText = (text) => text.replace(/[\\*_+]/g, (char) => `\\${char}`);

/** Write one line's runs with markers, nesting them properly and keeping spaces outside. */
function writeRuns(runs) {
    let output = '';
    let pendingSpace = '';
    const stack = [];

    for (const run of runs) {
        const [, lead, core, trail] = run.text.match(/^(\s*)([\s\S]*?)(\s*)$/);

        if (core === '') {
            pendingSpace += run.text;
            continue;
        }

        const wanted = FORMATS.filter(([key]) => run[key]).map(([, mark]) => mark);

        while (stack.length && stack.some((mark) => !wanted.includes(mark))) {
            output += stack.pop();
        }

        output += escapeText(pendingSpace + lead);
        pendingSpace = '';

        for (const mark of wanted) {
            if (!stack.includes(mark)) {
                stack.push(mark);
                output += mark;
            }
        }

        output += escapeText(core);
        pendingSpace = trail;
    }

    while (stack.length) output += stack.pop();

    return output + escapeText(pendingSpace);
}

/** The stored text for what the editor shows. */
function toText(root) {
    const result = [];
    let current = null;

    const startLine = (prefix = '') => {
        current = { prefix, runs: [], closed: false };
        result.push(current);
    };
    const hasContent = (line) => line.prefix !== '' || line.runs.some((run) => run.text !== '');
    const startBlock = (prefix = '') => {
        if (!current || hasContent(current)) {
            startLine(prefix);
        } else {
            current.prefix = prefix || current.prefix;
            current.closed = false;
        }
    };

    const walk = (node, format, inItem) => {
        if (node.nodeType === Node.TEXT_NODE) {
            node.textContent.split('\n').forEach((part, index) => {
                if (index > 0) inItem ? current.runs.push({ text: ' ', ...format }) : startLine();
                if (part === '') return;
                if (!current || (current.closed && hasContent(current))) startLine();
                current.closed = false;
                current.runs.push({ text: part.replace(/ /g, ' '), ...format });
            });
            return;
        }

        if (node.nodeType !== Node.ELEMENT_NODE) return;

        if (node.tagName === 'BR') {
            if (inItem) current?.runs.push({ text: ' ', ...format });
            else startLine();
            return;
        }

        const childFormat = formatOf(node, format);
        const isBlock = BLOCK_TAGS.has(node.tagName);

        if (node.tagName === 'LI') {
            const list = node.parentElement;
            const number = list?.tagName === 'OL' ? [...list.children].filter((child) => child.tagName === 'LI').indexOf(node) + 1 : 0;
            startBlock(number ? `${number}. ` : '- ');
        } else if (isBlock && !['UL', 'OL'].includes(node.tagName)) {
            startBlock();
        }

        node.childNodes.forEach((child) => walk(child, childFormat, inItem || node.tagName === 'LI'));

        if (isBlock && current) current.closed = true;
    };

    root.childNodes.forEach((child) => walk(child, {}, false));

    const text = result.map((line) => {
        let written = writeRuns(line.runs);

        if (line.prefix === '') {
            written = written.replace(/^- /, '\\- ').replace(/^(\d+)\. /, '$1\\. ');
        }

        return line.prefix + written;
    });

    while (text.length && text[text.length - 1].trim() === '') text.pop();

    return text.join('\n');
}

window.richTextFormat = { toHtml, toEditorHtml, toText };

window.richText = ({ value = '' } = {}) => ({
    value,
    written: null,
    active: { bold: false, italic: false, underline: false, insertUnorderedList: false, insertOrderedList: false },

    init() {
        const source = this.$refs.source;
        const editor = this.$refs.editor;

        // With JavaScript on, the editor is used and the plain box only carries the value,
        // so the editor takes over its id: labels, focus and error links then reach it.
        source.removeAttribute('required');
        editor.id = source.id;
        source.removeAttribute('id');

        const label = document.querySelector(`label[for="${CSS.escape(editor.id)}"]`);

        if (label) {
            label.id ||= `${editor.id}-label`;
            editor.setAttribute('aria-labelledby', label.id);
            label.addEventListener('click', (event) => {
                event.preventDefault();
                this.focusEditor();
            });
        }

        editor.innerHTML = toEditorHtml(this.value);
        this.written = this.value;
        source.value = this.value;

        this.$watch('value', (next) => {
            if (next === this.written) return;

            this.written = next ?? '';
            this.$refs.editor.innerHTML = toEditorHtml(this.written);
            source.value = this.written;
        });

        document.addEventListener('selectionchange', () => {
            if (this.$refs.editor.contains(document.getSelection()?.anchorNode)) this.refreshActive();
        });
    },
    changed() {
        const text = toText(this.$refs.editor);

        // Leave the editor truly empty so its placeholder shows again.
        if (text === '' && this.$refs.editor.innerHTML !== '') this.$refs.editor.innerHTML = '';

        this.written = text;
        this.value = text;
        this.$refs.source.value = text;
        this.$refs.source.dispatchEvent(new Event('input', { bubbles: true }));
        this.refreshActive();
    },
    format(command) {
        this.$refs.editor.focus();
        document.execCommand('styleWithCSS', false, false);
        document.execCommand(command, false, null);
        this.changed();
    },
    refreshActive() {
        for (const command of Object.keys(this.active)) {
            this.active[command] = document.queryCommandState(command);
        }
    },
    paste(event) {
        event.preventDefault();
        document.execCommand('insertText', false, event.clipboardData?.getData('text/plain') ?? '');
    },
    focusEditor() {
        this.$refs.editor.focus();
    },
});
