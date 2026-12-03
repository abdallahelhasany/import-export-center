<?php

namespace App\Http\Controllers;

use App\Exports\ProductExporter;
use App\Http\Requests\ExportRequest;
use App\Imports\ProductSchema;
use App\Models\Product;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportController extends Controller
{
    public function create(): View
    {
        return view('exports.create', [
            'columns' => ProductSchema::exportColumns(),
            'categories' => Product::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
        ]);
    }

    public function store(ExportRequest $request, ProductExporter $exporter): BinaryFileResponse
    {
        $format = $request->validated('format');
        $path = tempnam(sys_get_temp_dir(), 'export-');

        $exporter->write($path, $format, $request->validated('columns'), [
            'category' => $request->validated('category'),
            'only_active' => (bool) $request->validated('only_active'),
        ]);

        $mime = $format === 'xlsx'
            ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            : 'text/csv; charset=UTF-8';

        return response()
            ->download($path, 'products-'.now()->format('Ymd-His').'.'.$format, ['Content-Type' => $mime])
            ->deleteFileAfterSend(true);
    }
}
