// Runs the sub-tab hash script (client/dist/js/seo-tabs.js) against a stub of jQuery, entwine and a tiny DOM,
// without a browser: node tests/js/seo-tabs.test.js. Exits non-zero on the first failed assertion.
//
// As in seo-checks.test.js, entwine is not loaded: the rule's methods are called with a fake element as `this`.
// The fake DOM has only what the script walks: ids, classes, parents, a tab list with anchors. What is tested is
// which outer tabs the script opens for a hash; that the admin's own tabs then show them needs a browser.
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');
const vm = require('vm');

const source = fs.readFileSync(path.join(__dirname, '..', '..', 'client', 'dist', 'js', 'seo-tabs.js'), 'utf8');

// --- a tiny DOM: el(tag, {id, classes, href}, children)
const byId = {};
function el(tag, opts, children) {
  opts = opts || {};
  const node = {
    tagName: tag.toUpperCase(),
    id: opts.id || '',
    classList: { contains: (c) => (opts.classes || []).includes(c) },
    attrs: opts.href ? { href: opts.href } : {},
    parentElement: null,
    children: children || [],
    getAttribute(name) { return Object.prototype.hasOwnProperty.call(this.attrs, name) ? this.attrs[name] : null; },
    // Only the selectors the script uses: 'ul, ol' and 'a', depth first, first match
    querySelector(sel) {
      const tags = sel.split(',').map((s) => s.trim().toUpperCase());
      const walk = (n) => {
        for (const c of n.children) {
          if (tags.includes(c.tagName)) return c;
          const found = walk(c);
          if (found) return found;
        }
        return null;
      };
      return walk(this);
    },
  };
  node.children.forEach((c) => { c.parentElement = node; });
  if (node.id) byId[node.id] = node;
  return node;
}

// The page edit form as the admin renders it: Root (a tab set) with Main and SEO, SEO holding the sub-tab set.
// Anchors as the admin rewrites them: the page URL plus the hash
const url = 'https://cms.example.org/admin/pages/edit/show/5';
function tabList(ids) {
  return el('ul', { classes: ['nav', 'nav-tabs'] }, ids.map((id) => el('li', {}, [el('a', { href: url + '#' + id })])));
}
const sections = el('div', { id: 'Root_SEO_Sections', classes: ['ss-tabset', 'seo-sections'] }, [
  tabList(['Root_SEO_Sections_Checks', 'Root_SEO_Sections_Search', 'Root_SEO_Sections_StructuredData']),
  el('div', { classes: ['tab-content'] }, [
    el('div', { id: 'Root_SEO_Sections_Checks', classes: ['tab-pane', 'ui-tabs-panel'] }),
    el('div', { id: 'Root_SEO_Sections_Search', classes: ['tab-pane', 'ui-tabs-panel'] }),
    el('div', { id: 'Root_SEO_Sections_StructuredData', classes: ['tab-pane', 'ui-tabs-panel'] }),
  ]),
]);
const root = el('div', { id: 'Root', classes: ['ss-tabset'] }, [
  tabList(['Root_Main', 'Root_SEO']),
  el('div', { classes: ['tab-content'] }, [
    el('div', { id: 'Root_Main', classes: ['tab-pane', 'ui-tabs-panel'] }, [el('div', { id: 'Form_EditForm_Title' })]),
    el('div', { id: 'Root_SEO', classes: ['tab-pane', 'ui-tabs-panel'] }, [sections]),
  ]),
]);
el('form', { id: 'Form_EditForm', classes: ['cms-edit-form'] }, [root]);

// --- stub jQuery: $(element) carries jQuery UI's tabs state per tab set
const state = new Map();
const rules = {};
function $(arg) {
  if (typeof arg === 'function') { readyCallbacks.push(arg); return undefined; }
  if (typeof arg === 'string') return { entwine(def) { rules[arg] = def; } };
  const s = state.get(arg) || { ready: false, active: 0, sets: [] };
  state.set(arg, s);
  return {
    data(key) { return key === 'uiTabs' && s.ready ? {} : undefined; },
    tabs(method, option, value) {
      assert.strictEqual(method, 'option');
      assert.strictEqual(option, 'active');
      if (arguments.length === 3) { s.active = value; s.sets.push(value); return this; }
      return s.active;
    },
  };
}
const readyCallbacks = [];
$.entwine = function (ns, fn) { fn($); };
const windowStub = { location: { hash: '' }, document: { getElementById: (id) => byId[id] || null } };
const context = { jQuery: $, window: windowStub, console };
vm.createContext(context);
vm.runInContext(source, context);

const rule = rules['.seo-sections'];
assert.ok(rule, 'the rule is defined on the class only');

function reset(rootReady, rootActive) {
  state.clear();
  $(root); state.get(root).ready = rootReady; state.get(root).active = rootActive;
  readyCallbacks.length = 0;
}
function subTabSet() {
  const self = [sections];
  Object.keys(rule).forEach((name) => { self[name] = rule[name].bind(self); });
  self._super = () => {};
  return self;
}

function test(name, fn) {
  fn();
  console.log('ok - ' + name);
}

test('the hash of a sub-tab opens the SEO tab around it', () => {
  reset(true, 0);
  assert.strictEqual(subTabSet().openAncestorTabs('#Root_SEO_Sections_StructuredData'), 1);
  assert.deepStrictEqual(state.get(root).sets, [1], 'Root switched to its second tab, SEO');
});

test('on match it waits for the admin, then opens it for the current hash', () => {
  reset(true, 0);
  windowStub.location.hash = '#Root_SEO_Sections_Search';
  subTabSet().onmatch();
  assert.deepStrictEqual(state.get(root).sets, [], 'nothing before the ready callbacks ran');
  readyCallbacks.forEach((cb) => cb());
  assert.deepStrictEqual(state.get(root).sets, [1]);
  windowStub.location.hash = '';
});

test('a tab already open is left alone', () => {
  reset(true, 1);
  assert.strictEqual(subTabSet().openAncestorTabs('#Root_SEO_Sections_StructuredData'), 0);
  assert.deepStrictEqual(state.get(root).sets, []);
});

test('a hash that is no sub-tab of this set changes nothing', () => {
  reset(true, 1);
  for (const hash of ['', '#', '#Root_Main', '#Root_SEO', '#Form_EditForm_Title', '#nothing-here']) {
    assert.strictEqual(subTabSet().openAncestorTabs(hash), 0, hash);
  }
  assert.deepStrictEqual(state.get(root).sets, []);
});

test('an outer tab set jQuery UI has not set up is left alone', () => {
  reset(false, 0);
  assert.strictEqual(subTabSet().openAncestorTabs('#Root_SEO_Sections_Checks'), 0);
});

console.log('all passed');
