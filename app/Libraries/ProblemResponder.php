<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Enum\ApiErrorCode;
use CodeIgniter\HTTP\ResponseInterface;

final class ProblemResponder
{
    public function __construct(
        private readonly ResponseInterface $response,
        private readonly string $baseUri = 'https://api.cakra.test/problems/',
    ) {
    }

    public function unknown(string $code, string $detail): ResponseInterface
    {
        return $this->json(
            type: $this->baseUri . 'unknown_problem',
            title: 'Unknown Problem Type',
            status: 404,
            detail: $detail,
            extra: ['instance' => $this->baseUri . rawurlencode($code)],
        );
    }

    public function fromEnum(ApiErrorCode $code, string $detail): ResponseInterface
    {
        return $this->json(
            type: $this->baseUri . strtolower($code->value),
            title: $code->defaultTitle(),
            status: $code->defaultHttpStatus(),
            detail: $detail,
        );
    }

    private function json(
        string $type,
        string $title,
        int $status,
        string $detail,
        array $extra = [],
    ): ResponseInterface {
        return $this->response
            ->setStatusCode($status)
            ->setContentType('application/problem+json; charset=UTF-8')
            ->setJSON([
                'type'   => $type,
                'title'  => $title,
                'status' => $status,
                'detail' => $detail,
                ...$extra,
            ]);
    }
}
