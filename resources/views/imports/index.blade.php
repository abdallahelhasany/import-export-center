@extends('layouts.app')
@section('title', 'Imports')
@section('content')
<div class="page-head">
    <div>
        <h1>Import history</h1>
        <p>Every import with its progress, counts and error report.</p>
    </div>
    <a class="btn" href="{{ route('imports.create') }}">New import</a>
</div>

<div class="card flush">
    @if ($runs->isEmpty())
        <div class="empty">
            <h2>No imports yet</h2>
            <p>Upload a CSV or XLSX file to bring products in. A sample file is in <span class="mono">database/samples</span>.</p>
        </div>
    @else
        <div class="table-scroll">
        <table>
            <thead>
            <tr>
                <th>File</th>
                @if (auth()->user()->is_admin)<th>By</th>@endif
                <th>Status</th>
                <th class="r">Rows</th>
                <th class="r">Created</th>
                <th class="r">Updated</th>
                <th class="r">Unchanged</th>
                <th class="r">Failed</th>
                <th>Started</th>
                <th>Error file</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($runs as $run)
                <tr>
                    <td><a href="{{ route('imports.show', $run) }}">{{ $run->original_name }}</a><div class="muted small">#{{ $run->id }} &middot; {{ strtoupper($run->format) }}</div></td>
                    @if (auth()->user()->is_admin)<td class="muted">{{ $run->user->name }}</td>@endif
                    <td>@include('imports._status', ['run' => $run])</td>
                    <td class="r">{{ number_format($run->processed_rows) }} / {{ number_format($run->total_rows) }}</td>
                    <td class="r">{{ number_format($run->created_count) }}</td>
                    <td class="r">{{ number_format($run->updated_count) }}</td>
                    <td class="r">{{ number_format($run->unchanged_count) }}</td>
                    <td class="r">{{ number_format($run->failed_count) }}</td>
                    <td class="muted">{{ $run->started_at?->format('Y-m-d H:i') ?? ($run->isDraft() ? 'Not started' : 'Waiting') }}</td>
                    <td>
                        @if ($run->hasErrors())
                            <a href="{{ route('imports.errors', $run) }}">Download</a>
                        @else
                            <span class="muted">None</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        {{ $runs->links('pagination.simple') }}
    @endif
</div>
@endsection
