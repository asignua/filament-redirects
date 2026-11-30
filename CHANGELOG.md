# Changelog

All notable changes to `asignua/filament-redirects` are documented here.

## v1.2.0 - 2026-12-01

- UUID / ULID keys: a redirect can be tied (`entity:`, `Redirects::entityUsing()`) to a record keyed by a UUID / ULID. New installs: `entity_id` is a `string(64)` column. `Redirect::$entity_id` is `int|string` (an int for integer keys, as before); the key is written as a string (PostgreSQL-safe), also when a chain is flattened. New `Support\Keys`.
- New optional migration `change_entity_id_to_string_on_redirects_table` for installs from before 1.2 that need string keys; existing installs with an integer column keep working without it.
- The suite also runs with UUID user keys (extra CI job).
- PostgreSQL: new `Relations\StringKeyMorphMany` for a host's `redirects()` relation (binds the record key as a string, lazy and eager; `has()` / `withCount()` compare as text), and `Redirect::entity()` binds the stored key in the record model's key type — an integer key against the string column failed with `operator does not exist: character varying = integer`.
- `Keys::normalize()` turns only canonical integers within PHP_INT_MAX into an int (`"000123"` and longer numbers stay strings, `"0"` is 0); new model-aware `Keys::forModel()`.
- `Keys::normalize()` gives null for a negative int (`"-5"` stays a string); `Keys::forModel()` trims a string, and for a `HasUuids` / `HasUlids` model takes only a UUID / ULID, in lower case (a hand-typed upper-case UUID matches what PostgreSQL hands back; an integer or other string finds nothing instead of a PostgreSQL error).
- PostgreSQL: `Redirect::whereHasMorph('entity', …)` compares `entity_id` with the record key as text (new `Relations\ModelKeyBelongsTo`); it failed with `operator does not exist: character varying = bigint` (or `= uuid`).

## v1.1.0 - 2026-11-10

- Requires Filament ^5.11.2; no deprecated Filament API was in use, so no code changes.
- Laravel 13 deprecations: the workbench panel uses `PreventRequestForgery` (with a `VerifyCsrfToken` fallback for Laravel 12). Laravel 12 is still supported.

## v1.0.3 - 2026-10-25

- Screenshots and the cover carry the «made in asign» mark; README shows the Stand With Ukraine badge.
- Dependency updates (CI actions, dev tooling).

## v1.0.2 - 2026-10-08

- Fix: the edit form can save a redirect whose stored path contains whitespace, `?` or `#` (`my page`, `what?`): `RedirectPath::display()` is now the exact inverse of `normalize()` (it percent-encodes what the canon decodes).
- Fix: the cache is flushed after the OUTER transaction commits (the model `saved`/`deleted` listeners and `RedirectRepository` use `afterCommit`), so a redirect saved inside a host transaction can no longer leave a stale map cached forever.
- Fix: a redirect of a prefixed language can target another language: `de/aktion` on an `en` row is served as `/de/aktion`; the unprefixed language is reached by pasting its whole address, which is kept whole and served from the site root.
- Fix: the entity binding follows the target - a changed, external or Gone target drops the stale binding (and it no longer spreads to other rows through compaction).
- Fix: "Create redirect" from the 404 log takes the log path as already canonical (`RedirectRepository::createFromLog()`): `https:/site.test/x` and `en/foo` are no longer normalised a second time.
- Fix: changing only the code/target of a redirect whose stored source looks like a language-prefixed path (`en/foo`) no longer fails with "Redirect loop detected": the to-path loop check uses the stored source when the field is untouched.
- Fix: a source taken verbatim from the 404 log (`https:/site.test/x`, `https:/evil.com/x`, `en/foo`) survives the edit form: `display()` escapes the `scheme:/` of a source and an untouched source is not re-normalised (`RedirectPath::unchanged()`).
- Fix: a target is no longer fully percent-decoded: `%3F`, `%23` and `%25` stay encoded and a query string or fragment is left untouched.
- Fix: `redirects.preserve_query` appends the query before a `#fragment` of the target.
- Fix: "Gone" in the 404-log modals no longer asks for a target.
- Fix: the bulk "Create redirects" requires rows of one language (the target is relative to it).
- Fix: the 404 log is no longer globally searchable (its results led to a dead URL).
- Fix: the panel's "Recheck" checks the 2000 most recently seen rows instead of the whole log in one request (`redirects:recheck` still walks all of it).
- Fix: the `old_path` length (191) is checked on the normalised path, in the form and in the repository (a `ValidationException` instead of a SQL error).
- Docs: "Gone" is served with `redirects.gone_status` (410 by default), not a 404, in the boost guideline, the resolver docblock and here (the v1.0.0 note "the 404 stays a 404" described the stored code).

