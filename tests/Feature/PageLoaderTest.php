<?php

namespace Tests\Feature;

use Tests\FeatureTestCase;

class PageLoaderTest extends FeatureTestCase
{
    public function test_storefront_has_one_accessible_branded_loader(): void
    {
        $response = $this->get('/shop')->assertOk();
        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);

        $this->assertSame(1, $xpath->query('//*[@data-page-loader and @role="status" and @aria-hidden="true"]')->length);
        $response->assertSee('Loading Arsh')->assertSee('arsh-loader-bottle');
    }

    public function test_admin_has_the_same_loader(): void
    {
        $this->actingAs($this->admin())->get('/admin/products/create')->assertOk()
            ->assertSee('data-page-loader', false)->assertSee('Loading Arsh');
    }
}
