<?php

namespace App\Cart;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OverflowException;

final class CartCalculator
{
    private const REGISTRATION_PERCENT = 5;

    /**
     * @param  list<array{product_id: string, quantity: positive-int}>  $items
     */
    public function calculateLines(array $items, bool $registered, array $catalog, DateTimeInterface $currentTime): array
    {
        $storeDate = DateTimeImmutable::createFromInterface($currentTime)
            ->setTimezone(new DateTimeZone('Europe/Moscow'))
            ->format('Y-m-d');

        $lines = [];
        foreach ($items as $item) {
            $product = $catalog['products'][$item['product_id']];
            $subtotal = $product['unit_price'] * $item['quantity'];
            if (! is_int($subtotal)) {
                throw new OverflowException('Сумма строки превышает допустимый диапазон.');
            }

            $categoryPercent = $this->categoryPercent($product['category_ids'], $catalog['categories'], $storeDate);
            $afterCategory = $this->applyDiscount($subtotal, $categoryPercent);
            $afterRegistration = $registered ? $this->applyDiscount($afterCategory, self::REGISTRATION_PERCENT) : $afterCategory;

            $lines[] = [
                'product_id' => $product['id'],
                'name' => $product['name'],
                'seller_id' => $product['seller_id'],
                'quantity' => $item['quantity'],
                'unit_price' => $product['unit_price'],
                'subtotal' => $subtotal,
                'category_percent' => $categoryPercent,
                'category_discount' => $subtotal - $afterCategory,
                'registration_discount' => $afterCategory - $afterRegistration,
                'total_before_promo' => $afterRegistration,
            ];
        }

        return $lines;
    }

    private function categoryPercent(array $categoryIds, array $categories, string $storeDate): int
    {
        $percent = 0;
        foreach ($categoryIds as $categoryId) {
            $path = [];
            for ($id = $categoryId; $id !== null; $id = $categories[$id]['parent_id'] ?? null) {
                $path[] = $categories[$id];
            }

            // Идём от корня, чтобы сохранить акции видимых предков до первой скрытой категории.
            foreach (array_reverse($path) as $category) {
                if (! $category['visible']) {
                    break;
                }

                $promotion = $category['promotion'] ?? null;
                if ($promotion !== null && $promotion['starts_on'] <= $storeDate && $storeDate <= $promotion['ends_on']) {
                    $percent = max($percent, $promotion['percent']);
                }
            }
        }

        return $percent;
    }

    private function applyDiscount(int $total, int $percent): int
    {
        $remainingPercent = 100 - $percent;

        // Считаем целые сотни отдельно, чтобы произведение не переполнило int.
        return intdiv($total, 100) * $remainingPercent
            + intdiv(($total % 100) * $remainingPercent + 50, 100);
    }
}
