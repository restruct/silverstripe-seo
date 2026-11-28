// The panel replacement after a re-check or an ignore, against the endpoint's real answer:
// node tests/js/seo-checks-replace.test.js <file with the endpoint's `panel` markup>
// Run by tests/Checks/PanelReplaceScriptTest.php, which renders that markup through the endpoint first.
//
// There is no DOM library offline (no jsdom, no headless browser), and the admin's jQuery 3.7.1 only ships inside
// its webpack vendor bundle, which needs a DOM to load. So this is a stub, but one that mirrors the three things
// the replacement depends on:
// - $.parseHTML() gives the top-level nodes of the markup (text nodes included), and .find() searches only the
//   descendants of those nodes, never the nodes themselves, as jQuery does. The markup is parsed into a tree by a
//   small HTML parser below (elements, attributes, void elements, text), so the fixture is the real markup.
// - entwine calls a rule's method on an element only while the element matches the rule's selector
//   (jquery.entwine.js, one(): funcs[i].selector.matches(el)), and silently does nothing otherwise. An element
//   matches `.cms-edit-form .seo-checks` only while it is inside the edit form.
// - replaceWith() takes the old panel out of the document and puts the new nodes in its place.
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');
const vm = require('vm');

const fixture = process.argv[2];
if (!fixture || !fs.existsSync(fixture)) {
  console.error('Usage: node seo-checks-replace.test.js <panel markup file>');
  process.exit(2);
}
const markup = fs.readFileSync(fixture, 'utf8');
const source = fs.readFileSync(path.join(__dirname, '..', '..', 'client', 'dist', 'js', 'seo-checks.js'), 'utf8');

// --- A small DOM -------------------------------------------------------------------------------------------------

const VOID = new Set(['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr']);

function node(tag, attrs) {
  const n = { nodeType: tag === '#text' ? 3 : 1, tag, attrs: attrs || {}, children: [], parentNode: null, scroll: 0 };
  n.getAttribute = (name) => (Object.prototype.hasOwnProperty.call(n.attrs, name) ? n.attrs[name] : null);
  // The open property of a details element reflects its open attribute, as in the DOM
  Object.defineProperty(n, 'open', {
    get() { return Object.prototype.hasOwnProperty.call(n.attrs, 'open'); },
    set(v) { if (v) { n.attrs.open = ''; } else { delete n.attrs.open; } },
  });
  return n;
}

function append(parent, child) {
  child.parentNode = parent;
  parent.children.push(child);
  return child;
}

function hasClass(n, c) {
  return n.nodeType === 1 && (' ' + (n.attrs['class'] || '') + ' ').indexOf(' ' + c + ' ') !== -1;
}

