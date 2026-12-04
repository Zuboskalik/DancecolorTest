<?php

namespace Tests\Unit;

use App\Catalog\CatalogLoader;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class CatalogLoaderTest extends TestCase
{
    public function test_it_indexes_promo_codes_in_normalized_form(): void
    {
        $pathToCatalog = __DIR__.'/../../resources/catalog/demo.json';
        $data = (new Filesystem)->json($pathToCatalog, JSON_THROW_ON_ERROR);
        $data['promo_codes'][0]['code'] = ' sPoRt10 ';

        $files = $this->createStub(Filesystem::class);
        $files->method('get')->willReturn(json_encode($data, JSON_THROW_ON_ERROR));

        $catalog = (new CatalogLoader($files))->load($pathToCatalog);

        $this->assertSame('SPORT10', $catalog['promo_codes']['SPORT10']['code']);
    }

    #[DataProvider('invalidFields')]
    public function test_it_rejects_invalid_catalog_data(array $path, mixed $value, string $message): void
    {
        $files = new Filesystem;
        $pathToCatalog = __DIR__.'/../../resources/catalog/demo.json';
        $data = $files->json($pathToCatalog, JSON_THROW_ON_ERROR);
        $field = &$data;
        foreach ($path as $key) {
            $field = &$field[$key];
        }
        $field = $value;
        unset($field);

        $files = $this->createMock(Filesystem::class);
        $files->expects($this->once())->method('get')->with($pathToCatalog)
            ->willReturn(json_encode($data, JSON_THROW_ON_ERROR));

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage($message);

        (new CatalogLoader($files))->load($pathToCatalog);
    }

    public static function invalidFields(): array
    {
        return [
            'unknown seller' => [['products', 0, 'seller_id'], 'unknown', 'products.whey.seller_id: unknown reference'],
            'unknown category' => [['products', 0, 'category_ids', 0], 'unknown', 'products.whey.category_ids.0: unknown reference'],
            'unknown parent' => [['categories', 1, 'parent_id'], 'unknown', 'categories.protein.parent_id: unknown reference'],
            'category cycle' => [['categories', 0, 'parent_id'], 'protein', 'categories.nutrition.parent_id: cycle'],
            'duplicate ID' => [['products', 1, 'id'], 'whey', 'products.1.id: duplicate identifier'],
            'duplicate normalized promo code' => [['promo_codes', 1, 'code'], ' sport10 ', 'promo_codes.1.code: duplicate identifier SPORT10'],
            'invalid percentage' => [['categories', 0, 'promotion', 'percent'], 101, 'categories.nutrition.promotion.percent'],
            'invalid date' => [['promo_codes', 0, 'starts_on'], '2026-02-30', 'promo_codes.SPORT10: expected an ordered range'],
            'reversed period' => [['promo_codes', 0, 'ends_on'], '2025-12-31', 'promo_codes.SPORT10: expected an ordered range'],
            'negative amount' => [['delivery', 'standard', 'amount'], -1, 'delivery.standard.amount'],
        ];
    }
}
