/**
 * Live preview functionality
 */

import { $ } from './globals.js';
import { debugLog } from './utils.js';
import { t } from './i18n.js';
import { cleanRenderedHtml, setRenderedHtml } from './render-html.js';

/**
 * Create the preview pane
 *
 * @param {object} editor - MarkdownEditor instance
 */
export function createPreview(editor) {
    removePreview(editor);

    const previewContainer = $('<div>', {
        class: 'markdown-preview-container'
    });

    const previewHeader = $('<div>', {
        class: 'markdown-preview-header'
    }).append($('<span>', { text: t('Preview') }));

    editor.previewPane = $('<div>', {
        class: 'markdown-preview',
        'aria-live': 'polite',
        'aria-label': t('Markdown Preview')
    });
    showNotice(editor, t('Preview will be shown here...'));

    previewContainer.append(previewHeader, editor.previewPane);

    if (editor.options.previewPosition === 'side') {
        editor.container.addClass('preview-side');
        const contentArea = $('<div>', {
            class: 'markdown-content-area'
        });
        editor.textarea.parent().wrap(contentArea);
        editor.textarea.parent().parent().append(previewContainer);
    } else {
        editor.container.addClass('preview-bottom');
        editor.textarea.parent().after(previewContainer);
    }

    debugLog('Created new preview container', 'DEBUG');
}

/**
 * Remove the preview pane of this editor
 *
 * @param {object} editor - MarkdownEditor instance
 */
export function removePreview(editor) {
    if (!editor.previewPane) return;

    editor.previewPane.closest('.markdown-preview-container').remove();
    editor.previewPane = null;
    debugLog('Removed preview container', 'DEBUG');
}

/**
 * Setup live preview with debouncing
 *
 * @param {object} editor - MarkdownEditor instance
 */
export function setupLivePreview(editor) {
    editor.textarea.on('input', () => {
        clearTimeout(editor.debounceTimer);
        editor.debounceTimer = setTimeout(() => {
            renderPreview(editor);
        }, editor.options.debounceDelay);
    });
}

/**
 * Render the Markdown preview
 *
 * @param {object} editor - MarkdownEditor instance
 */
export function renderPreview(editor) {
    if (!editor.previewPane) return;

    const markdown = editor.textarea.val();
    if (!markdown.trim()) {
        showNotice(editor, t('Preview will be shown here...'));
        return;
    }

    requestRenderedHtml(
        markdown,
        html => { if (editor.previewPane) setRenderedHtml(editor.previewPane[0], html); },
        () => { if (editor.previewPane) showNotice(editor, t('Preview is not available.')); }
    );
}

/**
 * Render Markdown for the HTML editor
 *
 * @param {string} markdown
 * @param {function(string)} callback - Receives the HTML; plain text as HTML if rendering fails
 */
export function renderForHtmlEditor(markdown, callback) {
    if (!markdown.trim()) {
        callback('');
        return;
    }

    requestRenderedHtml(
        markdown,
        html => callback(cleanRenderedHtml(html)),
        () => callback(textToHtml(markdown))
    );
}

function textToHtml(text) {
    return text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/\r?\n/g, '<br>');
}

function requestRenderedHtml(markdown, onSuccess, onFailure) {
    const { previewApiUrl } = window.osTicketMarkdownConfig || {};
    if (!previewApiUrl) {
        debugLog('No backend API configured', 'WARN');
        onFailure();
        return;
    }

    $.ajax({
        url: previewApiUrl,
        method: 'POST',
        data: { markdown },
        dataType: 'json',
        timeout: 10000,
        success: (response) => {
            if (response.success && typeof response.html === 'string') {
                onSuccess(response.html);
            } else {
                debugLog('Backend rendering failed: Invalid response', 'ERROR', response);
                onFailure();
            }
        },
        error: (xhr, status, error) => {
            debugLog('Backend rendering failed: ' + error, 'ERROR', { status, xhr });
            onFailure();
        }
    });
}

/**
 * Show a notice in place of the preview
 *
 * @param {object} editor - MarkdownEditor instance
 * @param {string} text
 */
function showNotice(editor, text) {
    editor.previewPane.empty().append($('<p>', {
        class: 'preview-empty',
        text
    }));
}

/**
 * Toggle preview visibility (mobile)
 *
 * @param {object} editor - MarkdownEditor instance
 */
export function togglePreview(editor) {
    editor.container.toggleClass('preview-hidden');
}
