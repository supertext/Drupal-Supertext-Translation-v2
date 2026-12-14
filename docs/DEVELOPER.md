# Developer guide — Supertext for Drupal (TMGMT)

How the module is built, how to work on it, how it is tested and released.

## Architecture

A Drupal module (`tmgmt_supertext_v2`, Composer package `supertext/tmgmt_supertext_v2`, namespace `Drupal\tmgmt_supertext_v2`) that adds a provider plugin (`supertext_v2`) to the [Translation Management Tool](https://www.drupal.org/project/tmgmt). TMGMT collects the texts (sources), keeps the jobs, shows the review and writes the accepted translation into the content; the module sends a job's texts to Supertext and adds the delivered translation to the job.

```
TMGMT checkout (JobForm) ── SupertextTranslatorUi::checkoutSettingsForm(): service, briefing, form of address,
   │                         price shown by itself (Jobs::quote() → POST translate/fused/file/quote)
   │ Submit to provider
   ▼
SupertextTranslator::requestTranslation() → Service\Jobs::submitJob()
   │ tmgmt.data->filterTranslatable($job->getData())  → one segment per data item (key "12][body][0][value")
   │ Api\TranslationDocument::build()                 → HTML translation file (SDK TranslationFiles)
   │ WebhookManager::ensure()                         → callback registered once per key and site address
   │ ai:            POST translate/ai/file            → file_id
   │ verification:  POST translate/fused/file/quote + POST translate/fused/file            → translation_id
   │ optimisation:  the same with the briefing
   │ $item->addRemoteMapping(NULL, id, [remote_identifier_2: service, remote_data: document, reference, price …])
   ▼ $job->submitted()
Supertext ── POST /tmgmt-supertext/webhook (Standard Webhooks signature) ──► WebhookController
   │ WebhookManager::verify() (SDK Webhooks::verify, the stored secrets) → DeferredChecks::add(id)
   ▼ after the response was sent (needs_destruction)
Jobs::check(id): remote mapping → status → download → TranslationDocument::import() (only the source's markup)
   → $job->addTranslatedData(tmgmt.data->unflatten(...)) → TMGMT: "needs review" (or auto accept)
   (AI: DELETE the file at Supertext; remote_data.written set: a second call does nothing)
"Fetch translation" (SupertextTranslatorUi::checkoutInfo) runs Jobs::fetch() → check() by hand.
```

| Path | Responsibility |
| --- | --- |
| `src/Plugin/tmgmt/Translator/SupertextTranslator.php` | The provider plugin (attribute `TranslatorPlugin`): availability (an API key), remote languages (Supertext's targets), default mappings, supported targets per source, `requestTranslation()`, `requestJobItemsTranslation()` (continuous jobs, AI only), `abortTranslation()` |
| `src/SupertextTranslatorUi.php` | Provider settings (API key, Supertext API; key check on save, then report and webhook registration on shutdown), checkout settings with the price (fetched by itself, AJAX), the job page's Supertext table and *Fetch translation* |
| `src/Plugin/Action/RequestTranslation.php`, `src/Form/RequestTranslationForm.php` | Bulk action *Request translation* on the Content list and its target-language form, which creates the TMGMT jobs |
| `src/Service/Jobs.php` | Submit, quote, `check()` (status, download, import), `fetch()`, `abort()` |
| `src/Service/WebhookManager.php`, `src/Controller/WebhookController.php`, `src/Service/DeferredChecks.php` | Callback registration (State `tmgmt_supertext_v2.webhooks`, per key tag), verification, checks after the response |
| `src/Service/Settings.php`, `src/Service/ClientFactory.php` | Per-provider key and API address (without a saved key: `SUPERTEXT_API_KEY_V2`, else `SUPERTEXT_API_KEY`, on the live API; `SUPERTEXT_API_KEY_V2_STAGING` / `_TESTING` on staging / testing; `KEY_VARIABLES`), module config (`tmgmt_supertext_v2.settings`: `callback_url`, `version_reports`), the SDK client over Drupal's HTTP client |
| `src/Service/ReportingService.php`, `src/Controller/PingController.php`, `src/Form/SettingsForm.php` | Supertext Plugin Health (version reports, key check, ping, *Send configuration to Supertext*) and the settings page *Translation → Settings → Supertext* |
| `src/Service/Messages.php` | API, file and key-check errors in the user's language |
| `src/Api/` | No Drupal classes, unit-tested on their own: `TranslationDocument` (file, reference, import), `Languages` (codes), `WebhookSecret` (encryption, key tag, public address), `Quotes`, `Reporting`, `Transport`/`ReportTransport` |
| `src/Sdk/`, `src/PluginHealth/` | Bundled copies of the Supertext SDK and Supertext Plugin Health (see below) |
| `translations/{de,fr,it}.po` | Interface translations, found by Drupal's *Interface translation* through `hook_locale_translation_projects_alter()` wherever the module lives |

### Decisions

- **TMGMT does the content work.** Collecting fields, Paragraphs, configuration, the review UI, accepting into the entity, revisions and conflicts are TMGMT's. The module only maps a job to one Supertext file and back. (December 2026: Remy chose TMGMT over a standalone module.)
- **One HTML file per job, for every service.** AI uses `translate/ai/file`, Verification and Optimisation (*Expert review*, and *Expert review* with the checkbox *Optimise your review*, in the UI; the job settings `service` = `verification` and `optimise`, read by `Jobs::effectiveService()`) `translate/fused/file`: the same file, the same import. Each data item is one `<div data-st-id>`, so a whole rich-text field is translated in context. A TMGMT job has one target language; a cart with several items becomes one job per language, i.e. one Supertext order per language (Supertext charges a minimum per order, so items are combined in a job).
- **Callbacks for all services** (Remy, December 2026), no polling: Supertext calls `/tmgmt-supertext/webhook` for `translation.ai_file.completed`/`.failed` and `translation.fused_file.completed`/`.failed`. Nothing from the call is trusted except the signature: the status and the file are fetched from Supertext, as *Fetch translation* does. The work runs after the response (Supertext gets its 200 at once). A lock per Supertext id and `remote_data.written` make double calls harmless.
- **Only public https callbacks** (`WebhookSecret::isPublicUrl()`); otherwise the job says so and *Fetch translation* is the way. `SUPERTEXT_ALLOW_PRIVATE_CALLBACK=1` lifts this for tests.
- **Webhook per key and address**: State keyed by an HMAC tag of the key (never the key); a new address replaces the key's old webhook; an earlier registration of the same address (secret lost) is deleted first. Secrets are encrypted with sodium secretbox, key derived from the hash salt. Verification tries every stored secret (several providers, several keys).
- **Price before ordering:** for Verification/Optimisation the checkout calls the free quote endpoint when it opens and again on every AJAX change of the service, *Optimise your review*, the briefing (on leaving the box), the target language or the provider (`PRICE_TRIGGERS`); not when the job is submitted. Supertext quotes Optimisation only with a briefing, so while the briefing box is still empty the quote is made with a stand-in briefing (`QUOTE_BRIEFING`) and the price shows as soon as *Optimise your review* is ticked; the briefing stays required to submit. There is no confirmation checkbox: who may order is decided by the permission *Order expert reviews from Supertext*. `submit()` quotes again when ordering to record price, words and the due date in the remote mapping.
- **Bulk action on the Content list:** `Plugin/Action/RequestTranslation` (*Request translation*, type `node`, config `config/optional/system.action.tmgmt_supertext_v2_request_translation.yml`, installed when `node` and `tmgmt_content` are there; existing sites get it from `tmgmt_supertext_v2_update_10001()`) keeps the selected node IDs in the private tempstore and opens `Form/RequestTranslationForm` (`/admin/content/request-translation`, permission *create translation jobs*). That form asks for the target languages and, like TMGMT's Sources page, creates one job per source and target language with all the items, then hands them to TMGMT's `checkoutAndRedirect()` (the checkout pages, back to the Content list at the end). TMGMT itself adds no action there.
- **Continuous jobs** always use AI translation (they run on cron, nobody confirms a price).
- **Abort:** AI files are deleted at Supertext and the job aborted; orders can't be cancelled through the API.

### Data and remote mapping

TMGMT's flattened data keys (`<item id>][<field>][<delta>][<property>`) are the segment keys. An item is HTML when it has a `#format` other than `plain_text`. The reference in the file's head is `tmgmt-job:<job id>:<source>:<target>` (continuous items: `tmgmt-item:<item id>:…`); an import accepts only a file with that reference and this module's plugin name. The SDK's `importTranslations()` compares checksums with the job's data now (`source_changed` texts are imported too: the delivered translation was ordered for that job) and refuses markup the source didn't have (`invalid_markup`), which the job reports as *texts were left out*.

Remote mapping (`tmgmt_remote`) on the job's first item: `remote_identifier_1` = Supertext `file_id` or `translation_id`, `remote_identifier_2` = service, `word_count`, `currency`, `remote_data` = `document` (the uploaded file: restores a lost head), `reference`, `uid`, `price`, `due`, `service_label`, then `written` (timestamp) and `failed` (message).

## Demo (Railway)

`demo/` builds a Drupal 11 site with TMGMT and the module **from this checkout** (`demo/Dockerfile`, build context the repository root; Drupal, Drush and TMGMT fixed in `demo/composer.lock`). It runs as the service **Drupal-TMGMT-v2** in the Railway project `supertext-cms-demos` (next to the Craft demo, whose Supertext variables it references; region `ams`, Dockerfile path `demo/Dockerfile`, health check `/healthz`, a static file), deployed on every push to `main`, with its own database `tmgmt_supertext_v2` on the project's shared **MySQL** service. Its public https address means Supertext's callbacks arrive: the whole flow can be tried there.

On every start `demo/docker/entrypoint.sh`:

1. Waits for MySQL and creates the database (`DRUPAL_DB_NAME`) if it's missing.
2. Installs Drupal once (standard profile; the installer's account `supertext` gets a random password and is blocked), then the page and article content types and the content editor role from core recipes.
3. Installs language, content translation, locale, TMGMT, `tmgmt_content`, the module and the demo-only `supertext_demo` (`demo/docker/supertext_demo`: the log-in form also takes the e-mail address, like the other Supertext demos; Drupal core only takes the user name); interface translations from local files only (`locale.settings` `translation.use_source: local`), the module's German, French and Italian imported.
4. Runs `demo/docker/setup.php`: languages de, fr, it; translatable pages and articles; the editor role (TMGMT permissions; **no** *Order expert reviews from Supertext*, which stays with the administrator because those orders are paid); the accounts; the provider `supertext_v2` (mapping en → en-US, de → de-CH, fr → fr-CH, it → it-CH, its API key left empty: the module reads `SUPERTEXT_API_KEY_V2`, or `SUPERTEXT_API_KEY_V2_STAGING` on the staging API); five sample pages and articles once.
5. Passes the `SUPERTEXT_*` variables to Apache (the callbacks run there) and starts it.

| Variable | Required | |
| --- | --- | --- |
| `DATABASE_URL` (or `MYSQLHOST`, `MYSQLPORT`, `MYSQLUSER`, `MYSQLPASSWORD`) | yes | MySQL server, `mysql://user:pass@host:port/db` |
| `DRUPAL_DB_NAME` | no | Database name (default: the path of `DATABASE_URL`); created if missing |
| `DRUPAL_HASH_SALT` | recommended | Long random value: keeps sessions and the encrypted webhook secret valid across redeploys (without it, derived from `DATABASE_URL`) |
| `DEMO_ADMIN_EMAIL`, `DEMO_ADMIN_PASSWORD` | recommended | Administrator, user name `admin`; sign in with the e-mail address or the user name |
| `DEMO_EDITOR_EMAIL`, `DEMO_EDITOR_PASSWORD` | recommended | Content editor (TMGMT jobs, AI translation), user name `editor`; sign in with the e-mail address or the user name |
| `SUPERTEXT_API_KEY_V2` | yes, to translate on the live API | Workspace key (`st_live_…`) for API v2 |
| `SUPERTEXT_API_KEY_V2_STAGING` | yes, to translate on the staging API | Staging key; used while `SUPERTEXT_ENVIRONMENT=staging` |
| `SUPERTEXT_ENVIRONMENT` | no | The provider's *Supertext API*: `live`, `staging` or `testing`, set on every start (the key must belong to it). On Railway `staging`, so the key comes from `SUPERTEXT_API_KEY_V2_STAGING`, like the Craft demo |
| `SUPERTEXT_CALLBACK_URL` | no | Public address for callbacks; default `https://$RAILWAY_PUBLIC_DOMAIN` |

Accounts are created once and **never changed afterwards** (no password resets from variables, no duplicates on restart); a password Drupal rejects skips that account with a warning; the log names the variable, never the password. There is no first-run admin screen: the installer runs unattended. Values live only in Railway's variables (on Railway the `DEMO_*` values and the key are references to the Craft demo's, e.g. `${{CraftCMS.DEMO_ADMIN_EMAIL}}`, `SUPERTEXT_API_KEY_V2=${{CraftCMS.SUPERTEXT_API_KEY_V2}}` and `SUPERTEXT_API_KEY_V2_STAGING=${{CraftCMS.SUPERTEXT_API_KEY_V2_STAGING}}`; switching the demo between the APIs is `SUPERTEXT_ENVIRONMENT=live` or `staging`). Template: `demo/.env.example`.

Locally (with a MySQL container on a Docker network `demo`):

```bash
docker build -f demo/Dockerfile -t tmgmt-supertext-v2-demo .
docker run --rm --network demo -p 8080:8080 --env-file demo/.env.local tmgmt-supertext-v2-demo
```

Without a public https address no callback arrives locally: use *Fetch translation*, or the stand-in with `SUPERTEXT_API_URL`, `SUPERTEXT_ALLOW_PRIVATE_CALLBACK=1` and `SUPERTEXT_CALLBACK_URL`.

## Supertext API protocol

API v2 only (`https://api-platform.supertext.com/v1/`, staging and testing by the provider's *Supertext API* setting; `SUPERTEXT_API_URL` overrides it for stand-ins), workspace keys sent as `Authorization: Bearer st_live_…` (a pasted `Bearer ` prefix is removed). Everything goes through the SDK's `V2\Client`:

| Call | Used for |
| --- | --- |
| `GET account` | Key check (provider save, *Test connection*, Plugin Health); free |
| `POST translate/ai/file` → `GET …/{file_id}/status` → `GET …/translation` → `DELETE …` | AI translation |
| `POST translate/fused/file/quote` | Price, words, duration (checkout and at ordering) |
| `POST translate/fused/file` → `GET …/{translation_id}/status` → `GET …/translation` | Verification (no briefing) and Optimisation (with briefing); HTML comes back as HTML |
| `GET/POST/DELETE webhooks` | Callback registration (event types in `WebhookManager::EVENT_TYPES`); the secret is returned only on creation |

Multipart fields: `file` (`text/html`), `source_lang` (bare: `en`), `target_lang` (exact Supertext code), `politeness` (`more`/`less` only where the target supports it), `briefing`. The SDK retries HTTP 429 up to 4 times (`Retry-After`, else 1/2/4/8 s with jitter). User-Agent: `supertext-sdk-php Drupal-Supertext-Translation-v2/<version>`.

Webhook calls carry `webhook-id`, `webhook-timestamp` and `webhook-signature` (`v1,<base64 HMAC-SHA256 of id.timestamp.body>` with the base64 part of `whsec_…`), 300 s tolerance; the body's `data` has `file_id` or `translation_id`. Answers: 200 (accepted; unknown ids are ignored), 401 (bad signature), 404 (no registration), 413 (body over 64 KB).

## Language codes

TMGMT's *Remote languages mappings* hold Supertext target codes. `Api\Languages`: target = the mapped code if Supertext knows it (case and `_`/`-` don't matter) or the SDK's default for the bare language (`de` → `de-DE`, `en` → `en-US`, `fr` → `fr-FR`, `it` → `it-IT`, `pt` → `pt-PT`); anything else is `unsupported_language`, reported without calling Supertext. Source = the bare language of the mapped code (`de-CH` → `de`). Default mappings: exact match, else the SDK's default (`getDefaultRemoteLanguagesMappings()`). Supported targets for a source: every Supertext target of another language. Unit tests: `tests/src/Unit/LanguagesTest.php`.

## Supertext SDK and Plugin Health

Both are bundled, so sites install nothing besides the module:

- `src/Sdk/`: the PHP part of [Supertext-API-SDK-Guide](https://github.com/Supertext/Supertext-API-SDK-Guide), namespace `Drupal\tmgmt_supertext_v2\Sdk` instead of `Supertext\Sdk`, with `COMMIT`, `VERSION`, `LICENSE` and a README. Updated by `scripts/vendor-sdk.sh [ref]` (or `SDK_DIR=<clone>`).
- `src/PluginHealth/`: the PHP part of [Supertext Plugin Health](https://github.com/Supertext/Commando-Center-Supertext-Translation/tree/main/plugin-health), namespace `Drupal\tmgmt_supertext_v2\PluginHealth`, `config.json` kept. Updated by `scripts/vendor-plugin-health.sh [ref]` (or `PLUGIN_HEALTH_DIR=<clone>`).

They live under `src/` (not `lib/` as in the other Supertext plugins) because Drupal autoloads only a module's `src/` when the module isn't installed with Composer. Never edit the copies: fix the SDK or Plugin Health in their repositories, re-run the script, run the tests, and add a CHANGELOG entry. PHPStan skips them.

## Supertext Plugin Health: version reports, key check, ping

`Api\Reporting` (no Drupal classes) runs Plugin Health's `InstallationReporter` with the SDK's v2 key check; `Service\ReportingService` gives it Drupal's values and keeps the state in State (`tmgmt_supertext_v2.reporter`).

- Plugin `Drupal-Supertext-Translation-v2`, system `Drupal` with `\Drupal::VERSION`, the module version from the info file, `sdk_version`, site URL = the public address or the front page's absolute URL, callback = `/tmgmt-supertext/ping`.
- When: `afterSettingsSaved` (provider saved, settings page saved), `onRequest` once per request after the response (after submitting a job), `authenticationFailed` (401/403 from Supertext), `testConnection` (*Test connection*), `sendExtensions` (*Send configuration to Supertext*: enabled and disabled contributed modules, without core and this module, plus each language with its Supertext code). All keys of all Supertext providers are checked.
- Setting `version_reports` (on by default); `SUPERTEXT_VERSION_REPORTS` wins; `SUPERTEXT_REPORT_URL` sends reports elsewhere (tests: the stand-in's `POST /report`). Nothing here ever throws.

## Local development

```bash
scripts/ci-site.sh                              # Drupal 11 + TMGMT + this module (path repository) in ../drupal-site, SQLite
node tests/stand-in/stand-in.mjs &              # Supertext API v2 stand-in on http://127.0.0.1:8766/v1/
cd ../drupal-site
export SUPERTEXT_API_URL=http://127.0.0.1:8766/v1/ SUPERTEXT_API_KEY_V2=st_live_stand_in \
       SUPERTEXT_ALLOW_PRIVATE_CALLBACK=1 SUPERTEXT_CALLBACK_URL=http://127.0.0.1:8888 SUPERTEXT_VERSION_REPORTS=0
php -S 127.0.0.1:8888 -t "$PWD/web" "$PWD/web/.ht.router.php" &
vendor/bin/drush uli --uri=http://127.0.0.1:8888
```

The stand-in (`tests/stand-in/stand-in.mjs`, Node 22, no dependencies) answers `GET account`, the webhook endpoints, AI files and fused files; "translations" put `[<target>] ` (`[<target> ✓]` for Verification/Optimisation) in front of each segment; finished jobs (AI after `AI_DELAY` ms, fused after `FUSED_DELAY` ms or `POST /__stand-in/complete/<id>`) call every subscribed webhook, signed like Supertext. `GET /__stand-in/stats` shows the webhooks and deliveries. A file containing `STAND-IN:error` fails.

## Tests

- **Unit** (`tests/src/Unit`, no Drupal needed): PHPUnit 11 from anywhere, e.g. `composer require --working-dir=/tmp/tools phpunit/phpunit:^11.5`, then `PHPUNIT_AUTOLOAD=/tmp/tools/vendor/autoload.php php /tmp/tools/vendor/bin/phpunit` (`tests/bootstrap.php` autoloads the module's classes itself). PHPUnit isn't a dev requirement of the module: Drupal core's own PHPUnit constraints clash with it. The translation file round trip and markup check, language codes, webhook secret and signature, Plugin Health (one `extensions` report with the languages, nothing while reports are off, the key check against `account`), prices, and the interface translations (`TranslationsTest`: every string of the code in de/fr/it, the same placeholders and links in every language).
- **End to end** (`tests/e2e`): `setup.php` prepares a site (languages, Article, a sample node, the provider with the mapping en → en-US, de → de-CH, fr → fr-CH and the key from `SUPERTEXT_API_KEY_V2`); `flow.php -- <service> <target> [seconds]` creates a job for node 1, submits it, waits for the translation (the webhook, or `WAIT_MODE=fetch`), checks that it arrived with the link intact, accepts it and checks the node's translation.

## Docs screenshots

`tests/docs/screenshots.mjs` (Playwright) takes `docs/images/*.png` from a site made by `scripts/ci-site.sh`: provider settings, language mapping, the Supertext page, Drupal's languages, the Content list's bulk action and its target-language form, the checkout with AI and with Optimisation and its price (only quoted, never ordered: with a real key that would be paid), the jobs list, the AI job in progress and delivered (waiting up to 300 s, clicking *Fetch translation* where no callback can arrive), the review and the translated page. The callback address is shown as `https://www.example.com/…`. In CI it runs with the secret `SUPERTEXT_API_KEY_V2` (real translations); without it against the stand-in.

```bash
cd tests/docs && npm ci && npx playwright install chromium
LOGIN_URL="$(cd ../../../drupal-site && vendor/bin/drush uli --uri=http://127.0.0.1:8888)" node screenshots.mjs
```

## Code quality and security checks

- **OpenSSF Best Practices badge** ([project 17927](https://www.bestpractices.dev/projects/17927), badge in the README): a self-assessment on bestpractices.dev, edited by Remy's GitHub account. It points to `CONTRIBUTING.md`, `SECURITY.md`, the tests, CI and these checks; when one of them changes, update the answers there too.
- `.github/workflows/ci.yml`: unit tests on PHP 8.2–8.5, PHPStan level 5 (`phpstan.neon`, baseline `phpstan-baseline.neon`) in a Drupal site with `mglaman/phpstan-drupal`, and the end-to-end run against the stand-in with real callbacks (AI, Verification, Optimisation, and AI with *Fetch translation*).
- `.github/workflows/e2e.yml`: the live API (secret `SUPERTEXT_API_KEY_V2`): an AI translation end to end (fetched: GitHub's runner can't be called back), then the docs screenshots; changed images are committed to `main`. All plugin repos share one key, rate-limited per second: push E2E-starting changes to several repos at least 3 minutes apart; a `RATE_LIMIT_EXCEEDED` failure is a collision, rerun it alone.
- `.github/workflows/checks.yml` (actionlint and zizmor on every push and pull request, dependency review on pull requests), `links.yml` (lychee weekly and on docs changes; broken links open the issue "Broken links in the docs"; exclusions in `.lycheeignore`), `scorecard.yml`, `support-triage.yml` (support requests from integrations.supertext.com, label `support`), `dependabot-merge.yml` (see below), `release.yml`. Actions are pinned to commit SHAs; checkouts use `persist-credentials: false`; workflows default to `permissions: contents: read`.
- On GitHub: Dependabot alerts, private vulnerability reporting, secret scanning with push protection, CodeQL default setup, ruleset "Protect main".

## Dependency updates

Dependabot (`.github/dependabot.yml`) opens weekly pull requests for Composer (the Drupal constraints; `composer.json` names packages.drupal.org so they resolve), npm in `tests/docs` (Playwright) and GitHub Actions, minor and patch grouped. `dependabot-merge.yml` merges minor and patch package updates once every other check passed; GitHub Actions updates and majors stay for a person. Drupal core and TMGMT aren't locked here: the module declares `^10.3 || ^11` and `drupal/tmgmt ^1.20`, CI builds against the newest.

## Releasing

1. Move the *Unreleased* entries in `CHANGELOG.md` under a new `## X.Y.Z — YYYY-MM-DD` heading (keep an empty *Unreleased* above).
2. Set `version: 'X.Y.Z'` in `tmgmt_supertext_v2.info.yml` (the version file in `release.yml`'s `VERSION_FILES`; the settings page shows it and links to the release).
3. Push to `main`. `release.yml` tags `vX.Y.Z` and creates the GitHub release with the CHANGELOG section (0.x as pre-releases). Never tag by hand.

## Known limitations / roadmap

- TMGMT's `#escape` placeholders (protected strings inside texts) aren't passed to Supertext as protected; the text around them is translated as usual.
- Verification and Optimisation orders can't be cancelled through the API.
- The live API v2 sometimes ends a short plain text with a full stop it didn't have (first live run, 4 December 2026: the title *Welcome to our Swiss bakery* came back as *Willkommen in unserer Schweizer Bäckerei.*). The review step catches it; to report to Supertext / handle in the SDK if it recurs.
- Not on drupal.org yet; installed from GitHub (Composer VCS repository or release archive).
