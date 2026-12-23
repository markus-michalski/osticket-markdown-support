import test from 'node:test';
import assert from 'node:assert/strict';
import { setupDom } from './helpers.js';
import { htmlToMarkdown } from '../../js/src/canned-response.js';

const cases = {
    'headings and paragraphs': ['<h2>Title</h2><p>One</p><p>Two</p>', '## Title\n\nOne\n\nTwo'],
    'inline formatting': ['<p><b>a</b> <strong>b</strong> <i>c</i> <em>d</em> <code>e</code></p>', '**a** **b** *c* *d* `e`'],
    'links and images': ['<a href="https://x.y">t</a> <img alt="i" src="cid:1"><img src="/f.png">', '[t](https://x.y) ![i](cid:1)![](/f.png)'],
    'media become links': ['<p><iframe src="https://x.y/1"></iframe></p><video><source src="/v.mp4"></video><audio></audio>', '[https://x.y/1](https://x.y/1)\n\n[/v.mp4](/v.mp4)'],
    'line breaks and rules': ['a<br>b<hr>c', 'a\nb\n\n---\n\nc'],
    'lists': ['<ul><li>a</li><li><b>b</b></li></ul><ol><li>c</li><li>d</li></ol>', '- a\n- **b**\n\n1. c\n2. d'],
    'nested lists': ['<ul><li>a<ul><li>b</li></ul></li></ul>', '- a\n    - b'],
    'code blocks': ['<pre><code>if (a) {\n    b\n}</code></pre>', '```\nif (a) {\n    b\n}\n```'],
    'blockquotes': ['<blockquote><p>a</p><p>b</p></blockquote>', '> a\n>\n> b'],
    'plain text keeps its lines': ['Hello\nWorld', 'Hello\nWorld'],
    'comments, styles and scripts are ignored': ['a<!-- x --><style>p{}</style><script>y()</script>', 'a'],
    'numbering starts at the given value': ['<ol start="0"><li>a</li><li>b</li></ol>', '0. a\n1. b'],
    'numbering starts at 1 without a valid value': ['<ol start="x"><li>a</li></ol>', '1. a'],
    'spaces stay outside of the markers': ['<b>a </b>b', '**a** b'],
    'table cells are separated': ['<table><tr><td>a</td><td>b</td></tr></table>', 'a b'],
    'entities are decoded once': ['<p>&lt;b&gt; &amp;amp;</p>', '<b> &amp;'],
};

for (const [name, [html, expected]] of Object.entries(cases)) {
    test(name, () => {
        setupDom();
        assert.equal(htmlToMarkdown(html), expected);
    });
}

test('quoted text and list items are converted once', () => {
    for (const [open, close, prefix] of [['<blockquote>', '</blockquote>', '> '], ['<ul><li>', '</li></ul>', '- ']]) {
        setupDom();
        assert.equal(htmlToMarkdown(`${open}&lt;b&gt;${close}`), `${prefix}<b>`);
        assert.equal(htmlToMarkdown(`${open}&amp;lt;b&amp;gt;${close}`), `${prefix}&lt;b&gt;`);
    }
});

test('conversion does not create elements in the page', () => {
    const { window } = setupDom();
    const created = [];
    const original = window.document.createElement.bind(window.document);
    window.document.createElement = (tag) => { created.push(tag); return original(tag); };
    htmlToMarkdown('<p>a</p><img src="x">');
    assert.deepEqual(created, []);
});
