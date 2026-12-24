import test from 'node:test';
import assert from 'node:assert/strict';
import { setupDom } from './helpers.js';
import { MarkdownEditor } from '../../js/src/core.js';
import { setupCannedResponseHandler } from '../../js/src/canned-response.js';
import { autoInit, registerPlugin, initializeEditor } from '../../js/src/bootstrap.js';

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

function upload(respond, inputs = '<input name="__CSRFToken__" value="t">') {
    const { $, window } = setup(`<form>${inputs}${message('data-draft-namespace="ticket.client"')}</form>`);
    globalThis.FormData = window.FormData;
    const requests = [];
    $.ajax = (options) => {
        // The preview sends requests, too
        if (!/draft/.test(options.url)) return;
        requests.push(options);
        respond?.(options);
    };
    const editor = start($);
    const event = $.Event('drop', {
        originalEvent: { preventDefault() {}, stopPropagation() {}, dataTransfer: { files: ['a', 'b'].map(name => new window.File(['x'], `${name}.png`, { type: 'image/png' })) } }
    });
    editor.container.trigger(event);
    return { $, window, editor, requests };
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

test('an existing draft field is used', async () => {
    const { $, requests } = upload(undefined, '<input name="__CSRFToken__" value="t"><input name="draft_id" value="">');
    await wait(10);
    requests[0].success({ 'a.png': { id: 1, draft_id: 5, url: 'file.php?key=1' } });
    assert.deepEqual($('input[name="draft_id"]').get().map(input => input.value), ['5']);
});

test('an upload without a security token shows an error', () => {
    const { $, editor, requests } = upload(undefined, '');
    assert.equal(requests.length, 0);
    assert.equal(editor.textarea.val().trim(), '');
    assert.match($('.markdown-upload-error').first().text(), /Security token not found/);
});

const field = message('data-draft-namespace="ticket.client"');

test('an upload continues in the editor for another help topic', async () => {
    const { $, editor, requests } = upload();
    await wait(10);
    requests[0].success({ 'a.png': { id: 1, draft_id: 5, url: 'file.php?key=1' } });
    await wait(10);

    editor.container.replaceWith(field);
    const next = start($);
    assert.equal(next.container.find('.markdown-upload-indicator').length, 1);
    requests[1].success({ 'b.png': { id: 2, draft_id: 5, url: 'file.php?key=2' } });

    assert.match(next.textarea.val(), /!\[a\]\(file\.php\?key=1\)\s+!\[b\]\(file\.php\?key=2\)/);
    assert.equal($('.markdown-upload-indicator').length, 0);
    assert.equal($('input[name="draft_id"]').val(), '5');
    assert.equal(next.uploadUrl, 'ajax.php/draft/5/attach');
});

test('an upload that ends before the new editor starts keeps its draft', async () => {
    const { $, editor, requests } = upload();
    await wait(10);
    editor.container.replaceWith(field);
    requests[0].success({ 'a.png': { id: 1, draft_id: 5, url: 'file.php?key=1' } });
    const next = start($);

    assert.match(next.textarea.val(), /!\[a\]\(file\.php\?key=1\)/);
    assert.equal($('input[name="draft_id"]').val(), '5');
});

test('HTML format and an emptied text are kept, too', () => {
    const { $ } = setup(`<form><div id="dynamic-form">${field}</div></form>`);
    const editor = start($);
    editor.currentFormat = 'html';
    $('#dynamic-form').html(field);
    assert.equal(start($).currentFormat, 'html');

    const other = setup(`<form><div id="dynamic-form">${field}</div></form>`);
    start(other.$).textarea.val('');
    other.$('#dynamic-form').html(field);
    other.$('textarea').val('old text');
    assert.equal(start(other.$).textarea.val(), '');
});

test('a text never moves to the form of another ticket', () => {
    const fields = [
        '<textarea name="response"></textarea>',
        '<textarea name="note"></textarea>',
        message('data-draft-namespace="ticket.staff"')
    ];
    for (const html of fields) {
        for (const text of ['secret for customer 1', '']) {
            const { $ } = setup(`<div id="pjax-container"><form>${html}</form></div>`);
            start($).textarea.val(text);
            $('#pjax-container').html(`<form>${html}</form>`);
            $('textarea').val('draft of ticket 2');
            assert.equal(start($).textarea.val(), 'draft of ticket 2');
        }
    }
});

test('replies and notes are not restored within one form', () => {
    const { $ } = setup('<form><div id="content"><textarea name="response"></textarea></div></form>');
    start($).textarea.val('sent reply');
    $('#content').html('<textarea name="response"></textarea>');
    assert.equal(start($).textarea.val(), '');
});

test('the text of a field that is still in the page is not copied', () => {
    const { $ } = setup(`<form>${field}${field}</form>`);
    const [first, second] = $('textarea').get();
    initializeEditor($(first));
    $(first).val('first');
    initializeEditor($(second));
    assert.equal($(second).val(), '');
});

test('fields whose format cannot be sent keep the editor of osTicket', () => {
    for (const name of ['trans[de][description]', 'a.b', 'a b', '']) {
        const { $ } = setup(`<form><textarea name="${name}" class="richtext"></textarea></form>`);
        assert.equal(start($), undefined);
    }
});

async function switchTo(editor, format) {
    editor.switchFormat(format);
    for (let i = 0; i < 100 && (editor.busy || editor.rendering || editor.currentFormat !== format); i++) await wait(20);
}
const sent = ($) => $('input[type=hidden]').get().map(input => `${input.name}=${input.value}`);

test('empty compact editors send the selected format', async () => {
    for (const defaultFormat of ['html', 'markdown']) {
        for (const name of ['comments', '1234567890abcd', 'signature']) {
            const { $ } = setup(`<form><textarea name="${name}" class="richtext"></textarea></form>`, { defaultFormat });
            const editor = start($);
            await switchTo(editor, 'html');
            editor.textarea.val('<p><br></p>');
            await switchTo(editor, 'markdown');
            assert.equal(editor.textarea.val(), '');
            assert.deepEqual(sent($), [`format[${name}]=markdown`]);
        }
    }
});

test('compact editors with content start in HTML format', async () => {
    const html = '<p><strong>a</strong></p>';
    for (const name of ['1234567890abcd', '1234567890abcdef', 'comments', 'body', 'signature']) {
        const { $ } = setup(`<form><div class="redactor-box"><textarea name="${name}" class="richtext">${html}</textarea></div></form>`);
        const editor = start($);
        assert.equal(editor.currentFormat, 'html');
        assert.equal($('.format-switcher-select').val(), 'html');
        assert.equal($('.redactor-box .format-switcher-select').length, 0);
        assert.deepEqual(sent($), [`format[${name}]=html`]);

        await switchTo(editor, 'markdown');
        assert.equal(editor.textarea.val(), '**a**');
        assert.equal($('.format-switcher-select').length, 1);
        assert.deepEqual(sent($), [`format[${name}]=markdown`]);

        editor.switchFormat('html');
        assert.deepEqual(sent($), [`format[${name}]=html`]);
    }
});

test('uploads running during a help topic change use the new editor', async () => {
    const { $, window, editor, requests } = upload();
    const uploads = () => requests.filter(request => /draft/.test(request.url));
    await wait(10);
    editor.container.replaceWith(field);
    const next = start($);
    next.container.trigger($.Event('drop', {
        originalEvent: { preventDefault() {}, stopPropagation() {}, dataTransfer: { files: [new window.File(['x'], 'c.png', { type: 'image/png' })] } }
    }));
    assert.deepEqual(next.textarea.val().match(/\d(?=\]\(\))/g).sort(), ['1', '2', '3']);
    await wait(10);
    assert.equal(uploads().length, 1);

    uploads()[0].success({ 'a.png': { id: 1, draft_id: 5, url: 'file.php?key=1' } });
    await wait(10);
    assert.equal(uploads()[1].url, 'ajax.php/draft/5/attach');
    uploads()[1].error({ responseText: '{"error":"too large"}' });
    await wait(10);
    assert.equal(next.container.find('.markdown-upload-error').text(), 'too large');
    assert.equal(uploads().length, 3);
    uploads()[2].success({ 'c.png': { id: 3, draft_id: 5, url: 'file.php?key=3' } });
    assert.doesNotMatch(next.textarea.val(), /Uploading/);
});

