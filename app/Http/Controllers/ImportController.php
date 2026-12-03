<?php

namespace App\Http\Controllers;

use App\Actions\CreateImportFromUpload;
use App\Actions\ResumeImport;
use App\Actions\StartImport;
use App\Exports\ErrorReportWriter;
use App\Http\Requests\StartImportRequest;
use App\Http\Requests\UploadImportRequest;
use App\Imports\ProductSchema;
use App\Imports\SpreadsheetReader;
use App\Models\ImportRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImportController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', ImportRun::class);

        $runs = ImportRun::query()
            ->with('user')
            ->when(! $request->user()->is_admin, fn ($q) => $q->where('user_id', $request->user()->id))
            ->latest('id')
            ->paginate(15);

        return view('imports.index', ['runs' => $runs]);
    }

    public function create(): View
    {
        $this->authorize('viewAny', ImportRun::class);

        return view('imports.create');
    }

    public function store(UploadImportRequest $request, CreateImportFromUpload $action): RedirectResponse
    {
        $run = $action->handle($request->user(), $request->file('file'));

        return redirect()->route('imports.mapping', $run);
    }

    public function mapping(ImportRun $run): View|RedirectResponse
    {
        $this->authorize('view', $run);

        if (! $run->isDraft()) {
            return redirect()->route('imports.show', $run);
        }
        $this->authorize('update', $run);

        $reader = new SpreadsheetReader(
            Storage::disk(config('imports.disk'))->path($run->stored_path),
            $run->format,
            $run->delimiter,
        );

        return view('imports.mapping', [
            'run' => $run,
            'fields' => ProductSchema::fields(),
            'guess' => ProductSchema::guessMapping($run->headers),
            'preview' => $reader->slice(2, (int) config('imports.preview_rows')),
            'duplicate' => ImportRun::query()
                ->where('file_hash', $run->file_hash)
                ->where('user_id', $run->user_id)
                ->where('status', ImportRun::COMPLETED)
                ->latest('id')
                ->first(),
        ]);
    }

    public function start(StartImportRequest $request, ImportRun $run, StartImport $action): RedirectResponse
    {
        $action->handle($run, $request->normalisedMapping(), (int) $request->integer('batch_size'));

        return redirect()->route('imports.show', $run)->with('status', 'Import queued. Progress updates below.');
    }

    public function show(ImportRun $run): View
    {
        $this->authorize('view', $run);

        return view('imports.show', [
            'run' => $run->load('user'),
            'fields' => ProductSchema::fields(),
            'sampleErrors' => $run->errors()->limit(10)->get(),
            'errorCount' => $run->errors()->count(),
        ]);
    }

    public function progress(ImportRun $run): JsonResponse
    {
        $this->authorize('view', $run);

        return response()->json([
            'status' => $run->status,
            'finished' => $run->isFinished(),
            'stalled' => $run->isStalled(),
            'can_resume' => $run->canResume(),
            'percent' => $run->percent(),
            'total' => $run->total_rows,
            'processed' => $run->processed_rows,
            'remaining' => $run->remainingRows(),
            'created' => $run->created_count,
            'updated' => $run->updated_count,
            'unchanged' => $run->unchanged_count,
            'skipped' => $run->skipped_count,
            'failed' => $run->failed_count,
        ]);
    }

    public function resume(ImportRun $run, ResumeImport $action): RedirectResponse
    {
        $this->authorize('resume', $run);

        $action->handle($run);

        return redirect()->route('imports.show', $run)->with('status', 'Import re-queued. It continues after row '.$run->cursor.'.');
    }

    public function errors(ImportRun $run, ErrorReportWriter $writer): BinaryFileResponse
    {
        $this->authorize('view', $run);

        $path = tempnam(sys_get_temp_dir(), 'errors-');
        $writer->write($run, $path);

        return response()
            ->download($path, 'import-'.$run->id.'-errors.csv', ['Content-Type' => 'text/csv; charset=UTF-8'])
            ->deleteFileAfterSend(true);
    }

    public function destroy(ImportRun $run): RedirectResponse
    {
        $this->authorize('delete', $run);

        Storage::disk(config('imports.disk'))->delete($run->stored_path);
        $run->delete();

        return redirect()->route('imports.index')->with('status', 'Import removed. Imported products were kept.');
    }
}
