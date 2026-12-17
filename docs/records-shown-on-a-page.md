# Records shown on a page

A holder page that shows a record on a sub-action declares that record, before rendering, as the SEO subject:

```php
public function item(HTTPRequest $request)
{
    $course = Course::get()->byID((int) $request->param('ID'));
    if (!$course) {
        return $this->httpError(404);
    }
    $this->setSeoSubject($course);
    return ['Course' => $course];
}
```

Title, description, canonical, Open Graph and robots then describe the record. A controller can also define its
own `getSeoSubject(): ?DataObject` instead of calling the setter.

The [structured data](structured-data.md) follows the same switch:

- **Without `setSeoSubject()`** the sub-action (`/courses/item/12`) still gets a WebPage of its own URL, but it
  describes the holder page: the holder's title and description, the holder's own node or ItemList as its
  `mainEntity`, and a breadcrumb that ends at the holder.
- **With `setSeoSubject($record)`** the WebPage describes the record's URL with the record's title, the
  record's node is its `mainEntity` (when the record's class is a [source](structured-data.md#records-as-sources) and its node is
  complete), and the breadcrumb ends at the record. The holder's own node and ItemList are left out there.

A project that already prints its own JSON-LD for the record (a JobPosting in the template, say) can keep it:
it is a separate `<script>` next to the module's graph, and nothing in the module reads or removes it. To get
one linked graph instead (the record's node pointing at the site's Organization by `@id`, and the WebPage
pointing at the record), move it to the module: map the record in YAML (`schema_map`) or give it a
`provideSchemaData()` method, and remove the template's own script, so the record is not described twice.

A canonical the project sets itself is left alone. A `MetaComponents()` override on the page class that
replaces `$tags['canonical']` after calling the parent wins over the module's tag, and a `Link` header the
controller sets (in `init()` or in the action) is never overwritten or put back. Either one changes only that
output: the module's own `Link` header, `og:url` and the structured-data `@id`s still use the module's canonical.
To change the canonical everywhere at once, use the `updateSeoCanonicalURL` hook (see
[Extension hooks](extension-hooks.md)).

The record is read by duck-typing, so most DataObjects need no changes: `MetaTitle` or `Title`; `MetaDescription`
or the first paragraph of `Content`; `SEOFBdescription` for sharing; `AbsoluteLink()` or `Link()` for the
canonical, with tracking parameters (`utm_*`, `gclid`, `fbclid`, ...) removed; an `OGImage` has_one or a
`getSeoImage()` method; and the `MetaRobots*` boolean fields or getters if it has them (otherwise the page's
robots apply). Values are read as a template reads them, so a getter override (`getMetaTitle()`,
`getMetaRobotsNoIndex()`) wins over the column, and a getter without a column counts as a setting of its own.
For full control, implement `Restruct\Silverstripe\SEO\Model\SeoSubject`.

A record without a sharing image of its own does not take the image of the page that lists it (that one
illustrates the listing): it goes to the `updateSeoImageFallback` hook and then to the site default image.

A **virtual page** is a duplicate by definition: its canonical points at the page it copies. It also copies the
SEO fields of that page, so they are read-only on the virtual page, as core's own copied fields are.
