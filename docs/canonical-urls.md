# Canonical URLs

- A page's canonical is its own URL, without query string except the parameters in
  `seo_canonical_query_params`.
- An editor can point it elsewhere in two ways, on the SEO tab. **Canonical page** (has_one `CanonicalPage`,
  picked in the page tree, each page shown with its path) is a page of this site: the canonical is that page's absolute link as published,
  read when the page renders, so it follows a rename or a move. It takes precedence over **Canonical URL**, the
  free-text field, which stays for an original on another site. A picked page that is not published (any more)
  or no longer exists is passed over: the page falls back to the canonical it has without it (the canonical URL
  or its own URL), and the canonical check reports the pick. Picking the page itself is the same as no pick. A
  virtual page copies the pick from its source, like the other fields. `updateSeoCanonicalURL` still runs last.
- With [restruct/silverstripe-namedlinkfield](https://github.com/restruct/silverstripe-namedlinkfield) ^3.1
  installed, the two are **one field** (`CanonicalLinkFormField`, named `Canonical`): "a page of this site" (the
  page picker, saved as `CanonicalPageID`) or "a URL on another site" (saved as `CanonicalURL`). Saving one type
  empties the other, so only one is stored from then on; what is stored, and its precedence, is the same as with
  the two fields. The page picker offers **no page anchor**: a canonical names a document, and search engines
  ignore a `#fragment` in it. A URL on another site is kept as entered, query string included, since that may be
  what identifies the original there.
- An action URL is its own canonical: everything after the page's path is kept (`/blog/archive/2024/05/12` for
  a url_handler `archive/$Year!/$Month/$Day`), with the action segment lowercased. On the homepage the `home`
  segment is kept (`/home/archive/...`), since that is where the action lives.
- Error pages, error responses (status 400 or higher) and redirects (including redirector pages) get no
  canonical, no `og:url` and no `Link` header; redirects also get no `X-Robots-Tag`.
- The site root is written with its slash (`https://example.com/`), also for an override of `/`. Core's
  `Director::absoluteURL()` leaves it without one when `add_trailing_slash` is off; both are the same URL.
- A project that overrides `MetaComponents()` (or implements `updateMetaComponents`) and sets
  `$tags['canonical']` after calling the parent replaces the module's canonical tag, and the canonical check
  then judges the project's value, not the module's. The check compares the canonical with the page's own URL
  ignoring the case of the host and a trailing slash, but not the scheme: an `http://` canonical on an https
  site fails.
