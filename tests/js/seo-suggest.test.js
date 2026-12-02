// Runs the AI suggestion rules of the panel script (client/dist/js/seo-checks.js) against a stub of jQuery and
// entwine, without a browser: node tests/js/seo-suggest.test.js. Exits non-zero on the first failed assertion.
//
// Like seo-checks.test.js: entwine itself is not loaded, each rule's methods are called directly with a fake
// element as `this`. The fake elements here are a small tree (classes, attributes, text, children), so the test
// can follow the flow: request, suggestions shown as options, an option fills its field, errors shown inline.
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');
const vm = require('vm');

const source = fs.readFileSync(path.join(__dirname, '..', '..', 'client', 'dist', 'js', 'seo-checks.js'), 'utf8');

// --- A minimal DOM-ish tree with the jQuery methods the rules call ---------------------------------------------

function node(tag) {
  return {
    tag: tag,
    classes: new Set(),
    attrs: {},
    props: {},
    textValue: '',
    children: [],
    parent: null,
    length: 1,
    addClass(c) { String(c || '').split(/\s+/).filter(Boolean).forEach((x) => this.classes.add(x)); return this; },
    removeClass(c) { this.classes.delete(c); return this; },
    hasClass(c) { return this.classes.has(c); },
    attr(name, value) {
      if (typeof name === 'object') { Object.assign(this.attrs, name); return this; }
      if (value === undefined) return this.attrs[name];
      this.attrs[name] = value;
      return this;
    },
    removeAttr(name) { delete this.attrs[name]; return this; },
    prop(name, value) {
      if (value === undefined) return this.props[name];
      this.props[name] = value;
      return this;
    },
    text(value) {
      if (value === undefined) return this.textValue;
      this.textValue = String(value);
      return this;
    },
    empty() { this.children = []; return this; },
    append(...nodes) { nodes.forEach((n) => { n.parent = this; this.children.push(n); }); return this; },
    prepend(n) { n.parent = this; this.children.unshift(n); return this; },
    descendants() { return this.children.reduce((all, c) => all.concat([c], c.descendants()), []); },
    find(sel) { return set(this.descendants().filter((n) => n.classes.has(sel.replace(/^\./, '')))); },
    closest(sel) {
      let n = this;
      while (n) {
        if (sel === 'form' ? n.isForm : n.classes && n.classes.has(sel.replace(/^\./, ''))) return n;
        n = n.parent;
      }
      return set([]);
    },
  };
}

// Several nodes, as jQuery applies a call to each
function set(nodes) {
  const s = { nodes: nodes, length: nodes.length };
  ['addClass', 'removeClass', 'empty', 'append', 'prepend'].forEach((m) => {
    s[m] = function (...args) { nodes.forEach((n) => n[m](...args)); return s; };
  });
  // Getters read the first node, setters set every node
  s.prop = function (name, value) {
    if (value === undefined) return nodes.length ? nodes[0].prop(name) : undefined;
    nodes.forEach((n) => n.prop(name, value));
    return s;
  };
  s.attr = function (name, value) {
    if (value === undefined && typeof name !== 'object') return nodes.length ? nodes[0].attr(name) : undefined;
    nodes.forEach((n) => n.attr(name, value));
    return s;
  };
  s.removeAttr = function (name) { nodes.forEach((n) => n.removeAttr(name)); return s; };
  s.text = function (value) {
    if (value === undefined) return nodes.length ? nodes[0].text() : '';
    nodes.forEach((n) => n.text(value));
    return s;
  };
  s.find = (sel) => set(nodes.reduce((all, n) => all.concat(n.find(sel).nodes), []));
  return s;
}

// The edit form: the page ID, the token and the two fields, which record what is done to them
function fakeForm(opts) {
  opts = opts || {};
  const inputs = {
    ID: fakeInput('7'),
    SecurityID: fakeInput('token'),
    MetaTitle: opts.noTitle ? null : fakeInput('', opts.titleReadonly),
    MetaDescription: fakeInput(''),
  };
  const form = node('form');
  form.isForm = true;
  form.inputs = inputs;
  const plainFind = form.find.bind(form);
  form.find = (sel) => {
    const m = /^:input\[name=(\w+)\]$/.exec(sel);
    if (m) return inputs[m[1]] || { length: 0, val: () => undefined };
    return plainFind(sel);
  };
  return form;
}

function fakeInput(value, readonly) {
  return {
    length: 1,
    value: value,
    triggered: [],
    val(v) { if (v === undefined) return this.value; this.value = v; return this; },
    prop(name) { return name === 'readonly' ? !!readonly : false; },
    trigger(evt) { this.triggered.push(evt); return this; },
  };
}

// --- Stub jQuery and entwine ----------------------------------------------------------------------------------

