/**
 * Texts of the editor in the language of the user
 */

/**
 * Get the translation that the server has added to the page
 *
 * Each text has to be listed in src/Asset/EditorTexts.php.
 *
 * @param {string} text - English text
 * @returns {string} Plain text, not HTML
 */
export function t(text) {
    const texts = window.osTicketMarkdownConfig?.texts || {};
    return Object.prototype.hasOwnProperty.call(texts, text) ? String(texts[text]) : text;
}
