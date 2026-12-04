<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CartCalculateTest extends TestCase
{
    public function test_it_returns_the_full_calculation_for_the_demo_cart(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-04T12:00:00+03:00'));

        $this->postJson('/api/cart/calculate', [
            'items' => [
                ['product_id' => 'whey', 'quantity' => 1],
                ['product_id' => 'shaker', 'quantity' => 2],
            ],
            'registered' => true,
            'delivery_method' => 'standard',
            'promo_code' => ' sPoRt10 ',
        ])->assertOk()->assertExactJson([
            'lines' => [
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
            ],
            'subtotal_before_promo' => 3515,
            'subtotal' => 3164,
            'total' => 3514,
            'promo' => ['code' => 'SPORT10', 'status' => 'applied', 'percent' => 10, 'minimum_subtotal' => 2500],
            'delivery' => ['method' => 'standard', 'amount' => 350],
            'gift' => ['name' => 'Пробник', 'amount' => 0],
            'payments' => [
                ['seller_id' => 'merch', 'items_total' => 1710, 'delivery_amount' => 189, 'amount' => 1899],
                ['seller_id' => 'nutrition', 'items_total' => 1454, 'delivery_amount' => 161, 'amount' => 1615],
            ],
        ]);
    }

    public function test_it_returns_a_calculation_when_the_promo_minimum_is_not_met(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-04T12:00:00+03:00'));

        $this->postJson('/api/cart/calculate', [
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
            'registered' => true,
            'delivery_method' => 'express',
            'promo_code' => 'SPORT10',
        ])->assertOk()
            ->assertJsonPath('promo', ['code' => 'SPORT10', 'status' => 'minimum_not_met', 'percent' => 0, 'minimum_subtotal' => 2500])
            ->assertJsonPath('lines.0.promo_discount', 0)
            ->assertJsonPath('subtotal', 1615)
            ->assertJsonPath('total', 2305);
    }

    public function test_promo_dates_follow_server_time_in_moscow(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-12-31T21:00:00Z'));

        $this->postJson('/api/cart/calculate', [
            'items' => [['product_id' => 'whey', 'quantity' => 1]],
            'registered' => false,
            'delivery_method' => 'standard',
            'promo_code' => 'START5',
        ])->assertOk()
            ->assertJsonPath('promo.status', 'inactive')
            ->assertJsonPath('lines.0.category_discount', 0)
            ->assertJsonPath('subtotal', 2000);
    }

    public function test_it_returns_400_for_malformed_json(): void
    {
        $this->call('POST', '/api/cart/calculate', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"items": [}')
            ->assertBadRequest()
            ->assertJsonStructure(['message']);
    }

    public function test_it_returns_json_validation_errors_without_an_accept_header(): void
    {
        $this->call('POST', '/api/cart/calculate', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors'])
            ->assertJsonValidationErrors(['items', 'registered', 'delivery_method']);
    }

    #[DataProvider('invalidFields')]
    public function test_it_rejects_invalid_fields(array $overrides, array $errorFields): void
    {
        $payload = array_replace([
            'items' => [['product_id' => 'shaker', 'quantity' => 1]],
            'registered' => false,
            'delivery_method' => 'standard',
        ], $overrides);

        $this->postJson('/api/cart/calculate', $payload, options: JSON_PRESERVE_ZERO_FRACTION)
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors'])
            ->assertJsonValidationErrors($errorFields);
    }

    public static function invalidFields(): array
    {
        return [
            'empty cart' => [['items' => []], ['items']],
            'items object' => [['items' => (object) [['product_id' => 'shaker', 'quantity' => 1]]], ['items']],
            'item list' => [['items' => [['shaker', 1]]], ['items.0']],
            'more than 100 positions' => [['items' => array_fill(0, 101, ['product_id' => 'shaker', 'quantity' => 1])], ['items']],
            'unknown product' => [['items' => [['product_id' => 'missing', 'quantity' => 1]]], ['items.0.product_id']],
            'numeric product ID' => [['items' => [['product_id' => 1, 'quantity' => 1]]], ['items.0.product_id']],
            'duplicate product' => [['items' => [
                ['product_id' => 'whey', 'quantity' => 1],
                ['product_id' => 'whey', 'quantity' => 2],
            ]], ['items.0.product_id', 'items.1.product_id']],
            'quantity as string' => [['items' => [['product_id' => 'shaker', 'quantity' => '1']]], ['items.0.quantity']],
            'quantity as decimal' => [['items' => [['product_id' => 'shaker', 'quantity' => 1.0]]], ['items.0.quantity']],
            'zero quantity' => [['items' => [['product_id' => 'shaker', 'quantity' => 0]]], ['items.0.quantity']],
            'quantity above limit' => [['items' => [['product_id' => 'shaker', 'quantity' => 1000]]], ['items.0.quantity']],
            'registered as number' => [['registered' => 1], ['registered']],
            'registered as string' => [['registered' => '1'], ['registered']],
            'unknown delivery method' => [['delivery_method' => 'pickup'], ['delivery_method']],
            'promo code as number' => [['promo_code' => 123], ['promo_code']],
            'long promo code' => [['promo_code' => str_repeat('А', 65)], ['promo_code']],
            'long whitespace promo code' => [['promo_code' => str_repeat(' ', 65)], ['promo_code']],
        ];
    }

    public function test_it_accepts_a_null_promo_code_and_uses_server_prices(): void
    {
        $this->postJson('/api/cart/calculate', [
            'items' => [['product_id' => 'shaker', 'quantity' => 999, 'unit_price' => 1]],
            'registered' => false,
            'delivery_method' => 'standard',
            'promo_code' => null,
        ])->assertOk()
            ->assertJsonPath('promo.status', 'none')
            ->assertJsonPath('lines.0.unit_price', 1000)
            ->assertJsonPath('subtotal', 999000);
    }
}
