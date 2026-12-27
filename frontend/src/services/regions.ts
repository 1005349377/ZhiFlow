import { requestData } from "@/lib/api"
import type { RegionOption } from "@/types/api"

/** 查询行政区划：不传 parentCode 返回省份列表，传父级编码返回下级列表 */
export async function fetchRegions(parentCode?: string): Promise<RegionOption[]> {
  return requestData<RegionOption[]>("/regions", {
    query: parentCode ? { parent_code: parentCode } : undefined,
  })
}
