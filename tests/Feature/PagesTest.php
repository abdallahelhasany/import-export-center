<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_carries_the_wordmark_and_credit_line(): void
    {
        $user = User::factory()->create();

        foreach (['/imports', '/imports/new', '/export', '/products'] as $url) {
            $this->actingAs($user)->get($url)->assertOk()
                ->assertSee('Abdallah Elhasany', false)
                ->assertSee('Abdallah Elhasany | عبدالله الحسني', false)
                ->assertSee('css/app.css', false)
                ->assertDontSee('cdn.tailwindcss.com', false);
        }
    }

    public function test_products_can_be_searched_and_paginated(): void
    {
        Product::factory()->count(25)->create();
        Product::factory()->create(['sku' => 'FINDME-1', 'name' => 'Needle']);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/products?q=findme')->assertOk()->assertSee('FINDME-1')->assertSee('Needle');
        $this->actingAs($user)->get('/products')->assertOk()->assertSee('Page 1 of 2');
        $this->actingAs($user)->get('/products?q=%25')->assertOk()->assertSee('No products found');
    }

    public function test_unknown_pages_render_the_themed_404(): void
    {
        $this->get('/nowhere')->assertNotFound()
            ->assertSee('Page not found')
            ->assertSee('Abdallah Elhasany | عبدالله الحسني', false);
    }

    public function test_a_missing_run_is_a_404(): void
    {
        $this->actingAs(User::factory()->create())->get('/imports/9999')->assertNotFound();
    }
}
