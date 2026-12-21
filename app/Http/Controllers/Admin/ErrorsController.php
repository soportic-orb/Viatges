<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Http\Controllers\Controller;
use App\Services\AuditLog;
use App\Services\Logs\ErrorReport;

/**
 * Registre d'errors del sistema: consulta i exportació en text pla per enviar-la a suport.
 */
final class ErrorsController extends Controller
{
    /** GET /admin/errors?dies=7 */
    public function index(Request $request): Response
    {
        $days = self::days($request->query('dies'));
        $report = new ErrorReport();
        return $this->view('admin.errors', [
            'title' => t('Registre d\'errors'),
            'days' => $days,
            'options' => ErrorReport::DAYS,
            'entries' => array_slice($report->logEntries($days), 0, 200),
            'jobs' => $report->failedJobs($days),
            'providers' => $report->providerErrors($days),
        ]);
    }

    /** POST /admin/errors/exporta */
    public function export(Request $request): Response
    {
        $days = self::days($request->input('dies'));
        $file = (new ErrorReport())->export($days);
        AuditLog::record('errors.exported', null, null, ['days' => $days]);
        return new Response($file['content'], 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $file['filename'] . '"',
            'Cache-Control' => 'no-store',
        ]);
    }

    private static function days(mixed $value): int
    {
        $days = (int) $value;
        return in_array($days, ErrorReport::DAYS, true) ? $days : 7;
    }
}
