<?php

declare(strict_types=1);

namespace App\Libraries\Api;

use App\Enum\ApiErrorCode;

final class ProblemTypeUriResolver
{
    private ?string $base = null;

    public function __construct(?string $base = null)
    {
        $this->base = $base;
    }

    public function for(ApiErrorCode $code): string
    {
        $base = $this->base();
        if ($base === '') {
            // RFC 9457 §4.2: about:blank + title = HTTP phrase.
            return 'about:blank';
        }
        return rtrim($base, '/') . '/' . $code->slug();
    }

    private function base(): string
    {
        if ($this->base !== null) {
            return trim($this->base);
        }
        $config = config('Api');
        return is_object($config) && isset($config->problemTypeBaseUri)
            ? trim((string) $config->problemTypeBaseUri)
            : '';
    }
}
