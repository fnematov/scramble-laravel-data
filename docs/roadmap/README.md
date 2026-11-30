# Roadmap — Scramble PRO parity gaps

These specs describe Scramble PRO features that this package does not document yet and that are
**not scheduled** for the current release. Each file is self-contained: the problem with evidence
from the current code, the proposed behaviour with an input/output example, the design, the test
plan, the size, the risks and the dependencies. A spec is picked up as its own pull request.

Sources compared: the PRO pages on `scramble.dedoc.co` (Laravel Data, Laravel Query Builder,
Laravel Actions), the PRO release notes up to `dedoc/scramble-pro v0.9.19`, and this repository at
`e96c626` (tag `2.0.0`). Line references point at that commit.

| # | Spec | Package | Size | Status |
|---|---|---|---|---|
| 04 | [Partials called on the returned Data](04-return-line-partials.md) | `spatie/laravel-data` | L | not scheduled |
| 07 | [Query Builder: filter docs, default sort, count/exists includes](07-query-builder-small-set.md) | `spatie/laravel-query-builder` | S–M | not scheduled |
| 08 | [Query Builder configured outside the route action](08-query-builder-outside-action.md) | `spatie/laravel-query-builder` | M–L | not scheduled |
| 09 | [Query Builder model type and response inference](09-query-builder-model-type.md) | `spatie/laravel-query-builder` | M | not scheduled |
| 10 | [Laravel Actions as controllers](10-laravel-actions.md) | `lorisleiva/laravel-actions` | M | not scheduled |

Numbers follow the gap list of the PRO comparison; the gaps without a file here are either
scheduled for the current release (01, 02, 03, 05, 06) or not planned (11 `jsonPaginate`,
12 `timacdonald/json-api`, superseded by Laravel's native JSON:API resources, which this package
already documents).

Order dependencies between the specs:

- 04 builds on 02 (default vs conditional `Lazy`) and 03 (`excludeProperties()`,
  `onlyProperties()`, `exceptProperties()`), both scheduled.
- 08 and 09 share the Query Builder type introduced in 09; build 09 first, then 08 uses the
  inferred receiver type instead of name matching.
- 07 is independent and is the cheapest; shipping it is the moment to drop
  `QueryBuilderUsageNudgeExtension`.
- 10 is independent of the others.
