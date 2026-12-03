@extends('layouts.app')
@section('title', 'Export')
@section('content')
<div class="page-head"><div><h1>Export products</h1><p>Choose the columns and the format. The file can be imported again as it is.</p></div></div>
<div class="card" style="max-width:720px">
    <form method="POST" action="{{ route('exports.store') }}">
        @csrf
        <div class="field">
            <label>Columns</label>
            <div class="checks">
                @foreach ($columns as $key => $label)
                    <label class="check"><input type="checkbox" name="columns[]" value="{{ $key }}" @checked(in_array($key, old('columns', ['sku', 'name', 'category', 'price', 'stock', 'active']), true))> {{ $label }}</label>
                @endforeach
            </div>
            @error('columns')<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="grid cols-2" style="margin-top:16px">
            <div class="field">
                <label for="format">Format</label>
                <select id="format" name="format">
                    <option value="csv" @selected(old('format') === 'csv')>CSV (UTF-8)</option>
                    <option value="xlsx" @selected(old('format') === 'xlsx')>Excel (.xlsx)</option>
                </select>
                @error('format')<div class="error">{{ $message }}</div>@enderror
            </div>
            <div class="field" style="margin-top:0">
                <label for="category">Category</label>
                <select id="category" name="category">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)<option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>@endforeach
                </select>
            </div>
        </div>
        <div class="field"><label class="check"><input type="checkbox" name="only_active" value="1" @checked(old('only_active'))> Active products only</label></div>
        <div class="field actions"><button class="btn" type="submit">Download export</button></div>
    </form>
</div>
@endsection