test('editors start on their own and again after a help topic change', async () => {
    const other = '<textarea name="c3d4" class="richtext"></textarea>';
    const { $, window } = setup(`<form><div id="dynamic-form">${field}${other}</div></form>`, { compactEditors: false });
    globalThis.Node = window.Node;
    $.expr.pseudos.visible = () => true;
    autoInit();
    await wait(2300);
    assert.equal($('.markdown-editor-container').length, 1);
    $('textarea[name=a1b2]').val('- a\n    - b');

    $('#dynamic-form').html(field + other);
    await wait(700);
    assert.equal($('.markdown-editor-container').length, 1);
    assert.equal($('textarea[name=a1b2]').val(), '- a\n    - b');
});

function image(window, name = 'a.png', type = 'image/png') {
    return new window.File(['x'], name, { type });
}

function paste($, editor, items) {
    const event = $.Event('paste', { originalEvent: { preventDefault() {}, clipboardData: { items } } });
    editor.textarea.trigger(event);
    return event.isDefaultPrevented();
}

test('pasted images are uploaded, pasted text is left to the browser', async () => {
    const { $, window, editor, requests } = upload();
    await wait(10);
    requests.length = 0;
    assert.equal(paste($, editor, [{ type: 'text/plain', getAsFile: () => null }]), false);
    assert.equal(paste($, editor, [{ type: 'image/svg+xml', getAsFile: () => image(window) }]), false);
    assert.equal(paste($, editor, [{ type: 'image/png', getAsFile: () => image(window) }]), true);
    assert.match(editor.textarea.val(), /Uploading/);
});

