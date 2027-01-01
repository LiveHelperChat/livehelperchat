# Live Helper Chat — E2E tests (Playwright)

Self-contained Playwright package. It is intentionally **not** part of
`lhc_web/package.json` (which only builds front-end assets).

## Quick start

```bash
# 1. Reset test DB and provision the default admin/admin operator
cd lhc_web
LHC_DB_HOST=127.0.0.1 LHC_DB_DATABASE=testing LHC_DB_USERNAME=root LHC_DB_PASSWORD="" \
  composer test:reset-db
LHC_DB_HOST=127.0.0.1 LHC_DB_DATABASE=testing LHC_DB_USERNAME=root LHC_DB_PASSWORD="" \
  php ../e2e/scripts/provision-admin.php admin admin

# 2. Install Playwright and run the E2E suite (starts PHP built-in server automatically)
cd ../e2e
npm ci
npx playwright install chromium
LHC_DB_HOST=127.0.0.1 LHC_DB_DATABASE=testing LHC_DB_USERNAME=root LHC_DB_PASSWORD="" \
  E2E_SECRET=e2e-demo-secret npm test
```

## Authentication

Specs run against the admin back office (`/site_admin/...`). Two mechanisms
are used and both are configured through environment variables or `e2e/.env`
(copy `.env.example`).

**1. Admin login (only the authenticated specs).** The `setup` project logs in
once and saves the session to `playwright/.auth/user.json` (git-ignored). Only
the `chromium` project depends on it — specs that need no session run in the
separate `chromium-anonymous` project and never trigger the login. Provide the
credentials:

```
LHC_USERNAME=admin
LHC_PASSWORD=admin
```

The credentials must exist in the target database. Provision the operator (and
reset its password) with the helper script — it stores the password the same
way Live Helper Chat expects (`password_hash(..., PASSWORD_DEFAULT)` in `lh_users`):

```bash
php e2e/scripts/provision-admin.php admin admin
```

If they are missing but a session was captured earlier, that one is reused.
Run a spec that needs no login on its own with:

```bash
npx playwright test --project=chromium-anonymous
```

**2. Shared `E2E_SECRET` (demo page).** The demo page is reachable **without a
login** when the shared secret is passed as the `e2e_secret` query parameter
(see `lhc_web/modules/lhchat/demo.php`). It must match the `E2E_SECRET` value
configured on the target instance:

```
E2E_SECRET=secret
```

Without the secret the affected spec is skipped with a clear message — the
demo page would otherwise redirect to the login screen.

**3. Default widget theme (widget specs).** The demo page renders the widget
with the site's default widget theme. `lhc_web/tests/fixtures/schema.sql` ships
with `default_theme_id = 1` (the `Intro Bot` theme), so an imported schema
already has it. If the target instance still has `default_theme_id = 0`, the
widget falls back to its built-in defaults instead of the theme stored in the
database (no bot intro message, empty message list) and the scroll specs have
nothing to assert on — set it in the admin under *Abstract / Widget themes*.

```bash
cp .env.example .env   # then fill in the values
npm test
```

## Run

```bash
npm test
```

Target a different environment with `BASE_URL`:

```bash
BASE_URL=http://127.0.0.1:8000 npm test
BASE_URL=https://example.com npm test
```

When `BASE_URL` points at a local instance, Playwright boots `lhc_web` itself
(`php -S 127.0.0.1:8000 ../e2e/router.php`) and shuts it down again. Point it at
a remote instance to disable that.

Useful commands:

```bash
npm run test:headed   # watch the browser
npm run test:ui       # Playwright UI mode
npm run report        # open the last HTML report
```

Run a specific spec file, test title, or project:

```bash
# Single spec file
npx playwright test tests/login.spec.ts

# Single test by title (regex)
npx playwright test -g "signs in with valid credentials"

# Specific test inside a specific file
npx playwright test tests/csrf-endpoints.spec.ts -g "admin forms render hidden csfr_token"

# Single project (e.g. anonymous widget specs without admin login)
npx playwright test --project=chromium-anonymous
```

## AngularJS parity

`tests/angular-parity/` compares back office forms and public forms with the
last version which used AngularJS (`8f7c0db1d`): the same spec was run on that
version, and what the forms post, save and show is stored in `__baseline__/`.

