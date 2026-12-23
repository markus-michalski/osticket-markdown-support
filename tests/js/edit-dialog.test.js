import test from 'node:test';
import assert from 'node:assert/strict';
import { setupDom } from './helpers.js';
import { initializeEditor, registerPlugin } from '../../js/src/bootstrap.js';

const hiddenField = '<input type="hidden" name="format[body]" value="markdown">';

function openDialog(textarea, config = {}) {
    const { window, $ } = setupDom(`<form>${textarea}</form>`);
    window.osTicketMarkdownConfig = { previewApiUrl: '/ajax.php/markdown/preview', ...config };
    $.ajax = () => {};
    registerPlugin();
    initializeEditor($('textarea'));
    return { $, window, editor: $('textarea').data('markdownEditor') };
}

const withSource = `${hiddenField}<textarea name="body" class="large " data-markdown="true"
    data-markdown-format="markdown">\n**a** &lt;b&gt;\n\n\`&lt;i&gt;\`</textarea>`;

test('the source of an entry is edited as Markdown, whatever the default format is', () => {
    for (const config of [{ defaultFormat: 'html' }, { defaultFormat: 'markdown' }, { compactEditors: false }]) {
        const { $, editor } = openDialog(withSource, config);

        assert.equal(editor.currentFormat, 'markdown');
        assert.equal(editor.options.compact, false);
        assert.equal($('textarea').val(), '**a** <b>\n\n`<i>`');
        assert.equal($('.markdown-preview').length, 1);
    }
});

test('the format of the editor is sent after the one of the dialog', () => {
    const { $, window } = openDialog(withSource, { defaultFormat: 'html' });
    const formats = new window.FormData($('form')[0]).getAll('format[body]');

    assert.equal(formats.at(-1), 'markdown');
});

test('an entry without a source is edited as HTML', () => {
    const { editor } = openDialog('<textarea name="body" class="large richtext">&lt;p&gt;a&lt;/p&gt;</textarea>');

    assert.equal(editor.currentFormat, 'html');
});
