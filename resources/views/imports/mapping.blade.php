@extends('layouts.app')
@section('title', 'Map columns')
@section('content')
<div class="page-head">
    <div>
        <h1>Map columns</h1>
        <p>Step 2 of 2. Match the columns of <strong>{{ $run->original_name }}</strong> to product fields.</p>
    </div>
</div>

@if ($duplicate)
    <div class="notice" role="status">
        This exact file was already imported in run <a href="{{ route('imports.show', $duplicate) }}">#{{ $duplicate->id }}</a>.
        Importing it again is safe: rows are matched by SKU, so nothing is duplicated and unchanged rows are counted as unchanged.
    </div>
@endif
@if ($errors->any())
    <div class="alert" role="alert">
        @foreach ($errors->all() as $message)<div>{{ $message }}</div>@endforeach
    </div>
@endif

<form method="POST" action="{{ route('imports.start', $run) }}">
    @csrf
    <div class="card">
        <div class="card-head"><h2>Fields</h2><span class="muted small">Required fields are marked. Rows are matched to existing products by SKU.</span></div>
        <div class="table-scroll">
        <table>
            <thead><tr><th>Product field</th><th>File column</th></tr></thead>
            <tbody>
            @foreach ($fields as $key => $field)
                @php($selected = old("mapping.$key", $guess[$key]))
                <tr>
                    <td>{{ $field['label'] }} @if ($field['required'])<span class="badge brand">required</span>@endif</td>
                    <td style="max-width:320px">
                        <select name="mapping[{{ $key }}]" aria-label="Column for {{ $field['label'] }}">
                            <option value="">Not imported</option>
                            @foreach ($run->headers as $index => $header)
                                <option value="{{ $index }}" @selected((string) $selected === (string) $index)>{{ $header !== '' ? $header : 'Column '.($index + 1) }}</option>
                            @endforeach
                        </select>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </div>

    <div class="card flush">
        <div style="padding:20px 28px 0"><h2>Preview</h2><p class="muted small" style="margin:4px 0 14px">First {{ count($preview) }} data rows of the file.</p></div>
        <div class="table-scroll">
        <table>
            <thead><tr><th class="r">Row</th>@foreach ($run->headers as $index => $header)<th>{{ $header !== '' ? $header : 'Column '.($index + 1) }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($preview as $number => $cells)
                <tr><td class="r muted">{{ $number }}</td>@foreach ($run->headers as $index => $header)<td>{{ $cells[$index] ?? '' }}</td>@endforeach</tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </div>

    <div class="card">
        <div class="field" style="max-width:320px">
            <label for="batch_size">Batch size</label>
            <select id="batch_size" name="batch_size">
                @foreach (config('imports.batch_sizes') as $size)
                    <option value="{{ $size }}" @selected((int) old('batch_size', $run->batch_size) === $size)>{{ $size }} rows per batch</option>
                @endforeach
            </select>
            <div class="hint">Each batch is committed on its own. If the run stops, it resumes after the last committed batch.</div>
        </div>
        <div class="field actions"><button class="btn" type="submit">Start import</button><a class="btn quiet" href="{{ route('imports.index') }}">Decide later</a></div>
    </div>
</form>
@endsection
