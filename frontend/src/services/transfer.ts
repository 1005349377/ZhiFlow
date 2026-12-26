import { API_BASE_URL, ApiError, getToken } from "@/lib/api"
import type { ApiErrorBody } from "@/types/api"

export type TransferQueryValue = string | number | boolean | null | undefined

function extractFileName(disposition: string | null, fallback: string): string {
  const match = (disposition ?? "").match(/filename="?([^";]+)"?/i)
  return match?.[1] ?? fallback
}

function saveBlob(blob: Blob, fileName: string): void {
  const url = URL.createObjectURL(blob)
  const link = document.createElement("a")
  link.href = url
  link.download = fileName
  document.body.appendChild(link)
  link.click()
  link.remove()
  URL.revokeObjectURL(url)
}

async function downloadCsv(
  path: string,
  query: Record<string, TransferQueryValue>,
  fallbackName: string
): Promise<void> {
  const token = getToken()
  const headers: Record<string, string> = {}
  if (token) headers.Authorization = `Bearer ${token}`

  const params = new URLSearchParams()
  Object.entries(query).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== "") {
      params.append(key, String(value))
    }
  })
  const queryString = params.toString()
  const url = `${API_BASE_URL}${path}${queryString ? `?${queryString}` : ""}`

  let response: Response
  try {
    response = await fetch(url, { headers })
  } catch {
    throw new ApiError("网络异常，请检查后端服务是否已启动", "NETWORK_ERROR", 0)
  }

  if (!response.ok) {
    let message = `导出失败（${response.status}）`
    let code = "EXPORT_FAILED"
    try {
      const payload = (await response.json()) as ApiErrorBody
      if (payload?.message) message = payload.message
      if (payload?.code) code = payload.code
    } catch {
      // 忽略非 JSON 错误响应
    }
    throw new ApiError(message, code, response.status)
  }

  const fileName = extractFileName(response.headers.get("content-disposition"), fallbackName)
  const blob = await response.blob()
  saveBlob(blob, fileName)
}

/** 按当前列表筛选条件导出 CSV（后端按权限、租户与数据范围过滤） */
export async function downloadListExport(
  module: string,
  query: Record<string, TransferQueryValue> = {}
): Promise<void> {
  await downloadCsv(`/${module}/export`, query, `zhiflow-${module}.csv`)
}

/** 下载导入模板 CSV */
export async function downloadImportTemplate(module: string): Promise<void> {
  await downloadCsv(`/${module}/import-template`, {}, `zhiflow-${module}-import-template.csv`)
}

/** 上传 CSV 导入，返回成功导入条数；校验失败时抛出带行级错误的 ApiError */
export async function importListFile(
  module: string,
  file: File
): Promise<{ imported_count: number }> {
  const token = getToken()
  const headers: Record<string, string> = { Accept: "application/json" }
  if (token) headers.Authorization = `Bearer ${token}`

  const formData = new FormData()
  formData.append("file", file)

  let response: Response
  try {
    response = await fetch(`${API_BASE_URL}/${module}/import`, {
      method: "POST",
      headers,
      body: formData,
    })
  } catch {
    throw new ApiError("网络异常，请检查后端服务是否已启动", "NETWORK_ERROR", 0)
  }

  let payload: { success?: boolean; message?: string; code?: string; errors?: Record<string, string[]>; data?: { imported_count: number } } | null = null
  try {
    payload = await response.json()
  } catch {
    payload = null
  }

  if (!response.ok || !payload || payload.success === false) {
    throw new ApiError(
      payload?.message ?? `导入失败（${response.status}）`,
      payload?.code ?? "IMPORT_FAILED",
      response.status,
      payload?.errors
    )
  }

  return payload.data ?? { imported_count: 0 }
}
