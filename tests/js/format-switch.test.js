import test from 'node:test';
import assert from 'node:assert/strict';
import { setupDom } from './helpers.js';
import { MarkdownEditor } from '../../js/src/core.js';
import { insertCannedResponse } from '../../js/src/canned-response.js';

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

async function waitFor(condition) {
    for (let i = 0; i < 100 && !condition(); i++) {
        await wait(20);
    }
}

function createEditor(respond, { content = '', defaultFormat = 'markdown', options = {}, prepare = () => {} } = {}) {
    const { window, $ } = setupDom('<form><table><tr><td><textarea name="response" class="richtext"></textarea></td></tr></table></form>');
    window.osTicketMarkdownConfig = { defaultFormat, previewApiUrl: '/ajax.php/markdown/preview' };
    $('textarea').val(content);
    const received = [];
    $.fn.redact = (textarea) => { received.push(textarea.value); };
    $.ajax = (options) => respond(options, options.data.markdown);
    prepare(window, $, received);
    return { editor: new MarkdownEditor($('textarea'), options), received, window, $ };
}

test('the HTML editor receives the rendered Markdown', async () => {
    const { editor, received } = createEditor((options) => options.success({
        success: true, html: '<p><strong>a</strong></p><u>x</u><p onclick="a()">b</p>'
    }));
    editor.textarea.val('**a**\n\n<u>x</u>');
    editor.switchFormat('html');
    await waitFor(() => received.length > 0);
    assert.deepEqual(received, ['<p><strong>a</strong></p><p>b</p>']);
});

test('the HTML editor receives plain text when rendering fails', async () => {
    const { editor, received } = createEditor((options) => options.error({}, 'error', 'Forbidden'));
    editor.textarea.val('**a** <u>x</u>\nb & c');
    editor.switchFormat('html');
    await waitFor(() => received.length > 0);
    assert.deepEqual(received, ['**a** &lt;u&gt;x&lt;/u&gt;<br>b &amp; c']);
});

test('switching back while rendering keeps the Markdown editor', async () => {
    let finish;
    const { editor, received } = createEditor((options) => { finish = () => options.success({ success: true, html: '<p>a</p>' }); });
    editor.textarea.val('a');
    editor.switchFormat('html');
    const finishFirst = finish;
    editor.switchFormat('markdown');
    finishFirst();
    await wait(400);
    assert.deepEqual(received, []);
    assert.equal(editor.textarea.val(), 'a');
});

test('HTML content is converted when switching to Markdown', async () => {
    const { editor, received } = createEditor((options) => options.success({ success: true, html: '<p><strong>a</strong></p>' }));
    editor.textarea.val('**a**');
    editor.switchFormat('html');
    await waitFor(() => received.length > 0 && !editor.busy);
    editor.textarea.val('<p><strong>a</strong> b</p><ul><li>c</li></ul>');
    editor.switchFormat('markdown');
    await waitFor(() => editor.currentFormat === 'markdown');
    assert.equal(editor.textarea.val(), '**a** b\n\n- c');
});

const renderParagraph = (options, markdown) => options.success({ success: true, html: `<p>${markdown}</p>` });

test('switching back while the HTML editor opens waits until it is open', async () => {
    const { editor, received } = createEditor(renderParagraph);
    editor.textarea.val('a');
    editor.switchFormat('html');
    await wait(50);
    editor.switchFormat('markdown');
    assert.equal(editor.textarea.val(), '<p>a</p>');
    await waitFor(() => editor.currentFormat === 'markdown');
    assert.deepEqual(received, ['<p>a</p>']);
    assert.equal(editor.currentFormat, 'markdown');
    assert.equal(editor.textarea.val(), 'a');
});

test('switching back waits for the osTicket configuration', async () => {
    const { editor, received, window, $ } = createEditor(renderParagraph);
    const config = $.Deferred();
    window.getConfig = () => config;
    $.fn.redact = (textarea) => { config.then(() => { received.push(textarea.value); }); };
    editor.textarea.val('a');
    editor.switchFormat('html');
    await wait(300);
    editor.switchFormat('markdown');
    await wait(50);
    config.resolve({});
    await waitFor(() => editor.currentFormat === 'markdown');
    assert.deepEqual(received, ['<p>a</p>']);
    assert.equal(editor.textarea.val(), 'a');
});

