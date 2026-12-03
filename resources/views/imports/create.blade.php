@extends('layouts.app')
@section('title', 'New import')
@section('content')
<div class="page-head">
    <div>
        <h1>New import</h1>
        <p>Step 1 of 2. Upload the file, then map its columns.</p>
    </div>
</div>
<div class="card" style="max-width:640px">
    <form method="POST" action="{{ route('imports.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="field">
            <label for="file">CSV or XLSX file</label>
            <input id="file" type="file" name="file" accept=".csv,.txt,.xlsx" required>
            <div class="hint">The first row must hold column headers. Up to {{ intdiv(config('imports.max_upload_kb'), 1024) }} MB. Comma, semicolon, tab and pipe separated CSV files are detected automatically.</div>
            @error('file')<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="field actions"><button class="btn" type="submit">Upload and continue</button><a class="btn quiet" href="{{ route('imports.index') }}">Cancel</a></div>
    </form>
</div>
@endsection
