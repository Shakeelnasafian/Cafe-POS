<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\ReportService;
use App\Support\Spreadsheet;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function dashboard(Request $request)
    {
        return $this->reports->dashboard($request->user());
    }

    public function show(Request $request, string $report)
    {
        [$from, $to] = $this->range($request, $report);

        return $this->reports->run($report, $from, $to);
    }

    public function export(Request $request, string $report)
    {
        [$from, $to] = $this->range($request, $report);
        $format = $request->validate(['format' => 'required|in:pdf,xlsx'])['format'];
        $data = $this->reports->run($report, $from, $to);
        $file = "$report-$from-to-$to.$format";

        if ($format === 'xlsx') {
            return response()->download(Spreadsheet::write($data), $file)->deleteFileAfterSend();
        }

        return Pdf::loadView('pdf.report', ['report' => $data, 'shop' => Setting::values(), 'from' => $from, 'to' => $to])
            ->setPaper('a4', count($data['columns']) > 6 ? 'landscape' : 'portrait')->download($file);
    }

    private function range(Request $request, string $report): array
    {
        abort_unless(isset(ReportService::REPORTS[$report]), 404);
        abort_unless($request->user()->allows(ReportService::REPORTS[$report]), 403);
        $data = $request->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);

        return [$data['from'], $data['to']];
    }
}
