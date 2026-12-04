<?php

namespace App\Cart;

use Brick\Math\BigInteger;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OverflowException;

final class CartCalculator
{
    private const REGISTRATION_PERCENT = 5;

    /**
     * @param  list<array{product_id: string, quantity: positive-int}>  $items
     * @param  'standard'|'express'  $deliveryMethod
     */
    public function calculate(
        array $items,
        bool $registered,
        array $catalog,
        DateTimeInterface $currentTime,
        ?string $promoCode = null,
        string $deliveryMethod = 'standard',
    ): array {
        $storeDate = $this->storeDate($currentTime);
        $pricedLines = $this->priceLines($items, $registered, $catalog, $storeDate);
        $subtotalBeforePromo = array_sum(array_column($pricedLines, 'total_before_promo'));
        if (! is_int($subtotalBeforePromo)) {
            throw new OverflowException('Сумма товаров превышает допустимый диапазон.');
        }

        $promo = $this->evaluatePromo($promoCode, $catalog['promo_codes'], $storeDate, $subtotalBeforePromo);

        $lines = [];
        $sellerTotals = [];
        $subtotal = 0;
        foreach ($pricedLines as $line) {
            $total = $this->applyDiscount($line['total_before_promo'], $promo['percent']);
            $sellerId = $line['seller_id'];
            $sellerTotals[$sellerId] = ($sellerTotals[$sellerId] ?? 0) + $total;
            $subtotal += $total;

            $lines[] = [
                'product_id' => $line['product_id'],
                'seller_id' => $sellerId,
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'original_total' => $line['subtotal'],
                'category_discount' => $line['category_discount'],
                'registration_discount' => $line['registration_discount'],
                'promo_discount' => $line['total_before_promo'] - $total,
                'total' => $total,
            ];
        }

        $deliveryRates = $catalog['delivery'];
        $deliveryAmount = match ($deliveryMethod) {
            'standard' => $subtotal >= $deliveryRates['standard']['free_from'] ? 0 : $deliveryRates['standard']['amount'],
            'express' => $deliveryRates['express']['amount'],
        };
        if ($sellerTotals === []) {
            $deliveryAmount = 0;
        }

        $total = $subtotal + $deliveryAmount;
        if (! is_int($total)) {
            throw new OverflowException('Итог корзины превышает допустимый диапазон.');
        }

        return [
            'lines' => $lines,
            'subtotal_before_promo' => $subtotalBeforePromo,
            'subtotal' => $subtotal,
            'total' => $total,
            'promo' => $promo,
            'delivery' => ['method' => $deliveryMethod, 'amount' => $deliveryAmount],
            'gift' => $subtotal >= $catalog['gift']['minimum_subtotal']
                ? ['name' => $catalog['gift']['name'], 'amount' => 0]
                : null,
            'payments' => $this->calculatePayments($sellerTotals, $subtotal, $deliveryAmount),
        ];
    }

    /**
     * @param  list<array{product_id: string, quantity: positive-int}>  $items
     */
    public function calculateLines(array $items, bool $registered, array $catalog, DateTimeInterface $currentTime): array
    {
        return $this->priceLines($items, $registered, $catalog, $this->storeDate($currentTime));
    }

    private function calculatePayments(array $sellerTotals, int $subtotal, int $deliveryAmount): array
    {
        ksort($sellerTotals, SORT_STRING);
        $deliveryShares = $this->allocateDelivery($sellerTotals, $subtotal, $deliveryAmount);

        $payments = [];
        foreach ($sellerTotals as $sellerId => $itemsTotal) {
            $deliveryShare = $deliveryShares[$sellerId];
            $payments[] = [
                'seller_id' => (string) $sellerId,
                'items_total' => $itemsTotal,
                'delivery_amount' => $deliveryShare,
                'amount' => $itemsTotal + $deliveryShare,
            ];
        }

        return $payments;
    }

    private function allocateDelivery(array $sellerTotals, int $subtotal, int $deliveryAmount): array
    {
        $shares = array_fill_keys(array_keys($sellerTotals), 0);
        if ($deliveryAmount === 0) {
            return $shares;
        }
        if ($subtotal === 0) {
            $shares[array_key_first($sellerTotals)] = $deliveryAmount;

            return $shares;
        }

        $remaining = $deliveryAmount;
        $remainders = [];
        $delivery = BigInteger::of($deliveryAmount);
        foreach ($sellerTotals as $sellerId => $itemsTotal) {
            [$share, $remainder] = $delivery->multipliedBy($itemsTotal)->quotientAndRemainder($subtotal);
            $shares[$sellerId] = $share->toInt();
            $remainders[$sellerId] = $remainder->toInt();
            $remaining -= $shares[$sellerId];
        }

        // При равных остатках сортировка сохраняет порядок идентификаторов продавцов.
        arsort($remainders, SORT_REGULAR);
        foreach (array_slice(array_keys($remainders), 0, $remaining) as $sellerId) {
            $shares[$sellerId]++;
        }

        return $shares;
    }

    private function priceLines(array $items, bool $registered, array $catalog, string $storeDate): array
    {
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
                if ($promotion !== null && $this->isActive($promotion, $storeDate)) {
                    $percent = max($percent, $promotion['percent']);
                }
            }
        }

        return $percent;
    }

    private function evaluatePromo(?string $input, array $promoCodes, string $storeDate, int $subtotal): array
    {
        $code = strtoupper(trim($input ?? ''));
        $promotion = $promoCodes[$code] ?? null;
        $minimumSubtotal = $promotion['minimum_subtotal'] ?? null;

        $status = match (true) {
            $code === '' => 'none',
            $promotion === null => 'unknown',
            ! $this->isActive($promotion, $storeDate) => 'inactive',
            $minimumSubtotal !== null && $subtotal < $minimumSubtotal => 'minimum_not_met',
            default => 'applied',
        };

        return [
            'code' => $code === '' ? null : $code,
            'status' => $status,
            'percent' => $status === 'applied' ? $promotion['percent'] : 0,
            'minimum_subtotal' => $minimumSubtotal,
        ];
    }

    private function storeDate(DateTimeInterface $currentTime): string
    {
        return DateTimeImmutable::createFromInterface($currentTime)
            ->setTimezone(new DateTimeZone('Europe/Moscow'))
            ->format('Y-m-d');
    }

    private function isActive(array $promotion, string $storeDate): bool
    {
        return $promotion['starts_on'] <= $storeDate && $storeDate <= $promotion['ends_on'];
    }

    private function applyDiscount(int $total, int $percent): int
    {
        $remainingPercent = 100 - $percent;

        // Считаем целые сотни отдельно, чтобы произведение не переполнило int.
        return intdiv($total, 100) * $remainingPercent
            + intdiv(($total % 100) * $remainingPercent + 50, 100);
    }
}
