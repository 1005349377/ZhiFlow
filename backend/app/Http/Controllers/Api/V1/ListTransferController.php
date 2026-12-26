<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ListExportService;
use App\Services\ListImportService;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\Csv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 业务列表导入导出统一入口（按 module 参数分发）
 */
class ListTransferController extends Controller
{
    public function __construct(
        private readonly ListExportService $exportService,
        private readonly ListImportService $importService
    ) {
    }

    public function export(Request $request, string $module): StreamedResponse
    {
        $config = $this->moduleConfig($module);
        $this->authorize($config['export']);

        $result = $this->exportService->export($module, $request, $request->user());

        AuditLogger::log($config['audit'].'.exported', null, null, [
            'module' => $module,
            'row_count' => count($result['rows']),
        ]);

        return Csv::download($result['filename'], $result['headers'], $result['rows']);
    }

    public function importTemplate(Request $request, string $module): StreamedResponse
    {
        $config = $this->moduleConfig($module);
        if (! $this->importService->supportsImport($module) || $config['import'] === null) {
            abort(404);
        }
        $this->authorize($config['import']);

        $template = $this->importService->template($module);

        return Csv::download($template['filename'], $template['headers'], []);
    }

    public function import(Request $request, string $module): JsonResponse
    {
        $config = $this->moduleConfig($module);
        if (! $this->importService->supportsImport($module) || $config['import'] === null) {
            abort(404);
        }
        $this->authorize($config['import']);

        $validator = Validator::make($request->all(), [
            'file' => [
                'required',
                'file',
                'max:5120',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (! $value instanceof UploadedFile) {
                        $fail('请选择要导入的 CSV 文件');

                        return;
                    }
                    $extension = strtolower($value->getClientOriginalExtension());
                    if (! in_array($extension, ['csv', 'txt'], true)) {
                        $fail('仅支持 CSV 文件');
                    }
                },
            ],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $result = $this->importService->import($module, $file, $request->user());

        if (! $result['ok']) {
            AuditLogger::log($config['audit'].'.import_failed', null, null, [
                'module' => $module,
                'error_count' => count($result['row_errors']),
            ]);

            return ApiResponse::error(
                '导入校验失败，请修正后重试',
                'IMPORT_VALIDATION_FAILED',
                422,
                $result['errors_by_row'],
                ['row_errors' => $result['row_errors']]
            );
        }

        return ApiResponse::success(
            ['imported_count' => $result['imported_count']],
            "成功导入 {$result['imported_count']} 条记录"
        );
    }

    /**
     * @return array{label: string, export: string, import: string|null, audit: string}
     */
    private function moduleConfig(string $module): array
    {
        $config = ListExportService::MODULES[$module] ?? null;
        if (! $config) {
            abort(404);
        }

        return $config;
    }
}