const rules = {};
function $(selector) {
  // $(element): the script builds its elements with document.createElement, then wraps them
  if (typeof selector !== 'string') return selector;
  return { entwine(def) { rules[selector] = def; } };
}
$.entwine = function (ns, fn) { fn($); };
$.fn = {};
$.each = (obj, cb) => Object.keys(obj).forEach((k) => cb(k, obj[k]));
$.extend = Object.assign;
$.trim = (s) => String(s).trim();
let lastAjax = null;
$.ajaxCalls = [];
$.ajax = (opts) => {
  const call = { opts: opts, done: null, fail: null };
  $.ajaxCalls.push(call);
  lastAjax = call;
  return {
    done(cb) { call.done = cb; return this; },
    fail(cb) { call.fail = cb; return this; },
  };
};

const errors = [];
const context = {
  jQuery: $,
  window: { setTimeout: (fn) => { fn(); return 1; }, clearTimeout() {}, console: { error: (...a) => errors.push(a) } },
  document: { createElement: (tag) => node(tag) },
  console,
};
vm.createContext(context);
vm.runInContext(source, context);

const holderRule = rules['.cms-edit-form .seo-suggest'];
const buttonRule = rules['.cms-edit-form .seo-suggest .seo-suggest__button'];
const optionRule = rules['.cms-edit-form .seo-suggest .seo-suggest__option'];
assert.ok(holderRule, 'the suggestions rule is defined');
assert.ok(buttonRule, 'the button rule is defined');
assert.ok(optionRule, 'the option rule is defined');

// The field's markup (SeoMetaSuggestField.ss) inside a form, with the holder rule's methods bound as entwine would
function holder(opts) {
  opts = opts || {};
  const form = fakeForm(opts);
  const h = node('div').addClass('seo-suggest').attr({
    'data-suggest-url': 'admin/seo-checks/suggest',
    'data-seo-targets': opts.targets || 'title description',
    'data-msg-loading': 'Reading...',
    'data-msg-failed': 'No suggestions (HTTP {status}).',
    'data-msg-titles': 'Meta title',
    'data-msg-descriptions': 'Meta description',
    'data-msg-pick': 'Click a suggestion.',
    'data-msg-filled': 'Filled in.',
    'data-msg-busy': 'Making suggestions...',
  });
  const button = node('button').addClass('seo-suggest__button').text('Suggest title and description');
  h.append(button, node('span').addClass('seo-suggest__status'), node('div').addClass('seo-suggest__results'));
  form.append(h);
  bind(h, holderRule);
  bind(button, buttonRule);
  return { h: h, form: form, button: button };
}

function bind(el, rule) {
  Object.keys(rule).forEach((name) => { el[name] = rule[name].bind(el); });
  el._super = () => {};
}

// The holder's methods on what closest('.seo-suggest') returns, as entwine has them on the matched element
function options(h) {
  return h.find('.seo-suggest__option').nodes.map((o) => { bind(o, optionRule); return o; });
}

const click = { preventDefault() {} };

function test(name, fn) {
  fn();
  console.log('ok - ' + name);
}

test('the button posts the page ID and token to the endpoint, and shows that it is busy', () => {
  const { h, button } = holder();
  button.onclick(click);
  assert.strictEqual(lastAjax.opts.url, 'admin/seo-checks/suggest');
  assert.strictEqual(lastAjax.opts.type, 'POST');
  assert.strictEqual(lastAjax.opts.data.ID, '7');
  assert.strictEqual(lastAjax.opts.data.SecurityID, 'token');
  assert.ok(h.hasClass('seo-suggest--busy'));
  assert.strictEqual(button.prop('disabled'), true);
  assert.strictEqual(h.find('.seo-suggest__status').text(), 'Reading...');
});

test('while the request runs, the button says so, is marked busy and stays disabled', () => {
  const { button } = holder();
  button.onclick(click);
  assert.strictEqual(button.text(), 'Making suggestions...');
  assert.strictEqual(button.attr('aria-busy'), 'true');
  assert.strictEqual(button.prop('disabled'), true);
});

test('after suggestions arrive, the button is restored', () => {
  const { button } = holder();
  button.onclick(click);
  lastAjax.done({ titles: ['Pottery courses'], descriptions: ['Evening courses.'] });
  assert.strictEqual(button.text(), 'Suggest title and description');
  assert.strictEqual(button.attr('aria-busy'), undefined);
  assert.strictEqual(button.prop('disabled'), false);
});

test('after an error, the button is restored too, and a second request shows the busy label again', () => {
  const { button } = holder();
  button.onclick(click);
  lastAjax.fail({ status: 500, responseText: '<html>' });
  assert.strictEqual(button.text(), 'Suggest title and description');
  assert.strictEqual(button.attr('aria-busy'), undefined);
  assert.strictEqual(button.prop('disabled'), false);
  button.onclick(click);
  assert.strictEqual(button.text(), 'Making suggestions...');
  lastAjax.done({ titles: [], descriptions: [], message: 'None.' });
  assert.strictEqual(button.text(), 'Suggest title and description', 'the original label, not the busy one');
});

test('while a request runs, a second click sends nothing', () => {
  const { button } = holder();
  const before = $.ajaxCalls.length;
  button.onclick(click);
  button.onclick(click);
  assert.strictEqual($.ajaxCalls.length, before + 1);
});

