# Site report

**Reports > SEO status** lists every page the checks cover (the same eligibility as the panel), read from the
stored results; the report itself renders nothing.

![The SEO status report: five pages with their page type, problems, warnings and tips, last checked, status, whether they are indexable, and their failing checks, with Print and Export to CSV buttons](images/site-report.png)

- Per page: problems, warnings and tips (ignored checks not counted), when it was last checked, the status (up to
  date, out of date, not checked), whether it is indexable, and which checks fail.
- **Summary** at the top: "Pages without problems: N of M indexable pages" (a noindex page is not indexable; a
  page not checked yet counts towards M, not N), how many pages are not checked or out of date, and the checks
  that fail on most pages the reader may edit. There is no score.
- **Filters**: severity (with problems / warnings / tips, or checked without problems), a failing check, page
  type, status. The list sorts on every column.
- **CSV export** of the filtered list (every page, not one page of the list), with the edit link. Every cell
  that starts with `=`, `+`, `-`, `@`, a tab or a carriage return gets a leading `'`, so a spreadsheet does not
  run a page title as a formula. Print works as for any report.

**Who sees what.** The report needs the permission **View the SEO status report** (`VIEW_SEO_REPORT`, group
settings, category SEO) plus access to the Reports section (`CMS_ACCESS_ReportAdmin`); administrators have both.
It lists only pages the reader may view. A reader without draft access sees a page with unpublished changes
by its published title, and "Not available without draft access" instead of its counts, indexing, type and
status, which come from the draft (such rows are left out of the summary). Which checks fail, the check filter,
the top failing checks in the summary and the link to edit the page are only there for pages the reader may
edit; for other pages the reader sees the counts.

**Cost.** Every view of the report reads all eligible pages and their stored results, with a fixed number of
queries: the staleness of every row in three, view and edit rights through core's batched permission and
version caches, and the results JSON only for pages whose failing checks the reader sees. Measured on the test
host (MariaDB, one view building the summary, the filters and the list): 200 pages took about 0.15 s and 35
queries, 1000 pages about 0.65 s and the same 35 queries. Time grows with the number of pages (each page
object is loaded and checked for noindex); fine for hundreds to a few thousand pages.

It is a report rather than a CMS section of its own because silverstripe/reports comes with silverstripe/cms and
already brings the filter form, the sortable and paginated list, print and export.

## Checking the whole site

The panel checks a page when an editor opens it. To fill and refresh the report for every page:

- **With queuedjobs**: queue `Restruct\Silverstripe\SEO\Jobs\SeoSiteCheckJob` (in the Jobs admin, or from code
  with `QueuedJobService::singleton()->queueJob(new SeoSiteCheckJob())`). It checks a batch of pages per step
  (`SeoSiteCheckJob.batch_size`, 10), keeps the pages still to do in its job data so a paused or restarted job
  carries on, and skips pages whose result is up to date (`new SeoSiteCheckJob(false)` checks every page). It
  runs on the large queue (`SeoSiteCheckJob.queue`), so that queue needs its runner. To check nightly, add it to
  `QueuedJobService.defaultJobs` (an Injector property) or queue it from a cron.
- **Without queuedjobs**: `vendor/bin/sake tasks:seo-check-site` (CLI only), with `--only-stale` to skip
  up-to-date results, `--limit=N` to stop after checking N pages (skipped and failed pages do not count; the task
  then prints the ID to go on from) and `--from-id=N` to start at that page ID, so a cron can work through a
  large site a slice at a time.

**Who the site check renders as.** Not as the member who queued the job or ran the task (the queue runs a job as
whoever queued it). By default it renders as a **visitor**, with the draft readable for the duration of each
check: a render as an editor would store what that editor sees (content for their groups, CMS-only markup) in a
result every other editor reads. The result is the draft as the public site will show it once published. A page
visitors may not see (only logged-in users, or groups) is therefore not checked by the site run, and is counted
as "not visible"; the panel still checks it as its editor. A site whose pages are behind a login sets a
dedicated member with view and draft rights:

```yaml
Restruct\Silverstripe\SEO\Report\SiteCheck:
  run_as: 'seo-checks@example.com'
```

A `run_as` that names no member stops the run, rather than silently checking as a visitor.

**A site run renders every page.** Each check runs the page's controller and templates in-process, so code with
side effects (view counters, mail, calls to outside services, writes) runs once per page unless it tests
`Restruct\Silverstripe\RenderedContentExtractor\PageRenderer::isRendering()`. One page that throws is logged and
counted as failed; the run carries on.
