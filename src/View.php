<?php
declare(strict_types=1);

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

final class View
{
    public const STATUS = ['draft' => 'Черновик', 'submitted' => 'На согласовании', 'approved' => 'Согласована', 'rejected' => 'Отклонена'];

    public static function render(string $tpl, array $vars = [], array $meta = []): void
    {
        $meta += ['title' => 'Согласование учебных закупок', 'description' => '', 'robots' => 'index,follow'];
        extract($vars, EXTR_SKIP);
        ob_start();
        require ROOT . "/src/views/{$tpl}.php";
        $content = ob_get_clean();
        header('Content-Type: text/html; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        if (str_starts_with($meta['robots'], 'noindex')) {
            header('X-Robots-Tag: noindex, nofollow');
        }
        require ROOT . '/src/views/layout.php';
    }

    public static function badge(string $status): string
    {
        return '<span class="badge badge-' . e($status) . '">' . e(self::STATUS[$status] ?? $status) . '</span>';
    }

    public static function dt(?string $s): string
    {
        return $s === null || $s === '' ? '' : date('d.m.Y H:i', strtotime($s . ' UTC'));
    }
}
