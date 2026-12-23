import test from 'node:test';
import assert from 'node:assert/strict';
import { setupDom } from './helpers.js';
import { MarkdownEditor } from '../../js/src/core.js';

function createEditor(options = {}) {
    const { window, $ } = setupDom('<form><textarea name="response"></textarea></form>');
    window.osTicketMarkdownConfig = { defaultFormat: 'markdown' };
    $.ajax = () => {};
    const editor = new MarkdownEditor($('textarea'), options);
    return { editor, $, textarea: editor.textarea[0] };
}

function click(editor, action) {
    editor.toolbar.find(`[data-action="${action}"]`).trigger('click');
    return editor.textarea.val();
}

const buttons = [
    ['bold', '**bold text**', '**a\nb**'],
    ['italic', '*italic text*', '*a\nb*'],
    ['code', '`code`', '`a\nb`'],
    ['link', '[Link Text](https://example.org)', '[a\nb](https://example.org)'],
    ['codeblock', '```https://example.org\ncode here\n```', '```https://example.org\na\nb\n```'],
    ['ul', '- List Item', '- a\n- b'],
    ['ol', '1. List Item', '1. a\n2. b'],
    ['quote', '> Quote', '> a\n> b']
];

for (const [action, empty, selected] of buttons) {
    test(`button ${action}`, () => {
        globalThis.prompt = () => 'https://example.org';
        const { editor, textarea } = createEditor();
        assert.equal(click(editor, action), empty);

        textarea.value = 'x a\nb y';
        textarea.setSelectionRange(2, 5);
        assert.equal(click(editor, action), `x ${selected} y`);
    });
}

test('button hr inserts at the cursor', () => {
    const { editor, textarea } = createEditor();
    textarea.value = 'ab';
    textarea.setSelectionRange(1, 1);
    assert.equal(click(editor, 'hr'), 'a\n\n---\n\nb');
});

test('a cancelled link changes nothing', () => {
    globalThis.prompt = () => null;
    const { editor } = createEditor();
    assert.equal(click(editor, 'link'), '');
});

for (const [name, text, position] of [['empty line', '', 0], ['start of the line', 'a', 0], ['end of the line', 'a', 1]]) {
    test(`heading levels repeat after the sixth: ${name}`, () => {
        const { editor, textarea } = createEditor();
        textarea.value = `x\n${text}`;
        textarea.setSelectionRange(2 + position, 2 + position);
        for (const level of [1, 2, 3, 4, 5, 6, 1]) {
            assert.equal(click(editor, 'heading'), `x\n${'#'.repeat(level)} ${text}`);
        }
    });
}

test('the cursor stays at the same text when the heading level changes', () => {
    const { editor, textarea } = createEditor();
    textarea.value = '###### abc';
    textarea.setSelectionRange(8, 8);
    click(editor, 'heading');
    assert.equal(textarea.value.slice(textarea.selectionStart), 'bc');
});

for (const [name, text, position, expected, cursor] of [
    ['text that starts with a line break', '\nabc', 0, '# \nabc', 2],
    ['marker without text', '#\nfoo', 1, '## \nfoo', 3],
    ['cursor before the marker', '# a', 0, '## a', 3]
]) {
    test(`the heading button only changes the current line: ${name}`, () => {
        const { editor, textarea } = createEditor();
        textarea.value = text;
        textarea.setSelectionRange(position, position);
        assert.equal(click(editor, 'heading'), expected);
        assert.equal(textarea.selectionStart, cursor);
    });
}

test('compact editors have no image button, unknown buttons are ignored', () => {
    const { editor } = createEditor({ compact: true, toolbarButtons: ['bold', 'image', 'unknown'] });
    assert.deepEqual(editor.toolbar.find('button').get().map(button => button.dataset.action), ['bold']);
});
