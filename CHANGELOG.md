# Changelog

All notable changes to this module. Versions follow [Semantic Versioning](https://semver.org/).

## Unreleased

- Changed: version reports and the ping answer name the plugin by its slug, `drupal-supertext-translation-v2`: the GitHub repository name in lower case, the identifier Supertext uses for it everywhere (admin plane, platform-api, Plugin Health). It sent `Drupal-Supertext-Translation-v2` before; Plugin Health maps the old name, so the installation keeps its history. Requests to the Supertext API keep their User-Agent.
- Fixed: the API key help, the key check and the "no API key" / "key rejected" messages linked to the classic supertext.com pages. They now point to the platform API: create an account at https://platform.supertext.com/en/signup and generate the workspace key at https://platform.supertext.com/en/settings/integrations (platform.supertext.com → Settings → Integrations → API keys).
- New: bulk action **Request translation** on the Content list. Tick pages and articles, pick the target languages, and the jobs (one per language, with all the selected content) go to TMGMT's checkout. Existing sites get the action with `drush updatedb`.
- Changed: the price of an expert review appears by itself and follows the choices (service, *Optimise your review*, the briefing); the *Get price* button is gone. With *Optimise your review* ticked the price shows at once, before the briefing is written.
- Changed: no more confirmation checkbox *I order this from Supertext* before ordering an expert review; the permission *Order expert reviews from Supertext* decides who may order.
- Fixed: with a public address set (`SUPERTEXT_CALLBACK_URL`, as in the Railway demo), the version report gave Supertext Plugin Health the wrong ping address (`/supertext-translation/ping` instead of `/tmgmt-supertext/ping`), so the Commando Center's ping got a 404.
- The key on the server is read from `SUPERTEXT_API_KEY_V2` (the older `SUPERTEXT_API_KEY` still works), and from `SUPERTEXT_API_KEY_V2_STAGING` / `SUPERTEXT_API_KEY_V2_TESTING` for a provider on the staging or testing API, so the variable names say which key it is. The demo uses them too.
- First version: Supertext as a provider for Drupal's Translation Management Tool (TMGMT), on the Supertext API v2 only.
- Three services at checkout: AI translation, *Expert review* (Verification: a Supertext expert checks and corrects the translation) and, as on Supertext's platform, the additional service *Optimise your review* (Optimisation: a more detailed review with stylistic fixes, with a briefing); price, words and expected delivery shown before ordering. Form of address per job.
- Finished translations arrive by callback for every service (signed Supertext webhooks, registered automatically per API key and site address); *Fetch translation* on the job for sites Supertext can't reach.
- Whole rich-text fields are translated in context; only the source's markup is accepted back.
- Language mapping through TMGMT's remote languages mappings, with Supertext's codes suggested.
- Continuous jobs (AI translation).
- Supertext Plugin Health: version reports, API key check, ping, *Send configuration to Supertext*; settings page under Translation → Settings → Supertext with the module's version.
- Interface in English, German, French and Italian.
- Demo on Railway (`demo/`): Drupal 11 with TMGMT and the module, languages de/fr/it, sample content, demo accounts from variables, callbacks over the demo's public https address.