These specs need additional records, so they are a separate project which is
off by default and not part of CI. Use a test database only:

```bash
mysql testing < tests/angular-parity/fixtures.sql   # after the schema was imported
PARITY=1 npx playwright test --project=angular-parity
```

## Continuous integration

The `playwright` job in `.github/workflows/tests.yml` runs this suite on pull
requests and pushes (next to the `tests` job that runs PHPUnit). It imports
`lhc_web/tests/fixtures/schema.sql` into MySQL, provisions the `admin` operator
with `php e2e/scripts/provision-admin.php admin admin`, then lets Playwright
boot `lhc_web` with PHP's built-in server and run the specs. The HTML report is
uploaded as the `playwright-report` artifact.

## Coverage

- `tests/login.spec.ts` — the `/site_admin/user/login` form renders, signs in
  with valid credentials, and rejects invalid ones.
- `tests/svelte-loading.spec.ts` — back office views load only the Svelte bundles
  they use, components are rendered and there are no JavaScript errors.
- `tests/html-sanitizer.spec.ts` — preview of the *Mobile HTML* of a proactive
  invitation has no scripts, handlers and unsafe links, also if the HTML has an
  element named `body` (imitates Safari, nothing is saved).
- `tests/csrf-endpoints.spec.ts` — verifies CSRF token markup on admin forms,
  modal templates, and `user/loginas` links (`lhinst.protectCSFR()`), as well
  as HTTP 403/400/302 rejection for missing/invalid CSRF tokens and acceptance
  of valid tokens across protected admin endpoints.
- `tests/need-help-widget.spec.ts` — `/site_admin/chat/demo/(department)/1`
  must render the proactive **Need help?** bubble (`#lhc_needhelp_widget_v2`).
  Runs in the `chromium-anonymous` project: it uses the `E2E_SECRET` bypass,
  so no admin login (and no `setup`) is required.
- `tests/scroll-position.spec.ts` — after the widget loads its messages, the
  message list (`#messages-scroll`) inside the widget iframe must be scrolled
  to the expected position. Also covers the start → end → start another chat
  flow on desktop and mobile (iPhone emulation). Runs in the
  `chromium-anonymous` project via the `E2E_SECRET` bypass.
- `tests/required-chat-variables-widget.spec.ts` — department *Required chat
  variables* (department edit → Miscellaneous): the widget on department 2 may
  start a chat only when valid data is passed for one of the required chat
  variables via `lhc_var`. Covers a missing or optional-only variable, an
  encrypted variable passed as plain text, with a wrong key, without
  identifier binding or expired (all rejected with an abort message), and a
  valid plain or encrypted variable (chat started). Runs in the
  `chromium-anonymous` project via the `E2E_SECRET` bypass.
- `tests/required-chat-variables-admin.spec.ts` — the *Required chat
  variables* checkbox list on the department edit page lists only applicable
  variables, shows the saved requirement and saves/removes it (department 3).
- `tests/widget-theme.spec.ts` — a widget theme passed to the widget
  (`/site_admin/chat/demo/(department)/1/(theme)/2`, handed over as
  `LHC_API.args.theme = 'e2e_theme'`) is loaded: the settings request resolves
  the theme alias, and the need-help bubble, message placeholder and intro
  message show the theme's texts. Without a theme the default theme (1) is
  used. Runs in the `chromium-anonymous` project via the `E2E_SECRET` bypass.
  Fixture: theme 2 `E2E Provided Theme` (alias `e2e_theme`) in
  `lhc_web/tests/fixtures/schema.sql`.

- `tests/widget-post-message.spec.ts` — which `postMessage` senders the visitor
  app obeys. Widget: nothing is accepted from a foreign origin, also before the
  wrapper has sent `lhc_init`, while the embedding page and the chat
  installation are. Popup (`/chat/start`): the opener can be any website, so it
  may send only a fixed list of events (`jsVars`, …), even when it is the
  referer. Subscribe to notifications options are hidden in a popup and shown in
  the widget. Runs in the `chromium-anonymous` project; the widget part uses the
  `E2E_SECRET` bypass.
