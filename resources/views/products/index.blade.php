@extends('layouts.app')
@section('title', 'Products')
@section('content')
<div class="page-head">
    <div><h1>Products</h1><p>{{ number_format($total) }} in the catalogue. Imports write here, exports read from here.</p></div>
    <form method="GET" action="{{ route('products.index') }}" class="actions">
        <input type="text" name="q" value="{{ $search }}" placeholder="Search SKU or name" aria-label="Search" style="width:240px">
        <button class="btn secondary" type="submit">Search</button>
    </form>
</div>
<div class="card flush">
    @if ($products->isEmpty())
        <div class="empty"><h2>No products found</h2><p>Import a file to fill the catalogue.</p></div>
    @else
        <div class="table-scroll">
        <table>
            <thead><tr><th>SKU</th><th>Name</th><th>Category</th><th class="r">Price</th><th class="r">Stock</th><th>Status</th></tr></thead>
            <tbody>
            @foreach ($products as $product)
                <tr>
                    <td class="mono">{{ $product->sku }}</td>
                    <td>{{ $product->name }}</td>
                    <td class="muted">{{ $product->category ?? 'None' }}</td>
                    <td class="r">{{ number_format((float) $product->price, 2) }}</td>
                    <td class="r">{{ number_format($product->stock) }}</td>
                    <td><span class="badge {{ $product->active ? 'ok' : '' }}">{{ $product->active ? 'Active' : 'Inactive' }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        {{ $products->links('pagination.simple') }}
    @endif
</div>
@endsection
