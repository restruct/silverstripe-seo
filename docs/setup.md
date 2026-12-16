# Installation and theme integration

## Installation

```bash
composer require restruct/silverstripe-seo
vendor/bin/sake db:build --flush
```

Recommended alongside it: [restruct/silverstripe-namedlinkfield](https://github.com/restruct/silverstripe-namedlinkfield)
(^3.1). With it, the canonical target is **one field**: the editor chooses "a page of this site" or "a URL on
another site" and then picks the page or enters the URL. Without it, the module works the same, with two fields
instead: a **Canonical page** picker and a **Canonical URL** text field. Both store the same two columns, so
adding or removing that module changes the form, never the data (see [Canonical URLs](canonical-urls.md)).

```bash
composer require restruct/silverstripe-namedlinkfield:^3.1
```

The fields appear in the page editor on a tab of their own, **SEO**, right after the Main tab, in three
sub-tabs (a tab set named `Sections`, so the paths are `Root.SEO.Sections.Checks`, `.Search` and
`.StructuredData`; their HTML ids and anchors are prefixed with the SEO tab's, `#Root_SEO_Sections_Checks`,
and a URL with such a hash opens the SEO tab on that sub-tab):

- **Checks**: the SEO checks panel, first and open when the tab opens;
- **Search and sharing**: the search result preview, then the fields (meta title, meta description, search
  engine indexing, the canonical (one field or two, see Installation), sharing, and core's free-form custom meta tags last);
- **Structured data**: what search engines get from the page, for editors, and the JSON-LD for admins.

![The Search and sharing sub-tab: the search result preview with its title width and description length, above the meta title and meta description fields](images/search-preview.png)

A sub-tab with nothing in it is left out (an unsaved page has no checks and no structured data yet). Core's own
MetaDescription and ExtraMeta move there too, and core's **Metadata** toggle below the content goes when that leaves it empty. The
site-wide defaults are under **Settings > SEO**.

```yml
SilverStripe\CMS\Model\SiteTree:
  # Another tab (created after Main when it does not exist); meant to be a tab of its own. The sub-tabs are
  # made inside it: <seo_tab>.Sections.Checks, .Search, .StructuredData
  seo_tab: 'Root.SEO'
  # Keep core's Metadata toggle even when empty: for a page class that looks it up after parent::getCMSFields()
  seo_remove_empty_metadata_toggle: true
```

Set the site's allowed hosts and base URL in `.env`. The canonical URL and `og:url` are absolute, and in a web
request Silverstripe builds them from the Host header of the request, also when a base URL is set (`SS_BASE_URL`
is only the fallback when there is no request). `SS_ALLOWED_HOSTS` makes Silverstripe refuse a request with any
other host name, so no canonical can point at one. The site check run from sake or a queued job has no request,
and takes the host from `SS_BASE_URL`:

```bash
SS_BASE_URL="https://www.example.com"
SS_ALLOWED_HOSTS="www.example.com"
```

## Theme integration

Use `$MetaTags` in the `<head>` of your page template. Either let it output the title:

```ss
<head>
    $MetaTags
</head>
```

or keep your own `<title>` tag and feed it from `$SeoTitle`, which already contains the site name:

```ss
<head>
    $MetaTags(false)
    <title>$SeoTitle</title>
</head>
```

A template that builds its own title from `$MetaTitle` (as the default startup theme does:
`<% if $MetaTitle %>$MetaTitle<% else %>$Title<% end_if %> | $SiteConfig.Title`) keeps working, because the
column is called `MetaTitle`, but it bypasses the title suffix setting and the duplicate-site-name guard. Switch
to `$SeoTitle` to get those.

The response headers (`X-Robots-Tag`, `Link`) need nothing from the theme. A header your own controller code sets
(in `init()`, before or after `parent::init()`, or in an action, on the controller's response or on one the
action returns) is never overwritten, and one an action removes is not put back: project code decides.

A theme that already prints its own canonical or Open Graph tags should switch the module's output off, so they
do not appear twice:

```yml
SilverStripe\CMS\Model\SiteTree:
  # No <link rel="canonical"> and no Link header ($SeoCanonicalURL stays available)
  seo_output_canonical: false
  # No og:* tags (og:url included) and no twitter:card
  seo_output_open_graph: false
```

Values available in templates: `$SeoTitle`, `$SeoPageTitle` (without site name), `$SeoDescription`, `$SeoRobots`,
`$SeoCanonicalURL`, `$SeoOGDescription`, `$SeoImage`.
