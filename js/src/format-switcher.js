/**
 * Format switcher UI (Markdown/HTML dropdown)
 */

import { $ } from './globals.js';
import { debugLog } from './utils.js';
import { t } from './i18n.js';

/**
 * Get the textarea or the box that Redactor puts around it and removes with its content
 *
 * @param {object} editor - MarkdownEditor instance
 * @returns {jQuery}
 */
function getEditorElement(editor) {
    const $box = editor.textarea.closest('.redactor-box');
    return $box.length > 0 ? $box : editor.textarea;
}

/**
 * Create standalone format switcher (placed before textarea)
 *
 * @param {object} editor - MarkdownEditor instance
 */
export function createFormatSwitcherStandalone(editor) {
    const $wrapper = $('<div>', {
        class: 'markdown-format-switcher-wrapper',
        css: {
            'display': 'block',
            'width': '100%',
            'margin-bottom': '10px',
            'clear': 'both',
            'padding': '5px 0'
        }
    });

    const $label = $('<label>', {
        text: t('Format') + ': ',
        css: {
            'font-weight': 'bold',
            'margin-right': '10px',
            'display': 'inline-block'
        }
    });

    const $select = $('<select>', {
        class: 'format-switcher-select',
        'aria-label': t('Select input format'),
        css: {
            'padding': '1px 30px 6px 10px',
            'border': '1px solid #ccc',
            'border-radius': '4px',
            'font-size': '14px',
            'min-width': '150px',
            // osTicket's client theme moves it in front of the label
            'float': 'none',
            'background-color': '#fff'
        },
        change: (e) => editor.switchFormat(e.target.value)
    });

    const formats = [
        { value: 'markdown', label: 'Markdown' },
        { value: 'html', label: 'HTML' }
    ];

    formats.forEach(format => {
        $select.append($('<option>', {
            value: format.value,
            text: format.label,
            selected: format.value === editor.currentFormat
        }));
    });

    $wrapper.append($label).append($select);
    getEditorElement(editor).before($wrapper);
    editor.formatSwitcher = $wrapper;
    editor.formatSwitcherSelect = $select;

    debugLog('Created standalone format switcher before textarea', 'DEBUG');
}

/**
 * Create format switcher for toolbar integration (legacy)
 *
 * @param {object} editor - MarkdownEditor instance
 * @returns {jQuery} Switcher element
 */
export function createFormatSwitcher(editor) {
    const switcher = $('<div>', {
        class: 'format-switcher'
    });

    const select = $('<select>', {
        class: 'format-switcher-select',
        'aria-label': t('Select input format'),
        change: (e) => editor.switchFormat(e.target.value)
    });

    const formats = [
        { value: 'markdown', label: 'Markdown' },
        { value: 'html', label: 'HTML' }
    ];

    formats.forEach(format => {
        select.append($('<option>', {
            value: format.value,
            text: format.label,
            selected: format.value === editor.currentFormat
        }));
    });

    switcher.append(select);
    return switcher;
}

/**
 * Whether PHP can assign the format to the field
 *
 * It changes names with dots or spaces and reads brackets as arrays.
 *
 * @param {string|undefined} name
 */
export function canSendFormat(name) {
    return /^[^\s.[\]]+$/.test(name || '');
}

/**
 * Add a hidden field with the format of this editor's content
 *
 * @param {object} editor - MarkdownEditor instance
 */
export function ensureFormatField(editor) {
    const name = editor.textarea.attr('name');
    if (!canSendFormat(name)) return;

    if (!editor.formatField) {
        editor.formatField = $('<input>', { type: 'hidden', name: `format[${name}]` });
        getEditorElement(editor).after(editor.formatField);
    }
    editor.formatField.val(editor.currentFormat);
    debugLog(`Set format of field ${name} to "${editor.currentFormat}"`, 'DEBUG');
}
