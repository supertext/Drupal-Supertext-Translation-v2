<?php

/**
 * @file
 * Prepares a fresh Drupal site for the module's end-to-end run (drush php:script):
 * languages en/de/fr, a translatable Article with a body, one sample node and a Supertext provider
 * whose key comes from SUPERTEXT_API_KEY_V2 (empty in the settings, so the key never lands in config).
 */

declare(strict_types=1);

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\language\Entity\ContentLanguageSettings;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\tmgmt\Entity\Translator;

if (!NodeType::load('article')) {
  NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
}
if (!FieldStorageConfig::loadByName('node', 'body')) {
  FieldStorageConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'type' => 'text_with_summary'])->save();
}
if (!FieldConfig::loadByName('node', 'article', 'body')) {
  FieldConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'bundle' => 'article', 'label' => 'Body'])->save();
}
\Drupal::service('entity_display.repository')->getViewDisplay('node', 'article')->setComponent('body', ['type' => 'text_default', 'label' => 'hidden'])->save();
\Drupal::service('entity_display.repository')->getFormDisplay('node', 'article')->setComponent('body', ['type' => 'text_textarea_with_summary'])->save();
foreach (['de', 'fr'] as $langcode) {
  if (!ConfigurableLanguage::load($langcode)) {
    ConfigurableLanguage::createFromLangcode($langcode)->save();
  }
}
ContentLanguageSettings::loadByEntityTypeBundle('node', 'article')->setLanguageAlterable(TRUE)->save();
\Drupal::service('content_translation.manager')->setEnabled('node', 'article', TRUE);
FieldConfig::loadByName('node', 'article', 'body')->setTranslatable(TRUE)->save();
\Drupal::service('router.builder')->rebuild();

$node = Node::create([
  'type' => 'article',
  'langcode' => 'en',
  'title' => 'Welcome to our Swiss bakery',
  'body' => [
    'value' => '<p>We bake <strong>fresh bread</strong> every morning. Visit our <a href="/shop">shop</a> in Zurich.</p><ul><li>Sourdough</li><li>Croissants</li></ul>',
    'format' => 'basic_html',
  ],
  'status' => 1,
]);
$node->save();

// TMGMT creates a provider for every new provider plugin (`supertext_v2`); configure that one.
$translator = Translator::load('supertext_v2') ?? Translator::create(['name' => 'supertext_v2', 'label' => 'Supertext', 'plugin' => 'supertext_v2']);
$translator->setSetting('api_key', '');
$translator->setSetting('environment', 'live');
$translator->set('remote_languages_mappings', ['en' => 'en-US', 'de' => 'de-CH', 'fr' => 'fr-CH']);
$translator->setAutoAccept(FALSE);
$translator->save();
echo "node {$node->id()}\n";
