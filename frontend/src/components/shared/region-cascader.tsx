"use client"

import { useQuery } from "@tanstack/react-query"

import { Field, FieldLabel } from "@/components/ui/field"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import { cn } from "@/lib/utils"
import { fetchRegions } from "@/services/regions"

const NONE = "none"

export interface RegionCascaderValue {
  province_code: string | null
  city_code: string | null
  district_code: string | null
}

export interface RegionCascaderFallbackNames {
  province?: string | null
  city?: string | null
  district?: string | null
}

export interface RegionCascaderProps {
  /** 当前选中的省市区编码（受控） */
  value?: Partial<RegionCascaderValue>
  /** 选择变化回调；清空时对应编码为 null */
  onChange?: (value: RegionCascaderValue) => void
  /** 是否启用区域数据请求（如弹层关闭时可传 false） */
  active?: boolean
  disabled?: boolean
  /** 表单控件 id 前缀，默认 region */
  idPrefix?: string
  /** 历史数据仅有名称无编码时的提示信息 */
  fallbackNames?: RegionCascaderFallbackNames
  className?: string
}

function normalizeCode(code?: string | null): string {
  return code ? code : NONE
}

/**
 * 省市区三级联动组件
 *
 * 依赖 `GET /regions` 返回的行政区划字典（通过 `php artisan regions:sync` 同步高德数据）。
 */
export function RegionCascader({
  value,
  onChange,
  active = true,
  disabled = false,
  idPrefix = "region",
  fallbackNames,
  className,
}: RegionCascaderProps) {
  const provinceCode = normalizeCode(value?.province_code)
  const cityCode = normalizeCode(value?.city_code)
  const districtCode = normalizeCode(value?.district_code)

  const provincesQuery = useQuery({
    queryKey: ["regions", "provinces"],
    queryFn: () => fetchRegions(),
    enabled: active,
    staleTime: 10 * 60 * 1000,
  })

  const citiesQuery = useQuery({
    queryKey: ["regions", "children", provinceCode],
    queryFn: () => fetchRegions(provinceCode),
    enabled: active && provinceCode !== NONE,
    staleTime: 10 * 60 * 1000,
  })

  const provinces = provincesQuery.data ?? []
  const cities = citiesQuery.data ?? []
  // 港澳等特别行政区在高德数据中为「省 → 区县」，没有城市层级
  const hasCityLevel = cities.some((item) => item.level === "city")
  const noCityLevel = citiesQuery.isSuccess && !hasCityLevel
  const districtParentCode =
    cityCode !== NONE
      ? cityCode
      : provinceCode !== NONE && noCityLevel
        ? provinceCode
        : NONE

  const districtsQuery = useQuery({
    queryKey: ["regions", "children", districtParentCode],
    queryFn: () => fetchRegions(districtParentCode),
    enabled: active && districtParentCode !== NONE,
    staleTime: 10 * 60 * 1000,
  })

  const districts = districtsQuery.data ?? []
  const noDistrictLevel =
    districtParentCode !== NONE &&
    districtsQuery.isSuccess &&
    districts.length === 0

  const regionError =
    provincesQuery.isError ||
    (provinceCode !== NONE && citiesQuery.isError) ||
    (districtParentCode !== NONE && districtsQuery.isError)
  const regionEmpty = provincesQuery.isSuccess && provinces.length === 0

  const fallbackText = [
    fallbackNames?.province,
    fallbackNames?.city,
    fallbackNames?.district,
  ]
    .filter(Boolean)
    .join(" / ")
  const showFallbackHint =
    fallbackText !== "" &&
    provinceCode === NONE &&
    cityCode === NONE &&
    districtCode === NONE

  const handleProvinceChange = (next: string) => {
    onChange?.({
      province_code: next === NONE ? null : next,
      city_code: null,
      district_code: null,
    })
  }

  const handleCityChange = (next: string) => {
    onChange?.({
      province_code: provinceCode === NONE ? null : provinceCode,
      city_code: next === NONE ? null : next,
      district_code: null,
    })
  }

  const handleDistrictChange = (next: string) => {
    onChange?.({
      province_code: provinceCode === NONE ? null : provinceCode,
      city_code: cityCode === NONE ? null : cityCode,
      district_code: next === NONE ? null : next,
    })
  }

  return (
    <div className={cn("flex flex-col gap-2", className)}>
      <div className="grid gap-4 sm:grid-cols-3">
        <Field>
          <FieldLabel htmlFor={`${idPrefix}-province`}>省份</FieldLabel>
          <Select
            value={provinceCode}
            onValueChange={handleProvinceChange}
            disabled={disabled || !active || provincesQuery.isLoading}
          >
            <SelectTrigger id={`${idPrefix}-province`} className="w-full">
              <SelectValue placeholder="请选择省份" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={NONE}>请选择省份</SelectItem>
              {provinces.map((province) => (
                <SelectItem key={province.code} value={province.code}>
                  {province.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </Field>

        <Field>
          <FieldLabel htmlFor={`${idPrefix}-city`}>城市</FieldLabel>
          <Select
            value={cityCode}
            onValueChange={handleCityChange}
            disabled={
              disabled ||
              !active ||
              provinceCode === NONE ||
              citiesQuery.isFetching ||
              noCityLevel
            }
          >
            <SelectTrigger id={`${idPrefix}-city`} className="w-full">
              <SelectValue placeholder={noCityLevel ? "无城市层级" : "请选择城市"} />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={NONE}>
                {noCityLevel ? "无城市层级" : "请选择城市"}
              </SelectItem>
              {cities
                .filter((city) => city.level === "city")
                .map((city) => (
                  <SelectItem key={city.code} value={city.code}>
                    {city.name}
                  </SelectItem>
                ))}
            </SelectContent>
          </Select>
        </Field>

        <Field>
          <FieldLabel htmlFor={`${idPrefix}-district`}>区县</FieldLabel>
          <Select
            value={districtCode}
            onValueChange={handleDistrictChange}
            disabled={
              disabled ||
              !active ||
              districtParentCode === NONE ||
              districtsQuery.isFetching ||
              noDistrictLevel
            }
          >
            <SelectTrigger id={`${idPrefix}-district`} className="w-full">
              <SelectValue placeholder={noDistrictLevel ? "无区县" : "请选择区县"} />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={NONE}>
                {noDistrictLevel ? "无区县" : "请选择区县"}
              </SelectItem>
              {districts
                .filter((district) => district.level === "district")
                .map((district) => (
                  <SelectItem key={district.code} value={district.code}>
                    {district.name}
                  </SelectItem>
                ))}
            </SelectContent>
          </Select>
        </Field>
      </div>

      {regionError && (
        <p className="text-xs text-destructive">省市区数据加载失败，请稍后重试</p>
      )}
      {regionEmpty && (
        <p className="text-xs text-muted-foreground">
          暂无省市区数据，请先在后台执行 regions:sync 同步行政区划
        </p>
      )}
      {showFallbackHint && (
        <p className="text-xs text-muted-foreground">
          原地址：{fallbackText}（未匹配行政区划编码，重新选择后将以新选择为准）
        </p>
      )}
    </div>
  )
}
