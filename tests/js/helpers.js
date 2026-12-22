import { JSDOM } from 'jsdom';
import jqueryFactory from 'jquery';
import { init } from '../../js/src/globals.js';

export function setupDom(body = '') {
    const { window } = new JSDOM(`<!DOCTYPE html><body>${body}</body>`);
    const $ = jqueryFactory(window);
    Object.assign(globalThis, { window, document: window.document, DOMParser: window.DOMParser, MutationObserver: window.MutationObserver });
    init($, false);
    return { window, $ };
}
