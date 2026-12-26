import { requestData } from "@/lib/api"
import type { CommonOptions } from "@/types/api"

/** 业务表单/筛选通用选项（用户、部门、字典项） */
export async function fetchOptions(): Promise<CommonOptions> {
  return requestData<CommonOptions>("/options")
}
