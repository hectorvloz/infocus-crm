<?php

namespace App\Http\Controllers;

use App\Repositories\FileStore;

/**
 * /favicon.ico entrega el favicon que se sube en Configuración. Los navegadores lo
 * piden solos en PDF, archivos descargados y pestañas sin <link rel="icon">.
 */
class FaviconController extends Controller
{
    public function __invoke()
    {
        $settings = (new FileStore('settings.json'))->find('settings') ?: [];
        $path = (string) ($settings['favicon'] ?? $settings['logo_small'] ?? '');
        $file = null;
        if ($path !== '' && !preg_match('#^https?://#i', $path) && !str_contains($path, '..')) {
            $candidate = public_path(ltrim(parse_url($path, PHP_URL_PATH) ?: $path, '/'));
            if (is_file($candidate) && filesize($candidate) > 0) {
                $file = $candidate;
            }
        }
        $file ??= resource_path('branding/favicon-default.ico');

        $mime = (function_exists('mime_content_type') ? @mime_content_type($file) : null) ?: 'image/x-icon';
        if (!str_starts_with($mime, 'image/')) {
            $mime = 'image/x-icon';
        }

        return response()->file($file, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
