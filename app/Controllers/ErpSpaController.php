<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use JsonException;

class ErpSpaController extends BaseController
{
    private const VITE_DEV_HOSTS = [
        '127.0.0.1',
        'localhost',
        '::1',
    ];

    private const VITE_DEV_PORT = 5173;

    private const VITE_MANIFEST_PATH = 'acn/.vite/manifest.json';

    private const VITE_ENTRY_KEY = 'index.html';

    public function index()
    {
        // Development mode:
        // Prefer Vite Dev Server when available.
        if ($this->shouldUseViteDevServer()) {
            log_message('debug', 'ERP SPA: using Vite Dev Server.');

            return view('acn_dev');
        }

        // Production mode or development fallback:
        // Serve the compiled frontend from the Vite manifest.
        $manifest = $this->loadViteManifest();

        $entry = $manifest[self::VITE_ENTRY_KEY] ?? null;

        if (
            ! is_array($entry)
            || empty($entry['isEntry'])
            || ! is_string($entry['file'] ?? null)
        ) {
            throw PageNotFoundException::forPageNotFound(
                'Entry point Vue tidak ditemukan dalam manifest Vite.'
            );
        }

        log_message('debug', 'ERP SPA: using compiled Vite assets.');

        return view('acn_app', [
            'entry'    => $entry,
            'manifest' => $manifest,
        ]);
    }

    private function shouldUseViteDevServer(): bool
    {
        return ENVIRONMENT !== 'production'
            && $this->isViteDevServerRunning();
    }

    /**
     * @return array<string, mixed>
     */
    private function loadViteManifest(): array
    {
        $manifestPath = FCPATH . self::VITE_MANIFEST_PATH;

        if (! is_file($manifestPath) || ! is_readable($manifestPath)) {
            throw PageNotFoundException::forPageNotFound(
                'ERP frontend belum tersedia. Jalankan npm run dev atau npm run build.'
            );
        }

        $content = file_get_contents($manifestPath);

        if ($content === false || trim($content) === '') {
            throw PageNotFoundException::forPageNotFound(
                'Manifest Vite tidak dapat dibaca atau kosong.'
            );
        }

        try {
            $manifest = json_decode(
                $content,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException $exception) {
            log_message(
                'error',
                'ERP SPA: invalid Vite manifest JSON. {message}',
                ['message' => $exception->getMessage()]
            );

            throw PageNotFoundException::forPageNotFound(
                'Format manifest Vite tidak valid.'
            );
        }

        if (! is_array($manifest)) {
            throw PageNotFoundException::forPageNotFound(
                'Struktur manifest Vite tidak valid.'
            );
        }

        return $manifest;
    }

    private function isViteDevServerRunning(): bool
    {
        foreach (self::VITE_DEV_HOSTS as $host) {
            $connection = @fsockopen(
                $host,
                self::VITE_DEV_PORT,
                $errorCode,
                $errorMessage,
                0.2
            );

            if (! is_resource($connection)) {
                continue;
            }

            fclose($connection);

            return true;
        }

        return false;
    }
}
