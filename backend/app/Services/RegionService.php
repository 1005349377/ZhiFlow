<?php

namespace App\Services;

use App\Models\Region;
use Illuminate\Validation\ValidationException;

class RegionService
{
    /**
     * 校验并补全客户省市区编码与名称。
     *
     * 仅当请求中包含任意省市区编码字段时处理，避免影响未传该字段的历史接口调用。
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function resolveCustomerSelection(array $data): array
    {
        $codeFields = ['province_code', 'city_code', 'district_code'];
        $hasRegionInput = false;
        foreach ($codeFields as $field) {
            if (array_key_exists($field, $data)) {
                $hasRegionInput = true;
                $data[$field] = $this->normalizeCode($data[$field]);
            }
        }

        if (! $hasRegionInput) {
            return $data;
        }

        $province = $this->findByCode($data['province_code'] ?? null, Region::LEVEL_PROVINCE);
        $city = $this->findByCode($data['city_code'] ?? null, Region::LEVEL_CITY);
        $district = $this->findByCode($data['district_code'] ?? null, Region::LEVEL_DISTRICT);

        if (($data['province_code'] ?? null) !== null && $province === null) {
            throw ValidationException::withMessages(['province_code' => '所选省份不存在']);
        }
        if (($data['city_code'] ?? null) !== null && $city === null) {
            throw ValidationException::withMessages(['city_code' => '所选城市不存在']);
        }
        if (($data['district_code'] ?? null) !== null && $district === null) {
            throw ValidationException::withMessages(['district_code' => '所选区县不存在']);
        }

        // 子级编码存在但父级未传时，自动从父级链补全
        if ($district && ! $city) {
            $city = $this->findByCode($district->parent_code, Region::LEVEL_CITY);
        }
        if ($city && ! $province) {
            $province = $this->findByCode($city->parent_code, Region::LEVEL_PROVINCE);
        }

        if ($city && $province && $city->parent_code !== $province->code) {
            throw ValidationException::withMessages(['city_code' => '所选城市不属于该省份']);
        }
        if ($district && $city && $district->parent_code !== $city->code) {
            throw ValidationException::withMessages(['district_code' => '所选区县不属于该城市']);
        }

        $data['province_code'] = $province?->code;
        $data['city_code'] = $city?->code;
        $data['district_code'] = $district?->code;
        $data['province'] = $province?->name;
        $data['city'] = $city?->name;
        $data['district'] = $district?->name;

        return $data;
    }

    private function normalizeCode(mixed $code): ?string
    {
        if ($code === null) {
            return null;
        }

        $value = trim((string) $code);

        return $value === '' ? null : $value;
    }

    private function findByCode(?string $code, string $level): ?Region
    {
        if ($code === null) {
            return null;
        }

        return Region::query()
            ->where('code', $code)
            ->where('level', $level)
            ->first();
    }
}
