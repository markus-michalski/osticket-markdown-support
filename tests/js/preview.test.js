import test from 'node:test';
import assert from 'node:assert/strict';
import { setupDom } from './helpers.js';
import { renderPreview } from '../../js/src/preview.js';

function render(markdown, respond) {
    const { window, $ } = setupDom('<textarea></textarea><div id="pane"></div>');
    window.osTicketMarkdownConfig = respond ? { previewApiUrl: '/ajax.php/markdown/preview' } : {};
    $.ajax = (options) => respond(options);
    const editor = { textarea: $('textarea').val(markdown), previewPane: $('#pane') };
    renderPreview(editor);
    return editor.previewPane[0];
}
const reply = (html) => (options) => options.success({ success: true, html });

test('shows the HTML rendered by the server', () => {
    const html = '<h1>Title</h1>\n<p><strong>bold</strong> <a href="https://example.com" title="t">link</a>'
        + '<img src="https://example.com/a.png" alt="alt"></p>\n<ol start="3"><li>x</li></ol>'
        + '<pre><code class="language-php">echo 1;</code></pre>'
        + '<table><thead><tr><th style="text-align: left;">h</th></tr></thead></table>';
    assert.equal(render('x', reply(html)).innerHTML, html);
});

test('keeps relative links, mail links and embedded images', () => {
    const html = '<p><a href="/file.php?key=1">f</a><a href="mailto:a@b.c">m</a>'
        + '<img src="data:image/png;base64,AAAA" alt=""><img src="cid:abc" alt=""></p>';
    assert.equal(render('x', reply(html)).innerHTML, html);
});

test('drops attributes and elements that Markdown does not produce', () => {
    const pane = render('x', reply('<p onclick="a()" style="color:red">a</p><img src="x" alt="b" onerror="a()">'
        + '<svg onload="a()"><title>c</title></svg><script>a()</script><iframe src="x"></iframe>'
        + '<form action="/x"><input name="y"></form>'));
    assert.equal(pane.querySelectorAll('svg,script,iframe,form,input').length, 0);
    assert.equal(pane.querySelector('p').attributes.length, 0);
    assert.deepEqual(pane.querySelector('img').getAttributeNames(), ['src', 'alt']);
});

test('drops URLs with other schemes', () => {
    for (const url of ['javascript:a()', ' JaVaScRiPt:a()', 'java\tscript:a()', '\u0001javascript:a()', 'data:text/html,x', 'vbscript:x']) {
        const link = Object.assign(setupDom().window.document.createElement('a'), { textContent: 'x' });
        link.setAttribute('href', url);
        assert.equal(render('x', reply(link.outerHTML)).querySelector('a').hasAttribute('href'), false, url);
    }
    assert.equal(render('x', reply('<img src="data:image/svg+xml,x" alt="">')).querySelector('img').hasAttribute('src'), false);
});

test('an empty result is shown as empty preview', () => {
    const pane = render('[<b>ref</b>]: x', reply(''));
    assert.equal(pane.querySelector('b'), null);
    assert.equal(pane.textContent, '');
});

test('shows a notice when the server preview is not available', () => {
    for (const respond of [null, (o) => o.error({}, 'error', 'Forbidden'), (o) => o.success({ success: false })]) {
        const pane = render('**x** <b>raw</b>', respond);
        assert.equal(pane.querySelector('b'), null);
        assert.equal(pane.textContent, 'Preview is not available.');
    }
});