// Elements, attributes (quoted or bare), void elements, text and comments; enough for the panel's markup
function parse(html) {
  const root = node('#root');
  let current = root;
  const re = /<!--[\s\S]*?-->|<\/([a-zA-Z0-9]+)\s*>|<([a-zA-Z0-9]+)((?:\s+[^\s=>\/]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?)*)\s*(\/?)>|([^<]+)/g;
  let m;
  while ((m = re.exec(html)) !== null) {
    if (m[0].startsWith('<!--')) {
      continue;
    }
    if (m[1]) {
      const tag = m[1].toLowerCase();
      let n = current;
      while (n !== root && n.tag !== tag) { n = n.parentNode; }
      assert.notStrictEqual(n, root, 'a closing tag without its opening tag: ' + tag);
      current = n.parentNode;
    } else if (m[2]) {
      const attrs = {};
      const ar = /([^\s=>\/]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?/g;
      let a;
      while ((a = ar.exec(m[3] || '')) !== null) {
        attrs[a[1]] = a[2] !== undefined ? a[2] : (a[3] !== undefined ? a[3] : (a[4] !== undefined ? a[4] : ''));
      }
      const el = append(current, node(m[2].toLowerCase(), attrs));
      if (!VOID.has(el.tag) && !m[4]) {
        current = el;
      }
    } else if (m[5] !== undefined) {
      const t = append(current, node('#text'));
      t.text = m[5];
    }
  }
  assert.strictEqual(current, root, 'every element is closed');
  return root.children;
}

function descendants(n, out) {
  n.children.forEach((c) => { out.push(c); descendants(c, out); });
  return out;
}

function matchesSimple(n, sel) {
  if (sel === 'details' || sel === 'form') {
    return n.nodeType === 1 && n.tag === sel;
  }
  const input = /^:input\[name=([A-Za-z]+)\]$/.exec(sel);
  if (input) {
    return n.nodeType === 1 && n.tag === 'input' && n.attrs.name === input[1];
  }
  if (sel.charAt(0) === '.') {
    return hasClass(n, sel.slice(1));
  }
  throw new Error('selector not supported by the stub: ' + sel);
}

function matches(n, selector) {
  return String(selector).split(',').some((s) => matchesSimple(n, s.trim()));
}

// --- Stub jQuery with entwine's method dispatch ------------------------------------------------------------------

const rules = {};
const PANEL = '.cms-edit-form .seo-checks';

// The one rule whose methods the replacement uses: matched as entwine's compiled selector would
function matchesPanelRule(n) {
  if (!hasClass(n, 'seo-checks')) {
    return false;
  }
  for (let p = n.parentNode; p; p = p.parentNode) {
    if (hasClass(p, 'cms-edit-form')) {
      return true;
    }
  }
  return false;
}

function wrap(nodes) {
  const set = Object.create(proto);
  nodes = nodes.filter(Boolean);
  nodes.forEach((n, i) => { set[i] = n; });
  set.length = nodes.length;
  set.nodes = nodes;
  return set;
}

const proto = {
  find(sel) {
    // Descendants of each node in the set only, as jQuery's .find()
    const out = [];
    this.nodes.forEach((n) => descendants(n, []).forEach((d) => { if (matches(d, sel) && out.indexOf(d) === -1) out.push(d); }));
    return wrap(out);
  },
  closest(sel) {
    for (let n = this.nodes[0]; n; n = n.parentNode) {
      if (n.nodeType === 1 && matches(n, sel)) return wrap([n]);
    }
    return wrap([]);
  },
  each(cb) { this.nodes.forEach((n, i) => cb.call(n, i, n)); return this; },
  attr(name) { return this.nodes[0] ? (this.nodes[0].getAttribute(name) === null ? undefined : this.nodes[0].getAttribute(name)) : undefined; },
  val() { return this.nodes[0] ? this.nodes[0].attrs.value : undefined; },
  addClass() { return this; },
  removeClass() { return this; },
  text() { return this; },
  data() { return undefined; },
  scrollTop(v) {
    if (v === undefined) return this.nodes[0] ? this.nodes[0].scroll : 0;
    this.nodes.forEach((n) => { n.scroll = v; });
    return this;
  },
  replaceWith(fresh) {
    const old = this.nodes[0];
    const parent = old.parentNode;
    const at = parent.children.indexOf(old);
    fresh.nodes.forEach((n) => { n.parentNode = parent; });
    parent.children.splice(at, 1, ...fresh.nodes);
    old.parentNode = null;
    // The content area jumps to the top when its content is swapped out, as a browser's does when the content
    // briefly gets shorter
    for (let p = parent; p; p = p.parentNode) {
      if (hasClass(p, 'cms-content-fields')) p.scroll = 0;
    }
    return this;
  },
};

function $(x) {
  if (typeof x === 'string') {
    return { entwine(def) { rules[x] = def; } };
  }
  return wrap(Array.isArray(x) ? x : (x && x.nodes ? x.nodes : [x]));
}
$.entwine = function (ns, fn) { fn($); };
$.fn = {};
$.each = (obj, cb) => Object.keys(obj).forEach((k) => cb(k, obj[k]));
$.extend = Object.assign;
$.trim = (s) => String(s).trim();
$.parseHTML = (html) => parse(html);
const calls = [];
$.ajax = (opts) => {
  const call = { opts, done: null };
  calls.push(call);
  return {
    done(cb) { call.done = cb; return this; },
    fail() { return this; },
  };
};

const context = { jQuery: $, window: { setTimeout: (fn) => { fn(); return 1; }, clearTimeout() {}, console }, document: {}, console };
vm.createContext(context);
vm.runInContext(source, context);

const panelRule = rules[PANEL];
assert.ok(panelRule, 'the panel rule is defined');

// Each method of the rule on the stub's sets, called on an element only while it matches, as entwine does
Object.keys(panelRule).forEach((name) => {
  if (typeof panelRule[name] !== 'function' || /^on/.test(name)) return;
  proto[name] = function () {
    let rv;
    this.nodes.forEach((n) => {
      if (matchesPanelRule(n)) {
        const self = wrap([n]);
        self._super = () => {};
        rv = panelRule[name].apply(self, arguments);
      }
    });
    return rv;
  };
});

function test(name, fn) {
  fn();
  console.log('ok - ' + name);
}

// The edit form with its scrollable content area, the field's holder and the panel the form came with
function editForm() {
  const form = node('form', { 'class': 'cms-edit-form' });
  append(form, node('input', { name: 'ID', value: '5' }));
  append(form, node('input', { name: 'SecurityID', value: 'token' }));
  const scroller = append(form, node('div', { 'class': 'cms-content-fields' }));
  const holder = append(scroller, node('div', { id: 'Form_EditForm_SeoChecks_Holder', 'class': 'field seo-checks-field' }));
  parse(markup.trim()).forEach((n) => append(holder, n));
  return { form, scroller, holder };
}

test('the fixture is the panel itself, with the passed fold', () => {
  const top = parse(markup.trim()).filter((n) => n.nodeType === 1);
  assert.strictEqual(top.length, 1, 'one element at the top');
  assert.ok(hasClass(top[0], 'seo-checks'), 'the panel, not a holder around it');
  const folds = wrap(top).find('details').nodes.map((d) => d.getAttribute('data-seo-fold'));
  assert.ok(folds.indexOf('passed') !== -1, 'the passed fold is in it');
});

test('after an ignore, the fold the editor opened is open in the new panel, and the scroll position is kept', () => {
  const { holder, scroller } = editForm();
  const panel = wrap(holder.children.filter((n) => hasClass(n, 'seo-checks')));
  assert.strictEqual(panel.length, 1);
  // Opened by the editor
  panel.find('details').nodes.filter((d) => d.getAttribute('data-seo-fold') === 'passed')[0].open = true;
  scroller.scroll = 340;

  panel.send(panel.attr('data-ignore-url'), { Check: 'h1-missing', Ignore: '1' });
  const call = calls[calls.length - 1];
  assert.ok(call && call.done, 'the request was sent');
  assert.strictEqual(call.opts.data.ID, '5');
  call.done({ panel: markup });

  const fresh = holder.children.filter((n) => hasClass(n, 'seo-checks'));
  assert.strictEqual(fresh.length, 1, 'the new panel replaced the old one');
  assert.notStrictEqual(fresh[0], panel.nodes[0], 'a new element');
  const passed = wrap(fresh).find('details').nodes.filter((d) => d.getAttribute('data-seo-fold') === 'passed')[0];
  assert.strictEqual(passed.open, true, 'the passed fold is open again');
  assert.strictEqual(scroller.scroll, 340, 'the content area did not jump');
});

test('a fold the editor left closed stays closed', () => {
  const { holder } = editForm();
  const panel = wrap(holder.children.filter((n) => hasClass(n, 'seo-checks')));
  panel.send(panel.attr('data-ignore-url'), { Check: 'h1-missing', Ignore: '1' });
  calls[calls.length - 1].done({ panel: markup });
  const fresh = holder.children.filter((n) => hasClass(n, 'seo-checks'));
  assert.strictEqual(wrap(fresh).find('details').nodes.filter((d) => d.open).length, 0);
});

console.log('all passed');
