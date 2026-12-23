/**
 * Bootstrap: jQuery plugin registration, auto-init, and MutationObserver
 */

import { $ } from './globals.js';
import { debugLog } from './utils.js';
import { MarkdownEditor } from './core.js';
import { canSendFormat } from './format-switcher.js';
import { findRedactorBox, removeRedactorBox } from './redactor-bridge.js';

/**
 * Register jQuery plugin $.fn.markdownEditor
 */
export function registerPlugin() {
    $.fn.markdownEditor = function(options) {
        return this.each(function() {
            const $this = $(this);
            if ($this.data('markdownEditor')) {
                return;
            }
            const editor = new MarkdownEditor(this, options);
            $this.data('markdownEditor', editor);
        });
    };
}

/** Message fields of web forms, which osTicket names with a hash */
const messageSelector = 'textarea[data-draft-namespace="ticket.client"], textarea[data-draft-namespace="ticket.staff"]';

const primarySelectors = [
    'textarea[name="response"]',
    'textarea[name="message"]',
    'textarea[name="note"]',
    messageSelector,
    'textarea.markdown-enabled',
    'textarea[data-markdown="true"]'
];

const secondarySelectors = [
    'textarea.richtext'
];

function getSelectors() {
    const { compactEditors } = window.osTicketMarkdownConfig || {};
    return compactEditors === false ? primarySelectors : [...primarySelectors, ...secondarySelectors];
}

/** Last editor of the message field per form */
const messageEditors = new WeakMap();

/**
 * osTicket renders the message field again when another help topic is selected.
 * It then contains the text without its line breaks.
 *
 * Only a field in the same form is the same text: agents change between tickets
 * without a page load, and the fields of the next ticket have the same names.
 *
 * @returns {object|null} Editor of the replaced field
 */
function getReplacedEditor($textarea) {
    const editor = messageEditors.get($textarea[0].form);
    if (!editor || !$textarea.is(messageSelector)) return null;

    return editor.textarea[0].isConnected ? null : editor;
}

/**
 * Create the editor for a text field, a compact one if it is not part of a thread entry
 *
 * @param {jQuery} $textarea
 */
export function initializeEditor($textarea) {
    if (!$textarea.is(getSelectors().join(','))) return;

    const name = $textarea.attr('name');
    const compact = !$textarea.is(primarySelectors.join(','));
    // Without a format, the Markdown would be saved as HTML, for example in translations
    if (compact && !canSendFormat(name)) return;

    debugLog(`Initializing editor for textarea: ${name} (compact: ${compact})`, 'INFO');
    $textarea.markdownEditor({
        previewPosition: 'bottom',
        debounceDelay: 500,
        compact,
        replaces: getReplacedEditor($textarea)
    });

    const { form } = $textarea[0];
    if (form && $textarea.is(messageSelector)) messageEditors.set(form, $textarea.data('markdownEditor'));
}

/**
 * Prevent Redactor from re-initializing on Markdown textareas
 */
function preventRedactorReInitialization() {
    $(document).on('ajaxStop.markdownProtection', function() {
        $('textarea[data-markdown-enabled="true"], textarea.markdown-active').each(function() {
            const $textarea = $(this);
            if ($textarea.attr('data-wants-redactor') === 'true') {
                debugLog('Skipping protection - textarea wants Redactor:', 'DEBUG', $textarea.attr('name'));
                return;
            }
            $textarea.removeClass('richtext');
            $textarea.removeData('redactor');
            $textarea.removeData('redactor-instance');
            debugLog('Protected textarea from Redactor re-init:', 'DEBUG', $textarea.attr('name'));
        });
    });

    $(document).on('ajaxComplete.markdownProtection', function() {
        $('textarea[data-markdown-enabled="true"], textarea.markdown-active').each(function() {
            const $textarea = $(this);
            if ($textarea.attr('data-wants-redactor') === 'true') {
                return;
            }
            if (findRedactorBox($textarea).length > 0) {
                debugLog('Redactor was re-initialized! Destroying immediately...', 'DEBUG');
                if (typeof $textarea.redactor === 'function') {
                    try {
                        $textarea.redactor('destroy');
                    } catch (e) {
                        // Silently ignore
                    }
                }
                removeRedactorBox($textarea);
                $textarea.show();
                $textarea.removeClass('richtext');
                $textarea.removeData('redactor');
            }
        });
    });

    debugLog('Installed Redactor re-initialization protection', 'DEBUG');
}

/**
 * Auto-initialize editors on document ready
 */
export function autoInit() {
    $(document).ready(function() {
        debugLog('Initializing auto-detection...', 'DEBUG');

        preventRedactorReInitialization();

        const selectors = getSelectors();

        function initializeMarkdownEditors() {
            let attemptCount = 0;
            const maxAttempts = 10;
            const pollInterval = 200;

            function tryInitialize() {
                attemptCount++;

                selectors.forEach(selector => {
                    const $textareas = $(selector);
                    if ($textareas.length > 0) {
                        debugLog(`Found ${$textareas.length} textarea(s) matching ${selector}`, 'DEBUG');
                        $textareas.each(function() {
                            const $textarea = $(this);
                            if ($textarea.data('markdownEditor')) {
                                return;
                            }

                            const hasRedactor = $textarea.data('redactor') || $textarea.siblings('.redactor-box').length > 0;
                            if (hasRedactor || attemptCount >= maxAttempts) {
                                initializeEditor($textarea);
                            }
                        });
                    }
                });

                if (attemptCount < maxAttempts) {
                    let hasUninitialized = false;
                    selectors.forEach(selector => {
                        $(selector).each(function() {
                            if (!$(this).data('markdownEditor')) {
                                hasUninitialized = true;
                            }
                        });
                    });

                    if (hasUninitialized) {
                        setTimeout(tryInitialize, pollInterval);
                    } else {
                        debugLog('All textareas initialized successfully', 'DEBUG');
                    }
                } else {
                    debugLog('Initialization complete (max attempts reached)', 'DEBUG');
                }
            }

            tryInitialize();
        }

        initializeMarkdownEditors();

        // MutationObserver for dynamically added textareas
        const observer = new MutationObserver(function(mutations) {
            let hasNewTextareas = false;

            mutations.forEach(function(mutation) {
                mutation.addedNodes.forEach(function(node) {
                    if (node.nodeType !== Node.ELEMENT_NODE) return;
                    const $node = $(node);
                    if ($node.is('textarea')) {
                        hasNewTextareas = true;
                    }
                    if ($node.find('textarea').length > 0) {
                        hasNewTextareas = true;
                    }
                });
            });

            if (hasNewTextareas) {
                debugLog('DOM mutation detected - checking for new textareas', 'DEBUG');
                setTimeout(function() {
                    selectors.forEach(selector => {
                        const $textareas = $(selector);
                        $textareas.each(function() {
                            const $textarea = $(this);
                            if ($textarea.data('markdownEditor')) {
                                return;
                            }

                            if ($textarea.is(':visible') || $textarea.parent().is(':visible')) {
                                initializeEditor($textarea);
                            }
                        });
                    });
                }, 500);
            }
        });

        observer.observe(document.body, {
            childList: true,
            subtree: true
        });

        debugLog('MutationObserver started for dynamic textareas', 'INFO');
    });
}
