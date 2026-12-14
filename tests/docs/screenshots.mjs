/**
 * Takes the screenshots in docs/images from a running Drupal test site (tests/e2e/setup.php, the
 * stand-in or the real Supertext API, see docs/DEVELOPER.md → Docs screenshots).
 *
 *   BASE_URL=http://127.0.0.1:8888 LOGIN_URL=<drush uli> node screenshots.mjs
 *
 * It creates its own jobs through the UI: an AI translation into German (submitted, waited for up to
 * 300 s, reviewed and accepted) and an Optimisation into French that is only quoted (never ordered:
 * with a real key that would be paid). The API key never shows (a password field, left empty).
 */
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8888';
const LOGIN = process.env.LOGIN_URL;
const OUT = fileURLToPath(new URL('../../docs/images/', import.meta.url));
const NODE = process.env.NODE_ID ?? '1';
if (!LOGIN) throw new Error('LOGIN_URL (drush uli) is required');
mkdirSync(OUT, { recursive: true });

const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1100, height: 900 } });
// A locator: that element; 'page': the whole page (at most 1600 px high).
const shot = async (name, locator) => {
  if (locator === 'page') {
    const height = Math.min(1600, await page.evaluate(() => document.documentElement.scrollHeight));
    await page.screenshot({ path: OUT + name, fullPage: true, clip: { x: 0, y: 0, width: 1100, height } });
  }
  else {
    // A tall window, so the element fits without scrolling (Claro's fixed sidebar cuts element
    // screenshots of scrolled elements).
    await page.setViewportSize({ width: 1100, height: 3000 });
    await page.evaluate(() => window.scrollTo(0, 0));
    const box = await page.locator(locator).first().boundingBox();
    const pad = 8;
    await page.screenshot({ path: OUT + name, clip: { x: Math.max(0, box.x - pad), y: Math.max(0, box.y - pad), width: box.width + 2 * pad, height: box.height + 2 * pad } });
    await page.setViewportSize({ width: 1100, height: 900 });
  }
  console.log('docs/images/' + name);
};
const go = async (path) => {
  await page.goto(BASE + path);
  await page.waitForLoadState('networkidle');
};

await page.goto(LOGIN);

// Settings of the provider and the language mapping.
await go('/admin/tmgmt/translators/manage/supertext_v2');
await shot('01-provider-settings.png', 'details[data-drupal-selector="edit-settings"]');
await shot('02-language-mapping.png', '[data-drupal-selector="edit-remote-languages-mappings"]');
await go('/admin/tmgmt/supertext');
// The test site's own address is local: show the public form the guide talks about.
await page.evaluate(() => document.querySelectorAll('code').forEach((c) => { c.textContent = c.textContent.replace(/^https?:\/\/[^/]+/, 'https://www.example.com'); }));
await shot('03-supertext-settings.png', 'page');
await go('/admin/config/regional/language');
await shot('04-languages.png', 'page');

// The bulk action on the Content list and its form (target languages); left without submitting.
await go('/admin/content');
await page.locator('tr:has(td:text-is("English")) input[name^="node_bulk_form"]').first().check();
await page.locator('select[name="action"]').selectOption('tmgmt_supertext_v2_request_translation');
await shot('12-content-bulk-action.png', 'form[id^="views-form-content"]');
await page.getByRole('button', { name: 'Apply to selected items' }).click();
await page.waitForLoadState('networkidle');
await shot('13-request-translation.png', 'form#tmgmt-supertext-v2-request-translation, form[data-drupal-selector="tmgmt-supertext-v2-request-translation"]');

// Request a translation: the Sources page, then the checkout.
async function newJob(target) {
  await go('/admin/tmgmt/sources');
  await page.locator(`input[type="checkbox"][value$=":${NODE}"], tr:has-text("Welcome") input[type="checkbox"]`).first().check();
  await page.locator('select[name="target_language[]"], select[data-drupal-selector="edit-target-language"]').first().selectOption(target).catch(() => {});
  await page.getByRole('button', { name: /Request translation/ }).first().click();
  await page.waitForLoadState('networkidle');
}

await newJob('de');
await shot('05-checkout-ai.png', 'details[data-drupal-selector="edit-translator-wrapper"], #tmgmt-ui-translator-wrapper');
await page.getByRole('button', { name: 'Submit to provider' }).click();
await page.waitForLoadState('networkidle');

// Expert review, optimised (Supertext's Optimisation): briefing and price.
await newJob('fr');
await page.getByLabel('Expert review', { exact: true }).check();
await page.waitForLoadState('networkidle');
await page.waitForTimeout(500);
await page.getByLabel('Optimise your review').check();
await page.waitForLoadState('networkidle');
await page.waitForTimeout(500);
await page.getByPlaceholder('Brief your reviewer on your tone, audience or brand voice').fill('Warm, friendly tone for families. Keep product names in English.');
// Leaving the briefing fetches the price (no button). Wait for the quote itself: before that the price
// area holds "Enter the briefing to get the price.", so waiting for any paragraph there would be too early.
await page.getByPlaceholder('Brief your reviewer on your tone, audience or brand voice').press('Tab');
await page.evaluate(() => document.activeElement?.blur());
await page.waitForFunction(
  () => !document.querySelector('.ajax-progress') && document.querySelector('.tmgmt-supertext-price strong, .tmgmt-supertext-price .messages--error'),
  null,
  { timeout: 120000 },
);
if (await page.locator('.tmgmt-supertext-price .messages--error').count()) {
  throw new Error(`No price for the Optimisation screenshot: ${await page.locator('.tmgmt-supertext-price .messages--error').innerText()}`);
}
await shot('06-checkout-optimisation.png', 'details[data-drupal-selector="edit-translator-wrapper"], #tmgmt-ui-translator-wrapper');
// Only the (free) quote: an order would be paid with a real key. The job stays unprocessed.

// The job while Supertext works, then with the translation.
await go('/admin/tmgmt/jobs');
await shot('07-jobs.png', 'page');
// The AI translation into German.
const first = await page.locator('tr:has-text("German") a[href*="/admin/tmgmt/jobs/"]').first().getAttribute('href');
await go(first);
await shot('08-job-in-progress.png', 'page');
const deadline = Date.now() + 300_000;
while (Date.now() < deadline) {
  await go(first);
  if (await page.getByText('The translation was received from Supertext.').count()) break;
  const fetchButton = page.getByRole('button', { name: 'Fetch translation' });
  if (await fetchButton.count()) {
    await fetchButton.click();
    await page.waitForLoadState('networkidle');
  }
  await page.waitForTimeout(5000);
}
await shot('09-job-delivered.png', 'page');
const review = await page.locator('a[href*="/admin/tmgmt/items/"]').first().getAttribute('href');
await go(review);
await shot('10-review.png', 'page');
await page.getByRole('button', { name: /Save as completed/ }).click();
await page.waitForLoadState('networkidle');
await go(`/de/node/${NODE}`);
await shot('11-translated-page.png', 'page');
await browser.close();
