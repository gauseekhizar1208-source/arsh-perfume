<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\FeatureTestCase;

class AdminProductTest extends FeatureTestCase
{
    public function test_new_variant_sku_is_blank_and_optional_in_the_form(): void
    {
        $response = $this->actingAs($this->admin())->get('/admin/products/create')->assertOk();
        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $input = (new \DOMXPath($dom))->query('//input[@id="v-sku-0"]')->item(0);

        $this->assertSame('', $input->getAttribute('value'));
        $this->assertFalse($input->hasAttribute('required'));
    }

    public function test_blank_variant_skus_are_generated_from_the_product_sku(): void
    {
        $payload = $this->productPayload();
        $payload['variants'][0]['sku'] = '';
        $payload['variants'][] = array_merge($payload['variants'][0], ['name' => '12 ml', 'size_ml' => 12]);

        $this->actingAs($this->admin())->post('/admin/products', $payload)->assertSessionHasNoErrors();

        $product = Product::query()->where('sku', $payload['sku'])->firstOrFail();
        $this->assertSame(['TEST-OUD-8-1', 'TEST-OUD-8-2'], $product->variants()->pluck('sku')->all());
    }

    public function test_legacy_new_variant_placeholder_does_not_collide_with_an_existing_minus_one_sku(): void
    {
        $existing = $this->sellableVariant();
        $existing->update(['sku' => '-1']);
        $payload = $this->productPayload();
        $payload['variants'][0]['sku'] = '-1';

        $this->actingAs($this->admin())->post('/admin/products', $payload)->assertSessionHasNoErrors();

        $product = Product::query()->where('sku', $payload['sku'])->firstOrFail();
        $this->assertSame('TEST-OUD-8-1', $product->variants()->firstOrFail()->sku);
        $this->assertSame('-1', $existing->fresh()->sku);
    }

    public function test_duplicate_variant_sku_is_a_validation_error_instead_of_a_database_error(): void
    {
        $existing = $this->sellableVariant();
        $payload = $this->productPayload();
        $payload['variants'][0]['sku'] = $existing->sku;

        $this->actingAs($this->admin())->post('/admin/products', $payload)
            ->assertSessionHasErrors('variants.0.sku');

        $this->assertDatabaseMissing('products', ['sku' => $payload['sku']]);
        $this->assertSame(10, $existing->fresh()->stock);
    }

    public function test_duplicate_variant_sku_on_update_leaves_existing_data_unchanged(): void
    {
        $existing = $this->sellableVariant();
        $other = $this->sellableVariant();
        $product = $existing->product;
        $payload = $this->productPayload(['sku' => $product->sku]);
        $payload['variants'][0]['id'] = $existing->id;
        $payload['variants'][0]['sku'] = $other->sku;

        $this->actingAs($this->admin())->put(route('admin.products.update', $product), $payload)
            ->assertSessionHasErrors('variants.0.sku');

        $this->assertSame($existing->sku, $existing->fresh()->sku);
        $this->assertSame(10, $existing->fresh()->stock);
    }

    public function test_another_products_variant_id_cannot_bypass_sku_validation(): void
    {
        $existing = $this->sellableVariant();
        $other = $this->sellableVariant();
        $payload = $this->productPayload(['sku' => $existing->product->sku]);
        $payload['variants'][0]['id'] = $other->id;
        $payload['variants'][0]['sku'] = $other->sku;

        $this->actingAs($this->admin())->put(route('admin.products.update', $existing->product), $payload)
            ->assertSessionHasErrors(['variants.0.id', 'variants.0.sku']);
    }

    public function test_generated_variant_sku_fits_the_limit_for_long_product_skus(): void
    {
        $payload = $this->productPayload(['sku' => str_repeat('A', 64)]);
        $payload['variants'][0]['sku'] = '';

        $this->actingAs($this->admin())->post('/admin/products', $payload)->assertSessionHasNoErrors();

        $product = Product::query()->where('sku', $payload['sku'])->firstOrFail();
        $this->assertSame(str_repeat('A', 62).'-1', $product->variants()->firstOrFail()->sku);
    }

