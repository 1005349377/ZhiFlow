<?php

namespace App\Console\Commands;

use App\Models\Region;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class SyncRegions extends Command
{
    protected $signature = 'regions:sync
        {--fresh : 清空现有区域数据后重新写入}
        {--url= : 自定义高德行政区划接口地址（默认读取配置）}';

    protected $description = '通过高德地图行政区划 API 同步全国省市区数据到 regions 表';

    public function handle(): int
    {
        $key = trim((string) config('services.amap.key', ''));
        if ($key === '') {
            $this->error('未配置 AMAP_WEB_KEY，请在 backend/.env 中配置高德 Web 服务 API Key 后重试。');

            return self::FAILURE;
        }

        $url = trim((string) ($this->option('url') ?: config('services.amap.district_url')));
        if ($url === '') {
            $this->error('未配置高德行政区划接口地址。');

            return self::FAILURE;
        }

        $response = Http::timeout(30)->get($url, [
            'key' => $key,
            'keywords' => '中国',
            'subdistrict' => 3,
            'extensions' => 'base',
        ]);

        if (! $response->successful()) {
            $this->error('高德行政区划接口请求失败：HTTP '.$response->status());

            return self::FAILURE;
        }

        $payload = $response->json();
        if (! is_array($payload) || (string) ($payload['status'] ?? '') !== '1') {
            $info = is_array($payload) ? (string) ($payload['info'] ?? '未知错误') : '响应格式错误';
            $infocode = is_array($payload) ? (string) ($payload['infocode'] ?? '-') : '-';
            $this->error("高德接口返回失败：{$info}（{$infocode}）");

            return self::FAILURE;
        }

        $root = $payload['districts'][0] ?? null;
        if (! is_array($root)) {
            $this->error('高德接口未返回行政区划数据。');

            return self::FAILURE;
        }

        $rows = [];
        $this->collect($root, null, $rows);

        if ($rows === []) {
            $this->error('未解析到有效的省市区数据。');

            return self::FAILURE;
        }

        $now = now();
        $rows = array_map(fn (array $row) => [
            ...$row,
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows);

        DB::transaction(function () use ($rows): void {
            if ($this->option('fresh')) {
                Region::query()->delete();
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                Region::query()->upsert(
                    $chunk,
                    ['code'],
                    ['name', 'parent_code', 'level', 'center_lng', 'center_lat', 'updated_at']
                );
            }
        });

        $counts = collect($rows)->countBy('level');
        $this->info(sprintf(
            '省市区同步完成：省份 %d、城市 %d、区县 %d，共 %d 条。',
            $counts->get(Region::LEVEL_PROVINCE, 0),
            $counts->get(Region::LEVEL_CITY, 0),
            $counts->get(Region::LEVEL_DISTRICT, 0),
            count($rows)
        ));

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function collect(array $node, ?string $parentCode, array &$rows): void
    {
        $level = (string) ($node['level'] ?? '');

        if (! in_array($level, [Region::LEVEL_PROVINCE, Region::LEVEL_CITY, Region::LEVEL_DISTRICT], true)) {
            foreach (($node['districts'] ?? []) as $child) {
                if (is_array($child)) {
                    $this->collect($child, $parentCode, $rows);
                }
            }

            return;
        }

        $code = $this->extractCode($node['adcode'] ?? null);
        $name = is_string($node['name'] ?? null) ? trim($node['name']) : '';

        if ($code === null || $name === '') {
            foreach (($node['districts'] ?? []) as $child) {
                if (is_array($child)) {
                    $this->collect($child, $parentCode, $rows);
                }
            }

            return;
        }

        $centerLng = null;
        $centerLat = null;
        $center = $node['center'] ?? null;
        if (is_string($center) && str_contains($center, ',')) {
            $parts = array_map('trim', explode(',', $center, 2));
            $centerLng = $parts[0] !== '' ? $parts[0] : null;
            $centerLat = ($parts[1] ?? '') !== '' ? $parts[1] : null;
        }

        $rows[] = [
            'code' => $code,
            'name' => $name,
            'parent_code' => $parentCode,
            'level' => $level,
            'center_lng' => $centerLng,
            'center_lat' => $centerLat,
        ];

        foreach (($node['districts'] ?? []) as $child) {
            if (is_array($child)) {
                $this->collect($child, $code, $rows);
            }
        }
    }

    private function extractCode(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value[0] ?? null;
        }

        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $code = trim((string) $value);

        return $code === '' ? null : $code;
    }
}
