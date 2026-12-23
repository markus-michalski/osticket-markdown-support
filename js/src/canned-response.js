/**
 * Canned response interception for Markdown mode
 *
 * Intercepts osTicket's canned response insertion and converts
 * HTML to Markdown when Markdown mode is active.
 */

import { $ } from './globals.js';
import { debugLog, insertTextAtCursor } from './utils.js';

/**
 * Convert simple HTML to Markdown
 *
 * @param {string} html - HTML string to convert
 * @returns {string} Markdown string
 */
export function htmlToMarkdown(html) {
    // The parsed document is inert: nothing is loaded or executed
    return tidy(convertChildren(new DOMParser().parseFromString(html, 'text/html').body));
}

function tidy(markdown) {
    return markdown.replace(/\n{3,}/g, '\n\n').trim();
}

function convertChildren(node) {
    return Array.from(node.childNodes).map(convertNode).join('');
}

function convertNode(node) {
    if (node.nodeType === 3) {
        return node.data.replace(/[ \t\r]+/g, ' ').replace(/ ?\n ?/g, '\n');
    }
    if (node.nodeType !== 1) return '';

    switch (node.localName) {
        case 'h1': case 'h2': case 'h3': case 'h4': case 'h5': case 'h6':
            return block('#'.repeat(Number(node.localName[1])) + ' ' + convertChildren(node).trim());
        case 'p':
            return block(convertChildren(node));
        case 'div': case 'tr':
            return '\n' + convertChildren(node) + '\n';
        case 'td': case 'th':
            return convertChildren(node) + ' ';
        case 'br':
            return '\n';
        case 'hr':
            return block('---');
        case 'blockquote':
            return block(tidy(convertChildren(node)).split('\n').map(line => ('> ' + line).trim()).join('\n'));
        case 'ul': case 'ol':
            return block(convertList(node));
        case 'pre':
            return block('```\n' + node.textContent.replace(/\n$/, '') + '\n```');
        case 'code':
            return wrap('`', node.textContent);
        case 'strong': case 'b':
            return wrap('**', convertChildren(node));
        case 'em': case 'i':
            return wrap('*', convertChildren(node));
        case 'a': {
            const href = node.getAttribute('href');
            return href ? `[${convertChildren(node)}](${href})` : convertChildren(node);
        }
        case 'img': {
            const src = node.getAttribute('src');
            return src ? `![${node.getAttribute('alt') || ''}](${src})` : '';
        }
        case 'iframe': case 'video': case 'audio': {
            const src = node.getAttribute('src') || node.querySelector('source')?.getAttribute('src');
            return src ? `[${src}](${src})` : '';
        }
        case 'script': case 'style': case 'template': case 'noscript':
            return '';
        default:
            return convertChildren(node);
    }
}

function block(markdown) {
    return '\n\n' + markdown + '\n\n';
}

function wrap(marker, markdown) {
    const text = markdown.trim();
    return text ? markdown.replace(text, () => marker + text + marker) : markdown;
}

function convertList(list) {
    const start = parseInt(list.getAttribute('start'), 10);
    let number = Number.isNaN(start) ? 1 : start;

    return Array.from(list.children).map(item => {
        const marker = list.localName === 'ol' ? `${number++}. ` : '- ';
        return marker + tidy(convertChildren(item)).replace(/\n+/g, '\n    ');
    }).join('\n');
}

/**
 * Setup handler to intercept osTicket's canned response insertion
 *
 * @param {object} editor - MarkdownEditor instance
 */
export function setupCannedResponseHandler(editor) {
    const $form = editor.textarea.closest('form');

    setTimeout(() => {
        const $cannedSelect = $form.find('#cannedResp');
        if ($cannedSelect.length === 0) {
            return;
        }

        if ($cannedSelect.data('markdownCannedBound')) {
            return;
        }

        $cannedSelect.data('markdownCannedBound', true);
        $cannedSelect.off('change');

        $cannedSelect.on('change', function() {
            const cid = $(this).val();
            if (!cid || cid === '0') return;

            const tid = $(':input[name=id]', $form).val();
            $(this).find('option:first').attr('selected', 'selected').parent('select');

            let url = 'ajax.php/kb/canned-response/' + cid + '.json';
            if (tid) {
                url = 'ajax.php/tickets/' + tid + '/canned-resp/' + cid + '.json';
            }

            $.ajax({
                type: 'GET',
                url: url,
                dataType: 'json',
                cache: false,
                success: function(canned) {
                    if (canned.response) {
                        insertCannedResponse(editor, canned.response);
                    }

                    const ca = $('.attachments', $form);
                    if (canned.files && ca.length) {
                        const fdb = ca.find('.dropzone').data('dropbox');
                        if (fdb) {
                            $.each(canned.files, function(i, j) {
                                fdb.addNode(j);
                            });
                        }
                    }
                }
            });
        });

        debugLog('Canned response handler initialized', 'DEBUG');
    }, 500);
}

/**
 * Insert canned response content into the active editor
 *
 * @param {object} editor - MarkdownEditor instance
 * @param {string} htmlContent - HTML content from canned response API
 */
export function insertCannedResponse(editor, htmlContent) {
    editor.whenReady(() => insertContent(editor, htmlContent));
}

function insertContent(editor, htmlContent) {
    if (editor.currentFormat !== 'html' && editor.containsHtml) {
        insertTextAtCursor(editor, htmlContent);
    } else if (editor.currentFormat === 'markdown' || editor.currentFormat === 'text') {
        const markdown = htmlToMarkdown(htmlContent);
        debugLog('Inserting canned response as Markdown', 'DEBUG', {
            htmlLength: htmlContent.length,
            mdLength: markdown.length
        });
        insertTextAtCursor(editor, markdown);
    } else {
        const redactor = $R('#response.richtext');
        if (redactor) {
            redactor.api('selection.restore');
            redactor.insertion.insertHtml(htmlContent);
        } else {
            const box = editor.textarea;
            box.val(box.val() + htmlContent);
        }
    }
}
