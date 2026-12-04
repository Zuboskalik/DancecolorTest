<?php

namespace Tests\Unit;

use App\Cart\CartCalculator;
use App\Catalog\CatalogLoader;
use DateTimeImmutable;
use Illuminate\Filesystem\Filesystem;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CartPromoCodeTest extends TestCase
{
    private array $catalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->catalog = (new CatalogLoader(new Filesystem))->load(__DIR__.'/../../resources/catalog/demo.json');
    }

    #[DataProvider('promoStatuses')]
    public function test_it_reports_promo_status_using_the_moscow_date(
        ?string $input,
        string $time,
        ?string $code,
        string $status,
        int $percent,
        ?int $minimumSubtotal,
    ): void {
        $result = (new CartCalculator)->calculate(
            [['product_id' => 'shaker', 'quantity' => 1]],
            false,
            $this->catalog,
            new DateTimeImmutable($time),
            $input,
        );

        $this->assertSame([
            'code' => $code,
            'status' => $status,
            'percent' => $percent,
            'minimum_subtotal' => $minimumSubtotal,
        ], $result['promo']);
        $this->assertSame(1000, $result['subtotal_before_promo']);
        $this->assertSame($percent === 5 ? 50 : 0, $result['lines'][0]['promo_discount']);
        $this->assertSame($percent === 5 ? 950 : 1000, $result['lines'][0]['total']);
        $this->assertSame($result['lines'][0]['total'], $result['subtotal']);
    }

    public static function promoStatuses(): array
    {
        return [
            'null' => [null, '2026-07-01T12:00:00Z', null, 'none', 0, null],
            'empty' => ['', '2026-07-01T12:00:00Z', null, 'none', 0, null],
            'spaces' => [" \t ", '2026-07-01T12:00:00Z', null, 'none', 0, null],
            'unknown' => [' unknown ', '2026-07-01T12:00:00Z', 'UNKNOWN', 'unknown', 0, null],
            'before start and below minimum' => [' sport10 ', '2025-12-31T20:59:59Z', 'SPORT10', 'inactive', 0, 2500],
            'first second of start date' => [' sTaRt5 ', '2025-12-31T21:00:00Z', 'START5', 'applied', 5, null],
            'last second of end date' => ['START5', '2027-12-31T20:59:59Z', 'START5', 'applied', 5, null],
            'after end' => ['START5', '2027-12-31T21:00:00Z', 'START5', 'inactive', 0, null],
        ];
    }

    #[DataProvider('thresholdCases')]
    public function test_minimum_uses_the_discounted_subtotal_and_includes_equality(
        int $shakerPrice,
        int $subtotalBeforePromo,
        string $status,
        int $percent,
        array $lineDiscounts,
        array $lineTotals,
        int $subtotal,
    ): void {
        $this->catalog['products']['shaker']['unit_price'] = $shakerPrice;

        $result = $this->calculateSport10(shakerQuantity: 1);

        $this->assertSame($subtotalBeforePromo, $result['subtotal_before_promo']);
        $this->assertSame([
            'code' => 'SPORT10',
            'status' => $status,
            'percent' => $percent,
            'minimum_subtotal' => 2500,
        ], $result['promo']);
        $this->assertSame($lineDiscounts, array_column($result['lines'], 'promo_discount'));
        $this->assertSame($lineTotals, array_column($result['lines'], 'total'));
        $this->assertSame($subtotal, $result['subtotal']);
    }

    public static function thresholdCases(): array
    {
        return [
            'equal to minimum' => [932, 2500, 'applied', 10, [161, 88], [1454, 797], 2251],
            'one ruble below minimum' => [931, 2499, 'minimum_not_met', 0, [0, 0], [1615, 884], 2499],
        ];
    }

    public function test_the_demo_cart_keeps_line_order_and_matches_the_expected_totals(): void
    {
        $result = $this->calculateSport10(shakerQuantity: 2);

        $this->assertSame(3515, $result['subtotal_before_promo']);
        $this->assertSame(3164, $result['subtotal']);
        $this->assertSame(['applied', 10], [$result['promo']['status'], $result['promo']['percent']]);
        $this->assertSame([
            [
                'product_id' => 'whey',
                'seller_id' => 'nutrition',
                'quantity' => 1,
                'unit_price' => 2000,
                'original_total' => 2000,
                'category_discount' => 300,
                'registration_discount' => 85,
                'promo_discount' => 161,
                'total' => 1454,
            ],
            [
                'product_id' => 'shaker',
                'seller_id' => 'merch',
                'quantity' => 2,
                'unit_price' => 1000,
                'original_total' => 2000,
                'category_discount' => 0,
                'registration_discount' => 100,
                'promo_discount' => 190,
                'total' => 1710,
            ],
        ], $result['lines']);
    }

    public function test_it_rejects_a_subtotal_outside_the_integer_range(): void
    {
        $this->catalog['products']['shaker']['unit_price'] = PHP_INT_MAX;

        $this->expectException(OverflowException::class);

        (new CartCalculator)->calculate(
            [['product_id' => 'whey', 'quantity' => 1], ['product_id' => 'shaker', 'quantity' => 1]],
            false,
            $this->catalog,
            new DateTimeImmutable('2026-12-04T12:00:00+03:00'),
        );
    }

    private function calculateSport10(int $shakerQuantity): array
    {
        return (new CartCalculator)->calculate(
            [['product_id' => 'whey', 'quantity' => 1], ['product_id' => 'shaker', 'quantity' => $shakerQuantity]],
            true,
            $this->catalog,
            new DateTimeImmutable('2026-12-04T12:00:00+03:00'),
            ' sport10 ',
        );
    }
}