test('no delayed start of the HTML editor after switching back', async () => {
    const { editor, received, $ } = createEditor(renderParagraph);
    $.fn.redact = () => Promise.resolve();
    $.fn.redactor = function (options) { if (typeof options === 'object') received.push(this.val()); };
    editor.textarea.val('a');
    editor.switchFormat('html');
    await waitFor(() => !editor.busy);
    editor.switchFormat('markdown');
    await wait(400);
    assert.deepEqual(received, []);
});

test('the content is read-only while it is rendered', async () => {
    let finish;
    const { editor } = createEditor((options) => { finish = () => renderParagraph(options, 'a'); });
    editor.textarea.val('a');
    editor.switchFormat('html');
    assert.equal(editor.textarea.prop('readonly'), true);
    finish();
    assert.equal(editor.textarea.prop('readonly'), false);
    await waitFor(() => !editor.busy);
});

test('existing HTML content is converted when the editor starts', async () => {
    const { editor, received } = createEditor(
        (options, markdown) => { if (markdown === 'a **b**') options.success({ success: true, html: '<p>a <strong>b</strong></p>' }); },
        { content: '<p>a <b>b</b></p>' }
    );
    assert.equal(editor.textarea.val(), 'a **b**');
    editor.switchFormat('html');
    await waitFor(() => received.length > 0);
    assert.deepEqual(received, ['<p>a <strong>b</strong></p>']);
});

test('an editor that starts with HTML can be switched to Markdown', async () => {
    const { editor } = createEditor(renderParagraph, { content: '<p><b>a</b></p>', defaultFormat: 'html' });
    editor.switchFormat('markdown');
    await waitFor(() => editor.currentFormat === 'markdown');
    assert.equal(editor.textarea.val(), '**a**');
});

test('an existing HTML editor is closed when switching to Markdown', async () => {
    const { editor, received, $ } = createEditor(renderParagraph);
    const calls = [];
    editor.textarea.val('a');
    editor.switchFormat('html');
    await waitFor(() => received.length > 0 && !editor.busy);
    $.fn.redactor = (method) => { calls.push(method); };
    editor.switchFormat('markdown');
    await waitFor(() => calls.length > 0);
    assert.deepEqual(calls, ['destroy']);
});

test('the HTML editor stays in the page when it contains the textarea', async () => {
    const { editor, $ } = createEditor(renderParagraph);
    let container;
    $.fn.redact = (textarea) => { container = $(textarea).wrap('<div class="redactor-box">').parent(); };
    $.fn.redactor = function () {
        this.data('redactor', { container: { $container: container } });
        return {};
    };
    editor.textarea.val('a');
    editor.switchFormat('html');
    await wait(900);
    assert.equal($('td .redactor-box textarea').length, 1);
});

test('existing content is converted after the osTicket configuration is loaded', async () => {
    let config;
    const { editor, received } = createEditor(renderParagraph, {
        content: '<p>a <b>b</b></p>',
        prepare: (window, $, values) => {
            config = $.Deferred();
            window.getConfig = () => config;
            config.then(() => { values.push($('textarea').val()); });
        }
    });
    assert.equal(editor.textarea.prop('readonly'), true);
    await wait(50);
    config.resolve({});
    await waitFor(() => !editor.busy);
    assert.deepEqual(received, ['<p>a <b>b</b></p>']);
    assert.equal(editor.textarea.val(), 'a **b**');
    assert.equal(editor.textarea.prop('readonly'), false);
});

test('delayed changes of the HTML editor are kept when switching to Markdown', async () => {
    const { editor, received } = createEditor(renderParagraph);
    editor.textarea.val('a');
    editor.switchFormat('html');
    await waitFor(() => received.length > 0 && !editor.busy);
    setTimeout(() => editor.textarea.val('<p>a</p><p>new</p>'), 200);
    editor.switchFormat('markdown');
    await waitFor(() => editor.currentFormat === 'markdown');
    await wait(100);
    assert.equal(editor.textarea.val(), 'a\n\nnew');
});

test('a canned response chosen during a switch is inserted afterwards', async () => {
    let finish;
    const { editor, $ } = createEditor((options) => { finish = () => renderParagraph(options, 'a'); });
    globalThis.$R = () => null;
    editor.textarea.val('a');
    editor.switchFormat('html');
    insertCannedResponse(editor, '<p>canned</p>');
    finish();
    await waitFor(() => !editor.busy);
    assert.equal(editor.textarea.val(), '<p>a</p><p>canned</p>');
    editor.switchFormat('markdown');
    insertCannedResponse(editor, '<p><b>x</b></p>');
    await waitFor(() => editor.currentFormat === 'markdown');
    assert.match(editor.textarea.val(), /\*\*x\*\*/);
});

