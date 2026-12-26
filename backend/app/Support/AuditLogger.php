<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * 操作审计记录
 *
 * 注意：禁止写入密码、Token、完整证件号等敏感内容，敏感字段会被自动剔除。
 */
class AuditLogger
{
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'remember_token',
        'token',
        'access_token',
        'plain_text_token',
    ];

    public static function log(
        string $action,
        ?Model $subject = null,
        ?array $before = null,
        ?array $after = null,
        ?User $actor = null,
        ?int $tenantId = null
    ): ?AuditLog {
        $actor ??= Auth::user();
        $tenantId ??= $subject?->getAttribute('tenant_id')
            ?? app(TenantContext::class)->id()
            ?? $actor?->tenant_id;

        if (! $tenantId) {
            return null;
        }

        $request = app()->bound('request') ? request() : null;

        return AuditLog::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'before' => self::sanitize($before),
            'after' => self::sanitize($after),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 500) : null,
        ]);
    }

    /**
     * 递归剔除敏感字段
     */
    public static function sanitize(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }

        $result = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SENSITIVE_KEYS, true)) {
                continue;
            }
            $result[$key] = is_array($value) ? self::sanitize($value) : $value;
        }

        return $result;
    }
}
