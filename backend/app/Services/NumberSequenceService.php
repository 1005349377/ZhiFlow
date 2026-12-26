<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * 业务编号并发安全生成（数据库序列表 + 行锁，禁止 max + 1）
 */
class NumberSequenceService
{
    /**
     * 生成形如 KH-2026-0001 的编号（租户内唯一）
     */
    public function next(int $tenantId, string $key, string $prefix): string
    {
        return DB::transaction(function () use ($tenantId, $key, $prefix) {
            $now = now();

            DB::table('number_sequences')->insertOrIgnore([
                'tenant_id' => $tenantId,
                'key' => $key,
                'current_value' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $row = DB::table('number_sequences')
                ->where('tenant_id', $tenantId)
                ->where('key', $key)
                ->lockForUpdate()
                ->first();

            $next = (int) $row->current_value + 1;

            DB::table('number_sequences')
                ->where('id', $row->id)
                ->update(['current_value' => $next, 'updated_at' => $now]);

            return sprintf('%s-%s-%04d', $prefix, $now->format('Y'), $next);
        });
    }
}
