<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Service;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\tmgmt_supertext_v2\PluginHealth\KeyCheck;
use Drupal\tmgmt_supertext_v2\Sdk\Files\TranslationFileError;
use Drupal\tmgmt_supertext_v2\Sdk\V2\SupertextException;

/**
 * Errors from the Supertext API, the translation file and the key check in the user's language.
 */
final class Messages {

  use StringTranslationTrait;

  public function __construct(TranslationInterface $stringTranslation) {
    $this->stringTranslation = $stringTranslation;
  }

  public function of(\Throwable $e): string {
    if ($e instanceof TranslationFileError) {
      return (string) $this->t('Supertext returned a file the module can’t read (@code).', ['@code' => $e->errorCode]);
    }
    if ($e instanceof \UnexpectedValueException && $e->getMessage() === 'wrong_reference') {
      return (string) $this->t('Supertext returned the file of another translation.');
    }
    if (!$e instanceof SupertextException) {
      return (string) $this->t('Could not reach Supertext: @message', ['@message' => $e->getMessage()]);
    }
    $links = $this->links();
    return (string) match ($e->errorCode) {
      SupertextException::MISSING_API_KEY => $this->t('No Supertext API key is set. No Supertext account yet? Create one at @signup. Generate your API key at @apikey (platform.supertext.com → Settings → Integrations → API keys).', $links),
      SupertextException::AUTHENTICATION_FAILURE => $this->t('Supertext rejected the API key. Check it in the settings of the Supertext provider. No Supertext account yet? Create one at @signup. Generate your API key at @apikey (platform.supertext.com → Settings → Integrations → API keys).', $links),
      SupertextException::INSUFFICIENT_CREDIT => $this->t('Your Supertext credit is used up. Please top up your Supertext workspace.'),
      SupertextException::INVALID_REQUEST => $this->t('Supertext refused the request. Check the Supertext language and the form of address in the remote languages mappings of the Supertext provider. (@detail)', ['@detail' => $e->detail ?? $e->apiErrorCode ?? '']),
      SupertextException::UNSUPPORTED_LANGUAGE => $this->t('The language @language has no Supertext language yet. Map it in the remote languages mappings of the Supertext provider.', ['@language' => $e->detail ?? '?']),
      SupertextException::NOT_FOUND => $this->t('Supertext no longer knows this translation.'),
      SupertextException::PAYLOAD_TOO_LARGE => $this->t('The content is too large for Supertext to translate in one go.'),
      SupertextException::TOO_MANY_REQUESTS => $this->t('Too many requests to Supertext. Please try again shortly.'),
      SupertextException::SERVICE_UNAVAILABLE => $this->t('The Supertext service is currently unavailable. Please try again later.'),
      SupertextException::TRANSPORT_ERROR => $this->t('Could not reach Supertext: @message', ['@message' => $e->getMessage()]),
      SupertextException::TRANSLATION_ERROR => $this->t('Supertext could not translate the document. @detail', ['@detail' => $e->detail ?? '']),
      SupertextException::FILE_DELETED => $this->t('The document was deleted at Supertext before it could be downloaded.'),
      default => $this->t('Supertext answered with an error (@code@status).', ['@code' => $e->apiErrorCode ?? $e->errorCode, '@status' => $e->status !== NULL ? ', HTTP ' . $e->status : '']),
    };
  }

  /** The key check's result for the settings page (HTML with links in a new tab). */
  public function keyCheck(?KeyCheck $check): MarkupInterface|string {
    if ($check === NULL) {
      return '';
    }
    $links = [
      ':signup' => Settings::SIGNUP_URL,
      ':apikey' => Settings::API_KEY_URL,
    ];
    return match ($check->status) {
      KeyCheck::OK => $this->t('API key checked: the connection to Supertext works.'),
      KeyCheck::INVALID => $this->t('Supertext rejected the API key. Check that you copied the whole key, or generate a new one at <a href=":apikey" target="_blank" rel="noopener">platform.supertext.com → Settings → Integrations → API keys</a>. No Supertext account yet? Create one at <a href=":signup" target="_blank" rel="noopener">platform.supertext.com</a>.', $links),
      KeyCheck::MISSING => $this->t('No API key is set yet. No Supertext account yet? Create one at <a href=":signup" target="_blank" rel="noopener">platform.supertext.com</a>. Generate your API key at <a href=":apikey" target="_blank" rel="noopener">platform.supertext.com → Settings → Integrations → API keys</a>.', $links),
      KeyCheck::UNREACHABLE => $this->t('The API key couldn’t be checked because Supertext can’t be reached. The settings are saved; check again later.'),
      default => $this->t('The API key couldn’t be checked: Supertext answered with an error (@status). The settings are saved; check again later.', ['@status' => (string) ($check->httpStatus ?? '?')]),
    };
  }

  /** @return array<string, string> */
  private function links(): array {
    return ['@signup' => Settings::SIGNUP_URL, '@apikey' => Settings::API_KEY_URL];
  }

}
