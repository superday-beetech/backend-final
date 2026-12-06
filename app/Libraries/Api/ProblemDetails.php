<?php

declare(strict_types=1);

namespace App\Libraries\Api;

use App\Enum\ApiErrorCode;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Single response factory for ACN API errors (RFC 9457).
 *
 * Domain/services should throw DomainException; HTTP layers should call
 * this factory. Never pass internal exception messages to this class.
 */
final class ProblemDetails
{
    /** Field yang tidak boleh ditimpa oleh extensions. */
    private const PROTECTED_KEYS = [
        'type', 'title', 'status', 'detail', 'instance',
        'code', 'request_id', 'errors',
    ];

    private const REQUEST_ID_MAX = 64;
    private const REQUEST_ID_MIN = 8;

    public static function respond(
        ResponseInterface $response,
        RequestInterface $request,
        ApiErrorCode|string|null $code,
        int $status,
        string $detail,
        array $errors = [],
        array $headers = [],
        array $extensions = [],
        ?string $instance = null,
    ): ResponseInterface {
        // 1. Status selalu valid (400..599).
        if ($status < 400 || $status > 599) {
            log_message('warning', 'ProblemDetails received non-error status {status}; coerced to 500.', [
                'status' => $status,
            ]);
            $status = 500;
        }

        // 2. Resolve enum — TIDAK PERNAH null.
        $resolved = self::resolveEnum($code, $status);
        $customCode = self::resolveCustomCode($code, $resolved);

        // 3. Request ID: validasi + tandai source.
        [$requestId, $isClientSupplied] = self::resolveRequestId($request);

        // 4. Instance: path + query (RFC 9457 URI reference).
        $instanceUri = $instance !== null && trim($instance) !== ''
            ? $instance
            : self::requestUriReference($request);

        // 5. Detail: jangan bocorkan internal untuk 5xx.
        $safeDetail = $status >= 500
            ? 'Terjadi kesalahan pada server. Silakan coba kembali.'
            : trim($detail);
        if ($safeDetail === '') {
            $safeDetail = $resolved->defaultTitle();
        }

        $payload = [
            'type'       => $resolved->typeUri(),
            'title'      => $resolved->defaultTitle(),
            'status'     => $status,
            'detail'     => $safeDetail,
            'instance'   => $instanceUri,
            'code'       => $customCode ?? $resolved->value,
            'request_id' => $requestId,
        ];

        // 6. Errors & extensions hanya untuk 4xx.
        if ($status < 500) {
            if ($errors !== []) {
                $payload['errors'] = $errors;
            }
            foreach ($extensions as $name => $value) {
                if (self::isAllowedExtensionKey($name)) {
                    $payload[$name] = $value;
                }
            }
        } elseif ($errors !== [] || $extensions !== []) {
            log_message('warning', 'Dropped errors/extensions for {status} response (code={code}).', [
                'status' => $status,
                'code'   => $resolved->value,
            ]);
        }

        // 7. Extra headers — hanya scalar, hanya nama valid.
        foreach ($headers as $name => $value) {
            if (is_string($name) && is_scalar($value) && self::isValidHeaderName($name)) {
                $response->setHeader($name, (string) $value);
            }
        }

        // 8. Tulis response secara eksplisit (urutan aman).
        $response
            ->setStatusCode($status)
            ->setHeader('Content-Type', 'application/problem+json; charset=UTF-8')
            ->setHeader('Cache-Control', 'no-store')
            ->setHeader('Vary', 'Accept')
            ->setHeader('X-Request-ID', $requestId);

        if ($isClientSupplied) {
            $response->setHeader('X-Request-ID-Source', 'client');
        }

        return $response->setBody(
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    // -----------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------

    private static function resolveEnum(ApiErrorCode|string|null $code, int $status): ApiErrorCode
    {
        if ($code instanceof ApiErrorCode && $code->defaultHttpStatus() === $status) {
            return $code;
        }
        if (is_string($code)) {
            $enum = ApiErrorCode::tryFrom(strtoupper($code));
            if ($enum !== null && $enum->defaultHttpStatus() === $status) {
                return $enum;
            }
        }
        return ApiErrorCode::fromHttpStatus($status); // never null by contract
    }

    private static function resolveCustomCode(ApiErrorCode|string|null $code, ApiErrorCode $resolved): ?string
    {
        if (! is_string($code)) {
            return null;
        }
        $upper = strtoupper(trim($code));
        if ($upper === '' || ApiErrorCode::tryFrom($upper) !== null) {
            return null; // pakai $resolved->value
        }
        return preg_match('/^[A-Z][A-Z0-9_]{2,63}$/', $upper) === 1 ? $upper : null;
    }

    /**
     * @return array{0:string,1:bool} [requestId, isClientSupplied]
     */
    private static function resolveRequestId(RequestInterface $request): array
    {
        $candidate = trim($request->getHeaderLine('X-Request-ID'));
        if (
            strlen($candidate) >= self::REQUEST_ID_MIN
            && strlen($candidate) <= self::REQUEST_ID_MAX
            && preg_match('/^[A-Za-z0-9._-]+$/', $candidate) === 1
        ) {
            return [$candidate, true];
        }
        return [self::generateRequestId(), false];
    }

    private static function generateRequestId(): string
    {
        try {
            return bin2hex(random_bytes(16));
        } catch (Throwable) {
            // Extremely unlikely; still guarantee uniqueness without crypto.
            return sprintf('%08x%08x', time(), random_int(0, 0xFFFFFFFF));
        }
    }

    private static function requestUriReference(RequestInterface $request): string
    {
        $uri = $request->getUri();
        $path = $uri->getPath() !== '' ? $uri->getPath() : '/';
        $query = $uri->getQuery();
        return '/'.ltrim($path, '/').($query !== '' ? '?'.$query : '');
    }

    private static function isAllowedExtensionKey(mixed $name): bool
    {
        if (! is_string($name) || $name === '') {
            return false;
        }
        if (in_array($name, self::PROTECTED_KEYS, true)) {
            return false;
        }
        return preg_match('/^[a-z][a-z0-9_]{0,63}$/i', $name) === 1;
    }

    private static function isValidHeaderName(string $name): bool
    {
        // RFC 7230 token
        return preg_match('/^[A-Za-z0-9!#$%&\'*+\-.^_`|~]+$/', $name) === 1;
    }

    public static function isApiRequest(RequestInterface $request): bool
    {
        $path = trim((string) $request->getUri()->getPath(), '/');
        $prefix = trim((string) config('Api')->prefix, '/');
        return ($prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix . '/')))
            || str_contains(strtolower($request->getHeaderLine('Accept')), 'application/json')
            || str_contains(strtolower($request->getHeaderLine('Content-Type')), 'application/json');
    }
}



