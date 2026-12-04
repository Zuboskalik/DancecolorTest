<?php

use App\Catalog\CatalogLoader;
use App\Http\Controllers\CalculateCartController;
use Illuminate\Support\Facades\Route;

Route::get('/catalog', function (CatalogLoader $loader) {
    $catalog = $loader->load(resource_path('catalog/demo.json'));

    return response()->json([
        'products' => array_values(array_map(
            fn (array $product) => [
                'id' => $product['id'],
                'name' => $product['name'],
                'unit_price' => $product['unit_price'],
                'seller_id' => $product['seller_id'],
            ],
            $catalog['products'],
        )),
        'sellers' => array_values(array_map(
            fn (array $seller) => ['id' => $seller['id'], 'name' => $seller['name']],
            $catalog['sellers'],
        )),
    ]);
});

Route::post('/cart/calculate', CalculateCartController::class);
