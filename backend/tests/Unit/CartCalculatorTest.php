<?php

namespace Tests\Unit;

use App\Cart\CartCalculator;
use App\Catalog\CatalogLoader;
use DateTimeImmutable;
use Illuminate\Filesystem\Filesystem;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CartCalculatorTest extends TestCase
{
    private array $catalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->catalog = (new CatalogLoader(new Filesystem))->load(__DIR__.'/../../resources/catalog/demo.json');
    }

    public function test_it_uses_the_largest_active_percentage_across_categories_and_ancestors(): void
    {
        $line = $this->calculateLine('whey');

        $this->assertSame(15, $line['category_percent']);
        $this->assertSame(300, $line['category_discount']);
        $this->assertSame(1700, $line['total_before_promo']);

        $this->catalog['categories']['special']['promotion']['percent'] = 20;

        $line = $this->calculateLine('whey');

        $this->assertSame(20, $line['category_percent']);
        $this->assertSame(1600, $line['total_before_promo']);
    }

    public function test_hidden_branch_preserves_promotions_from_visible_ancestors_and_other_branches(): void
    {
        $line = $this->calculateLine('tshirt');

        $this->assertSame(15, $line['category_percent']);
        $this->assertSame(1275, $line['total_before_promo']);

        $this->catalog['categories']['special']['promotion']['percent'] = 20;

        $line = $this->calculateLine('creatine');

        $this->assertSame(20, $line['category_percent']);
        $this->assertSame(960, $line['total_before_promo']);
    }

    #[DataProvider('promotionBoundaryTimes')]
    public function test_promotions_include_both_boundary_dates_in_moscow(string $time, int $percent, int $total): void
    {
        $line = $this->calculateLine('whey', currentTime: $time);

        $this->assertSame($percent, $line['category_percent']);
        $this->assertSame($total, $line['total_before_promo']);
    }

    public static function promotionBoundaryTimes(): array
    {
        return [
            'before start' => ['2025-12-31T20:59:59+00:00', 0, 2000],
            'first second of start date' => ['2025-12-31T21:00:00+00:00', 15, 1700],
            'last second of end date' => ['2027-12-31T20:59:59+00:00', 15, 1700],
            'after end' => ['2027-12-31T21:00:00+00:00', 0, 2000],
        ];
    }

    public function test_it_rounds_the_line_total_up_at_half_a_ruble_before_registration_discount(): void
    {
        $this->catalog['products']['whey']['unit_price'] = 5;

        $line = $this->calculateLine('whey', quantity: 2, registered: true);

        $this->assertSame(5, $line['unit_price']);
        $this->assertSame(10, $line['subtotal']);
        $this->assertSame(1, $line['category_discount']);
        $this->assertSame(0, $line['registration_discount']);
        $this->assertSame(9, $line['total_before_promo']);
    }

    public function test_it_applies_registration_discount_to_the_rounded_remainder(): void
    {
        $line = $this->calculateLine('whey', quantity: 2, registered: true);

        $this->assertSame(4000, $line['subtotal']);
        $this->assertSame(600, $line['category_discount']);
        $this->assertSame(170, $line['registration_discount']);
        $this->assertSame(3230, $line['total_before_promo']);
    }

    public function test_registration_rounds_half_a_ruble_up_and_is_skipped_for_guests(): void
    {
        $this->catalog['products']['shaker']['unit_price'] = 30;

        $registered = $this->calculateLine('shaker', registered: true);
        $guest = $this->calculateLine('shaker');

        $this->assertSame(1, $registered['registration_discount']);
        $this->assertSame(29, $registered['total_before_promo']);
        $this->assertSame(0, $guest['registration_discount']);
        $this->assertSame(30, $guest['total_before_promo']);
    }

    public function test_discount_keeps_the_largest_representable_amount_exact(): void
    {
        $this->catalog['products']['shaker']['unit_price'] = PHP_INT_MAX;

        $line = $this->calculateLine('shaker');

        $this->assertSame(PHP_INT_MAX, $line['total_before_promo']);
    }

    public function test_it_rejects_a_line_total_outside_the_integer_range(): void
    {
        $this->catalog['products']['shaker']['unit_price'] = PHP_INT_MAX;

        $this->expectException(OverflowException::class);

        $this->calculateLine('shaker', quantity: 2);
    }

    private function calculateLine(
        string $productId,
        int $quantity = 1,
        bool $registered = false,
        string $currentTime = '2026-07-01T12:00:00+00:00',
    ): array {
        $lines = (new CartCalculator)->calculateLines(
            [['product_id' => $productId, 'quantity' => $quantity]],
            $registered,
            $this->catalog,
            new DateTimeImmutable($currentTime),
        );

        return $lines[0];
    }
}
