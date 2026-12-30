<?php
declare(strict_types=1);

namespace App\Services;

final class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/main'): void
    {
        $viewFile = dirname(__DIR__, 2) . '/resources/views/' . $template . '.php';
        if (!is_file($viewFile)) {
            http_response_code(500);
            echo "View not found: " . htmlspecialchars($template);
            return;
        }
        extract($data, EXTR_SKIP);
        $currentUser = Auth::user();
        $appName = Config::get('app', 'name', 'Company Webmail');
        $csrf = Csrf::token();

        ob_start();
        require $viewFile;
        $content = ob_get_clean();

        if ($layout) {
            $layoutFile = dirname(__DIR__, 2) . '/resources/views/' . $layout . '.php';
            if (is_file($layoutFile)) {
                require $layoutFile;
                return;
            }
        }
        echo $content;
    }

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function partial(string $template, array $data = []): void
    {
        $viewFile = dirname(__DIR__, 2) . '/resources/views/' . $template . '.php';
        if (is_file($viewFile)) {
            extract($data, EXTR_SKIP);
            $currentUser = Auth::user();
            require $viewFile;
        }
    }
}
