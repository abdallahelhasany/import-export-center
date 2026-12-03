@extends('layouts.app')
@section('title', 'Import #'.$run->id)
@section('content')
@php($live = $run->isActive() && ! $run->isStalled())
<div class="page-head">
    <div>
        <h1>{{ $run->original_name }}</h1>
        <p>Import #{{ $run->id }} by {{ $run->user->name }} &middot; {{ strtoupper($run->format) }} &middot; batches of {{ $run->batch_size }} rows</p>
    </div>
    <div class="actions">
        @include('imports._status', ['run' => $run])
        @can('resume', $run)
            <form method="POST" action="{{ route('imports.resume', $run) }}">@csrf<button class="btn" type="submit">Resume from row {{ $run->cursor + 1 }}</button></form>
        @endcan
    </div>
</div>

@if ($run->isDraft())
    <div class="notice">This import has not been started. <a href="{{ route('imports.mapping', $run) }}">Map the columns</a> to continue.</div>
@endif
@if ($run->status === 'failed')
    <div class="alert" role="alert">
        The import stopped after row {{ $run->cursor }} of {{ $run->total_rows + 1 }}. Everything before that row is committed and will not be imported again.
        @if ($run->failure_message)<div class="small" style="margin-top:4px">Reason: {{ $run->failure_message }}</div>@endif
    </div>
@elseif ($run->isStalled())
    <div class="notice">No progress for over {{ config('imports.stall_after_seconds') }} seconds. The worker may have stopped. Resuming continues after row {{ $run->cursor }}.</div>
@endif

<div @if ($live) data-progress-url="{{ route('imports.progress', $run) }}" @endif>
    <div class="card">
        <div class="card-head">
            <h2>Progress</h2>
            <span class="num muted"><span data-field="processed">{{ $run->processed_rows }}</span> of <span data-field="total">{{ $run->total_rows }}</span> rows &middot; <span data-field="percent">{{ $run->percent() }}</span>%</span>
        </div>
        <div class="bar @if ($run->status === 'failed') failed @endif" role="progressbar" aria-valuenow="{{ $run->percent() }}" aria-valuemin="0" aria-valuemax="100"><span style="width:{{ $run->percent() }}%"></span></div>
        @if ($run->resume_count > 0)<p class="muted small" style="margin-top:10px">Resumed {{ $run->resume_count }} time(s).</p>@endif
    </div>

    <div class="grid cols-6" style="margin-top:16px">
        <div class="stat"><div class="label">Remaining</div><div class="value" data-field="remaining">{{ $run->remainingRows() }}</div></div>
        <div class="stat ok"><div class="label">Created</div><div class="value" data-field="created">{{ $run->created_count }}</div></div>
        <div class="stat"><div class="label">Updated</div><div class="value" data-field="updated">{{ $run->updated_count }}</div></div>
        <div class="stat"><div class="label">Unchanged</div><div class="value" data-field="unchanged">{{ $run->unchanged_count }}</div></div>
        <div class="stat"><div class="label">Blank rows</div><div class="value" data-field="skipped">{{ $run->skipped_count }}</div></div>
        <div class="stat danger"><div class="label">Failed rows</div><div class="value" data-field="failed">{{ $run->failed_count }}</div></div>
    </div>
</div>

<div class="card flush" style="margin-top:16px">
    <div style="padding:24px 28px 0" class="card-head">
        <div><h2>Error report</h2><p class="muted small" style="margin-top:4px">Rows that failed validation were skipped. Every other row was still imported.</p></div>
        @if ($errorCount > 0)<a class="btn secondary" href="{{ route('imports.errors', $run) }}">Download error file</a>@endif
    </div>
    @if ($errorCount === 0)
        <div class="empty" style="padding:28px">{{ $run->isFinished() ? 'No row errors.' : 'No row errors so far.' }}</div>
    @else
        <div class="table-scroll">
        <table>
            <thead><tr><th class="r">Row</th><th>Column</th><th>Value</th><th>Reason</th></tr></thead>
            <tbody>
            @foreach ($sampleErrors as $error)
                <tr><td class="r">{{ $error->row_number }}</td><td>{{ $error->column }}</td><td class="mono">{{ $error->value !== '' ? $error->value : '(empty)' }}</td><td>{{ $error->message }}</td></tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @if ($errorCount > $sampleErrors->count())<div class="pager"><span>Showing the first {{ $sampleErrors->count() }} of {{ number_format($errorCount) }} problems. The download has all of them.</span></div>@endif
    @endif
</div>

<div class="actions" style="margin-top:20px">
    <a class="btn quiet" href="{{ route('imports.index') }}">Back to history</a>
    @can('delete', $run)
        <form method="POST" action="{{ route('imports.destroy', $run) }}" onsubmit="return confirm('Remove this run and its source file? Imported products stay.')">@csrf @method('DELETE')<button class="btn quiet" type="submit">Remove run</button></form>
    @endcan
</div>
@if ($live)
    @push('scripts')
        <script src="{{ asset('js/progress.js') }}"></script>
    @endpush
@endif
@endsection
