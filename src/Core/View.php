<?php

declare(strict_types=1);

namespace TripClaim\Core;

use RuntimeException;
use TripClaim\Security\Csrf;

/**
 * Server-side PHP view renderer with strict context-aware output escaping helpers.
 */
final class View
{
    private string $viewsDir;
    private string $cspNonce;
    private string $baseUrl;

    public function __construct(string $viewsDir, string $cspNonce, string $baseUrl = '')
    {
        $this->viewsDir = rtrim($viewsDir, '/\\');
        $this->cspNonce = $cspNonce;
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $content = $this->renderPartial($template, $data);
        if ($layout === null) {
            return $content;
        }

        $data['content'] = $content;
        return $this->renderPartial($layout, $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function renderPartial(string $template, array $data = []): string
    {
        $safeTemplate = ltrim(str_replace(['..', '\\'], ['', '/'], $template), '/');
        $file = $this->viewsDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $safeTemplate) . '.php';

        if (!is_file($file)) {
            throw new RuntimeException('View template not found: ' . $safeTemplate);
        }

        $view = $this;
        extract($data, EXTR_SKIP);

        ob_start();
        require $file;
        $output = ob_get_clean();

        return is_string($output) ? $output : '';
    }

    public function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function safeJson(mixed $value): string
    {
        $encoded = json_encode(
            $value,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        );
        return $encoded !== false ? $encoded : '{}';
    }

    public function nonce(): string
    {
        return $this->cspNonce;
    }

    public function csrfToken(): string
    {
        return Csrf::token();
    }

    public function csrfField(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . $this->e(Csrf::token()) . '">';
    }

    public function url(string $path = '/'): string
    {
        return $this->baseUrl . '/' . ltrim($path, '/');
    }
}
