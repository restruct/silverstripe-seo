// SEO checks panel and search result preview in the page edit form (restruct/silverstripe-seo).
//
// Plain JavaScript on the admin's own jQuery + entwine, without a build step: this file is the source and is
// served as-is, which is why it lives in client/dist and there is no client/src.
//
// The edit form is rendered by the server and swapped in by the admin's PJAX navigation, so every behaviour is
// an entwine rule on markup inside the form: rules match whenever a form arrives, without observers.
// Rules select by class only: the admin's entwine does not match a valueless attribute test such as
// '.seo-checks[data-seo-checks]', and then the rule's methods simply do not exist on the element (no error).
// tests/Checks/EntwineSelectorsTest.php fails on any attribute test in an entwine selector.
// - The panel (.seo-checks) re-checks when the server says its stored result is missing or stale, after every
//   form submit (a save that only changed blocks does not mark the page stale), and on the Re-check button.
//   The endpoint answers with the panel's fresh markup, which replaces the old element.
//   The automatic re-check runs at most once per page per load of the edit form: only the form's own panel asks
//   for it (data-seo-auto-recheck="1"), never the endpoint's answer, and a flag on the form element stops it
//   even if the server kept asking. A page whose render fails stays stale, and without this the answer
//   re-checked itself in a loop; the failure now stays shown with the Re-check button.
//   Open folds (data-seo-fold) and the scroll position of the content area are carried over to the new panel.
// - The icon controls of a finding (.seo-checks__tip) get the admin's Bootstrap tooltip; "About this check"
//   (.seo-checks__about) opens the check's explanation in a Bootstrap modal, rendered by the CMS endpoint, for
//   the module's checks and a project's alike; a project's docsUrl() is a link inside it.
//   Both are the admin's own Bootstrap 5 (tooltip.js is loaded by the admin, modal.js by this module's config),
//   used through their jQuery bridge. Without them the button keeps its native title and the link opens the
//   published spec in a new tab (a module check; a project's check has a button and no published spec).
// - The preview (.seo-snippet) follows the Title, Meta title and Meta description fields on every keystroke,
//   with the thresholds and width table the server put in data-seo-config.
// - The AI suggestions (.seo-suggest, only with the optional restruct/silverstripe-ai) ask the CMS endpoint for
//   meta titles and descriptions and show them as options; a click fills the field, unsaved until the page is.
(function ($) {
  $.entwine('restruct.seo', function ($) {
    // How long to wait before re-checking, so a stale panel and the submit event of the same save collapse
    // into one request
    var RECHECK_DELAY = 150;

    // The admin's Bootstrap plugins. jQuery UI (also in the admin) has a $.fn.tooltip of its own; Bootstrap's
    // jQuery bridge is the one with a Constructor
    function hasBootstrapTooltip() {
      return !!($.fn.tooltip && $.fn.tooltip.Constructor);
    }

    function hasBootstrapModal() {
      return !!($.fn.modal && $.fn.modal.Constructor);
    }

    // Numbers the dialogs' title ids, for aria-labelledby
    var docCount = 0;

    // A new element with classes. Built with createElement rather than a $('<tag ...>') string: the static
    // selector test (tests/Checks/EntwineSelectorsTest.php) reads every $('...') up to a .entwine( call
    function el(tag, className) {
      return $(document.createElement(tag)).addClass(className || '');
    }

    $('.cms-edit-form .seo-checks').entwine({
      onmatch: function () {
        this._super();
        if (String(this.attr('data-seo-auto-recheck')) !== '1') {
          return;
        }
        // Once per page per form: the form element is new on every load of the page (and after a save), the
        // panel is new after every re-check
        var form = this.closest('form');
        var key = 'seoAutoRechecked-' + String(form.length ? form.find(':input[name=ID]').val() : '');
        if (form.length && form.data(key)) {
          return;
        }
        if (form.length) {
          form.data(key, true);
        }
        this.scheduleRecheck();
      },

      onunmatch: function () {
        var timer = this.data('seoTimer');
        if (timer) {
          window.clearTimeout(timer);
        }
        this._super();
      },

      scheduleRecheck: function () {
        var self = this;
        var timer = this.data('seoTimer');
        if (timer) {
          window.clearTimeout(timer);
        }
        this.data('seoTimer', window.setTimeout(function () {
          self.data('seoTimer', null);
          self.send(self.attr('data-recheck-url'), {});
        }, RECHECK_DELAY));
      },

      // What the editor had open and where the content area was scrolled to, before the panel is replaced:
      // the keys (data-seo-fold) of the open folds, and the scroll position of the CMS content area
      uiState: function () {
        var folds = [];
        this.find('details').each(function () {
          var key = this.getAttribute('data-seo-fold');
          if (this.open && key) {
            folds.push(key);
          }
        });
        var scroller = this.closest('.panel--scrollable, .cms-content-fields');
        return {
          folds: folds,
          scroller: scroller.length ? scroller : null,
          top: scroller.length ? scroller.scrollTop() : 0
        };
      },

      // The same folds open in the fresh panel, and the content area back where it was
      restoreUiState: function (fresh, state) {
        if (!state) {
          return;
        }
        fresh.find('details').each(function () {
          var key = this.getAttribute('data-seo-fold');
          if (key && state.folds.indexOf(key) !== -1) {
            this.open = true;
          }
        });
        if (state.scroller) {
          state.scroller.scrollTop(state.top);
        }
      },

      // A message the server translated and put in a data-msg-* attribute, with {name} placeholders filled in
      message: function (attribute, fallback, params) {
        var text = this.attr(attribute) || fallback;
        $.each(params || {}, function (key, value) {
          text = text.split('{' + key + '}').join(String(value));
        });
        return text;
      },

      // Shown next to the Re-check button, and logged with what went wrong, so a check never fails silently
      showFailure: function (text, detail) {
        this.removeClass('seo-checks--busy');
        this.find('.seo-checks__status').text(text);
        if (window.console && window.console.error) {
          window.console.error('[seo-checks] ' + text, detail);
        }
      },

      // The "About this check" dialog: opened at once with a loading line, filled with the spec the endpoint
      // rendered (escaped there, with only the renderer's own tags), removed again when closed. When the spec
      // cannot be loaded, the dialog says so and links to the published spec instead
      showDoc: function (url, fallbackHref, title) {
        var self = this;
        var titleId = 'seo-checks-doc-title-' + (++docCount);
        var heading = el('h5', 'modal-title').attr('id', titleId).text(title || '');
        // The admin's own close control (its CloseButton component and jQuery UI dialogs): the admin switches
        // off the Bootstrap .btn-close icon in a .modal-header and shows the font icon in the span instead
        var close = el('button', 'btn btn-close btn--icon-xl btn--no-text modal__close-button').attr({type: 'button', 'data-bs-dismiss': 'modal', 'aria-label': this.message('data-msg-close', 'Close'), title: this.message('data-msg-close', 'Close')}).append(el('span', 'btn__icon font-icon-cancel').attr({'aria-hidden': 'true'}));
        var body = el('div', 'modal-body').append(
          el('p').text(this.message('data-msg-loading', 'Loading...'))
        );
        var modal = el('div', 'modal fade seo-checks-doc')
          .attr({tabindex: '-1', 'aria-hidden': 'true', 'aria-labelledby': titleId})
          .append(el('div', 'modal-dialog modal-lg modal-dialog-scrollable').append(
            el('div', 'modal-content').append(
              el('div', 'modal-header').append(heading, close),
              body
            )
          ));
        modal.on('hidden.bs.modal', function () {
          modal.modal('dispose');
          modal.remove();
        });
        modal.appendTo(document.body).modal('show');

        $.ajax({
          url: url,
          type: 'GET',
          dataType: 'json'
        }).done(function (response) {
          if (response && typeof response.html === 'string') {
            if (response.title) {
              // Escaped by the endpoint (text only, no tags): set as markup, or an & would show as &amp;
              heading.html(response.title);
            }
            body.html(response.html);
          } else {
            failed(200, response);
          }
        }).fail(function (xhr) {
          failed(xhr.status, xhr.responseText);
        });

        function failed(status, detail) {
          var text = self.message('data-msg-doc-failed', 'Could not load the explanation.');
          body.empty().append(el('p').text(text));
          if (fallbackHref) {
            body.append(el('p').append(
              el('a').attr({href: fallbackHref, target: '_blank', rel: 'noopener noreferrer'})
                .text(self.message('data-msg-doc-link', 'Open the documentation'))
            ));
          }
          if (window.console && window.console.error) {
            window.console.error('[seo-checks] ' + text, {url: url, status: status, detail: detail});
          }
        }
      },

      // POST to the endpoint with the page ID and CSRF token of the edit form this panel sits in
      send: function (url, extra) {
        var self = this;
        var form = this.closest('form');
        var data = $.extend({
          ID: form.find(':input[name=ID]').val(),
          SecurityID: form.find(':input[name=SecurityID]').val()
        }, extra);
        if (!url || !data.ID || !data.SecurityID) {
          this.showFailure(this.message('data-msg-not-started', 'Could not start the check.'), {
            url: url,
            ID: data.ID,
            hasSecurityID: !!data.SecurityID,
            inForm: form.length > 0
          });
          return;
        }
        this.addClass('seo-checks--busy');
        this.find('.seo-checks__status').text(this.message('data-msg-checking', 'Checking...'));
        $.ajax({
          url: url,
          type: 'POST',
          data: data,
          dataType: 'json'
        }).done(function (response) {
          if (response && typeof response.panel === 'string') {
            // The server rendered and escaped this markup; it replaces the panel, and the new element matches
            // this rule again (with data-seo-auto-recheck="0", so it does not re-check)
            // The folds the editor opened stay open, and the content area does not jump
            var state = self.uiState();
            var fresh = $($.parseHTML($.trim(response.panel)));
            self.replaceWith(fresh);
            // Called on the new panel: once replaced, the old one is out of the edit form, and entwine calls a
            // rule's method only on an element that matches the rule's selector, so on the old one it did nothing
            fresh.restoreUiState(fresh, state);
          } else {
            self.showFailure(self.message('data-msg-failed', 'Check failed (HTTP {status}).', {status: 200}), response);
          }
        }).fail(function (xhr) {
          // The endpoint answers refusals as AdminController::jsonError() JSON, {errors: [{value: message}]}
          // (an expired security token, say)
          var reason = '';
          try {
            var body = JSON.parse(xhr.responseText) || {};
            reason = body.errors && body.errors[0] && body.errors[0].value ? String(body.errors[0].value) : '';
          } catch (err) {
            reason = '';
          }
          var text = self.message('data-msg-failed', 'Check failed (HTTP {status}).', {status: xhr.status});
          self.showFailure(reason ? text + ' ' + reason : text, {status: xhr.status, body: xhr.responseText});
        });
      }
    });

    $('.cms-edit-form .seo-checks .seo-checks__recheck').entwine({
      onclick: function (e) {
        e.preventDefault();
        this.closest('.seo-checks').scheduleRecheck();
      }
    });

    $('.cms-edit-form .seo-checks .seo-checks__ignore').entwine({
      onclick: function (e) {
        e.preventDefault();
        var panel = this.closest('.seo-checks');
        panel.send(panel.attr('data-ignore-url'), {
          Check: this.attr('data-check'),
          Ignore: this.attr('data-ignore')
        });
      }
    });

    // The admin initialises its tooltips once, on page load; the panel arrives later (and again after every
    // re-check), so each control starts its own and disposes of it when it leaves, or its tip would stay behind
    $('.cms-edit-form .seo-checks .seo-checks__tip').entwine({
      onmatch: function () {
        this._super();
        if (hasBootstrapTooltip()) {
          this.tooltip();
        }
      },

      onunmatch: function () {
        if (hasBootstrapTooltip() && $.fn.tooltip.Constructor.getInstance(this[0])) {
          this.tooltip('dispose');
        }
        this._super();
      }
    });

    // Every registered check in a dialog; without a Bootstrap modal the link of a module check opens the published
    // spec in a new tab as it would without this script (a project's check has a button, which then does nothing)
    $('.cms-edit-form .seo-checks .seo-checks__about').entwine({
      onclick: function (e) {
        var url = this.attr('data-doc-url');
        if (!url || !hasBootstrapModal()) {
          return;
        }
        e.preventDefault();
        if (hasBootstrapTooltip() && $.fn.tooltip.Constructor.getInstance(this[0])) {
          this.tooltip('hide');
        }
        var item = this.closest('.seo-checks__item');
        this.closest('.seo-checks').showDoc(url, this.attr('href'), $.trim(item.find('.seo-checks__title').text()));
      }
    });

    // After every save, publish or other submit of the edit form: the form element has been replaced by the
    // response by the time this fires
    $('.cms-edit-form').entwine({
      onaftersubmitform: function (e, data) {
        this._super(e, data);
        this.find('.seo-checks').scheduleRecheck();
      },

      // The preview follows the title and description fields; listened for on the form, as a rule on the
      // inputs would need an attribute selector (name=...), which entwine does not match reliably
      oninput: function (e) {
        this._super(e);
        var name = e && e.target ? e.target.name : '';
        if (name === 'MetaTitle' || name === 'Title' || name === 'MetaDescription') {
          this.find('.seo-snippet').updatePreview();
        }
      }
    });

    // --- Search result preview -------------------------------------------------------------------------------

    $('.cms-edit-form .seo-snippet').entwine({
      onmatch: function () {
        this._super();
        this.updatePreview();
      },

      getSeoConfig: function () {
        try {
          return JSON.parse(this.attr('data-seo-config'));
        } catch (err) {
          return null;
        }
      },

      updatePreview: function () {
        var config = this.getSeoConfig();
        var form = this.closest('form');
        if (!config || !form.length) {
          return;
        }
        var metaTitle = $.trim(form.find(':input[name=MetaTitle]').val() || '');
        var pageTitle = $.trim(form.find(':input[name=Title]').val() || '');
        // A title the page generates in code (a getter, or a locked MetaTitle field) comes from PHP: the inputs
        // would show what the page does not output
        var ownTitle = config.title.pageTitle ? config.title.pageTitle : (metaTitle || pageTitle);
        var title = buildTitle(ownTitle, config.title);
        var typed = $.trim(form.find(':input[name=MetaDescription]').val() || '');
        var description = typed || config.description.fallback || '';

        var pixels = Math.round(titleWidth(title, config.title));
        this.find('[data-seo-preview=title]').text(title);
        this.find('[data-seo-preview=description]').text(truncate(description, config.description.max));
        this.find('[data-seo-value=pixels]').text(pixels);
        this.find('[data-seo-value=length]').text(description.length);
        this.find('[data-seo-meter=title]').toggleClass('seo-snippet__meter--over', pixels > config.title.maxPixels);
        this.find('[data-seo-meter=description]').toggleClass(
          'seo-snippet__meter--over',
          description.length > 0 && (description.length < config.description.min || description.length > config.description.max)
        );
      }
    });

    // --- AI suggestions for the meta title and description ------------------------------------------------------

    // The button under the meta description (SeoMetaSuggestField, only with the optional AI module). The endpoint
    // answers {titles: [...], descriptions: [...]} (plus a message when there are none) or {error, message}; a
    // refusal by the shared guards is AdminController's {errors: [{value}]}. Suggestions are set as text, never
    // as markup: they are the model's output
    $('.cms-edit-form .seo-suggest').entwine({
      // A message the server translated and put in a data-msg-* attribute, with {name} placeholders filled in
      suggestMessage: function (attribute, fallback, params) {
        var text = this.attr(attribute) || fallback;
        $.each(params || {}, function (key, value) {
          text = text.split('{' + key + '}').join(String(value));
        });
        return text;
      },

      // The fields the suggestions may fill, as the server decided ('title', 'description')
      suggestTargets: function () {
        return String(this.attr('data-seo-targets') || '').split(' ');
      },

      requestSuggestions: function () {
        var self = this;
        var form = this.closest('form');
        var url = this.attr('data-suggest-url');
        var data = {
          ID: form.find(':input[name=ID]').val(),
          SecurityID: form.find(':input[name=SecurityID]').val()
        };
        if (!url || !data.ID || !data.SecurityID || this.hasClass('seo-suggest--busy')) {
          return;
        }
        this.addClass('seo-suggest--busy');
        // The button itself says it is working (busy label, aria-busy) and stays disabled until the answer is in;
        // its own label is kept in data-label so suggestDone() can put it back
        var button = this.find('.seo-suggest__button');
        if (!button.attr('data-label')) {
          button.attr('data-label', button.text());
        }
        button.prop('disabled', true).attr('aria-busy', 'true')
          .text(this.suggestMessage('data-msg-busy', button.attr('data-label')));
        this.find('.seo-suggest__results').empty();
        this.find('.seo-suggest__status').text(this.suggestMessage('data-msg-loading', 'Loading...'));
        $.ajax({
          url: url,
          type: 'POST',
          data: data,
          dataType: 'json'
        }).done(function (response) {
          self.suggestDone();
          if (response && (Array.isArray(response.titles) || Array.isArray(response.descriptions))) {
            self.showSuggestions(response);
          } else {
            self.showSuggestError(self.suggestMessage('data-msg-failed', 'No suggestions (HTTP {status}).', {status: 200}), response);
          }
        }).fail(function (xhr) {
          self.suggestDone();
          var reason = '';
          try {
            var body = JSON.parse(xhr.responseText) || {};
            reason = body.message ? String(body.message)
              : (body.errors && body.errors[0] && body.errors[0].value ? String(body.errors[0].value) : '');
          } catch (err) {
            reason = '';
          }
          self.showSuggestError(
            reason || self.suggestMessage('data-msg-failed', 'No suggestions (HTTP {status}).', {status: xhr.status}),
            {status: xhr.status, body: xhr.responseText}
          );
        });
      },

      suggestDone: function () {
        this.removeClass('seo-suggest--busy');
        var button = this.find('.seo-suggest__button');
        button.prop('disabled', false).removeAttr('aria-busy');
        if (button.attr('data-label')) {
          button.text(button.attr('data-label'));
        }
        this.find('.seo-suggest__status').text('');
      },

      // Shown inline, and logged, so a failed request never fails silently
      showSuggestError: function (text, detail) {
        this.find('.seo-suggest__results').empty().append(el('p', 'seo-suggest__error').text(text));
        if (window.console && window.console.error) {
          window.console.error('[seo-suggest] ' + text, detail);
        }
      },

      // One group per field, each suggestion a button that fills that field
      showSuggestions: function (response) {
        var results = this.find('.seo-suggest__results').empty();
        var targets = this.suggestTargets();
        var groups = [
          {target: 'title', field: 'MetaTitle', items: response.titles, label: this.suggestMessage('data-msg-titles', 'Meta title')},
          {target: 'description', field: 'MetaDescription', items: response.descriptions, label: this.suggestMessage('data-msg-descriptions', 'Meta description')}
        ];
        var shown = 0;
        groups.forEach(function (group) {
          if (targets.indexOf(group.target) === -1 || !Array.isArray(group.items) || !group.items.length) {
            return;
          }
          var list = el('ul', 'seo-suggest__list');
          group.items.forEach(function (text) {
            list.append(el('li').append(
              el('button', 'btn btn-link seo-suggest__option')
                .attr({type: 'button', 'data-field': group.field})
                .text(String(text))
            ));
            shown++;
          });
          results.append(el('p', 'seo-suggest__label').text(group.label), list);
        });
        if (!shown) {
          this.showSuggestError(response.message || this.suggestMessage('data-msg-failed', 'No suggestions (HTTP {status}).', {status: 200}), response);
          return;
        }
        results.prepend(el('p', 'seo-suggest__hint').text(this.suggestMessage('data-msg-pick', '')));
      },

      // The field gets the text as if typed: an input event updates the search result preview (the form's
      // oninput rule below), a change event lets the admin's change tracker mark the form unsaved
      fillField: function (name, text) {
        var input = this.closest('form').find(':input[name=' + name + ']');
        if (!input.length || input.prop('readonly') || input.prop('disabled')) {
          return false;
        }
        input.val(text).trigger('input').trigger('change');
        return true;
      }
    });

    $('.cms-edit-form .seo-suggest .seo-suggest__button').entwine({
      onclick: function (e) {
        e.preventDefault();
        this.closest('.seo-suggest').requestSuggestions();
      }
    });

    $('.cms-edit-form .seo-suggest .seo-suggest__option').entwine({
      onclick: function (e) {
        e.preventDefault();
        var holder = this.closest('.seo-suggest');
        if (holder.fillField(this.attr('data-field'), this.text())) {
          this.closest('.seo-suggest__list').find('.seo-suggest__option').removeClass('seo-suggest__option--picked');
          this.addClass('seo-suggest__option--picked');
          holder.find('.seo-suggest__status').text(holder.suggestMessage('data-msg-filled', ''));
        }
      }
    });

    // The page title plus the site name, as the server builds it (SeoSiteTreeExtension::SeoTitle): no suffix
    // when the title already is, or ends with, the site name after a separator
    function buildTitle(title, config) {
      var suffix = config.suffix || '';
      if (!config.appendSiteName || !suffix) {
        return title;
      }
      if (!title) {
        return suffix;
      }
      if (endsWithSiteName(title, suffix)) {
        return title;
      }
      return title + config.separator + suffix;
    }

    function endsWithSiteName(title, suffix) {
      var t = title.toLowerCase();
      var s = suffix.toLowerCase();
      if (t === s) {
        return true;
      }
      if (t.length <= s.length || t.slice(-s.length) !== s) {
        return false;
      }
      // A separator is anything that is neither a letter, a digit nor a space, with optional spaces around it
      var before = $.trim(t.slice(0, -s.length));
      var last = before.slice(-1);
      return last !== '' && !/[\s0-9A-Za-zÀ-ɏ]/.test(last);
    }

    // Same table and arithmetic as TitleWidth::pixels(): accented letters measured as their base letter
    function titleWidth(text, config) {
      var plain = text.normalize ? text.normalize('NFD').replace(/[̀-ͯ]/g, '') : text;
      var units = 0;
      for (var i = 0; i < plain.length; i++) {
        var w = config.widths[plain.charAt(i)];
        units += typeof w === 'number' ? w : config.defaultWidth;
      }
      return units * config.fontSize / 1000;
    }

    function truncate(text, max) {
      return text.length > max ? $.trim(text.slice(0, max)) + '...' : text;
    }
  });
}(jQuery));
