<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $products = Product::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('sku', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%')
                ->orWhere('name', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%')))
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('products.index', ['products' => $products, 'search' => $search, 'total' => Product::query()->count()]);
    }
}
