@php
    $label = match (true) {
        $run->isDraft() => ['Needs mapping', 'warn'],
        $run->isStalled() => ['Stalled', 'warn'],
        $run->status === 'queued' => ['Queued', 'brand'],
        $run->status === 'running' => ['Running', 'brand'],
        $run->status === 'failed' => ['Failed', 'danger'],
        $run->hasErrors() => ['Done with errors', 'warn'],
        default => ['Completed', 'ok'],
    };
@endphp
<span class="badge {{ $label[1] }}" data-field="status-badge">{{ $label[0] }}</span>
