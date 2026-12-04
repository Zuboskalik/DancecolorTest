<?php

namespace App\Http\Controllers;

use App\Cart\CartCalculator;
use App\Catalog\CatalogLoader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use JsonException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class CalculateCartController extends Controller
{
    public function __invoke(Request $request, CatalogLoader $catalogLoader, CartCalculator $calculator): JsonResponse
    {
        try {
            // Сохраняем различие между массивами и объектами JSON с числовыми ключами.
            $payload = json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return response()->json(['message' => 'Invalid JSON.'], Response::HTTP_BAD_REQUEST);
        }

        $data = $payload instanceof stdClass ? get_object_vars($payload) : [];
        if (is_array($data['items'] ?? null)) {
            $data['items'] = array_map(fn (mixed $item) => $item instanceof stdClass ? get_object_vars($item) : null, $data['items']);
        }

        $catalog = $catalogLoader->load(resource_path('catalog/demo.json'));
        $validator = Validator::make($data, [
            'items' => ['bail', 'required', 'array', 'min:1', 'max:100'],
            'items.*' => ['bail', 'required', 'array'],
            'items.*.product_id' => ['bail', 'required', 'string', 'distinct:strict', Rule::in(array_keys($catalog['products']))],
            'items.*.quantity' => ['bail', 'required', 'integer:strict', 'between:1,999'],
            'registered' => ['bail', 'required', 'boolean:strict'],
            'delivery_method' => ['bail', 'required', 'string', Rule::in(['standard', 'express'])],
            'promo_code' => ['nullable', 'string'],
        ]);

        // Laravel пропускает обычные правила для строк из одних пробелов.
        $promoCode = $data['promo_code'] ?? null;
        if (is_string($promoCode) && mb_strlen($promoCode) > 64) {
            $validator->after(fn ($validator) => $validator->errors()->add(
                'promo_code',
                __('validation.max.string', ['attribute' => 'promo code', 'max' => 64]),
            ));
        }

        if ($validator->fails()) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => $validator->errors()->toArray(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $validated = $validator->validated();

        return response()->json($calculator->calculate(
            $validated['items'],
            $validated['registered'],
            $catalog,
            now(),
            promoCode: $validated['promo_code'] ?? null,
            deliveryMethod: $validated['delivery_method'],
        ));
    }
}
