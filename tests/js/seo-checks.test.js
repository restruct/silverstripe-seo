// Runs the panel script (client/dist/js/seo-checks.js) against a stub of jQuery and entwine, without a browser:
// node tests/js/seo-checks.test.js. Exits non-zero on the first failed assertion.
//
// The stub only implements what the panel's rules call. Entwine itself is not loaded: each rule's methods are
// called directly, with a fake element as `this`, so what is tested is the script's own logic (when it
// re-checks, what it keeps across a panel replacement), not entwine's matching.
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');
const vm = require('vm');

const source = fs.readFileSync(path.join(__dirname, '..', '..', 'client', 'dist', 'js', 'seo-checks.js'), 'utf8');

// A minimal element: attributes, jQuery data, classes, children found by class, a parent form
function fakeElement(attrs, opts) {
  opts = opts || {};
  const el = {
    attrs: Object.assign({}, attrs),
    store: {},
    classes: new Set(opts.classes || []),
    children: opts.children || [],
    form: opts.form || null,
    scheduled: 0,
    sent: [],
    replacedWith: null,
    attr(name) { return this.attrs[name]; },
    data(key, value) {
      if (arguments.length === 2) { this.store[key] = value; return this; }
      return this.store[key];
    },
    addClass(c) { this.classes.add(c); return this; },
    removeClass(c) { this.classes.delete(c); return this; },
    closest(sel) { return sel === 'form' || sel === '.cms-edit-form' ? (this.form || emptySet()) : emptySet(); },
    find() { return emptySet(); },
    text() { return this; },
  };
  return el;
}

function emptySet() {
  return { length: 0, find: () => emptySet(), val: () => undefined, each: () => {}, data: () => undefined };
}

function fakeForm(id) {
  const form = { length: 1, store: {} };
  form.data = function (key, value) {
    if (arguments.length === 2) { form.store[key] = value; return form; }
    return form.store[key];
  };
  form.find = (sel) => {
    if (sel === ':input[name=ID]') return { val: () => String(id) };
    if (sel === ':input[name=SecurityID]') return { val: () => 'token' };
    return emptySet();
  };
  return form;
}

// Stub jQuery: $.entwine(ns, fn) runs fn($) where $(selector).entwine(def) records the rule
const rules = {};
function $(selector) {
  return {
    entwine(def) { rules[selector] = def; },
  };
}
$.entwine = function (ns, fn) { fn($); };
$.fn = {};
$.each = (obj, cb) => Object.keys(obj).forEach((k) => cb(k, obj[k]));
$.extend = Object.assign;
$.trim = (s) => String(s).trim();
$.ajaxCalls = [];
$.ajax = (opts) => {
  $.ajaxCalls.push(opts);
  return { done() { return this; }, fail() { return this; } };
};

const context = { jQuery: $, window: { setTimeout: (fn) => { fn(); return 1; }, clearTimeout() {}, console }, document: {}, console };
vm.createContext(context);
vm.runInContext(source, context);

const panelRule = rules['.cms-edit-form .seo-checks'];
assert.ok(panelRule, 'the panel rule is defined');

// Bind the rule's methods to a fake panel, as entwine would
function panel(attrs, form) {
  const el = fakeElement(attrs, { form });
  Object.keys(panelRule).forEach((name) => {
    el[name] = panelRule[name].bind(el);
  });
  el._super = () => {};
  // Count re-checks instead of sending them
  el.scheduleRecheck = () => { el.scheduled++; };
  return el;
}

function test(name, fn) {
  fn();
  console.log('ok - ' + name);
}

test('a panel from the endpoint never re-checks by itself, even when stale', () => {
  const form = fakeForm(5);
  const p = panel({ 'data-seo-stale': '1', 'data-seo-auto-recheck': '0' }, form);
  p.onmatch();
  assert.strictEqual(p.scheduled, 0);
});

test('the panel that comes with the form re-checks once', () => {
  const form = fakeForm(5);
  const p = panel({ 'data-seo-stale': '1', 'data-seo-auto-recheck': '1' }, form);
  p.onmatch();
  assert.strictEqual(p.scheduled, 1);
});

test('even if the server keeps asking, a page re-checks automatically once per form', () => {
  const form = fakeForm(5);
  let total = 0;
  for (let i = 0; i < 5; i++) {
    const p = panel({ 'data-seo-stale': '1', 'data-seo-auto-recheck': '1' }, form);
    p.onmatch();
    total += p.scheduled;
  }
  assert.strictEqual(total, 1);
});

test('a new form (a new load of the page) may re-check once again', () => {
  const p1 = panel({ 'data-seo-auto-recheck': '1' }, fakeForm(5));
  p1.onmatch();
  const p2 = panel({ 'data-seo-auto-recheck': '1' }, fakeForm(5));
  p2.onmatch();
  assert.strictEqual(p1.scheduled + p2.scheduled, 2);
});

test('a fresh panel does not re-check', () => {
  const p = panel({ 'data-seo-stale': '0', 'data-seo-auto-recheck': '0' }, fakeForm(5));
  p.onmatch();
  assert.strictEqual(p.scheduled, 0);
});

// --- Folds and scroll position across a panel replacement --------------------------------------------------

// A fold as the DOM has it: the open property and its data key
function fold(key, open) {
  return { open: !!open, getAttribute: (name) => (name === 'data-seo-fold' ? key : null) };
}

function withFolds(el, folds) {
  el.find = (sel) => (sel === 'details'
    ? { each(cb) { folds.forEach((f, i) => cb.call(f, i, f)); return this; } }
    : emptySet());
  return el;
}

test('an open fold is open again in the new panel, a closed one stays closed', () => {
  const old = withFolds(panel({}, fakeForm(5)), [fold('passed', true), fold('other', false)]);
  const scroller = { length: 1, top: 120, scrollTop(v) { if (v === undefined) return this.top; this.top = v; return this; } };
  old.closest = (sel) => (String(sel).indexOf('panel--scrollable') !== -1 ? scroller : (sel === 'form' ? fakeForm(5) : emptySet()));
  const state = old.uiState();
  // Copied into this realm: an array made inside the vm context has another Array prototype
  assert.deepStrictEqual(Array.from(state.folds), ['passed']);

  const newFolds = [fold('passed', false), fold('other', false)];
  const fresh = withFolds(fakeElement({}), newFolds);
  scroller.top = 0;
  old.restoreUiState(fresh, state);
  assert.strictEqual(newFolds[0].open, true, 'the passed fold is reopened');
  assert.strictEqual(newFolds[1].open, false);
  assert.strictEqual(scroller.top, 120, 'the scroll position of the content area is kept');
});

test('the replacement keeps the state: the done handler restores it on the new panel', () => {
  // On the new panel, not on the old one: after replaceWith() the old panel is out of the edit form, and entwine
  // calls a rule's method only on an element that matches the rule's selector (seo-checks-replace.test.js)
  assert.ok(/var state = self\.uiState\(\);[\s\S]*?self\.replaceWith\(fresh\);[\s\S]*?fresh\.restoreUiState\(fresh, state\);/.test(source));
});

console.log('all passed');
