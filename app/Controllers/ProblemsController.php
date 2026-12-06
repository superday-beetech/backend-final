<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Enum\ApiErrorCode;
use App\Libraries\ProblemResponder;
use CodeIgniter\HTTP\ResponseInterface;

class ProblemsController extends BaseController
{
    private const VIEW_NAMESPACE = 'problems/';
    private const CACHE_TTL      = 86400; // 1 hari, dokumen statis

    public function show(string $code): ResponseInterface
    {
        $normalized = $this->normalizeCode($code);
        $errorCode  = ApiErrorCode::tryFrom($normalized);

        if ($errorCode === null) {
            $this->logUnknownCode($code);

            return (new ProblemResponder($this->response))
                ->unknown($code, "Kode error '{$code}' tidak dikenal.");
        }

        $viewName = self::VIEW_NAMESPACE . strtolower($errorCode->value);

        // Defense-in-depth: pastikan view benar-benar ada.
        if (! is_file(APPPATH . 'Views/' . $viewName . '.php')) {
            log_message('error', 'Problem view missing for code {code}', [
                'code' => $errorCode->value,
            ]);

            return (new ProblemResponder($this->response))
                ->fromEnum($errorCode, 'Dokumentasi untuk problem ini belum tersedia.');
        }

        $body = view($viewName, [
            'code'  => $errorCode,
            'title' => $errorCode->defaultTitle(),
        ]);

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Cache-Control', 'public, max-age=' . self::CACHE_TTL)
            ->setHeader('ETag', '"' . md5($body) . '"')
            ->setBody($body);
    }

    /**
     * Normalisasi: trim, lowercase, underscore→dash.
     * Aman untuk input seperti " validation-error " atau "VALIDATION_ERROR".
     */
    private function normalizeCode(string $code): string
    {
        return strtolower(str_replace('_', '-', trim($code)));
    }

    private function logUnknownCode(string $code): void
    {
        // Rate-limit log untuk cegah flooding (mis. bot scan).
        // Gunakan cache sebagai counter sederhana.
        $key = 'unknown_problem:' . md5($code);
        $ttl = 300;

        if (cache($key) === null) {
            log_message('notice', 'Unknown problem code requested: {code}', [
                'code' => substr($code, 0, 64),
            ]);
            cache()->save($key, 1, $ttl);
        }
    }
}
