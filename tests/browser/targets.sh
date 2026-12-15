# Browser targets for this module, sourced by the shared browser runner in the maintainers'
# workspace (tools/browser/run.sh). Plain bash assignments only.
# Ports are assigned in that workspace's tools/browser/PORTS.md; take new ones there.
#
# Only the README screenshots use a host so far (screenshots/README.md); there are no browser
# specs and no browser CI job yet.

BROWSER_PACKAGE="restruct/silverstripe-seo"
# composer.json requires framework ^6: one target.
BROWSER_TARGETS="ss6"

SS6_RECIPE="^6"
SS6_PHP="8.3"
SS6_PORT="8917"
SS6_SRC_REF=""
# namedlinkfield: the canonical target as one field (the recommended setup the README shows).
SS6_EXTRA_REQUIRE="restruct/silverstripe-namedlinkfield:^3.1"
