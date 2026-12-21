<?php

declare(strict_types=1);

namespace App\SSO;

final class PermissionCatalog
{
    public static function fromDatabase(\mysqli $db): array
    {
        $catalog = [];
        $rows = $db->query('SELECT maChucNang, parent, tenChucNang, url, parentQuyen, tenChucNangCon, urlChucNangCon FROM chucnang ORDER BY `order`, maChucNang');
        $sections = [];
        while ($row = $rows->fetch_assoc()) $sections[(int)$row['maChucNang']] = $row;
        foreach ($sections as $row) {
            $section = trim((string)$row['tenChucNang']);
            $parent = $sections[(int)$row['parent']] ?? null;
            $parentCode = $parent ? trim((string)($parent['parentQuyen'] ?: $parent['url'])) : '';
            $ownCode = trim((string)($row['url'] ?: $row['parentQuyen']));
            foreach (['url', 'parentQuyen'] as $field) {
                $code = trim((string)$row[$field]);
                self::add($catalog, $code, $section, $code === $parentCode ? '' : $parentCode);
            }

            $codes = array_map('trim', explode(',', (string)$row['urlChucNangCon']));
            $names = array_map('trim', explode(',', (string)$row['tenChucNangCon']));
            foreach ($codes as $position => $code) {
                if ($code === '') continue;
                $name = ($names[$position] ?? '') !== '' ? $names[$position] : $code;
                self::add($catalog, $code, $section . ' - ' . $name, $code === $ownCode ? $parentCode : $ownCode);
            }
        }

        ksort($catalog);
        return array_values($catalog);
    }

    private static function add(array &$catalog, string $code, string $name, string $parentCode): void
    {
        if ($code === '' || !preg_match('/^[A-Za-z0-9_.-]{1,190}$/D', $code)) return;
        if (!isset($catalog[$code])) {
            $catalog[$code] = ['code' => $code, 'name' => mb_strcut($name !== '' ? $name : $code, 0, 255, 'UTF-8'), 'parent_code' => $parentCode === $code ? '' : $parentCode];
        }
    }
}
