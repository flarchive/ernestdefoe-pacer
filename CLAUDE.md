# Pacer (ernestdefoe/pacer)

Flarum 2 extension, id `ernestdefoe-pacer`, namespace `ErnestDefoe\Pacer\`.
Keep that exact case (capital D) in every psr-4 prefix and `namespace` line: listeners, container bindings and
Composer prefixes match class names letter for letter, and the CI's standards job fails `Ernestdefoe\`.

## What this extension is

A per-tag limit on new discussions: N every X hours/days per member, rolling window, asked for by
andrewjs18 (vendor/classifieds forum, 2026-12-02: "1 thread every 3 days in buy/sell/trade").

- Rules: `pacer_rules` (one per tag, optional child tags, group overrides as JSON; most generous wins,
  `max: null` = no limit). Admin-only JSON:API resource `pacer-rules`; cached list in `Rules`.
- Ledger: `pacer_starts`, one row per (discussion, rule) when a member starts or moves their own discussion
  into a ruled tag. It outlives the discussion (discussion_id nulls), so deleting does not free the slot.
  `paid` rows (Kiosk credit or pass) do not count. A new rule backfills from discussions in its window.
- `Listener\CheckTags` (Discussion Saving): 422 over the limit, writes the ledger in afterSave, takes a
  5-second per-member cache lock released by `Listener\SettleStart` (Started / DiscussionWasTagged),
  which also spends Kiosk credits only once the discussion exists.
- Staff: `ernestdefoe-pacer.bypass` (Moderators by default; admins always). Moves by anyone but the
  author are neither checked nor counted.
- Composer: `GET /api/pacer-allowances` when a discussion composer opens (no page-load cost); the
  notice is spliced into DiscussionComposer's view; `pacerUseCredit` attribute opts into spending.
- Kiosk (optional, 1.7+): `Kiosk\KioskCreditBank` + Kiosk's `Extend\MeteredPosting` seam (Kiosk then neither
  locks ruled tags nor auto-spends there). Kiosk 1.7.0 shipped the seam with Pacer 1.0.0; it is a
  require-dev, so PHPStan covers src/Kiosk and `KioskCreditsTest` runs in CI. composer `conflict`
  keeps Kiosk <1.7 out.

## First steps after generating

1. Check the names: `extra.flarum-extension.title` in composer.json and the README heading come from the
   repo name (a hyphenated name gives "Pacer"); fix the wording, description, icon and category.
2. `composer install`
3. `cd js && npm ci && npm run build`, then commit `js/dist`. The template's dist was built under the
   template's own id, so CI's "committed js/dist must equal a fresh build" check fails until you do.
4. Push. CI runs on git.ernestdefoe.online: `fj status`, `fj wait`, `fj log <repo> "<job name>"`.

## Workflow

- Work on a branch, push to Forgejo (origin); CI runs every lane (style, standards, PHPStan 8.3-8.5,
  MySQL, MariaDB, PostgreSQL, SQLite with and without a prefix, the JS build). Never open a PR; commit
  subjects `feat:` / `fix:`.
- Run the checks locally first: `composer test:unit`, `DB_DRIVER=sqlite composer test:setup && composer test:integration`
  (confirm the driver in `vendor/flarum/testing/src/integration/tmp/config.php`), `composer analyse:phpstan`,
  and in `js/`: `npm run check-typings && npm run format-check && npm run build`.
- Every new list endpoint gets a query-count test (`ErnestDefoe\FlarumDevKit\AssertsQueryCount`, see
  `tests/integration/api/ItemsQueryCountTest.php`): 1 vs 20 items, guest and admin.
- `screens.json` lists the pages the screenshot matrix captures; add every new page.
- Before the first release: the `ship-check` skill (N+1 pass, lean pass, security audit, the
  all-enabled dev check) and `pre-floxum`.
- Rules and traps: `~/claude-memory/rules.md` (UI checklist, server traps, shipping steps).