test('the suggestions are shown as options per field, as text', () => {
  const { h, button } = holder();
  button.onclick(click);
  lastAjax.done({ titles: ['Pottery courses', '<b>Bold</b>'], descriptions: ['Evening courses.'] });
  assert.ok(!h.hasClass('seo-suggest--busy'));
  assert.strictEqual(button.prop('disabled'), false);
  const opts = options(h);
  assert.deepStrictEqual(opts.map((o) => o.text()), ['Pottery courses', '<b>Bold</b>', 'Evening courses.']);
  assert.deepStrictEqual(opts.map((o) => o.attr('data-field')), ['MetaTitle', 'MetaTitle', 'MetaDescription']);
  assert.ok(opts.every((o) => o.attr('type') === 'button'));
  const labels = h.find('.seo-suggest__label').nodes.map((n) => n.text());
  assert.deepStrictEqual(labels, ['Meta title', 'Meta description']);
  assert.strictEqual(h.find('.seo-suggest__hint').text(), 'Click a suggestion.');
  // Text only: the script never sets markup from the answer
  assert.ok(!/\.html\(\s*response\.(titles|descriptions)/.test(source));
});

test('only the fields the server offered get options', () => {
  const { h, button } = holder({ targets: 'description' });
  button.onclick(click);
  lastAjax.done({ titles: ['A title'], descriptions: ['A description.'] });
  assert.deepStrictEqual(options(h).map((o) => o.attr('data-field')), ['MetaDescription']);
});

test('clicking an option fills its field as if typed, so the preview and the change tracker follow', () => {
  const { h, form, button } = holder();
  button.onclick(click);
  lastAjax.done({ titles: ['Pottery courses', 'Other'], descriptions: ['Evening courses.'] });
  const opts = options(h);
  opts[0].onclick(click);
  assert.strictEqual(form.inputs.MetaTitle.value, 'Pottery courses');
  assert.deepStrictEqual(form.inputs.MetaTitle.triggered, ['input', 'change']);
  assert.ok(opts[0].hasClass('seo-suggest__option--picked'));
  assert.strictEqual(h.find('.seo-suggest__status').text(), 'Filled in.');

  // Picking another one in the same list moves the mark
  opts[1].onclick(click);
  assert.strictEqual(form.inputs.MetaTitle.value, 'Other');
  assert.ok(!opts[0].hasClass('seo-suggest__option--picked'));
  assert.ok(opts[1].hasClass('seo-suggest__option--picked'));

  opts[2].onclick(click);
  assert.strictEqual(form.inputs.MetaDescription.value, 'Evening courses.');
  assert.strictEqual(form.inputs.MetaTitle.value, 'Other', 'the other field is left alone');
});

test('a read-only or missing field is not filled', () => {
  const { h, form, button } = holder({ titleReadonly: true });
  button.onclick(click);
  lastAjax.done({ titles: ['Pottery courses'], descriptions: [] });
  const opt = options(h)[0];
  opt.onclick(click);
  assert.strictEqual(form.inputs.MetaTitle.value, '');
  assert.deepStrictEqual(form.inputs.MetaTitle.triggered, []);
  assert.ok(!opt.hasClass('seo-suggest__option--picked'));
});

test('an error from the endpoint is shown inline with its message', () => {
  const { h, button } = holder();
  button.onclick(click);
  lastAjax.fail({ status: 503, responseText: JSON.stringify({ error: 'budget', message: 'The monthly budget has been reached.' }) });
  assert.strictEqual(h.find('.seo-suggest__error').text(), 'The monthly budget has been reached.');
  assert.ok(!h.hasClass('seo-suggest--busy'));
  assert.strictEqual(button.prop('disabled'), false);
  assert.ok(errors.length > 0, 'and logged');
});

test('a refusal by the shared guards shows its message too', () => {
  const { h, button } = holder();
  button.onclick(click);
  lastAjax.fail({ status: 400, responseText: JSON.stringify({ errors: [{ type: 'error', code: 400, value: 'The security token has expired.' }] }) });
  assert.strictEqual(h.find('.seo-suggest__error').text(), 'The security token has expired.');
});

test('an answer that is no JSON shows the status', () => {
  const { h, button } = holder();
  button.onclick(click);
  lastAjax.fail({ status: 500, responseText: '<html>' });
  assert.strictEqual(h.find('.seo-suggest__error').text(), 'No suggestions (HTTP 500).');
});

test('no suggestions shows the server\'s message instead of empty lists', () => {
  const { h, button } = holder();
  button.onclick(click);
  lastAjax.done({ titles: [], descriptions: [], message: 'No suggestions this time. Try again.' });
  assert.strictEqual(options(h).length, 0);
  assert.strictEqual(h.find('.seo-suggest__error').text(), 'No suggestions this time. Try again.');
});

test('a new request clears the previous suggestions', () => {
  const { h, button } = holder();
  button.onclick(click);
  lastAjax.done({ titles: ['First'], descriptions: [] });
  button.onclick(click);
  assert.strictEqual(options(h).length, 0);
});

console.log('all passed');