    public function test_duplicate_skus_in_the_same_submission_remain_invalid(): void
    {
        $payload = $this->productPayload();
        $payload['variants'][] = array_merge($payload['variants'][0], ['name' => '12 ml', 'size_ml' => 12]);

        $this->actingAs($this->admin())->post('/admin/products', $payload)
            ->assertSessionHasErrors(['variants.0.sku', 'variants.1.sku']);
    }

    public function test_validation_error_preserves_added_sizes_and_their_values(): void
    {
        $existing = $this->sellableVariant();
        $payload = $this->productPayload();
        $payload['variants'][] = [
            'name' => '12 ml', 'sku' => $existing->sku, 'size_ml' => 12,
            'price' => '159.00', 'sale_price' => '149.00', 'stock' => 7, 'is_active' => '0',
        ];
        $this->actingAs($this->admin())->from('/admin/products/create')->post('/admin/products', $payload)
            ->assertRedirect('/admin/products/create')->assertSessionHasErrors('variants.1.sku');

        $response = $this->get('/admin/products/create')->assertOk();
        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertStringContainsString('variants: 2', $xpath->query('//form[@id="product-form"]')->item(0)->getAttribute('x-data'));
        foreach (['n-name-1' => '12 ml', 'n-sku-1' => $existing->sku, 'n-ml-1' => '12', 'n-price-1' => '159.00', 'n-sale-1' => '149.00', 'n-stock-1' => '7'] as $id => $value) {
            $this->assertSame($value, $xpath->query('//input[@id="'.$id.'"]')->item(0)->getAttribute('value'));
        }
        $this->assertFalse($xpath->query('//input[@type="checkbox" and @name="variants[1][is_active]"]')->item(0)->hasAttribute('checked'));
    }

    public function test_new_product_form_defaults_to_active(): void
    {
        $this->actingAs($this->admin())->get('/admin/products/create')
            ->assertOk()
            ->assertViewHas('product', fn (Product $product) => $product->status === Product::STATUS_ACTIVE);
    }

    public function test_new_product_with_image_is_active_when_status_is_omitted(): void
    {
        Storage::fake('public');
        $payload = $this->productPayload(['images' => [UploadedFile::fake()->image('attar.jpg', 600, 600)]]);
        unset($payload['status']);

        $this->actingAs($this->admin())->post('/admin/products', $payload)
            ->assertSessionHasNoErrors()->assertRedirect();

        $product = Product::query()->where('sku', 'TEST-OUD-8')->firstOrFail();
        $this->assertSame(Product::STATUS_ACTIVE, $product->status);
        $this->assertTrue(Product::visibleInShop()->whereKey($product->id)->exists());
        Storage::disk('public')->assertExists($product->images()->firstOrFail()->path);
    }

    public function test_product_edit_form_keeps_status_and_save_inside_product_form_with_existing_images(): void
    {
        $variant = $this->sellableVariant();
        $product = $variant->product;
        $primary = $product->images()->create(['path' => 'products/primary.jpg', 'is_primary' => true]);
        $secondary = $product->images()->create(['path' => 'products/secondary.jpg', 'is_primary' => false]);

        $response = $this->actingAs($this->admin())->get(route('admin.products.edit', $product))->assertOk();
        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);

