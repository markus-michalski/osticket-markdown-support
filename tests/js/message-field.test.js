import test from 'node:test';
import assert from 'node:assert/strict';
import { setupDom } from './helpers.js';
import { MarkdownEditor } from '../../js/src/core.js';
import { registerPlugin, initializeEditor } from '../../js/src/bootstrap.js';

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

function setup(body, config = {}) {
    const dom = setupDom(body);
    dom.window.osTicketMarkdownConfig = { defaultFormat: 'markdown', previewApiUrl: '/ajax.php/markdown/preview', ...config };
    dom.$.fn.redact = () => {};
    dom.$.ajax = () => {};
    registerPlugin();
    return dom;
}
const message = (attributes = '') => `<textarea name="a1b2" class="richtext draft" ${attributes}></textarea>`;
const start = ($) => {
    $('textarea').each((i, textarea) => initializeEditor($(textarea)));
    return $('textarea').data('markdownEditor');
};

test('message fields of web forms get the full editor', () => {
    for (const namespace of ['ticket.client', 'ticket.staff']) {
        const { $ } = setup(`<form><div>${message(`data-draft-namespace="${namespace}" data-draft-object-id="7"`)}</div></form>`);
        const editor = start($);
        assert.equal(editor.options.compact, false);
        assert.equal($('.markdown-preview').length, 1);
        assert.equal(editor.uploadUrl, `ajax.php/draft/${namespace}.7/attach`);
    }
});

test('other rich text fields get a compact editor for agents only', () => {
    const { $ } = setup('<form><textarea name="c3d4" class="richtext"></textarea></form>');
    assert.equal(start($).options.compact, true);

    const client = setup('<form><textarea name="c3d4" class="richtext"></textarea></form>', { compactEditors: false });
    assert.equal(start(client.$), undefined);
});

test('a form without a table has one preview after switching back and forth', async () => {
    const { $ } = setup(`<form><div>${message('data-draft-namespace="ticket.client"')}</div></form>`);
    const editor = start($);
    editor.switchFormat('html');
    await wait(300);
    assert.equal($('.markdown-preview').length, 0);
    editor.switchFormat('markdown');
    await wait(300);
    assert.equal(editor.currentFormat, 'markdown');
    assert.equal($('.markdown-preview').length, 1);
});

test('without a preview URL there is neither a preview nor a button for it', async () => {
    const { $ } = setup(`<form>${message('data-draft-namespace="ticket.client"')}</form>`, { previewApiUrl: '' });
    const editor = start($);
    editor.switchFormat('html');
    await wait(300);
    editor.switchFormat('markdown');
    await wait(300);
    assert.equal(editor.currentFormat, 'markdown');
    assert.equal($('.markdown-preview, .markdown-preview-toggle').length, 0);
    assert.equal($('.markdown-toolbar').length, 1);
});

test('text and format are kept when osTicket renders the message field again', () => {
    const { $ } = setup(`<form><div id="dynamic-form">${message('data-draft-namespace="ticket.client"')}</div></form>`, { defaultFormat: 'html' });
    const markdown = '- a\n    - <b>\n\n```\n  x\n```';
    const editor = start($);
    editor.applyFormat('markdown');
    editor.textarea.val(markdown);

    $('#dynamic-form').empty().append(message('data-draft-namespace="ticket.client"'));
    $('textarea').val('- a - <b> ``` x ```');
    const next = start($);

    assert.notEqual(next, editor);
    assert.equal(next.currentFormat, 'markdown');
    assert.equal($('.format-switcher-select').val(), 'markdown');
    assert.equal($('textarea').val(), markdown);
});

function upload(respond) {
    const { $, window } = setup(`<form><input name="__CSRFToken__" value="t">${message('data-draft-namespace="ticket.client"')}</form>`);
    globalThis.FormData = window.FormData;
    const requests = [];
    $.ajax = (options) => { requests.push(options); respond?.(options); };
    const editor = new MarkdownEditor($('textarea'));
    const event = $.Event('drop', {
        originalEvent: { preventDefault() {}, stopPropagation() {}, dataTransfer: { files: ['a', 'b'].map(name => new window.File(['x'], `${name}.png`, { type: 'image/png' })) } }
    });
    editor.container.trigger(event);
    return { $, editor, requests };
}

test('images are uploaded one after another into the same draft', async () => {
    const { $, editor, requests } = upload();
    await wait(10);
    assert.deepEqual(requests.map(r => r.url), ['ajax.php/draft/ticket.client/attach']);

    requests[0].success({ 'a.png': { id: 1, draft_id: 5, url: 'file.php?key=1' } });
    await wait(10);
    assert.deepEqual(requests.map(r => r.url), ['ajax.php/draft/ticket.client/attach', 'ajax.php/draft/5/attach']);
    requests[1].success({ 'b.png': { id: 2, draft_id: 5, url: 'file.php?key=2' } });

    assert.match(editor.textarea.val(), /!\[a\]\(file\.php\?key=1\)\s+!\[b\]\(file\.php\?key=2\)/);
    assert.equal($('input[name="draft_id"]').val(), '5');
    assert.equal($('textarea').attr('data-draft-id'), '5');
});

test('a failed upload does not block the next one', async () => {
    const { requests } = upload((options) => options.error({ responseText: '' }));
    await wait(10);
    assert.equal(requests.length, 2);
});
