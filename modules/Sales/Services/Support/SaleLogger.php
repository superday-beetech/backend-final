<?php

declare(strict_types=1);

namespace Modules\Sales\Services\Support;

/**
 * Pembungkus log_message dengan konteks JSON + request_id.
 * Body identik dengan SalesService::logEvent() sebelumnya.
 */
final class SaleLogger
{
    public function event(
        string $event,
        array $context = [],
        string $level = 'info'
    ): void {
        $requestId = $_SERVER['HTTP_X_REQUEST_ID'] ?? null;

        if (is_string($requestId) && $requestId !== '') {
            $context['request_id'] = $requestId;
        }

        log_message(
            $level,
            $event . ' ' . json_encode(
                $context,
                JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_PARTIAL_OUTPUT_ON_ERROR
            )
        );
    }
}
