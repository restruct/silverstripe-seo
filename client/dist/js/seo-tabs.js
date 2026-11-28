// Opening a SEO sub-tab from the URL hash (restruct/silverstripe-seo).
//
// Plain JavaScript on the admin's own jQuery + entwine, without a build step: this file is the source and is
// served as-is, like seo-checks.js next to it.
//
// The admin opens the tab a URL hash names (#Root_SEO_Sections_StructuredData) by clicking that tab's anchor
// (openTabFromURL on .ss-tabset/.cms-tabset), and restores each tab set's active tab from sessionStorage, which
// it only writes on a save or a navigation. Neither opens the tab that HOLDS a nested tab set: after a reload
// with the hash of a sub-tab, the sub-tab set has that sub-tab active, but the page's outer tab set opens on
// Main, so the editor does not see it. This rule opens the outer tab(s) too, for the module's own sub-tab set
// only (.seo-sections, the class SeoSiteTreeExtension gives it), and only for a hash that names one of its
// sub-tabs.
// The rule selects by class only: the admin's entwine does not match attribute tests (see seo-checks.js).
(function ($) {
  // A tab set and a tab panel, as the admin's tabs markup and jQuery UI mark them
  function isTabSet(el) {
    return !!(el && el.classList && (el.classList.contains('ss-tabset') || el.classList.contains('cms-tabset')));
  }

  function isTabPanel(el) {
    return !!(el && el.classList && (el.classList.contains('tab-pane') || el.classList.contains('ui-tabs-panel')));
  }

  function closest(el, test) {
    while (el && !test(el)) {
      el = el.parentElement;
    }
    return el || null;
  }

  // The tabs to open, outermost first, for a hash that names a tab of this tab set: for every tab set around
  // it, the panel that holds it. Empty when the hash names no tab of this set.
  function ancestorTabs(tabSet, hash, doc) {
    var id = typeof hash === 'string' ? hash.replace(/^#/, '') : '';
    var panel = id ? doc.getElementById(id) : null;
    if (!panel || closest(panel.parentElement, isTabSet) !== tabSet) {
      return [];
    }
    var found = [];
    var pane = closest(tabSet.parentElement, isTabPanel);
    while (pane) {
      var outer = closest(pane.parentElement, isTabSet);
      if (!outer) {
        break;
      }
      found.unshift({ tabSet: outer, panelId: pane.id });
      pane = closest(outer.parentElement, isTabPanel);
    }
    return found;
  }

  // The position of the tab whose anchor points at the panel, in the tab set's tab list: the first list in the
  // tab set, as jQuery UI takes it. -1 when there is none.
  function tabIndex(tabSet, panelId) {
    var list = tabSet.querySelector('ul, ol');
    var items = list ? list.children : [];
    for (var i = 0; i < items.length; i++) {
      var anchor = items[i].querySelector('a');
      var href = anchor ? String(anchor.getAttribute('href') || '') : '';
      // The admin rewrites the anchors to the page URL plus the hash, so compare the hash part only
      if (href.slice(href.indexOf('#')) === '#' + panelId && href.indexOf('#') >= 0) {
        return i;
      }
    }
    return -1;
  }

  $.entwine('restruct.seo', function ($) {
    $('.seo-sections').entwine({
      onmatch: function () {
        this._super();
        var self = this;
        // After the admin's own hash handling, which clicks the sub-tab's anchor in a ready callback as well:
        // those run in the order they were added
        $(function () {
          self.openAncestorTabs(window.location.hash);
        });
      },
      onunmatch: function () {
        this._super();
      },
      // Open every tab around this sub-tab set when the hash names one of its sub-tabs. Returns how many tabs
      // it switched; a tab set jQuery UI has not set up yet, or a tab already open, is left alone.
      openAncestorTabs: function (hash) {
        var switched = 0;
        ancestorTabs(this[0], hash, window.document).forEach(function (target) {
          var $set = $(target.tabSet);
          var index = tabIndex(target.tabSet, target.panelId);
          if (index < 0 || !$set.data('uiTabs') || $set.tabs('option', 'active') === index) {
            return;
          }
          $set.tabs('option', 'active', index);
          switched++;
        });
        return switched;
      }
    });
  });
})(jQuery);
