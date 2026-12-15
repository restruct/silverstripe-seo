# Extension hooks

Called on the page (implement them in an `Extension` applied to `SiteTree` or a page class):

| Hook | Use it to |
|---|---|
| `updateSeoTitle(string &$title)` | change the complete `<title>` text |
| `updateSeoDescriptionFallback(?string &$description)` | supply a better fallback description (also called on a shown record); a page can also define `MetaDescriptionFallback()`, see [Titles, robots and descriptions from code](configuration.md#titles-robots-and-descriptions-from-code) |
| `updateSeoRobotsDirectives(array &$directives)` | add directives such as `max-image-preview:large` |
| `updateSeoCanonicalURL(?string &$url, ?HTTPRequest $request)` | change the canonical |
| `updateSeoImageFallback(?Image &$image)` | supply a sharing image when the page has none (a hero image, say); receives the `seo_image_fallback` image or null, and may replace it |
| `updateSeoMetaComponents(array &$tags)` | change any head tag this module produced, just before output (structured data is `structured-data`) |
| `updateSeoSchemaGraph(SchemaGraph $graph, SchemaContext $ctx)` | add or change structured-data nodes, before incomplete ones are left out |
| `updateSeoSchemaLocale(string &$locale)` | set the content locale of the structured data (`inLanguage`), for a translation module |

Called on a structured-data source record: `updateSchemaData(array &$node, SchemaContext $ctx)`, once per node.

The module itself uses core's `updateMetaComponents` hook. On SS6 the old `MetaTags` / `MetaComponents` extension
method names are no longer called, so a module still using them outputs nothing, silently.
