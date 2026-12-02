const { readFileSync } = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = readFileSync(require('node:path').join(__dirname, '../script.js'), 'utf8');
let checks = 0;
function check(test, message) { assert.ok(test, message); checks++; console.log('PASS: ' + message); }
function element(value = '') {
    const listeners = {};
    const attributes = {};
    const classes = new Set();
    return {
        value, textContent: '', innerHTML: '', dataset: {}, listeners, attributes, disabled: false,
        style: {}, hidden: false, tabIndex: 0,
        classList: { add: x => classes.add(x), remove: x => classes.delete(x), contains: x => classes.has(x), toggle: x => classes.has(x) ? classes.delete(x) : classes.add(x) },
        addEventListener: (name, cb) => { listeners[name] = cb; },
        setAttribute: (name, value) => { attributes[name] = value; },
        getAttribute: name => attributes[name],
        removeAttribute: name => { delete attributes[name]; },
        focus() { this.focused = true; },
        click() { if (listeners.click) listeners.click.call(this); }
    };
}
function boot(elements = {}, options = {}) {
    let ready;
    const windows = {};
    const html = element();
    const document = {
        documentElement: html,
        addEventListener(name, callback) { if (name === 'DOMContentLoaded') ready = callback; },
        getElementById: id => elements[id] || null,
        querySelectorAll: selector => options[selector] || []
    };
    const context = vm.createContext({
        document, window: { matchMedia: () => ({ matches: !!options.dark }), addEventListener: (name, cb) => { windows[name] = cb; } },
        localStorage: { getItem() { if (options.storageBlocked) throw Error('denied'); return null; }, setItem() { if (options.storageBlocked) throw Error('denied'); } },
        navigator: {}, setTimeout() { throw Error('Unexpected loading timer'); }, console
    });
    vm.runInContext(source, context);
    ready();
    return { context, html, windows };
}
check(!!boot(), 'Initialization works without report elements or undefined export initializer');
check(!!boot({}, { dark: true, storageBlocked: true }), 'Missing toggle and blocked storage do not crash initialization');
const input = element();
boot({ url: input });
check(input.focused, 'Initialization reaches autofocus');
const fields = {};
for (const id of ['previewTitle', 'previewDescription', 'socialTitle', 'socialDescription', 'searchPreviewTitle', 'searchPreviewDescription', 'socialPreviewTitle', 'socialPreviewDescription', 'previewCounts']) fields[id] = element();
fields.previewTitle.value = 'Café 🌱';
fields.previewDescription.value = 'A useful guide';
boot(fields);
check(fields.previewCounts.textContent.includes('6 title characters'), 'Preview character counter handles Unicode');
fields.previewTitle.value = '<img src=x onerror=alert(1)>';
fields.previewTitle.listeners.input();
check(fields.searchPreviewTitle.textContent === fields.previewTitle.value && fields.searchPreviewTitle.innerHTML === '', 'Preview edits insert text without interpreting HTML');
fields.socialTitle.value = 'Try a social title';
fields.socialTitle.listeners.input();
check(fields.socialPreviewTitle.textContent === 'Try a social title', 'Social preview responds to edits');
const button = element();
const form = element();
form.querySelector = () => button;
const run = boot({ metaForm: form });
form.listeners.submit.call(form, { preventDefault() {} });
check(button.disabled && form.attributes['aria-busy'] === 'true', 'Loading state persists until navigation');
let prevented = false;
form.listeners.submit.call(form, { preventDefault() { prevented = true; } });
check(prevented, 'Duplicate form submissions prevented');
run.windows.pageshow();
check(!button.disabled && !form.attributes['aria-busy'], 'Back navigation restores form controls');
const imageElements = { loadSocialImage: element(), socialImagePreview: element(), socialImagePlaceholder: element() };
imageElements.loadSocialImage.dataset.imageUrl = 'https://example.com/image.jpg';
boot(imageElements);
check(imageElements.socialImagePreview.src === undefined, 'Remote sharing image does not load automatically');
imageElements.loadSocialImage.click();
check(imageElements.socialImagePreview.src === 'https://example.com/image.jpg', 'Sharing image loads on explicit request');
imageElements.socialImagePreview.onload();
check(!imageElements.socialImagePreview.hidden && imageElements.socialImagePlaceholder.hidden, 'Loaded image replaces placeholder');
imageElements.socialImagePreview.onerror();
check(imageElements.socialImagePreview.hidden && !imageElements.socialImagePlaceholder.hidden, 'Image errors retain a readable placeholder');
const tabs = ['overview', 'technical'].map(name => { const el = element(); el.dataset.tab = name; el.setAttribute('data-tab', name); el.parentElement = element(); return el; });
tabs[0].classList.add('active');
const panels = { 'overview-tab': element(), 'technical-tab': element() };
panels['overview-tab'].id = 'overview-tab'; panels['technical-tab'].id = 'technical-tab';
boot(panels, { '.tab-btn': tabs, '.tab-content': Object.values(panels) });
tabs[0].listeners.keydown({ key: 'ArrowRight', preventDefault() {} });
check(tabs[1].focused && tabs[1].attributes['aria-selected'] === 'true', 'Arrow keys activate and focus tabs');
check(tabs[0].tabIndex === -1 && panels['technical-tab'].classList.contains('active'), 'Inactive tabs leave the tab sequence');
console.log(`\n${checks} JavaScript checks passed.`);
