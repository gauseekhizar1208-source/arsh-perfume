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
