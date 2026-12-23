/**
 * MarkdownEditor - Core class
 *
 * Orchestrates all modules and holds shared state.
 */

import { $ } from './globals.js';
import { debugLog } from './utils.js';
import { createToolbar } from './toolbar.js';
import { createPreview, removePreview, setupLivePreview, renderPreview, renderForHtmlEditor, togglePreview } from './preview.js';
import { createFormatSwitcherStandalone, createFormatSwitcher, ensureFormatField } from './format-switcher.js';
import {
    configLoaded, destroyRedactor, isConfigPending, redactorSynced,
    restoreRedactor, setRedactorEditable, setupRedactorProtection
} from './redactor-bridge.js';
import { setupImageUpload, takeOverUploads, teardownImageUploadHandlers, triggerImageFileDialog, showUploadError } from './image-upload.js';
import { setupCannedResponseHandler, htmlToMarkdown } from './canned-response.js';
import {
    wrapSelection, insertHeading, insertLink, insertCodeBlock,
    insertList, insertBlockquote, insertHorizontalRule, setupKeyboardShortcuts
} from './text-actions.js';

/** Fields whose Markdown is converted on the server, see SubmittedFormats::getFieldsWithoutEntryType() */
const CONVERTED_FIELDS = /^(?:comments|[0-9a-f]{14}|[0-9a-f]{16})$/;

export class MarkdownEditor {

    constructor(textarea, options = {}) {
        this.textarea = $(textarea);

        const globalConfig = window.osTicketMarkdownConfig || {};

        debugLog('Global config received', 'DEBUG', globalConfig);
        debugLog('Default format from config: ' + globalConfig.defaultFormat, 'DEBUG');

        this.options = $.extend({
            showToolbar: globalConfig.showToolbar !== undefined ? globalConfig.showToolbar : true,
            allowFormatSwitch: globalConfig.allowFormatSwitch !== undefined ? globalConfig.allowFormatSwitch : true,
            previewPosition: 'bottom',
            debounceDelay: 500,
            toolbarButtons: [
                'bold', 'italic', 'heading', 'link', 'code',
                'codeblock', 'ul', 'ol', 'quote', 'hr', 'image'
            ],
            shortcuts: true,
            autoInit: true,
            compact: false,
            // Editor of the same field before osTicket rendered it again
            replaces: null
        }, options);

        this.container = null;
        this.toolbar = null;
        this.previewPane = null;
        this.debounceTimer = null;
        // osTicket saves the other fields as HTML, for example signatures
        this.savesMarkdown = !this.options.compact || CONVERTED_FIELDS.test(this.textarea.attr('name') || '');
        this.currentFormat = this.options.replaces?.currentFormat
            || (this.options.compact && this.hasHtmlContent() ? 'html' : globalConfig.defaultFormat)
            || 'markdown';
        this.hasPreview = !this.options.compact && Boolean(globalConfig.previewApiUrl);
        this.containsHtml = this.currentFormat === 'html';
        this.formatSwitches = 0;
        this.requestedFormat = this.currentFormat;
        this.busy = false;
        this.rendering = false;
        this.waiting = [];

        debugLog('Current format set to: ' + this.currentFormat, 'INFO');
        debugLog('Editor options', 'DEBUG', this.options);

        if (this.options.autoInit) {
            this.init();
        }
    }

    init() {
        debugLog('Initializing editor for textarea: ' + this.textarea.attr('id'), 'INFO');
        debugLog('Current format: ' + this.currentFormat, 'DEBUG');

        if (this.currentFormat !== 'html') {
            debugLog('Destroying Redactor (not HTML format)', 'DEBUG');
            this.containsHtml = this.hasHtmlContent();
            this.destroyRedactor();
            if (this.options.replaces) {
                this.textarea.val(this.options.replaces.textarea.val());
                this.containsHtml = false;
            }
            if (this.containsHtml && isConfigPending()) {
                this.convertContentWhenConfigLoaded();
            } else {
                this.convertContentToMarkdown();
            }
        } else {
            debugLog('Keeping Redactor (HTML format)', 'DEBUG');
            if (this.options.compact) this.ensureFormatField();
        }

        if (this.options.allowFormatSwitch) {
            this.createFormatSwitcherStandalone();
        }

        if (this.currentFormat !== 'html') {
            this.createContainer();
        }

        if (this.options.replaces) {
            takeOverUploads(this, this.options.replaces);
        }

        if (this.options.showToolbar && this.currentFormat !== 'html') {
            this.createToolbar();
        }

        if (this.currentFormat === 'markdown' && this.hasPreview) {
            this.createPreview();
            this.setupLivePreview();
        }

        if (this.options.shortcuts) {
            this.setupKeyboardShortcuts();
        }

        if (this.currentFormat === 'markdown' && !this.options.compact) {
            this.setupImageUpload();
        }

        this.setupCannedResponseHandler();

        if (this.currentFormat === 'markdown' && this.textarea.val().trim()) {
            this.renderPreview();
        }

        debugLog('Editor initialized successfully', 'DEBUG');
    }

