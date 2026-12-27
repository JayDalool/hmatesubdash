<?php

namespace App\Http\Controllers;

use App\Models\ClientProductSubscription;
use App\Models\Product;
use App\Support\Reports;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $reports = collect(Reports::LIST)->filter(fn ($r) => $request->user()->can($r['can']));

        return view('reports.index', compact('reports'));
    }

    public function show(Request $request, string $report)
    {
        abort_unless(isset(Reports::LIST[$report]), 404);
        $definition = Reports::LIST[$report];
        abort_unless($request->user()->can($definition['can']), 403);

        $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            'days' => 'nullable|integer|min:1|max:730',
            'product_id' => 'nullable|integer',
        ]);

        [$columns, $rows] = Reports::run($report, $request);

        if ($request->query('format') === 'csv') {
            activity('reports')->causedBy($request->user())
                ->withProperties(['report' => $report, 'rows' => $rows->count(), 'filters' => $request->except('format')])
                ->log('Report exported');

            $filename = "hub-{$report}-" . now()->format('Ymd-His') . '.csv';

            return response()->streamDownload(function () use ($columns, $rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8 (Arabic names) correctly
                fputcsv($out, $columns);
                foreach ($rows as $row) {
                    // A cell starting with = + - @ would run as a formula in Excel.
                    fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'{$v}" : $v, $row));
                }
                fclose($out);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('reports.show', [
            'report' => $report,
            'definition' => $definition,
            'columns' => $columns,
            'rows' => $rows,
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'statuses' => collect(['active', 'expiring', 'expired', 'suspended', 'cancelled', 'terminated'])
                ->mapWithKeys(fn ($s) => [$s => ClientProductSubscription::statusLabel($s)]),
        ]);
    }
}
