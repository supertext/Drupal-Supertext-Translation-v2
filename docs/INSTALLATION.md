# Installation guide — Supertext for Drupal (TMGMT)

For site administrators: requirements, installation, the API key, the language mapping, callbacks, all settings and troubleshooting. Editors find the day-to-day work in the [user guide](USER_GUIDE.md).

## Requirements

- Drupal 10.3 or 11, PHP 8.2 or newer with the `sodium` extension (standard in PHP).
- The [Translation Management Tool (TMGMT)](https://www.drupal.org/project/tmgmt) 1.20 or newer, with *Content Entity Source* (`tmgmt_content`) or the other sources you want to translate.
- Drupal's *Language* and *Content translation* modules, at least two languages, and translation enabled for the content types you want to translate.
- A Supertext account and an API key (a workspace key starting with `st_live_`). No Supertext account yet? Create one at [platform.supertext.com](https://platform.supertext.com/en/signup). Generate your API key at [platform.supertext.com → Settings → Integrations → API keys](https://platform.supertext.com/en/settings/integrations).
- For finished translations to arrive by themselves: the site must be reachable by Supertext at a public **https** address (see [Callbacks](#callbacks)). Outgoing connections to `api-platform.supertext.com` and, with version reports on, `pluginhealth.supertext.com` must be allowed.

## Install

With Composer (the bundled Supertext SDK comes with the module; nothing else to install):

```bash
composer config repositories.supertext-tmgmt vcs https://github.com/supertext/Drupal-Supertext-Translation-v2
composer require supertext/tmgmt_supertext_v2
drush en tmgmt_supertext_v2
```

Or download a release from GitHub, unpack it into `modules/contrib/tmgmt_supertext_v2` and enable *Supertext (TMGMT, API v2)* under *Extend*.

When the module is enabled, TMGMT creates a provider called **Supertext** (Translation → Providers). The module's interface is available in English, German, French and Italian; with Drupal's *Interface translation* module on, the German, French and Italian texts are imported with the module.

## Update

```bash
composer update supertext/tmgmt_supertext_v2
drush updb && drush cr
```

## Uninstall

Finish or abort open Supertext jobs first (an expert review can't be cancelled from Drupal; contact Supertext). Then `drush pmu tmgmt_supertext_v2`. The module removes its settings and its stored callback registration; jobs and translations stay in TMGMT.

## Set up the provider

Go to **Translation → Providers → Supertext → Edit**.

![The Supertext provider's settings: API key and Supertext API](images/01-provider-settings.png)

| Setting | What it does |
| --- | --- |
| **API key** | Your Supertext workspace key. It is checked when you save; a key Supertext rejects is not saved. The field stays empty after saving (a saved key is kept until you enter a new one). Instead of saving it in Drupal you can set `SUPERTEXT_API_KEY_V2` in the server's environment (`SUPERTEXT_API_KEY_V2_STAGING` for a provider on the staging API): providers without a key use it. |
| **Supertext API** | *Live* unless Supertext asked you to use *Staging* or *Testing*. |
| **Auto accept finished translations** | TMGMT's own option: on, Supertext's translations are saved into the content at once; off (default), they wait in the job for review. |
| **Remote languages mappings** | Which Supertext language each Drupal language is translated into (and from), see below. |

Saving the provider also registers the callback at Supertext (see [Callbacks](#callbacks)) and sends a version report if version reports are on.

You can add more Supertext providers (for example one per Supertext workspace) with **Add provider** and the plugin *Supertext*.

### Language mapping

![Remote languages mappings: English → en-US, French → fr-CH, German → de-CH](images/02-language-mapping.png)

Supertext translates into regional variants (`de-CH`, `de-DE`, `fr-CH`, `en-US`, `pt-BR` …). For each language of the site, choose the Supertext language under **Remote languages mappings**. The module suggests the exact match of the Drupal language code (`de-ch` → `de-CH`) or Supertext's default for the language (`de` → German (Germany), `en` → English (United States), `fr` → French (France)). For translating **from** a language, only the language counts (`de-CH` → `de`).

Your Drupal languages are set up under **Configuration → Regional and language → Languages**:

![Drupal's language list with English, German and French](images/04-languages.png)

Make sure translation is enabled for the content you want to translate (**Configuration → Regional and language → Content language and translation**), and that its text fields are translatable.

## Who may do what

TMGMT's permissions decide who may create and submit translation jobs and accept translations. This module adds one:

| Permission | |
| --- | --- |
| **Order expert reviews from Supertext** | Without it, only *AI translation* is offered at checkout. Expert reviews (Verification and Optimisation) are paid orders from your Supertext workspace, so give it only to people who may spend that money. |

## Callbacks

Supertext calls the site at `https://<your site>/tmgmt-supertext/webhook` when a translation is finished or failed; the module then downloads the translation and adds it to the job. The callback is registered at Supertext automatically (with the first job and when you save the provider), once per API key and site address. Its signing secret is stored encrypted with a key derived from your site's hash salt; calls without a valid signature are refused.

**Translation → Settings → Supertext** shows the address and whether it is reachable:

![The Supertext settings page: providers, key check, callback address and Supertext Plugin Health](images/03-supertext-settings.png)

| Setting | What it does |
| --- | --- |
| **Public address of this site** | Only needed when Supertext must reach the site under another address than the one in your browser, e.g. behind a proxy or in a multisite setup: `https://www.example.com`. Empty: the address of the current request. `SUPERTEXT_CALLBACK_URL` in the server's environment wins. |

Supertext can only call public **https** addresses. On a local, intranet or `http://` site, nothing arrives by itself: editors click **Fetch translation** on the job when Supertext has finished (the job page says so).

## Supertext Plugin Health

| Setting | What it does |
| --- | --- |
| **Send version information to Supertext** | On by default. Sends the site address, the versions of Drupal, PHP and this module, and the result of the API key check to Supertext (`pluginhealth.supertext.com`), so Supertext can tell you about updates and problems. Never the API key or any content. `SUPERTEXT_VERSION_REPORTS=0` (or `1`) in the server's environment overrides it. While it is on, `GET /tmgmt-supertext/ping` answers Supertext's reachability check; off, it answers 404. |
| **Send configuration to Supertext** | Sends the installed contributed modules and the language mapping to Supertext, to help with support. Only by hand, only while version reports are on. |
| **Test connection** | Checks the API keys of all Supertext providers (`GET account`, free of charge). |

The page also shows the module's version and the bundled Supertext SDK's version.

## Environment variables

| Variable | |
| --- | --- |
| `SUPERTEXT_API_KEY_V2` | API key (API v2) for Supertext providers on the live API that have none saved. The older name `SUPERTEXT_API_KEY` still works. |
| `SUPERTEXT_API_KEY_V2_STAGING`, `SUPERTEXT_API_KEY_V2_TESTING` | The same for providers whose *Supertext API* is *Staging* or *Testing* (a live key doesn't work there). |
| `SUPERTEXT_CALLBACK_URL` | Public address of the site for callbacks (overrides the setting). |
| `SUPERTEXT_VERSION_REPORTS` | `0`/`false`/`off`/`no` or `1`/`true`/`on`/`yes`: overrides *Send version information*. |
| `SUPERTEXT_API_URL` | Another API address (tests with the stand-in only). |
| `SUPERTEXT_ALLOW_PRIVATE_CALLBACK` | `1`: registers callbacks also for non-public addresses (tests with the stand-in only). |
| `SUPERTEXT_REPORT_URL` | Sends version reports elsewhere (tests only). |

Variables must be visible to the web server's PHP (the callback runs there), not only to Drush.

## Troubleshooting

| What you see | What to do |
| --- | --- |
| *Supertext rejected the API key* when saving the provider | Copy the whole key again from platform.supertext.com → Settings → Integrations → API keys (it starts with `st_live_`), or generate a new one. |
| *Supertext has no Supertext API key yet* at checkout | Enter the key in the provider's settings, or set `SUPERTEXT_API_KEY_V2` on the server (`SUPERTEXT_API_KEY_V2_STAGING` for a provider on the staging API). |
| *The language … has no Supertext language yet* | Choose a Supertext language for it under the provider's *Remote languages mappings*. |
| *Supertext refused the request* | Usually the form of address: not every language has a formal and informal form. Choose *Default* at checkout. |
| *Your Supertext credit is used up* | Top up your Supertext workspace. |
| Jobs stay *In progress* although Supertext has finished | The site isn't reachable for Supertext: check **Translation → Settings → Supertext** (public https address, firewall, *Public address of this site*). Meanwhile, click **Fetch translation** on the job. Recent log entries are under **Reports → Recent log messages**, type `tmgmt_supertext_v2`. |
| *Supertext delivered, but the translation couldn't be added* | The job's content changed in a way the translation doesn't fit any more, or Supertext returned markup that differs from the source. Fetch again, or resubmit the job. |
| *… texts were left out* | Those texts came back with changed markup or not at all; they stay untranslated in the job. Translate them in the review, or resubmit. |