function press(window, editor, key) {
    const event = new window.KeyboardEvent('keydown', { key, ctrlKey: true, bubbles: true, cancelable: true });
    editor.textarea[0].dispatchEvent(event);
    return event.defaultPrevented;
}

test('keyboard shortcuts work after switching from HTML to Markdown', async () => {
    const { editor, window } = createEditor(renderParagraph, { defaultFormat: 'html' });
    editor.switchFormat('markdown');
    await waitFor(() => editor.currentFormat === 'markdown' && !editor.busy);
    globalThis.prompt = () => 'https://example.org';
    for (const [key, expected] of [
        ['b', '**bold text**'], ['i', '*italic text*'], ['k', '[Link Text](https://example.org)'], ['h', '# ']
    ]) {
        editor.textarea.val('');
        assert.equal(press(window, editor, key), true);
        assert.equal(editor.textarea.val(), expected);
    }
});

test('keyboard shortcuts do nothing in HTML format', async () => {
    const { editor, received, window } = createEditor(renderParagraph);
    editor.switchFormat('html');
    await waitFor(() => received.length > 0 && !editor.busy);
    assert.equal(press(window, editor, 'b'), false);
    assert.equal(editor.textarea.val(), '');
});

test('keyboard shortcuts run once after switching back and forth', async () => {
    const { editor, received, window } = createEditor(renderParagraph);
    editor.switchFormat('html');
    await waitFor(() => received.length > 0 && !editor.busy);
    editor.switchFormat('markdown');
    await waitFor(() => editor.currentFormat === 'markdown' && !editor.busy);
    press(window, editor, 'b');
    assert.equal(editor.textarea.val(), '**bold text**');
});

test('keyboard shortcuts do not change read-only content', () => {
    const { editor, window } = createEditor(renderParagraph);
    editor.textarea.prop('readonly', true);
    assert.equal(press(window, editor, 'b'), false);
    assert.equal(editor.textarea.val(), '');
});

test('editors in one form send their own format', async () => {
    const { window, $ } = setupDom('<form><textarea name="response"></textarea><textarea name="note"></textarea></form>');
    window.osTicketMarkdownConfig = { defaultFormat: 'markdown' };
    $.fn.redact = () => {};
    const [response] = $('textarea').get().map((textarea) => new MarkdownEditor(textarea));
    response.switchFormat('html');
    await waitFor(() => !response.busy);
    assert.deepEqual(new window.URLSearchParams(new window.FormData($('form')[0])).toString(),
        'response=&format%5Bresponse%5D=html&note=&format%5Bnote%5D=markdown');
});

test('an existing field called format is left alone', () => {
    const { window, $ } = setupDom('<form><input name="format" value="A4"><textarea name="note"></textarea></form>');
    window.osTicketMarkdownConfig = { defaultFormat: 'markdown' };
    new MarkdownEditor($('textarea'));
    assert.equal($('input[name="format"]').val(), 'A4');
});

test('an editor without a usable field name sends no format', () => {
    for (const name of ['', 'a[b]']) {
        const { window, $ } = setupDom(`<form><textarea name="${name}"></textarea></form>`);
        window.osTicketMarkdownConfig = { defaultFormat: 'markdown' };
        new MarkdownEditor($('textarea')).switchFormat('html');
        assert.equal($('input').length, 0);
    }
});

test('the full editor sends the format html if osTicket opens its HTML editor', () => {
    const cases = [
        ['richtext', {}, ['format[note]=html']],
        ['richtext', { compactEditors: false }, ['format[note]=html']],
        ['', {}, []],
        ['richtext ifhtml', { compactEditors: true }, ['format[note]=html']],
        ['richtext ifhtml', { compactEditors: false }, []]
    ];
    for (const [classes, config, expected] of cases) {
        const { window, $ } = setupDom(`<form><textarea name="note" class="${classes}"></textarea></form>`);
        window.osTicketMarkdownConfig = { defaultFormat: 'html', ...config };
        new MarkdownEditor($('textarea'));
        assert.deepEqual($('input').get().map((input) => `${input.name}=${input.value}`), expected, `${classes} ${JSON.stringify(config)}`);
    }
});
