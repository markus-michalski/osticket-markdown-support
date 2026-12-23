import test from 'node:test';
import assert from 'node:assert/strict';
import { setupDom } from './helpers.js';
import { t } from '../../js/src/i18n.js';
import { MarkdownEditor } from '../../js/src/core.js';

test('texts are taken from the configuration of the page', () => {
    const { window } = setupDom();
    window.osTicketMarkdownConfig = { texts: { Preview: 'Vorschau' } };
    assert.equal(t('Preview'), 'Vorschau');
    assert.equal(t('Quote'), 'Quote');
    assert.equal(t('constructor'), 'constructor');
    delete window.osTicketMarkdownConfig;
    assert.equal(t('Preview'), 'Preview');
});

test('the editor shows translated texts as plain text', () => {
    const { window, $ } = setupDom('<form><textarea name="note"></textarea></form>');
    window.osTicketMarkdownConfig = {
        defaultFormat: 'markdown', previewApiUrl: '/p',
        texts: { Preview: '<b>Vorschau</b>', 'Bold (Ctrl+B)': 'Fett (Strg+B)', 'Enter the URL:': 'URL eingeben:', Quote: 'Zitat' }
    };
    const editor = new MarkdownEditor($('textarea'));
    assert.equal($('.markdown-preview-header').text(), '<b>Vorschau</b>');
    assert.equal($('[data-action=bold]').attr('title'), 'Fett (Strg+B)');

    let question;
    globalThis.prompt = (text) => { question = text; return null; };
    editor.insertLink();
    assert.equal(question, 'URL eingeben:');
    editor.insertCodeBlock();
    assert.equal(question, 'Programming language (optional):');
    editor.textarea.val('');
    editor.insertBlockquote();
    assert.equal(editor.textarea.val(), '> Zitat');
});