test('names and URLs of uploaded images cannot break the Markdown', async () => {
    const { editor, requests } = upload();
    await wait(10);
    requests[0].success({ '[x](y).png': { id: 1, draft_id: 5, url: 'javascript:alert(1)' } });
    assert.match(editor.textarea.val(), /!\[xy\]\(#invalid-url\)/);
});

test('the image button uploads the selected files', (context) => {
    context.mock.timers.enable({ apis: ['setTimeout'] });
    const { $, window } = setup(`<form><input name="__CSRFToken__" value="t">${field}</form>`);
    globalThis.FormData = window.FormData;
    const editor = start($);
    editor.toolbar.find('[data-action="image"]').trigger('click');
    const $input = $('body > input[type="file"]');
    Object.defineProperty($input[0], 'files', { value: [image(window)] });
    $input.trigger('change');
    assert.match(editor.textarea.val(), /Uploading/);
    assert.equal($('body > input[type="file"]').length, 0);
});

test('without an upload address the image button shows an error', (context) => {
    context.mock.timers.enable({ apis: ['setTimeout'] });
    const { $ } = setup('<form><textarea name="response"></textarea></form>');
    const editor = start($);
    editor.toolbar.find('[data-action="image"]').trigger('click');
    assert.match($('.markdown-upload-error').text(), /not available/);
    assert.equal($('body > input[type="file"]').length, 0);
});

for (const [ticket, url] of [['', 'ajax.php/kb/canned-response/3.json'], ['<input name="id" value="9">', 'ajax.php/tickets/9/canned-resp/3.json']]) {
    test(`a canned response is inserted as Markdown with its files: ${url}`, async () => {
        const { $ } = setup(`<form>${ticket}<select id="cannedResp"><option value="0"></option><option value="3">x</option></select>
            <textarea name="response"></textarea><div class="attachments"><div class="dropzone"></div></div></form>`);
        const files = [];
        const requests = [];
        $.ajax = (options) => { if (/canned/.test(options.url)) requests.push(options); };
        $('.dropzone').data('dropbox', { addNode: file => files.push(file) });
        const editor = start($);
        setupCannedResponseHandler(editor);
        await wait(600);

        $('#cannedResp').trigger('change');
        assert.equal(requests.length, 0);
        $('#cannedResp').val('3').trigger('change');
        assert.deepEqual(requests.map(request => request.url), [url]);
        requests[0].success({ response: '<p><b>a</b></p>', files: ['f'] });
        assert.equal(editor.textarea.val().trim(), '**a**');
        assert.deepEqual(files, ['f']);
    });
}

for (const [name, wrap] of [
    ['next to', textarea => textarea.after('<div class="redactor-box"></div>')],
    ['around', textarea => textarea.wrap('<div class="redactor-box"></div>')]
]) {
    test(`an HTML editor that osTicket starts ${name} a Markdown field is removed`, async () => {
        const { $, window } = setup(`<form>${field}</form>`);
        globalThis.Node = window.Node;
        const editor = start($);
        autoInit();
        await wait(500);
        editor.textarea.val('**a**');
        wrap(editor.textarea);
        $(window.document).trigger('ajaxComplete');
        assert.equal($('.redactor-box').length, 0);
        assert.equal(editor.textarea[0].isConnected, true);
        assert.equal(editor.textarea.val(), '**a**');
    });

    test(`an HTML editor that starts ${name} a Markdown field without a request is removed`, async () => {
        const { $ } = setup(`<form>${field}</form>`);
        const editor = start($);
        await wait(500);
        editor.textarea.val('**a**');
        wrap(editor.textarea);
        await wait(10);
        assert.equal($('.redactor-box').length, 0);
        assert.equal(editor.textarea[0].isConnected, true);
        assert.equal(editor.textarea.val(), '**a**');
        assert.equal(editor.textarea.data('markdownEditor'), editor);
    });

    test(`an HTML editor that starts ${name} a field after switching back to Markdown is removed`, async () => {
        const { $ } = setup(`<form>${field}</form>`);
        const editor = start($);
        editor.switchFormat('html');
        await wait(300);
        editor.switchFormat('markdown');
        await wait(500);
        assert.equal(editor.currentFormat, 'markdown');
        editor.textarea.val('**a**');
        wrap(editor.textarea);
        await wait(10);
        assert.equal($('.redactor-box').length, 0);
        assert.equal(editor.textarea[0].isConnected, true);
        assert.equal(editor.textarea.val(), '**a**');
    });
}

test('the HTML editor is kept after a request when the field was switched to HTML', async () => {
    const { $, window } = setup(`<form>${field}</form>`);
    globalThis.Node = window.Node;
    const editor = start($);
    autoInit();
    editor.switchFormat('html');
    await wait(500);
    assert.equal(editor.currentFormat, 'html');
    editor.textarea.wrap('<div class="redactor-box"></div>');
    $(window.document).trigger('ajaxComplete');
    assert.equal($('.redactor-box').length, 1);
});

test('the format is sent once after osTicket renders the message field again', async () => {
    const { $ } = setup(`<form><div id="dynamic-form">${field}</div></form>`, { defaultFormat: 'html' });
    start($);
    assert.deepEqual(sent($), ['format[a1b2]=html']);

    $('#dynamic-form').html(field);
    const editor = start($);
    assert.deepEqual(sent($), ['format[a1b2]=html']);

    await switchTo(editor, 'markdown');
    assert.deepEqual(sent($), ['format[a1b2]=markdown']);
});
