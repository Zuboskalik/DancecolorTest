<?php

namespace Tests\Feature;

use Tests\TestCase;

class CatalogTest extends TestCase
{
    public function test_it_returns_the_public_catalog(): void
    {
        $this->getJson('/api/catalog')->assertOk()->assertExactJson([
            'products' => [
                ['id' => 'whey', 'name' => 'Сывороточный протеин', 'unit_price' => 2000, 'seller_id' => 'nutrition'],
                ['id' => 'shaker', 'name' => 'Шейкер', 'unit_price' => 1000, 'seller_id' => 'merch'],
                ['id' => 'creatine', 'name' => 'Креатин', 'unit_price' => 1200, 'seller_id' => 'nutrition'],
                ['id' => 'tshirt', 'name' => 'Футболка', 'unit_price' => 1500, 'seller_id' => 'merch'],
            ],
            'sellers' => [
                ['id' => 'nutrition', 'name' => 'Спортивное питание'],
                ['id' => 'merch', 'name' => 'Мерч'],
            ],
        ]);
    }
}
