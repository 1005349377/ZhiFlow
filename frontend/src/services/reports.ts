import { API_BASE_URL, ApiError, getToken, requestData } from "@/lib/api"
import type { ApiErrorBody, ReportSummary } from "@/types/api"

export interface ReportFilters {
  date_from?: string
  date_to?: string
}

export interface ReportExportFilters extends ReportFilters {
  status?: string
  payment_method?: string
  case_type?: string
}

export const REPORT_EXPORT_TYPES: { value: string; label: string }[] = [
  { value: "customers", label: "客户数据" },
  { value: "leads", label: "线索数据" },
  { value: "opportunities", label: "商机数据" },
  { value: "contracts", label: "合同数据" },
  { value: "orders", label: "订单数据" },
  { value: "payments", label: "收款记录" },
  { value: "refunds", label: "退款记录" },
  { value: "ip_cases", label: "案件数据" },
]

export async function fetchReportSummary(filters: ReportFilters = {}): Promise<ReportSummary> {
  return requestData<ReportSummary>("/reports/summary", {
    query: { date_from: filters.date_from, date_to: filters.date_to },
  })
}

/** 导出报表 CSV（带 Bearer Token，后端按权限与数据范围过滤并记录审计） */
export async function downloadReportExport(
  type: string,
  filters: ReportExportFilters = {}
): Promise<void> {
  const token = getToken()
  const headers: Record<string, string> = {}
  if (token) headers.Authorization = `Bearer ${token}`

  const params = new URLSearchParams()
  params.append("type", type)
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== "") {
      params.append(key, String(value))
    }
  })

  let response: Response
  try {
    response = await fetch(`${API_BASE_URL}/reports/export?${params.toString()}`, { headers })
  } catch {
    throw new ApiError("网络异常，请检查后端服务是否已启动", "NETWORK_ERROR", 0)
  }

  if (!response.ok) {
    let message = `导出失败（${response.status}）`
    try {
      const payload = (await response.json()) as ApiErrorBody
      if (payload?.message) message = payload.message
    } catch {
      // 忽略非 JSON 错误响应
    }
    throw new ApiError(message, "EXPORT_FAILED", response.status)
  }

  const disposition = response.headers.get("content-disposition") ?? ""
  const match = disposition.match(/filename="?([^";]+)"?/i)
  const fileName = match?.[1] ?? `zhiflow-${type}.csv`

  const blob = await response.blob()
  const url = URL.createObjectURL(blob)
  const link = document.createElement("a")
  link.href = url
  link.download = fileName
  document.body.appendChild(link)
  link.click()
  link.remove()
  URL.revokeObjectURL(url)
}
