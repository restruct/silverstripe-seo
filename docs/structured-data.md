# Structured data

Every page gets one `<script type="application/ld+json">` in the head (through `$MetaTags`), holding one
`@graph`. Nodes point at each other by `@id`, so the organisation is described once and every event or job
posting refers to it.

![The Structured data sub-tab of a page: what search engines get from it (Website, Organisation, Web page, Breadcrumb trail), each in one plain line, and "To make it more complete: Organisation: fill in the 'Logo' field under Settings > SEO", with a folded "For developers" section](images/structured-data.png)

What a page outputs:

| Node | `@id` | When |
|---|---|---|
| WebSite | `https://example.com/#website` | always (needs a site title) |
| Organization | `https://example.com/#organization` | when SiteConfig gives it a name |
| WebPage (or a subtype) | `<canonical URL>#webpage` | always |
| BreadcrumbList | `<canonical URL>#breadcrumb` | when the trail (home page in front) has two or more entries |
| the page's own node | `<page link>#<type>-<ID>` | when the page class is a source (below) |
| the shown record's node | `<record link>#<type>-<ID>` | when the controller declared a record with `setSeoSubject()` |
| included records | their own ids | for the relations and methods in `schema_includes`, at most `schema_includes_limit` (50) |
| ItemList | `<canonical URL>#itemlist` | for the relation or method in `schema_item_list` (at most `schema_item_list_limit`, 100), on the page itself |

The **`@id` rule**:
- site nodes are `<base URL>/#<name>`;
- nodes of a page view are `<canonical URL>#<name>`: the page's canonical, so an action URL (`/about/detail`)
  and a parameter kept by `seo_canonical_query_params` (`?page=2`) have a WebPage of their own, or the shown
  record's canonical when the page shows a record;
- records are `<record link>#<type in lowercase>-<ID>`; a record without a `Link()` is identified on the page's
  link with its class added (`/events#place-venue-12`), since a page can show records of several classes mapped
  to one type. Record links are taken without their query string, so ids are the same in draft and live.

The WebPage's `mainEntity` is chosen after incomplete nodes were left out (see below): the shown record, else
the page's own node, else the ItemList. On a page that shows a record, the record takes the page's place as the
content source: its node, its `schema_includes`, and it ends the breadcrumb; the page's own node and ItemList are
left out there. The ItemList holds the URLs of the records; full nodes per entry may become an option later.

No structured data is printed on an error page or an error status. Switch it off entirely with
`seo_output_structured_data: false`. When building it fails (a `provideSchemaData()` that throws), the error is
logged at warning level and the page is served without it; a value JSON cannot hold (NAN, INF) is left out with a
warning, the rest is printed.

**Who sees what.** Records reached through a relation, `schema_includes` or `schema_item_list` are output only
when an *anonymous* visitor may see them (`canView()`): the head is cached by proxies and static caches, so it
must never depend on who is logged in. This is checked for pages always, and for other classes when they define
`canView()` themselves (DataObject's own `canView()` admits administrators only, which would hide every plain
record); `schema_check_can_view: true` or `false` on a class decides explicitly.

**Cost.** The graph is built on every page view; nothing is cached yet. Included records are capped and the
relations their map reads are eager-loaded, but a listing with many records still costs queries; keep
`schema_includes` for pages that list a modest number of records.

## Records as sources

Apply the `SchemaSource` extension to any page type or DataObject and map its fields in YAML. There is no
table of its own: the record's fields are the data.

An event with a date and time in separate fields and several venues:

```yml
App\Model\Event:
  extensions:
    - Restruct\Silverstripe\SEO\Extensions\SchemaSource
  schema_type: EducationEvent
  schema_map:
    name: Title
    description: Content                         # HTML becomes plain text, one line per paragraph
    url: AbsoluteLink                            # a method, allowed below
    startDate: { date: StartDate, time: StartTime }
    endDate: { date: EndDate, time: EndTime }
    eventStatus: { literal: 'https://schema.org/EventScheduled' }
    eventAttendanceMode: { literal: 'https://schema.org/OfflineEventAttendanceMode' }
    image: Image                                 # a has_one Image becomes an ImageObject
    organizer: { ref: organization }
    location: Venues                             # many_many to a class that is a source itself
    offers:                                      # a nested map over a has_many
      '@type': Offer
      from: Tickets
      name: Title
      price: Price
      priceCurrency: { literal: EUR }
  # A map calls only fields, relations, getters and methods in `casting`; other methods are listed here
  schema_allowed_methods:
    - AbsoluteLink

App\Model\Venue:
  extensions:
    - Restruct\Silverstripe\SEO\Extensions\SchemaSource
  schema_type: Place
  schema_map:
    name: Title
    address:
      '@type': PostalAddress
      streetAddress: Street
      postalCode: PostalCode
      addressLocality: City
      addressCountry: Country
    geo:
      '@type': GeoCoordinates
      latitude: Latitude
      longitude: Longitude

# The holder page shows one event on /events/event/12 (with setSeoSubject()) and lists them all
App\Page\EventHolder:
  schema_webpage_type: CollectionPage
  schema_item_list: Events
```