- `tests/protected-widget-arguments.spec.ts` — start chat settings *Custom JS
  attributes* → protected arguments. Department 4 protects `priority`,
  `operator`, `subject_id`, `bot_id`, `trigger_id` and `trigger_args`: they are
  accepted only as v2 tokens with an unexpired `__varex` and bound to the
  argument name. `trigger_args` values are sent as `api_data`
  (`emitEvent('sendChildEvent', [{cmd: 'attr_set', …}])`); each one is bound to
  its own slot (`message_invisible_1` …), so a token moved to another slot, a
  plain value or an invalid token is dropped and the rest is still used.
  Covers plain values, tokens bound to another argument, without key binding,
  without expiry, expired or with a wrong key (all ignored) and valid tokens
  (applied). Department 1 (nothing protected) checks that plain values,
  including `UUID`, keep working. The chat's `priority`, `user_id`,
  `gbot_id`/`status`, subjects (`restapi/chat/<id>?attr=subject_ids`) and bot
  trigger message (`restapi/fetchchatmessages`) are read back with the REST API
  using `LHC_USERNAME` / `LHC_PASSWORD`. Runs in the `chromium-anonymous`
  project via the `E2E_SECRET` bypass. Fixture in
  `lhc_web/tests/fixtures/schema.sql`: department 4, start chat settings 2,
  subject 1 and bot triggers 2 and 3 (*can be passed as argument*; trigger 3
  writes `{message_invisible_1}` and `{message_invisible_2}` into its message).

- `tests/do-not-track-url.spec.ts` — embed option `do_not_track_url`. The demo
  page (department 1) is opened with secret markers in its query string
  (`?authToken=…&login=…`), hash (`#key=…`) and referrer (`?ref_token=…`).
  With `LHC_API.args.do_not_track_url = true` the widget sends `dnt=1` and only
  the page address in `l` / `r`, no request to LHC carries a marker, and LHC
  stores the page address only: chat `referrer` / `session_referrer`, visitor
  `current_page` / `referrer` and the `init` attribute (read back with
  `restapi/chat/<id>?attr=online_user`). Without the option the full URL is sent
  and stored as before. Runs in the `chromium-anonymous` project via the
  `E2E_SECRET` bypass; no extra fixture data.

- `tests/invitations.spec.ts` — proactive invitations flow (`settings` →
  `checkinvitation` → `getinvitation` → `submitonline`). The invitation
  assigned on page load is shown in the widget (`.inv-msg-cnt`) and becomes the
  first message of the chat started from it; a dynamic invitation armed by
  `checkinvitation` is shown on mouse out. `addTag`: a site adding a
  tag with `window.$_LHC.eventListener.emitEvent('addTag', ['tag__reset'])`
  gets that tag's invitation; a closed invitation stays closed when the same
  plain tag is added again, while a `__reset` tag shows it again. Security:
  `getinvitation` refuses an invitation that was neither assigned nor offered (its text, including a
  returning visitor message with `{nick}`, is never returned), keeps the
  assigned one when another id is requested, answers only the visitor holding
  the `vid` (`vid_id` alone, JSON `true`, another or upper-cased vid are
  refused), and a chat started with a forged `invitation_id` does not get that
  invitation's message. Runs in the `chromium-anonymous` project via the
  `E2E_SECRET` bypass. Fixture in `lhc_web/tests/fixtures/schema.sql`:
  invitations 1 (`e2e_inv_default`), 2 (`e2e_inv_hidden`, never offered),
  3 (`e2e_inv_dynamic`, mouse out) and 4 (`e2e_inv_addtag`, added with
  `addTag`). Each has its own tag, so it is offered only to a widget embedded
  with that tag and never appears in other specs.

Fixture data for the required chat variables specs lives in
`lhc_web/tests/fixtures/schema.sql`: hidden departments 2 (requires chat
variables 1 `req_plain` and 2 `req_secure`; variable 3 `opt_note` is optional)
and 3 (variables 4 and 5, no requirement, edited by the admin spec), plus
department 2 start chat settings holding the encryption key used by the widget
spec. `lhc_web/tests/Unit/RequiredChatVariablesTest.php` (PHPUnit) uses the
same data.