## v1.0.1 - 2026-10-05

- Chain compaction runs only through **permanent** redirects (301/308): saving a temporary 302/307 `b -> c` no longer re-points existing rows `x -> b` (301 ones included) to `c`, and a new redirect is no longer flattened through a temporary hop into a permanent `a -> c`. Removing a campaign redirect now leaves the permanent rows intact. Loops are still refused through any active redirect.
- A redirect into a "Gone" source is no longer flattened to an empty target (which served a 301 to the home page); Gone rows are excluded from the chain map and `RedirectChain::resolve()` never follows an empty target.

## v1.0.0 - 2026-10-03

- Redirect manager: 301, 302, 307, 308 and "Gone" (the 404 stays a 404), an active flag, a hit counter and a last-hit time, an optional language per row, `unique(source, language)`.
- Fallback middleware that only acts on a 404 (GET and HEAD), with a cached map, a bounded `Cache-Control` on permanent redirects and an opt-in query-string pass-through.
- One hop, always: chains are collapsed when a redirect is saved (A -> B -> C is stored as A -> C), loops are rejected, and `/old/` reaches the target of `/old` in a single hop through the optional trailing-slash middleware.
- Path canon: a stored path has no host, no language prefix and no leading slash; the home page is `/`; a target on a foreign domain stays a whole URL. Our own domain is stripped from anything pasted.
- 404 log: one row per (path, language) with hits, first/last seen, a referrer sample and the User-Agent family; ignore patterns (`/wp-*`, `*.php`, assets...), User-Agent patterns, an optional "no bots" switch and a closure veto.
- `redirects:recheck` closes rows that now have a redirect (or a page, via `Redirects::resolvesUsing()`); `redirects:prune` removes rows by age; `redirects:flush` clears the cache. Optional schedule.
- Filament: "Redirects" and "404 log" resources, the one-click "Create redirect" row action (prefilled through `Redirects::suggestUsing()`), a bulk "Create redirects" (one target for many paths), recheck and prune header actions, bulk (de)activate.
- `LocaleUrls` contract and the `Redirects` registry for multilingual sites; a single-language site needs no setup.
- `Redirects::create($from, $to, $status)` for code that writes redirects (a slug-change listener, a seeder, a migration).
- `RedirectsPlugin`: `authorize()`, the `redirects.manage` gate, navigation group, sort and icon, each resource switchable.
- Translations: English, Ukrainian, German, Spanish, French, Italian, Dutch, Polish, Brazilian Portuguese and Turkish.
- Laravel Boost guidelines.
- Security (pre-release review): an internal redirect and the canonical trailing-slash redirect send a **relative** `Location` (no longer absolutised from the request's `Host`), and leading `//` or `/\` collapse to one slash, so `//evil.example/` can no longer become an off-site 301. Bytes outside printable ASCII in a `Location` are percent-encoded.
- Paths are stored and matched **percent-decoded**: a redirect typed as `привіт` fires for `/%D0%BF...`, and the 404 log shows readable paths. Rows stored encoded still match.
- A redirect is saved in one transaction with the chain compaction (a failed save no longer leaves other rows re-pointed), compaction never turns `B -> A` into `B -> B`, and a duplicate source or a source with `?`/`#` is refused with a `ValidationException` instead of a SQL error.
- A loop through existing redirects is shown on the target field (404-log modal included); bulk "Activate" skips a row that would loop and reports it.
- The 404 log links a path to the site only when a base URL is known; the `statusUsing()` hook is called once per row.
- Only an ACTIVE redirect compacts chains: an inactive draft `b -> c` no longer re-points a live `a -> b`; switching it on does.
- A relative `Location` keeps the app's base path (an install under `/sub` redirects to `/sub/new`, not `/new`); `RedirectResolver::respond()` takes an optional `$basePath`.
- `?`/`#` are refused only when typed literally in a source: an encoded `%3F`/`%23` is a real path character, so a 404-log row such as `what?` can become a redirect.
