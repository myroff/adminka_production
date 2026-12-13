<?php
namespace Kunde;

final class KundenAnsicht
{
    public static function isClassic(string $page): bool
    {
        $saved = $_COOKIE['swiff_kunden_view'] ?? 'modern';
        $view = $_GET['view'] ?? null;
        if (!in_array($view, ['classic', 'modern'], true)) {
            return $saved === 'classic';
        }

        if ($view !== $saved) {
            setcookie('swiff_kunden_view', $view, [
                'expires' => time() + 365 * 86400,
                'path' => BASIS_URL . '/admin/' . $page,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        return $view === 'classic';
    }
}
