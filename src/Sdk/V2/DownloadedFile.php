<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Sdk\V2;

/** A downloaded document; the file name comes from Content-Disposition when present. */
final class DownloadedFile
{
    public function __construct(
        public readonly string $content,
        public readonly ?string $filename,
    ) {
    }
}