        $this->assertSame(1, $xpath->query('//form[@id="product-form"]//select[@name="status"]')->length);
        $this->assertSame(1, $xpath->query('//form[@id="product-form"]//button[@type="submit" and not(@form)]')->length);
        $this->assertSame(0, $xpath->query('//form[@id="product-form"]//form')->length);
        foreach ([$primary, $secondary] as $image) {
            $this->assertSame(1, $xpath->query('//form[@id="product-image-remove-'.$image->id.'" and not(ancestor::form)]')->length);
            $this->assertSame(1, $xpath->query('//button[@form="product-image-remove-'.$image->id.'"]')->length);
        }
        $this->assertSame(1, $xpath->query('//form[@id="product-image-primary-'.$secondary->id.'" and not(ancestor::form)]')->length);
        $this->assertSame(1, $xpath->query('//button[@form="product-image-primary-'.$secondary->id.'"]')->length);
    }

    public function test_admin_can_manually_change_status_on_a_product_with_images(): void
    {
        $product = Product::factory()->draft()->create();
        $variant = ProductVariant::factory()->for($product)->create(['price' => '119.00', 'stock' => 4]);
        $product->images()->create(['path' => 'products/primary.jpg', 'is_primary' => true]);
        $payload = $this->productPayload(['sku' => $product->sku]);
        $payload['variants'][0]['id'] = $variant->id;
        $payload['variants'][0]['sku'] = $variant->sku;

        foreach ([Product::STATUS_ACTIVE, Product::STATUS_DRAFT, Product::STATUS_ARCHIVED, Product::STATUS_ACTIVE] as $status) {
            $payload['status'] = $status;
            $this->actingAs($this->admin())->put(route('admin.products.update', $product), $payload)
                ->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame($status, $product->refresh()->status);
        }
    }

    public function test_default_active_product_still_requires_a_priced_active_variant(): void
    {
        $payload = $this->productPayload();
        unset($payload['status']);
        $payload['variants'][0]['price'] = null;

        $this->actingAs($this->admin())->post('/admin/products', $payload)->assertSessionHasErrors('status');
        $this->assertDatabaseMissing('products', ['sku' => 'TEST-OUD-8']);
    }

    public function test_update_requires_an_explicit_status_instead_of_defaulting_to_active(): void
    {
        $product = Product::factory()->draft()->create();
        $payload = $this->productPayload(['sku' => $product->sku]);
        unset($payload['status']);

        $this->actingAs($this->admin())->put(route('admin.products.update', $product), $payload)
            ->assertSessionHasErrors('status');
        $this->assertSame(Product::STATUS_DRAFT, $product->fresh()->status);
    }

    private function productPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test Oud Attar',
            'sku' => 'TEST-OUD-8',
            'status' => 'draft',
            'category_id' => Category::factory()->create()->id,
            'variants' => [
                ['name' => '8 ml', 'sku' => 'TEST-OUD-8-V1', 'size_ml' => 8, 'price' => '119.00', 'stock' => 4, 'is_active' => '1'],
            ],
        ], $overrides);
    }

    public function test_admin_creates_draft_product_with_generated_slug_and_stock(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/products', $this->productPayload())
            ->assertRedirect();

        $product = Product::query()->where('sku', 'TEST-OUD-8')->firstOrFail();
        $this->assertSame('test-oud-attar', $product->slug);
        $this->assertSame(Product::STATUS_DRAFT, $product->status);
        $this->assertSame(4, $product->variants()->firstOrFail()->stock);
        $this->assertDatabaseHas('inventory_movements', ['product_variant_id' => $product->variants()->first()->id, 'quantity_change' => 4]);
    }

    public function test_product_cannot_be_published_without_a_price(): void
    {
        $payload = $this->productPayload(['status' => 'active']);
        $payload['variants'][0]['price'] = null;

        $this->actingAs($this->admin())->post('/admin/products', $payload)
            ->assertSessionHasErrors('status');

        $this->assertDatabaseMissing('products', ['sku' => 'TEST-OUD-8']);
    }

    public function test_sale_price_must_be_below_regular_price(): void
    {
        $payload = $this->productPayload();
        $payload['variants'][0]['sale_price'] = '150.00';

        $this->actingAs($this->admin())->post('/admin/products', $payload)
            ->assertSessionHasErrors('variants.0.sale_price');
    }

    public function test_non_image_upload_is_rejected(): void
    {
        Storage::fake('public');
        $payload = $this->productPayload(['images' => [UploadedFile::fake()->create('evil.php', 4, 'application/x-php')]]);

        $this->actingAs($this->admin())->post('/admin/products', $payload)
            ->assertSessionHasErrors('images.0');

        Storage::disk('public')->assertDirectoryEmpty('products');
    }

    public function test_valid_image_is_stored_with_random_name(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('photo.jpg', 800, 800);

        $this->actingAs($this->admin())->post('/admin/products', $this->productPayload(['images' => [$file]]))
            ->assertSessionHasNoErrors();

        $image = Product::query()->where('sku', 'TEST-OUD-8')->firstOrFail()->images()->firstOrFail();
        $this->assertStringNotContainsString('photo', $image->path);
        Storage::disk('public')->assertExists($image->path);
    }

    public function test_customer_cannot_create_products(): void
    {
        $this->actingAs($this->customer())->post('/admin/products', $this->productPayload())
            ->assertForbidden();
    }
}