/*
<?php

declare(strict_types=1);

namespace App\Libraries\Api;

use App\Enum\ApiErrorCode;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;


final class ProblemDetails
{
    private const RESERVED = [
        'type', 'title', 'status', 'detail', 'instance',
    ];

    public static function respond(
        ResponseInterface $response,
        RequestInterface $request,
        ApiErrorCode|string|null $code,
        int $status,
        string $detail,
        array $errors = [],
        array $headers = [],
        array $extensions = [],
        ?string $instance = null,
    ): ResponseInterface {
        if ($status < 400 || $status > 599) {
            $status = 500;
        }

        $resolved = $code instanceof ApiErrorCode
            ? $code
            : (is_string($code) ? ApiErrorCode::tryFrom(strtoupper($code)) : null);

        // A known enum must agree with the actual HTTP status.
        if ($resolved === null || $resolved->defaultHttpStatus() !== $status) {
            $resolved = ApiErrorCode::fromHttpStatus($status);
        }

        $customCode = is_string($code)
            && ApiErrorCode::tryFrom(strtoupper($code)) === null
            && preg_match('/^[A-Z][A-Z0-9_]{2,63}$/', strtoupper($code)) === 1
                ? strtoupper($code)
                : null;

        $requestId = trim($request->getHeaderLine('X-Request-ID'));
        if (preg_match('/^[A-Za-z0-9._-]{8,64}$/', $requestId) !== 1) {
            try {
                $requestId = bin2hex(random_bytes(16));
            } catch (Throwable) {
                $requestId = str_replace('.', '', uniqid('req', true));
            }
        }

        $path = '/'.ltrim((string) $request->getUri()->getPath(), '/');
        if ($path === '/') {
            $path = '/';
        }

        $safeDetail = $status >= 500
            ? 'Terjadi kesalahan pada server. Silakan coba kembali.'
            : trim($detail);

        if ($safeDetail === '') {
            $safeDetail = $resolved->defaultTitle();
        }

        $payload = [
            'type'       => $resolved->typeUri(),
            'title'      => $resolved->defaultTitle(),
            'status'     => $status,
            'detail'     => $safeDetail,
            'instance'   => ($instance !== null && trim($instance) !== '') ? $instance : $path,
            'code'       => $customCode ?? $resolved->value,
            'request_id' => $requestId,
        ];

        if ($status < 500 && $errors !== []) {
            $payload['errors'] = $errors;
        }
        foreach (($status < 500 ? $extensions : []) as $name => $value) {
            if (
                is_string($name)
                && preg_match('/^[a-z][a-z0-9_]{0,63}$/i', $name) === 1
                && ! in_array($name, [...self::RESERVED, 'code', 'request_id', 'errors'], true)
            ) {
                $payload[$name] = $value;
            }
        }

        // Extensions may not overwrite RFC 9457 fields or trace identity.
        foreach ($headers as $name => $value) {
            if (is_string($name) && is_scalar($value)) {
                $response->setHeader($name, (string) $value);
            }
        }

        return $response
            ->setStatusCode($status)
            ->setHeader('X-Request-ID', $requestId)
            ->setJSON($payload)
            ->removeHeader('Cache-Control')
            ->setHeader('Cache-Control', 'no-store')
            ->setContentType('application/problem+json', 'UTF-8');
    }

    public static function isApiRequest(RequestInterface $request): bool
    {
        $path = trim((string) $request->getUri()->getPath(), '/');
        $prefix = trim((string) (config('AuthPolicy')->apiPrefix ?? 'api'), '/');

        return ($prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix . '/')))
            || str_contains(strtolower($request->getHeaderLine('Accept')), 'application/json')
            || str_contains(strtolower($request->getHeaderLine('Content-Type')), 'application/json');
    }
}
*/
