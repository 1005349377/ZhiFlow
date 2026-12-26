import { API_BASE_URL, ApiError, getToken, requestData, requestPage } from "@/lib/api"
import type { ApiErrorBody, ApiResponse, Contract, ContractAttachment, ContractStatus } from "@/types/api"

export interface ContractQuery {
  keyword?: string
  status?: string
  customer_id?: number | string
  quote_id?: number | string
  owner_user_id?: number | string
  department_id?: number | string
  sign_date_from?: string
  sign_date_to?: string
  created_from?: string
  created_to?: string
  sort_by?: string
  sort_dir?: "asc" | "desc"
  page?: number
  per_page?: number
}

export interface ContractItemPayload {
  service_item_id?: number | null
  item_name: string
  quantity: number
  unit_price: number
  description?: string | null
}

export interface ContractPayload {
  customer_id: number
  quote_id?: number | null
  name: string
  sign_date?: string | null
  start_date?: string | null
  end_date?: string | null
  owner_user_id?: number | null
  department_id?: number | null
  remark?: string | null
  items: ContractItemPayload[]
}

export async function fetchContracts(query: ContractQuery = {}) {
  return requestPage<Contract>("/contracts", { query: { ...query } })
}

export async function fetchContract(id: number): Promise<Contract> {
  return requestData<Contract>(`/contracts/${id}`)
}

export async function createContract(payload: ContractPayload): Promise<Contract> {
  return requestData<Contract>("/contracts", { method: "POST", body: payload })
}

export async function updateContract(id: number, payload: ContractPayload): Promise<Contract> {
  return requestData<Contract>(`/contracts/${id}`, { method: "PUT", body: payload })
}

export async function updateContractStatus(id: number, status: ContractStatus): Promise<Contract> {
  return requestData<Contract>(`/contracts/${id}/status`, {
    method: "PATCH",
    body: { status },
  })
}

export async function uploadContractAttachment(
  contractId: number,
  file: File
): Promise<ContractAttachment> {
  const formData = new FormData()
  formData.append("file", file)

  const token = getToken()
  const headers: Record<string, string> = { Accept: "application/json" }
  if (token) headers.Authorization = `Bearer ${token}`

  let response: Response
  try {
    response = await fetch(`${API_BASE_URL}/contracts/${contractId}/attachments`, {
      method: "POST",
      headers,
      body: formData,
    })
  } catch {
    throw new ApiError("网络异常，请检查后端服务是否已启动", "NETWORK_ERROR", 0)
  }

  let payload: ApiResponse<ContractAttachment> | ApiErrorBody | null = null
  try {
    payload = (await response.json()) as ApiResponse<ContractAttachment> | ApiErrorBody
  } catch {
    payload = null
  }

  if (!response.ok || !payload || payload.success === false) {
    const errorBody = payload && payload.success === false ? payload : null
    throw new ApiError(
      errorBody?.message ?? `上传失败（${response.status}）`,
      errorBody?.code ?? "REQUEST_FAILED",
      response.status,
      errorBody?.errors
    )
  }

  return payload.data
}

export async function deleteContractAttachment(
  contractId: number,
  attachmentId: number
): Promise<void> {
  await requestData<null>(`/contracts/${contractId}/attachments/${attachmentId}`, {
    method: "DELETE",
  })
}

/** 鉴权下载合同附件（通过 blob 触发浏览器下载，不暴露私有文件地址） */
export async function downloadContractAttachment(
  contractId: number,
  attachmentId: number,
  fileName: string
): Promise<void> {
  const token = getToken()
  const headers: Record<string, string> = {}
  if (token) headers.Authorization = `Bearer ${token}`

  let response: Response
  try {
    response = await fetch(
      `${API_BASE_URL}/contracts/${contractId}/attachments/${attachmentId}/download`,
      { headers }
    )
  } catch {
    throw new ApiError("网络异常，请检查后端服务是否已启动", "NETWORK_ERROR", 0)
  }

  if (!response.ok) {
    let message = `下载失败（${response.status}）`
    try {
      const payload = (await response.json()) as ApiErrorBody
      if (payload?.message) message = payload.message
    } catch {
      // 忽略非 JSON 错误响应
    }
    throw new ApiError(message, "DOWNLOAD_FAILED", response.status)
  }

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
