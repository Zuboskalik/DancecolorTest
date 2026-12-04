<?php

namespace App\Catalog;

use Illuminate\Filesystem\Filesystem;
use UnexpectedValueException;

final class CatalogLoader
{
    public function __construct(private readonly Filesystem $files) {}

    public function load(string $path): array
    {
        $data = json_decode($this->files->get($path), true, flags: JSON_THROW_ON_ERROR);

        $products = $this->index($data['products'] ?? null, 'products', 'id');
        $categories = $this->index($data['categories'] ?? null, 'categories', 'id');
        $promoCodes = $this->index($data['promo_codes'] ?? null, 'promo_codes', 'code', normalizeCode: true);
        $sellers = $this->index($data['sellers'] ?? null, 'sellers', 'id');

        foreach ($sellers as $id => $seller) {
            $this->requireName($seller['name'] ?? null, "sellers.$id.name");
        }

        foreach ($products as $id => $product) {
            $this->requireName($product['name'] ?? null, "products.$id.name");
            $this->requireAmount($product['unit_price'] ?? null, "products.$id.unit_price");
            $this->requireReference($sellers, $product['seller_id'] ?? null, "products.$id.seller_id");

            $categoryIds = $product['category_ids'] ?? null;
            if (! is_array($categoryIds) || ! array_is_list($categoryIds)) {
                throw new UnexpectedValueException("products.$id.category_ids: expected a list");
            }
            foreach ($categoryIds as $offset => $categoryId) {
                $this->requireReference($categories, $categoryId, "products.$id.category_ids.$offset");
            }
        }

        foreach ($categories as $id => $category) {
            $parentId = $category['parent_id'] ?? null;
            if ($parentId !== null) {
                $this->requireReference($categories, $parentId, "categories.$id.parent_id");
            }
            if (! is_bool($category['visible'] ?? null)) {
                throw new UnexpectedValueException("categories.$id.visible: expected a boolean");
            }
            if (isset($category['promotion'])) {
                $this->requirePromotion($category['promotion'], "categories.$id.promotion");
            }
        }
        $this->requireAcyclicCategories($categories);

        foreach ($promoCodes as $code => $promo) {
            $this->requirePromotion($promo, "promo_codes.$code");
            if (isset($promo['minimum_subtotal'])) {
                $this->requireAmount($promo['minimum_subtotal'], "promo_codes.$code.minimum_subtotal");
            }
        }

        $this->requireAmount($data['delivery']['standard']['amount'] ?? null, 'delivery.standard.amount');
        $this->requireAmount($data['delivery']['standard']['free_from'] ?? null, 'delivery.standard.free_from');
        $this->requireAmount($data['delivery']['express']['amount'] ?? null, 'delivery.express.amount');
        $this->requireName($data['gift']['name'] ?? null, 'gift.name');
        $this->requireAmount($data['gift']['minimum_subtotal'] ?? null, 'gift.minimum_subtotal');

        return [
            'products' => $products,
            'categories' => $categories,
            'promo_codes' => $promoCodes,
            'sellers' => $sellers,
            'delivery' => $data['delivery'],
            'gift' => $data['gift'],
        ];
    }

    private function index(mixed $records, string $field, string $key, bool $normalizeCode = false): array
    {
        if (! is_array($records) || ! array_is_list($records)) {
            throw new UnexpectedValueException("$field: expected a list");
        }

        $index = [];
        foreach ($records as $offset => $record) {
            $id = $record[$key] ?? null;
            if (! is_string($id) || trim($id) === '') {
                throw new UnexpectedValueException("$field.$offset.$key: expected a non-empty identifier");
            }
            if ($normalizeCode) {
                $id = strtoupper(trim($id));
                $record[$key] = $id;
            }
            if (isset($index[$id])) {
                throw new UnexpectedValueException("$field.$offset.$key: duplicate identifier $id");
            }
            $index[$id] = $record;
        }

        return $index;
    }

    private function requireAcyclicCategories(array $categories): void
    {
        $checked = [];
        foreach (array_keys($categories) as $id) {
            $path = [];
            for ($current = $id; $current !== null && ! isset($checked[$current]); $current = $categories[$current]['parent_id'] ?? null) {
                if (isset($path[$current])) {
                    throw new UnexpectedValueException("categories.$current.parent_id: cycle");
                }
                $path[$current] = true;
            }
            $checked += $path;
        }
    }

    private function requireReference(array $index, mixed $id, string $field): void
    {
        if (! is_string($id) || ! isset($index[$id])) {
            throw new UnexpectedValueException("$field: unknown reference");
        }
    }

    private function requirePromotion(mixed $promotion, string $field): void
    {
        $percent = $promotion['percent'] ?? null;
        if (! is_int($percent) || $percent < 0 || $percent > 100) {
            throw new UnexpectedValueException("$field.percent: expected an integer from 0 to 100");
        }

        $start = $promotion['starts_on'] ?? null;
        $end = $promotion['ends_on'] ?? null;
        if (! $this->isDate($start) || ! $this->isDate($end) || $start > $end) {
            throw new UnexpectedValueException("$field: expected an ordered range of valid YYYY-MM-DD dates");
        }
    }

    private function isDate(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private function requireName(mixed $name, string $field): void
    {
        if (! is_string($name) || trim($name) === '') {
            throw new UnexpectedValueException("$field: expected a non-empty name");
        }
    }

    private function requireAmount(mixed $amount, string $field): void
    {
        if (! is_int($amount) || $amount < 0) {
            throw new UnexpectedValueException("$field: expected a non-negative integer amount");
        }
    }
}
