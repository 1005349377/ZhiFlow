<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reportService)
    {
    }

    public function summary(Request $request): JsonResponse
    {
        $filters = $this->validateFilters($request);
        $data = $this->reportService->summary($request->user(), $filters);

        return ApiResponse::success($data);
    }

    public function export(Request $request): StreamedResponse
    {
        $validator = Validator::make($request->query(), [
            'type' => ['required', Rule::in(ReportService::EXPORT_TYPES)],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'status' => ['nullable', 'string', 'max:30'],
            'payment_method' => ['nullable', 'string', 'max:30'],
            'case_type' => ['nullable', 'string', 'max:30'],
        ]);

        if ($validator->fails()) {
            throw new \Illuminate\Validation\ValidationException($validator);
        }

        $filters = $validator->validated();
        $type = (string) $filters['type'];
        $result = $this->reportService->export($request->user(), $type, $filters);

        AuditLogger::log('report.exported', null, null, [
            'type' => $type,
            'filters' => array_filter([
                'date_from' => $filters['date_from'] ?? null,
                'date_to' => $filters['date_to'] ?? null,
                'status' => $filters['status'] ?? null,
                'payment_method' => $filters['payment_method'] ?? null,
                'case_type' => $filters['case_type'] ?? null,
            ], fn ($value) => $value !== null && $value !== ''),
            'row_count' => count($result['rows']),
        ]);

        return response()->streamDownload(function () use ($result) {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $result['headers']);
            foreach ($result['rows'] as $row) {
                fputcsv($output, $row);
            }
            fclose($output);
        }, $result['filename'], [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array{date_from?: string|null, date_to?: string|null}
     */
    private function validateFilters(Request $request): array
    {
        $validator = Validator::make($request->query(), [
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        if ($validator->fails()) {
            throw new \Illuminate\Validation\ValidationException($validator);
        }

        $validated = $validator->validated();

        return [
            'date_from' => $validated['date_from'] ?? null,
            'date_to' => $validated['date_to'] ?? null,
        ];
    }
}
