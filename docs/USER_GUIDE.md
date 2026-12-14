# User guide — Supertext for Drupal (TMGMT)

For editors: how to translate content with Supertext in Drupal's Translation Management Tool (TMGMT), what the three services do, and how to review the result. Setting up the provider is in the [installation guide](INSTALLATION.md).

## The three services

| Service | What happens | When it's ready | Price |
| --- | --- | --- | --- |
| **AI translation** | Supertext's AI translates the texts. | In a few minutes. | Billed per use from your Supertext workspace. |
| **Expert review** (Verification) | A Supertext expert checks and corrects your translation. | As shown at checkout (usually within a day). | Shown at checkout before you order. |
| **Expert review** with **Optimise your review** ticked (Optimisation) | A more detailed review with stylistic fixes, following your **briefing**: tone, audience or brand voice. | As shown at checkout. | Shown at checkout before you order. |

You only see the expert reviews if you have the permission *Order expert reviews from Supertext*.

## Translate content

1. Pick the content, in one of these ways:
   - **Content** (the usual content list): tick the pages and articles, choose the action **Request translation** and click **Apply to selected items**. Then tick the languages to translate into and click **Request translation**. One job is made per language, with all the selected content in it.

     ![The Content list with a page ticked and the action Request translation](images/12-content-bulk-action.png)

     ![The target languages for the selected content](images/13-request-translation.png)

   - **Translation → Sources**: tick the content and click **Request translation** (or add it to the **Cart** and request several languages at once).
   - A page's **Translate** tab.
2. On the job page, choose the target language and the provider **Supertext**. Under **Checkout settings** choose the service:

   ![Checkout settings with AI translation selected](images/05-checkout-ai.png)

   - **Form of address**: formal or informal, where Supertext offers it for the target language (German, French, Italian and others). *Default* lets Supertext decide.
3. For **Expert review**: the price, the number of words and the expected delivery appear by themselves and follow your choices. Tick **Optimise your review** if you want it: its price shows right away. Then write the briefing in the box *Brief your reviewer on your tone, audience or brand voice*; you need it to submit. Expert reviews are paid from your Supertext workspace as soon as you submit:

   ![Checkout settings with Expert review, Optimise your review, a briefing and the price](images/06-checkout-optimisation.png)

   If you submit several jobs at once (*Submit all … translation jobs with the same settings*), each job is a separate order with its own price.
4. Click **Submit to provider**.

The job is now *Active*. You can leave the page: when Supertext has finished, the site is called back and the translation is added to the job by itself.

![The jobs list with the job to German in progress](images/07-jobs.png)

## While Supertext is working

The job page shows the service, the status, the price and the expected delivery under **Supertext translation job information**:

![A job while Supertext is working on it](images/08-job-in-progress.png)

If your site can't be reached by Supertext (a local or intranet site), the page says so. Then click **Fetch translation** when Supertext has finished. You can click it any time; *Supertext is still working on it* means just that.

## Review and accept

When the translation has arrived, the job's messages say *The translation was received from Supertext* and the item is ready for review:

![A job with the translation received from Supertext](images/09-job-delivered.png)

Click **Review** to compare source and translation field by field, correct what you like and click **Save as completed**. The translation is then saved into the content:

![Reviewing the translation of a job item](images/10-review.png)

![The translated page](images/11-translated-page.png)

If your administrator turned on *Auto accept finished translations*, this step is skipped and the translation goes into the content at once.

## What is translated

Everything the job contains: TMGMT decides which fields of the content go into a job (translatable text fields, and Paragraphs or other embedded content where TMGMT is set to include them). Each text field is sent to Supertext as a whole, so sentences with bold words, links and lists are translated in context. The translation may only use the formatting and links of the source: Supertext can't add scripts or other markup.

Not translated: images and files themselves, URL aliases (Drupal or Pathauto create them for the new translation) and fields that aren't translatable.

## Messages

| Message | What it means |
| --- | --- |
| *Sent to Supertext for AI translation* / *Ordered an expert review* / *Ordered an optimised expert review from Supertext* | The job is at Supertext; the translation arrives by itself. |
| *Supertext can't call this site back …* | Use **Fetch translation** when Supertext has finished. |
| *The translation was received from Supertext* | Ready for review. |
| *… texts were left out* | Some texts came back incomplete or with changed formatting; they stay untranslated. Translate them in the review. |
| *An optimised review needs a briefing for your reviewer* | Write a briefing; the price and the order need it. |
| *The language … has no Supertext language yet* | Ask your administrator to map the language in the Supertext provider. |
| *Supertext rejected the API key* / *Your Supertext credit is used up* | Ask your administrator. |
| *Supertext could not complete the translation* | Supertext couldn't translate this job; the job is rejected. Resubmit it or contact Supertext. |
| *An expert review can't be cancelled here* | Ordered work can only be cancelled by Supertext: contact them. AI translations can be aborted with **Abort job**. |
