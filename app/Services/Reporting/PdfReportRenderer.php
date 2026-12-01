<?php

namespace App\Services\Reporting;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders report content to an A4 PDF (dompdf). Remote resources and embedded PHP are disabled.
 */
class PdfReportRenderer
{
    /**
     * @param  array<string, mixed>  $report
     */
    public function download(array $report): Response
    {
        $pdf = Pdf::loadView('reports.document', ['report' => $report])
            ->setPaper('a4', 'portrait')
            ->setOption([
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'defaultFont' => 'DejaVu Sans',
                'isFontSubsettingEnabled' => true,
            ]);

        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text(
            $canvas->get_width() - 100,
            $canvas->get_height() - 38,
            'Page {PAGE_NUM} of {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('DejaVu Sans'),
            7,
            [0.58, 0.64, 0.72],
        );

        return $pdf->download(self::filename($report, 'pdf'));
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public static function filename(array $report, string $extension): string
    {
        return sprintf('%s-report-%s.%s', Str::slug($report['filename']), now()->format('Y-m-d'), $extension);
    }
}