A vacancy page whose hiring organisation is the site's Organization node:

```yml
App\Page\VacancyPage:
  extensions:
    - Restruct\Silverstripe\SEO\Extensions\SchemaSource
  schema_type: JobPosting
  schema_map:
    title: Title
    description: { html: Content }               # Google shows paragraphs and lists here
    datePosted: DatePosted                       # a Date field: 2027-01-05
    validThrough: ClosingDate                    # a Datetime field, with the site timezone's offset
    employmentType: EmploymentType
    hiringOrganization: { ref: organization }
    jobLocation:
      '@type': Place
      address:
        '@type': PostalAddress
        addressLocality: City
        addressCountry: { literal: NL }
```

A fully remote job has no `jobLocation`; map `applicantLocationRequirements` (a Country or State) and
`jobLocationType: { literal: TELECOMMUTE }` instead, which the registry accepts in its place.

The value of a map entry is one of:

- `FieldName`, `MethodName`, or a dotted path through relations (`Venue.City`), read as a template reads it
  (an overriding getter wins, `casting` applies); a has_many or many_many on the way gives a list, and a path
  through two lists (`Events.Venues.City`) one flat list. Only database fields, relations, `get<Name>()`
  getters, methods in `casting` and methods in `schema_allowed_methods` are read: anything else (`delete`, a
  typo) is not called and shows up as a warning;
- `{ literal: value }`: the value as written;
- `{ ref: organization }`: a reference to a site node (`organization`, `website`) or to a node of the page view
  (`webpage`, `breadcrumb`, `itemlist`); a full URL is used as it is;
- `{ date: DateField, time: TimeField }`: one ISO 8601 value with the offset of `seo_schema_timezone` on that
  date (so daylight saving time is right); without a time, just the date;
- `{ html: Field }`: the field's HTML reduced to `p`, `br`, `ul`, `ol`, `li`, `strong`, `em` and `h2` to `h4`,
  without attributes (for a JobPosting description);
- a nested map, with its own `@type` and optionally `from: Relation` to read from another record (a list gives
  a list of nodes, ordered by `sort` and capped by `limit`, see below), and `'@required'`: a list of properties it must have in the registry's notation
  (`streetAddress | addressLocality` for either), without which the nested node is left out;
- a YAML list of any of these: a list of values (`sameAs: [FacebookURL, LinkedInURL]`).

A nested map over a list takes `limit` (at most that many nodes) and `sort` (as `DataList::sort()` takes it, a
string or `{ Field: ASC }`). A course with many runs, the next fifty as CourseInstances:

```yml
App\Page\CoursePage:
  extensions:
    - Restruct\Silverstripe\SEO\Extensions\SchemaSource
  schema_type: Course
  schema_map:
    name: Title
    description: Summary
    provider: { ref: organization }
    hasCourseInstance:
      '@type': CourseInstance
      from: Runs
      sort: 'StartDate ASC'
      limit: 50
      courseMode: Mode
      startDate: { date: StartDate, time: StartTime }
      location:
        '@type': Place
        from: Venue
        name: Title
        address:
          '@type': PostalAddress
          streetAddress: Street
          addressLocality: City
      offers:
        '@type': Offer
        price: Cost
        priceCurrency: { literal: EUR }
```

The limit counts the nodes that are output: a run an anonymous visitor may not see, or one that maps to nothing,
does not use up a place. A sort the list cannot apply (an unknown column, a plain array from a method) is
ignored. `limit` and `sort` are not output as properties.

Values are converted for JSON: Date fields as `2027-01-05`; Datetime fields, which Silverstripe stores in PHP's
default timezone, as that moment in `seo_schema_timezone`; HTML as plain text,
images as an ImageObject (only public, published images, as for the sharing image), a related record that is a
source itself as its own node. Empty values are left out. In YAML a project can drop an inherited property by
setting it to `null`.

## Data from a method

For data that has no fields, such as course dates from an external API cached on a page, define
`provideSchemaData()` on the record. It returns one node or a list of nodes, and wins over a map:

