<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRequest;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentAssessmentResult;
use App\Services\Reporting\CsvReportExporter;
use App\Services\Reporting\PdfReportRenderer;
use App\Services\Reporting\ReportBuilder;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportBuilder $reports,
        private readonly PdfReportRenderer $pdf,
        private readonly CsvReportExporter $csv,
    ) {}

    public function overview(ReportRequest $request): Response
    {
        return $this->respond($request, fn (): array => $this->reports->overview($request->filters()));
    }

    public function student(ReportRequest $request, Student $student): Response
    {
        return $this->respond($request, fn (): array => $this->reports->student($student));
    }

    public function schoolClass(ReportRequest $request, SchoolClass $class): Response
    {
        return $this->respond($request, fn (): array => $this->reports->schoolClass($class, $request->filters()));
    }

    public function subjects(ReportRequest $request): Response
    {
        return $this->respond($request, fn (): array => $this->reports->subjects($request->filters()));
    }

    public function learningGaps(ReportRequest $request): Response
    {
        return $this->respond($request, fn (): array => $this->reports->learningGaps($request->filters()));
    }

    public function attention(ReportRequest $request): Response
    {
        return $this->respond($request, fn (): array => $this->reports->attention($request->filters()));
    }

    public function riskAnalysis(ReportRequest $request): Response
    {
        return $this->respond($request, fn (): array => $this->reports->riskAnalysis($request->filters()));
    }

    public function managementSummary(ReportRequest $request): Response
    {
        return $this->respond($request, fn (): array => $this->reports->managementSummary());
    }

    /**
     * @param  \Closure(): array<string, mixed>  $build
     */
    private function respond(ReportRequest $request, \Closure $build): Response
    {
        abort_unless(StudentAssessmentResult::query()->exists(), 422, 'No performance data has been imported yet. Import a dataset before generating reports.');

        $report = $build();

        return $request->exportFormat() === 'csv' ? $this->csv->downloadReport($report) : $this->pdf->download($report);
    }
}
