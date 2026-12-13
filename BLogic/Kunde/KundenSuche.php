<?php
namespace Kunde;

final class KundenSuche
{
    private const ORDER = [
        'number' => 'LENGTH(k.kundenNummer) DESC, k.kundenNummer DESC',
        'asc' => 'k.name, k.vorname',
        'desc' => 'k.name DESC, k.vorname DESC',
    ];

    public static function filters(array $input, array $extraKeys = []): array
    {
        $filters = [];
        foreach (array_merge(['q', 'vorname', 'name', 'sort'], $extraKeys) as $key) {
            $value = $input[$key] ?? '';
            if (is_string($value) && trim($value) !== '') {
                $filters[$key] = trim($value);
            }
        }
        if (!isset(self::ORDER[$filters['sort'] ?? ''])) {
            $filters['sort'] = 'number';
        }
        return $filters;
    }

    public static function order(string $sort): string
    {
        return self::ORDER[$sort] . ', k.kndId';
    }

    public static function nameConditions(array $filters): array
    {
        $where = $params = [];
        foreach (['vorname', 'name'] as $key) {
            if (isset($filters[$key])) {
                $where[] = "k.$key LIKE ?";
                $params[] = $filters[$key] . '%';
            }
        }
        if (isset($filters['q'])) {
            foreach (preg_split('/\s+/', $filters['q'], 8) as $term) {
                $where[] = "CONCAT_WS(' ', k.vorname, k.name, k.kundenNummer) LIKE ? ESCAPE '!'";
                $params[] = '%' . strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            }
        }
        return [$where, $params];
    }

    public static function pagination(int $total, array $input): array
    {
        $size = (int) ($input['size'] ?? 25);
        if (!in_array($size, [25, 50, 100], true)) {
            $size = 25;
        }
        $pages = max(1, (int) ceil($total / $size));
        $page = min($pages, max(1, (int) ($input['page'] ?? 1)));
        $offset = ($page - 1) * $size;
        return compact('size', 'page', 'pages', 'offset');
    }

    public static function paymentLogo(?string $file): ?string
    {
        $name = basename((string) $file);
        return $name !== '' && is_file(PUBLIC_DIR . 'img/payment_logo/' . $name) ? $name : null;
    }
}
