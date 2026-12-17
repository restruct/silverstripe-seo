# Configuration

All settings live on `SilverStripe\CMS\Model\SiteTree` and can be set per page class:

```yml
SilverStripe\CMS\Model\SiteTree:
  # Between page title and site name
  seo_title_separator: ' - '
  # Set to false to leave the site name out of <title>
  seo_title_append_site_name: true
  # Derive a description from the content when none was typed, and its maximum length
  seo_description_fallback: true
  seo_description_fallback_length: 155
  # Query parameters that stay in the self-referencing canonical (all others are dropped)
  seo_canonical_query_params:
    - start
  # Parameters stripped from a shown record's own link (shell wildcards); this list is added to the defaults
  seo_tracking_query_params:
    - ref
  # Crop size of the sharing image; an empty array uses the original
  seo_og_image_size:
    width: 1200
    height: 630
  # twitter:card when there is an image (without one it is always "summary"); empty string leaves it out
  seo_twitter_card: summary_large_image
  # Print the canonical (tag and Link header) and the Open Graph and twitter:card tags; see Theme integration
  seo_output_canonical: true
  seo_output_open_graph: true
  # noindex, nofollow on every page (meta tag and header) when the environment is not live, for a test or
  # acceptance site that is reachable from outside; its sitemap is then empty as well
  seo_noindex_non_live: false
  # Print the structured data (JSON-LD); see Structured data
  seo_output_structured_data: true
  # Timezone of the dates and times in structured data; empty uses PHP's default timezone
  seo_schema_timezone: 'Europe/Amsterdam'

# og:type per page class
App\Model\ArticlePage:
  seo_og_type: article
```

Site-wide, in the CMS under Settings > SEO:

- **Title suffix**: replaces the site title after every page title (e.g. a shorter brand name).
- **Default sharing image**: used when a page has no sharing image of its own.
- **Logo** and **Profiles on other sites** (one URL per line): the Organization node's `logo` and `sameAs` in
  structured data.
- **Organisation contact details**: description, email address, telephone, and a postal address (street and
  number, postcode, place, province or region, country as a code such as `NL` or a name). The Organization
  node's `description`, `email`, `telephone` and `address` (see [The organisation](structured-data.md#the-organisation)). Other
  code that needs the organisation's details (a partner feed, a contact block) can read them from SiteConfig
  too: `SeoOrgDescription`, `SeoOrgEmail`, `SeoOrgTelephone`, `SeoOrgStreet`, `SeoOrgPostalCode`,
  `SeoOrgLocality`, `SeoOrgRegion`, `SeoOrgCountry`.

## Open Graph and the sharing image

A page outputs `og:title`, `og:description`, `og:image` (cropped to `seo_og_image_size`, 1200 x 630 by
default), `og:url`, `og:type` (`website` unless `seo_og_type` says otherwise), `og:site_name` and
`twitter:card`. The sharing description is the page's own (**Sharing description**, the
`SEOFBdescription` column), else the meta description, else the fallback derived from the content.

The sharing image of a page is, in this order: the page's own (**Sharing image**), the first usable image of
`seo_image_fallback`, what the `updateSeoImageFallback` hook makes of that, and the site default.
`seo_image_fallback` (empty by default) lists relations or methods of the page type, tried in order: a has_one
image, a has_many or many_many of images (its first usable image), or a method returning an image or a list:

```yml
App\Page\CoursePage:
  seo_image_fallback:
    - HeaderImage
    - Gallery
```

A name the page does not have, a value that is not an image (a File relation), an empty relation and an image
that is not public are passed over. The hook receives the image the config found (or null) and may replace it,
so a hook-based fallback keeps winning. A record shown on a sub-action does not use the page's relations.

A sharing image is fetched anonymously by the sites a page is shared on, so only a public image is used: one
that is published, in the public asset store and viewable by anyone. A draft-only image, or one restricted to
logged-in members, is skipped and the next one in the chain is used.

## Hiding or locking fields per page class

A page type whose title or robots are decided by code (a course page that generates its title, say) can leave
the module's fields out of its edit form, or show them read-only:

```yml
App\Page\CoursePage:
  # Not in the form at all; a stored value stays and is still read
  seo_hidden_fields:
    - MetaTitle
  # Shown, but not editable
  seo_readonly_fields:
    - MetaRobotsNoIndex
```

The names are the field names: `MetaTitle`, `MetaDescription` (core's, on the same tab), `MetaRobotsNoIndex`,
`MetaRobotsNoFollow`, `MetaRobotsNoSnippet`, `MetaRobotsNoCache`, `CanonicalPage` (or `CanonicalPageID`),
`CanonicalURL`, `SEOFBdescription` and `OGImage`. Other names are ignored. Both are lists, so a subclass adds to its parent's; a field in both is hidden.
With the one canonical field (restruct/silverstripe-namedlinkfield installed), `CanonicalPage` and
`CanonicalURL` apply to its page picker and its URL input: hiding one leaves a field that offers only the other
(without a type choice), hiding both removes the field; a read-only one is shown but kept as stored, also when
the editor saves the other type.
What the page outputs is not changed by this: a page that generates its title does so with a getter (see
[Titles, robots and descriptions from code](#titles-robots-and-descriptions-from-code)).

## Titles, robots and descriptions from code

The values are read the way a template reads them, so a page class that decides them in code is respected
everywhere the module uses them: the head, the `X-Robots-Tag` header, the sitemap, the search result preview and
the checks (the noindex check and which checks run, the title checks, and the duplicate checks on both sides).

```php
class CoursePage extends Page
{
    # The title is generated; whatever is in the MetaTitle column is ignored
    public function getMetaTitle(): string
    {
        return $this->Title . ' (' . $this->CourseCode . ')';
    }

    # Archived courses are never indexed, whatever the checkbox says
    public function getMetaRobotsNoIndex(): bool
    {
        return (bool) $this->Archived || (bool) $this->getField('MetaRobotsNoIndex');
    }

    # The description when the editor typed none, before the module derives one from the content
    public function MetaDescriptionFallback(): string
    {
        return sprintf('%s: dates, prices and locations.', $this->Title);
    }
}
```

- A `get<Field>()` override wins over the column for `MetaTitle` and the robots flags (`MetaRobotsNoIndex`,
  `MetaRobotsNoFollow`, `MetaRobotsNoSnippet`, `MetaRobotsNoCache`).
- `MetaDescriptionFallback()` is a convention of this module: when the page has it and it returns text, that is
  the fallback description; when it returns an empty string, the module derives one from the content as usual.
  The `updateSeoDescriptionFallback` hook runs after either, and `seo_description_fallback: false` switches both
  off. A typed meta description always wins.
- The duplicate-title check loads every page of a class with a `getMetaTitle()` override to compare its title,
  since that title exists only in PHP. It does so once per check run of a page, and once per run of
  `tasks:seo-check-site` or per step of `SeoSiteCheckJob` (all pages of that run share the computed titles), so
  a getter that reads a relation costs its queries once per run, not once per page checked.
- Hide or lock the field the getter makes meaningless with `seo_hidden_fields` / `seo_readonly_fields` (above);
  the search result preview then shows the title from PHP rather than from the form.