    // -- Container --

    createContainer() {
        const containerClass = 'markdown-editor-container' + (this.options.compact ? ' markdown-compact' : '');
        this.container = $('<div>', {
            class: containerClass,
            'data-format': this.currentFormat
        });
        this.textarea.wrap(this.container);
        this.container = this.textarea.parent();

        const editorWrapper = $('<div>', {
            class: 'markdown-editor-wrapper'
        });
        this.textarea.wrap(editorWrapper);
        this.textarea.addClass('markdown-textarea');

        this.ensureFormatField();
    }

    // -- Delegated module methods --

    // Redactor bridge
    destroyRedactor() { destroyRedactor(this); }
    restoreRedactor() { return restoreRedactor(this); }
    setupRedactorProtection() { setupRedactorProtection(this); }

    // Toolbar
    createToolbar() { createToolbar(this); }

    // Preview
    createPreview() { createPreview(this); }
    removePreview() { removePreview(this); }
    setupLivePreview() { setupLivePreview(this); }
    renderPreview() { renderPreview(this); }
    togglePreview() { togglePreview(this); }

    // Format switcher
    createFormatSwitcherStandalone() { createFormatSwitcherStandalone(this); }
    createFormatSwitcher() { return createFormatSwitcher(this); }
    ensureFormatField() { ensureFormatField(this); }

    // Text actions
    wrapSelection(prefix, suffix, placeholder) { wrapSelection(this, prefix, suffix, placeholder); }
    insertHeading() { insertHeading(this); }
    insertLink() { insertLink(this); }
    insertCodeBlock() { insertCodeBlock(this); }
    insertList(type) { insertList(this, type); }
    insertBlockquote() { insertBlockquote(this); }
    insertHorizontalRule() { insertHorizontalRule(this); }
    setupKeyboardShortcuts() { setupKeyboardShortcuts(this); }

    // Image upload
    setupImageUpload() { setupImageUpload(this); }
    _teardownImageUploadHandlers() { teardownImageUploadHandlers(this); }
    _triggerImageFileDialog() { triggerImageFileDialog(this); }
    _showUploadError(msg) { showUploadError(this, msg); }

    // Canned response
    setupCannedResponseHandler() { setupCannedResponseHandler(this); }
    htmlToMarkdown(html) { return htmlToMarkdown(html); }

    // -- Format switching (orchestrator) --

    /**
     * osTicket fills rich text fields with HTML, for example from drafts
     */
    hasHtmlContent() {
        return this.textarea.hasClass('richtext') && this.textarea.val().trim() !== '';
    }

    /**
     * The content stays HTML if osTicket could not save the Markdown
     */
    convertContentToMarkdown() {
        if (!this.containsHtml) return;

        const markdown = this.htmlToMarkdown(this.textarea.val());
        if (!this.savesMarkdown && markdown.trim() !== '') return;

        this.textarea.val(markdown);
        this.containsHtml = false;
    }

    convertContentWhenConfigLoaded() {
        this.textarea.prop('readonly', true);
        this.runExclusively(configLoaded(), () => {
            this.destroyRedactor();
            this.textarea.prop('readonly', false);
            this.convertContentToMarkdown();
            this.renderPreview();
        });
    }

    /**
     * Redactor reads and writes the textarea with a delay. Until that is done,
     * format switches and insertions have to wait.
     */
    runExclusively(done, action = () => {}) {
        this.busy = true;
        done.then(() => {
            this.busy = false;
            action();
            this.runWaiting();
            this.switchFormat(this.requestedFormat);
        });
    }

