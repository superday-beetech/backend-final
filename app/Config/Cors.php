<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Cross-Origin Resource Sharing (CORS) Configuration
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
 */
class Cors extends BaseConfig
{
    // app/Config/Cors.php
    public function __construct()
    {
        parent::__construct();
        $env = env('cors.allowedOrigins');

        if ($env === null || trim($env) === '') {
            if (ENVIRONMENT === 'production') {
                throw new \RuntimeException(
                    'cors.allowedOrigins wajib di-set di .env untuk production'
                );
            }
            $env = 'http://localhost:5173,http://127.0.0.1:5173,https://cakra.test';
        }
        $origins = array_values(array_filter(array_map('trim', explode(',', $env)), static function (string $o): bool {
            // Hanya origin valid: scheme://host[:port], tanpa path/trailing slash
            return preg_match('#^https?://[a-z0-9.\-]+(:\d+)?$#i', $o) === 1;
        }));
        $this->default['allowedOrigins'] = $origins;
        if ($origins === [] || count($origins) !== count(array_filter(array_map('trim', explode(',', $env)))) {
            log_message(
                'critical',
                '[CORS] Sebagian atau seluruh cors.allowedOrigins tidak valid dan diabaikan. '
                . 'Format: scheme://host[:port] tanpa path/garis miring akhir. Nilai: ' . $env
            );
        }
        $this->default['allowedOriginsPatterns'] = [];

        $this->default['supportsCredentials'] = true;

        $this->default['allowedHeaders'] = [
            'Content-Type',
            'Accept',
            'Authorization',
            'X-Organization-Id',
            'X-Organization-Unit-Id',
            'X-Request-ID',
            'X-Requested-With',
            'X-CSRF-TOKEN',
            'X-ACN-Device-Key',
            'X-ACN-Device-Token',
            'Idempotency-Key',
        ];

        $this->default['exposedHeaders'] = [
            'X-Request-ID',
            'Retry-After',
        ];

        $this->default['allowedMethods'] = [
            'GET',
            'POST',
            'PUT',
            'PATCH',
            'DELETE',
            'OPTIONS',
            'HEAD',
        ];

        $this->default['maxAge'] = 7200;
    }

    /**
     * @var array{
     *      allowedOrigins: list<string>,
     *      allowedOriginsPatterns: list<string>,
     *      supportsCredentials: bool,
     *      allowedHeaders: list<string>,
     *      exposedHeaders: list<string>,
     *      allowedMethods: list<string>,
     *      maxAge: int,
     *  }
     */
    public array $default = [
        'allowedOrigins' => [],
        'allowedOriginsPatterns' => [],
        'supportsCredentials' => false,
        'allowedHeaders' => [],
        'exposedHeaders' => [],
        'allowedMethods' => [],
        'maxAge' => 7200,
    ];
}