```php
use Restruct\Silverstripe\SEO\Schema\SchemaContext;

public function provideSchemaData(SchemaContext $ctx): ?array
{
    $nodes = [];
    foreach ($this->getCachedCourses() as $course) {
        $nodes[] = [
            '@type' => 'Course',
            '@id' => $ctx->pageId('course-' . $course['code']),
            'name' => $course['name'],
            'description' => $course['summary'],
            'provider' => ['@id' => $ctx->siteId('organization')],
            'hasCourseInstance' => array_map(fn (array $run) => [
                '@type' => 'CourseInstance',
                'courseMode' => $run['mode'],
                'startDate' => $ctx->combineDateTime($run['date'], $run['time']),
            ], $course['runs']),
        ];
    }
    return $nodes ?: null;
}
```

The returned arrays are converted like map values (fields, images and lists inside are fine) and empty values
removed. `SchemaContext` also offers `recordId($record, $type)`, `formatDate($value)` and `imageObject($image)`.

To change a node without touching the map, implement `updateSchemaData(array &$node, SchemaContext $ctx)` in an
extension on the record class. To change the whole graph of a page, implement
`updateSeoSchemaGraph(SchemaGraph $graph, SchemaContext $ctx)` on the page.

## The organisation

The Organization node is mapped from SiteConfig with the same `schema_map`. The module ships a map using only
core fields and its own: `name` (the site title), `url` (the site root), and from Settings > SEO `logo`,
`sameAs`, `description`, `email`, `telephone` and `address`. The address is a nested PostalAddress that is only
output when it has a street or a place (`'@required': ['streetAddress | addressLocality']`): a postcode or a
country alone locates nothing. Point a property at a field your site already has, or extend the map:

```yml
SilverStripe\SiteConfig\SiteConfig:
  schema_type: EducationalOrganization
  schema_map:
    telephone: Phone
    email: Email
    sameAs: [SeoSchemaSameAs, FacebookURL, LinkedInURL]
    address:
      addressCountry: { literal: NL }
```

Config arrays merge, so a project's `address` map changes the entries it names and keeps the others (and the
`@required` guard); `address: null` drops the address.

Without a site title there is no Organization node, and the references to it are removed.

## Required properties and warnings

The `SchemaTypeRegistry` lists required and recommended properties per type, after Google's structured-data
documentation: Organization, LocalBusiness, WebSite, WebPage, BreadcrumbList, ItemList, Event (and its subtypes
such as EducationEvent), JobPosting, Course, CourseInstance, EducationalOccupationalProgram, Article (and
NewsArticle, BlogPosting), Place, PostalAddress, GeoCoordinates and ImageObject. Rich result types Google retired
(FAQ, HowTo, Course Info) are not offered.

A node that lacks a required property is **not output**, and references to it are removed; that can make
another node incomplete in turn (a JobPosting whose organisation was not output), which is then left out too.
Each skipped node is logged at debug level. A requirement can name alternatives: `jobLocation |
applicantLocationRequirements & jobLocationType` is met by a location, or by both properties of a remote job.

`$page->getSchemaWarnings()` lists, per finding, a `code`: `missing-required` (the node was left out),
`missing-recommended`, `method-not-allowed` (a map names something it may not call) and `type-not-registered`.
The page editor shows them on the **SEO > Structured data** sub-tab, written for editors:

- what search engines get from the page, one plain line per node ("Website: Google can show the site name above
  the search result.", "Job posting: ...");
- missing required information, as the registry words it (the node is not output);
- each missing recommended property that a CMS field fills, as an action naming the field and where it is
  ("Organisation: fill in the 'Telephone' field under Settings > SEO."; the parts of an address as one:
  "Organisation: fill in the address under Settings > SEO (Street and number, Postcode, ...)."). The field is found through the `schema_map` of the
  record the node came from: a database field or has_one of that record, also inside a nested map or a `date` or
  `html` entry; the WebPage's description is the page's meta description. A property no field fills (a constant,
  another record's data, a method, `provideSchemaData()`) is not shown to editors.

ADMIN members also get a closed **For developers** fold with every finding and the JSON the page would output
(in the site's locale); other CMS users do not get the JSON at all.

A type the registry does not know requires nothing, so its nodes are output, with a `type-not-registered`
warning. When you use a more specific type (a LocalBusiness subtype such as `Store`, say), register it with its
`parent` so the parent's requirements apply. Projects add types or properties:

```yml
Restruct\Silverstripe\SEO\Schema\SchemaTypeRegistry:
  types:
    Occupation:
      required: [name]
      recommended: [occupationalCategory, estimatedSalary]
    Event:
      recommended: [typicalAgeRange]
    Store:
      parent: LocalBusiness
```
