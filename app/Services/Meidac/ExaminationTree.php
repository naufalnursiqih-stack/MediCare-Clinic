<?php

namespace App\Services\Meidac;

/**
 * Menyeragamkan respons GET /api/v1/examinations/grouped menjadi pohon 3 tingkat:
 *
 *   Penunjang Medis (unit) → Sub-kategori (category) → Item pemeriksaan
 *
 * OpenAPI tidak menyertakan contoh JSON untuk endpoint ini, jadi beberapa nama
 * key yang umum dipakai diperiksa supaya tampilan tetap aman.
 */
class ExaminationTree
{
    private const LIST_KEYS = ['units', 'tree', 'groups', 'items', 'data'];

    private const CATEGORY_KEYS = ['categories', 'subCategories', 'subcategories', 'children', 'groups'];

    private const ITEM_KEYS = ['examinations', 'items', 'children'];

    /**
     * @param  array<mixed>  $data
     * @return array<int, array{id: int|string, code: ?string, name: string, categories: array<int, array{id: int|string, code: ?string, name: string, items: array<int, array<string, mixed>>}>}>
     */
    public static function normalize(array $data): array
    {
        $units = array_is_list($data) ? $data : self::firstList($data, self::LIST_KEYS);

        // Bila tingkat teratas ternyata langsung kategori, bungkus dengan satu unit.
        if ($units !== [] && self::firstList($units[0], self::ITEM_KEYS) !== [] && self::firstList($units[0], self::CATEGORY_KEYS) === []) {
            $units = [['id' => 'all', 'name' => 'Pemeriksaan', 'categories' => $units]];
        }

        return array_values(array_map(fn (array $unit) => [
            'id' => $unit['id'] ?? $unit['code'] ?? $unit['name'] ?? '-',
            'code' => $unit['code'] ?? null,
            'name' => (string) ($unit['name'] ?? $unit['code'] ?? '-'),
            'categories' => array_values(array_map(fn (array $category) => [
                'id' => $category['id'] ?? $category['code'] ?? $category['name'] ?? '-',
                'code' => $category['code'] ?? null,
                'name' => (string) ($category['name'] ?? $category['code'] ?? '-'),
                'items' => array_values(array_map(fn (array $item) => [
                    'id' => (int) ($item['id'] ?? 0),
                    'code' => $item['code'] ?? null,
                    'name' => (string) ($item['name'] ?? '-'),
                    'unit' => $item['unit'] ?? null,
                    'status' => $item['status'] ?? 'ACTIVE',
                    'checked' => (bool) ($item['checked'] ?? false),
                ], self::firstList($category, self::ITEM_KEYS))),
            ], self::firstList($unit, self::CATEGORY_KEYS))),
        ], array_filter($units, 'is_array')));
    }

    /**
     * Menyusun pohon yang sama dari daftar datar GET /api/v1/examinations
     * (setiap item membawa `category` dan `category.unit`).
     *
     * @param  array<int, array<string, mixed>>  $examinations
     * @param  array<int, int>  $checkedIds
     * @return array<int, array<string, mixed>>
     */
    public static function fromExaminations(array $examinations, array $checkedIds = []): array
    {
        $units = [];

        foreach ($examinations as $item) {
            $category = is_array($item['category'] ?? null) ? $item['category'] : ['id' => 'other', 'name' => 'Lainnya'];
            $unit = is_array($category['unit'] ?? null) ? $category['unit'] : ['id' => 'other', 'name' => 'Lainnya'];

            $unitKey = (string) ($unit['id'] ?? $unit['name']);
            $categoryKey = (string) ($category['id'] ?? $category['name']);

            $units[$unitKey] ??= ['id' => $unit['id'] ?? $unitKey, 'code' => $unit['code'] ?? null, 'name' => (string) ($unit['name'] ?? '-'), 'categories' => []];
            $units[$unitKey]['categories'][$categoryKey] ??= ['id' => $category['id'] ?? $categoryKey, 'code' => $category['code'] ?? null, 'name' => (string) ($category['name'] ?? '-'), 'examinations' => []];
            $units[$unitKey]['categories'][$categoryKey]['examinations'][] = [
                ...$item,
                'checked' => in_array((int) ($item['id'] ?? 0), $checkedIds, true),
            ];
        }

        $list = array_values(array_map(function (array $unit) {
            $unit['categories'] = array_values($unit['categories']);

            return $unit;
        }, $units));

        return self::normalize($list);
    }

    /**
     * Daftar sub-kategori (untuk dropdown kategori di form item pemeriksaan).
     *
     * @param  array<int, array<string, mixed>>  $tree  hasil normalize()
     * @return array<int, array{id: int|string, name: string, unitName: string}>
     */
    public static function categories(array $tree): array
    {
        $categories = [];

        foreach ($tree as $unit) {
            foreach ($unit['categories'] as $category) {
                $categories[] = ['id' => $category['id'], 'name' => $category['name'], 'unitName' => $unit['name']];
            }
        }

        return $categories;
    }

    /**
     * ID item yang tercentang.
     *
     * @param  array<int, array<string, mixed>>  $tree  hasil normalize()
     * @return array<int, int>
     */
    public static function checkedIds(array $tree): array
    {
        $ids = [];

        foreach ($tree as $unit) {
            foreach ($unit['categories'] as $category) {
                foreach ($category['items'] as $item) {
                    if ($item['checked']) {
                        $ids[] = $item['id'];
                    }
                }
            }
        }

        return $ids;
    }

    /**
     * @param  mixed  $node
     * @param  array<int, string>  $keys
     * @return array<int, array<string, mixed>>
     */
    private static function firstList(mixed $node, array $keys): array
    {
        if (! is_array($node)) {
            return [];
        }

        foreach ($keys as $key) {
            if (isset($node[$key]) && is_array($node[$key]) && array_is_list($node[$key])) {
                return $node[$key];
            }
        }

        return [];
    }
}