    whenReady(callback) {
        this.waiting.push(callback);
        this.runWaiting();
    }

    runWaiting() {
        while (!this.busy && !this.rendering && this.waiting.length > 0) {
            this.waiting.shift()();
        }
    }

    switchFormat(newFormat) {
        debugLog('Switching format from ' + this.currentFormat + ' to ' + newFormat, 'INFO');

        this.requestedFormat = newFormat;
        if (this.busy || newFormat === this.currentFormat) return;

        if (this.currentFormat === 'html' && this.containsHtml) {
            this.runExclusively(redactorSynced(this), () => {
                if (this.requestedFormat === 'html') {
                    setRedactorEditable(this, true);
                } else {
                    this.applyFormat(this.requestedFormat);
                }
            });
        } else {
            this.applyFormat(newFormat);
            this.runWaiting();
        }
    }

    applyFormat(newFormat) {
        const oldFormat = this.currentFormat;
        this.currentFormat = newFormat;
        const switchId = ++this.formatSwitches;
        if (this.container) this.container.attr('data-format', newFormat);

        this.textarea.removeClass('markdown-active markdown-textarea');
        this.textarea.removeAttr('data-markdown-enabled');
        this.textarea.removeAttr('data-wants-redactor');

        if (newFormat === 'markdown') {
            this.textarea.addClass('markdown-active markdown-textarea');
            this.textarea.attr('data-markdown-enabled', 'true');
        }

        if (newFormat === 'html') {
            debugLog('Switching to HTML format', 'DEBUG');

            this.removePreview();

            if (this.toolbar) {
                this.toolbar.remove();
                this.toolbar = null;
                debugLog('Removed Markdown toolbar', 'DEBUG');
            }

            if (this.containsHtml) {
                this.runExclusively(this.restoreRedactor());
            } else {
                this.rendering = true;
                this.textarea.prop('readonly', true);
                renderForHtmlEditor(this.textarea.val(), html => {
                    // Another switch happened while the server was rendering
                    if (switchId !== this.formatSwitches) return;

                    this.rendering = false;
                    this.textarea.prop('readonly', false).val(html);
                    this.containsHtml = true;
                    this.runExclusively(this.restoreRedactor());
                });
            }
        } else if (newFormat === 'markdown') {
            debugLog('Switching to Markdown format', 'DEBUG');

            if (oldFormat === 'html') {
                this.destroyRedactor();
            }
            this.rendering = false;
            this.textarea.prop('readonly', false);
            this.convertContentToMarkdown();

            if (!this.container || this.container.length === 0) {
                this.createContainer();
                debugLog('Created markdown container', 'DEBUG');
            } else {
                this.container.show();
                this.container.append(this.textarea);
                debugLog('Restored textarea to markdown container', 'DEBUG');
            }

            if (this.options.showToolbar && !this.toolbar) {
                this.createToolbar();
                debugLog('Created Markdown toolbar', 'DEBUG');
            }

            if (!this.previewPane && this.hasPreview) {
                this.createPreview();
                this.setupLivePreview();
                debugLog('Created Markdown preview', 'DEBUG');
            }

            if (!this.options.compact) {
                this.setupImageUpload();
            }

            if (this.toolbar) {
                this.toolbar.find('.markdown-toolbar-btn').show();
                this.toolbar.show();
            }

            if (this.previewPane && this.textarea.val().trim()) {
                this.renderPreview();
            }
        }

        // The content decides on the format, so this comes after its conversion
        if (this.formatField) this.ensureFormatField();

        this.textarea.trigger('formatChanged', [oldFormat, newFormat]);
        debugLog(`Format switch complete: ${oldFormat} → ${newFormat}`, 'DEBUG');
    }

    // -- Cleanup --

    destroy() {
        if (this.redactorObserver) {
            this.redactorObserver.disconnect();
            this.redactorObserver = null;
        }
        if (this.toolbar) this.toolbar.remove();
        this.removePreview();
        this.textarea.unwrap();
        this.textarea.unwrap();
        this.textarea.removeClass('markdown-textarea markdown-active');
        this.textarea.off('input keydown paste.markdownImageUpload');
        if (this.container) {
            this.container.off('dragover.markdownImageUpload dragleave.markdownImageUpload drop.markdownImageUpload');
        }
        debugLog('Editor destroyed', 'DEBUG');
    }
}
