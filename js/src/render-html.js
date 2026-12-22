/**
 * Inserts server-rendered Markdown HTML, limited to what Markdown can produce
 */

const ALLOWED_ATTRIBUTES = {
    a: ['href', 'title'],
    code: ['class'],
    img: ['src', 'alt', 'title'],
    ol: ['start'],
    p: ['class'],
    td: ['style'],
    th: ['style']
};

const ALLOWED_ELEMENTS = new Set([
    ...Object.keys(ALLOWED_ATTRIBUTES),
    'blockquote', 'br', 'del', 'em', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr',
    'li', 'pre', 'strong', 'table', 'tbody', 'thead', 'tr', 'ul'
]);

const VALUE_PATTERNS = {
    class: /^(language-[^\s]+|preview-empty)$/,
    start: /^\d+$/,
    style: /^text-align: (left|right|center);$/
};

const LINK_SCHEMES = ['http', 'https', 'mailto', 'tel', 'ftp', 'ftps'];
const IMAGE_SCHEMES = ['http', 'https', 'cid'];
const EMBEDDED_IMAGE = /^data:image\/(png|gif|jpeg|webp);base64,/i;

/**
 * Replace the content of an element with rendered Markdown
 *
 * @param {Element} target
 * @param {string} html
 */
export function setRenderedHtml(target, html) {
    const body = parseAndClean(html);

    target.textContent = '';
    Array.from(body.childNodes).forEach(node => {
        target.appendChild(document.importNode(node, true));
    });
}

/**
 * Limit rendered HTML to the elements and attributes that Markdown can produce
 *
 * @param {string} html
 * @returns {string}
 */
export function cleanRenderedHtml(html) {
    return parseAndClean(html).innerHTML;
}

function parseAndClean(html) {
    const body = new DOMParser().parseFromString(html, 'text/html').body;
    cleanChildren(body);
    return body;
}

function cleanChildren(parent) {
    Array.from(parent.childNodes).forEach(node => {
        if (node.nodeType === 3) return;

        if (node.nodeType !== 1 || !ALLOWED_ELEMENTS.has(node.localName)) {
            parent.removeChild(node);
            return;
        }

        Array.from(node.attributes).forEach(({ name, value }) => {
            if (!isAllowedAttribute(node.localName, name, value)) {
                node.removeAttribute(name);
            }
        });
        cleanChildren(node);
    });
}

function isAllowedAttribute(element, name, value) {
    if (!(ALLOWED_ATTRIBUTES[element] || []).includes(name)) return false;
    if (name === 'href') return hasAllowedScheme(value, LINK_SCHEMES);
    if (name === 'src') return EMBEDDED_IMAGE.test(value) || hasAllowedScheme(value, IMAGE_SCHEMES);

    return !VALUE_PATTERNS[name] || VALUE_PATTERNS[name].test(value);
}

function hasAllowedScheme(url, schemes) {
    // Browsers ignore control characters and whitespace when they read the scheme
    const scheme = /^([^/?#:]*):/.exec(url.replace(/[\u0000-\u0020]/g, ''));
    return !scheme || schemes.includes(scheme[1].toLowerCase());
}
