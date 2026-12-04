<?php

namespace Tests\Unit;

use App\Cart\CartCalculator;
use App\Catalog\CatalogLoader;
use DateTimeImmutable;
use Illuminate\Filesystem\Filesystem;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CartDeliveryAndPaymentsTest extends TestCase
{
    private array $catalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->catalog = (new CatalogLoader(new Filesystem))->load(__DIR__.'/../../resources/catalog/demo.json');
    }

    #[DataProvider('deliveryThresholds')]
    public function test_gift_and_delivery_thresholds_use_the_subtotal_after_promo(
        int $price,
        string $method,
        int $subtotal,
        ?array $gift,
        int $deliveryAmount,
    ): void {
        $this->catalog['products']['shaker']['unit_price'] = $price;

        $result = $this->calculate(['shaker' => 1], method: $method, promoCode: 'SPORT10');

        $this->assertSame($subtotal, $result['subtotal']);
        $this->assertSame($gift, $result['gift']);
        $this->assertSame(['method' => $method, 'amount' => $deliveryAmount], $result['delivery']);
        $this->assertSame($subtotal + $deliveryAmount, $result['total']);
    }

    public static function deliveryThresholds(): array
    {
        $gift = ['name' => 'Пробник', 'amount' => 0];

        return [
            'below gift threshold' => [3332, 'standard', 2999, null, 350],
            'at gift threshold' => [3333, 'standard', 3000, $gift, 350],
            'below free delivery threshold' => [3888, 'standard', 3499, $gift, 350],
            'at free delivery threshold' => [3889, 'standard', 3500, $gift, 0],
            'express above free delivery threshold' => [3890, 'express', 3501, $gift, 690],
        ];
    }

    public function test_a_single_seller_gets_all_delivery_for_its_combined_lines(): void
    {
        $result = $this->calculate(['whey' => 1, 'creatine' => 1]);

        $this->assertSame([
            ['seller_id' => 'nutrition', 'items_total' => 2720, 'delivery_amount' => 350, 'amount' => 3070],
        ], $result['payments']);
    }

    public function test_the_demo_cart_assigns_the_remaining_ruble_to_the_larger_fraction(): void
    {
        $result = $this->calculate(['whey' => 1, 'shaker' => 2], promoCode: 'SPORT10', registered: true);

        $this->assertSame(3164, $result['subtotal']);
        $this->assertSame(3514, $result['total']);
        $this->assertSame(['name' => 'Пробник', 'amount' => 0], $result['gift']);
        $this->assertSame([
            ['seller_id' => 'merch', 'items_total' => 1710, 'delivery_amount' => 189, 'amount' => 1899],
            ['seller_id' => 'nutrition', 'items_total' => 1454, 'delivery_amount' => 161, 'amount' => 1615],
        ], $result['payments']);
    }

    public function test_equal_fractions_give_the_remaining_ruble_to_the_first_seller_by_id(): void
    {
        $this->catalog['products']['whey']['unit_price'] = 1000;
        $this->catalog['products']['whey']['category_ids'] = [];
        $this->catalog['delivery']['standard']['amount'] = 351;

        $result = $this->calculate(['whey' => 1, 'shaker' => 1]);

        $this->assertSame([
            ['seller_id' => 'merch', 'items_total' => 1000, 'delivery_amount' => 176, 'amount' => 1176],
            ['seller_id' => 'nutrition', 'items_total' => 1000, 'delivery_amount' => 175, 'amount' => 1175],
        ], $result['payments']);
    }

    public function test_zero_item_subtotal_gives_all_delivery_to_the_first_seller_by_id(): void
    {
        $this->catalog['promo_codes']['START5']['percent'] = 100;

        $result = $this->calculate(['whey' => 1, 'shaker' => 1], promoCode: 'START5');

        $this->assertSame(0, $result['subtotal']);
        $this->assertSame(350, $result['total']);
        $this->assertNull($result['gift']);
        $this->assertSame([
            ['seller_id' => 'merch', 'items_total' => 0, 'delivery_amount' => 350, 'amount' => 350],
            ['seller_id' => 'nutrition', 'items_total' => 0, 'delivery_amount' => 0, 'amount' => 0],
        ], $result['payments']);
    }

    public function test_it_compares_delivery_fractions_exactly_when_the_product_exceeds_the_integer_range(): void
    {
        $price = intdiv(PHP_INT_MAX, 4);
        $this->catalog['products']['shaker']['unit_price'] = $price;
        $this->catalog['products']['whey']['unit_price'] = $price + 1;
        $this->catalog['products']['whey']['category_ids'] = [];
        $this->catalog['delivery']['express']['amount'] = 691;

        $result = $this->calculate(['whey' => 1, 'shaker' => 1], method: 'express');

        $this->assertSame([345, 346], array_column($result['payments'], 'delivery_amount'));
        $this->assertSame(2 * $price + 692, $result['total']);
    }

    public function test_it_rejects_a_cart_total_outside_the_integer_range(): void
    {
        $this->catalog['products']['shaker']['unit_price'] = PHP_INT_MAX;

        $this->expectException(OverflowException::class);

        $this->calculate(['shaker' => 1], method: 'express');
    }

    private function calculate(
        array $quantities,
        string $method = 'standard',
        ?string $promoCode = null,
        bool $registered = false,
    ): array {
        $items = [];
        foreach ($quantities as $productId => $quantity) {
            $items[] = ['product_id' => $productId, 'quantity' => $quantity];
        }

        $result = (new CartCalculator)->calculate(
            $items,
            $registered,
            $this->catalog,
            new DateTimeImmutable('2026-12-04T12:00:00+03:00'),
            promoCode: $promoCode,
            deliveryMethod: $method,
        );

        $this->assertSame($result['subtotal'], array_sum(array_column($result['payments'], 'items_total')));
        $this->assertSame($result['delivery']['amount'], array_sum(array_column($result['payments'], 'delivery_amount')));
        $this->assertSame($result['total'], array_sum(array_column($result['payments'], 'amount')));

        return $result;
    }
}
