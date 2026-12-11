# Changelog

All notable changes to this module. Versions follow [Semantic Versioning](https://semver.org/).

## Unreleased

- Fixed: with a public address set (`SUPERTEXT_CALLBACK_URL`, as in the Railway demo), the version report gave Supertext Plugin Health the wrong ping address (`/supertext-translation/ping` instead of `/tmgmt-supertext/ping`), so the Commando Center's ping got a 404.
- The key on the server is read from `SUPERTEXT_API_KEY_V2` (the older `SUPERTEXT_API_KEY` still works), and from `SUPERTEXT_API_KEY_V2_STAGING` / `SUPERTEXT_API_KEY_V2_TESTING` for a provider on the staging or testing API, so the variable names say which key it is. The demo uses them too.
- First version: Supertext as a provider for Drupal's Translation Management Tool (TMGMT), on the Supertext API v2 only.
- Three services at checkout: AI translation, *Expert review* (Verification: a Supertext expert checks and corrects the translation) and, as on Supertext's platform, the additional service *Optimise your review* (Optimisation: a more detailed review with stylistic fixes, with a briefing); price, words and expected delivery shown before ordering, with a required order confirmation. Form of address per job.
- Finished translations arrive by callback for every service (signed Supertext webhooks, registered automatically per API key and site address); *Fetch translation* on the job for sites Supertext can't reach.
- Whole rich-text fields are translated in context; only the source's markup is accepted back.
- Language mapping through TMGMT's remote languages mappings, with Supertext's codes suggested.
- Continuous jobs (AI translation).
- Supertext Plugin Health: version reports, API key check, ping, *Send configuration to Supertext*; settings page under Translation → Settings → Supertext with the module's version.
- Interface in English, German, French and Italian.
- Demo on Railway (`demo/`): Drupal 11 with TMGMT and the module, languages de/fr/it, sample content, demo accounts from variables, callbacks over the demo's public https address.
