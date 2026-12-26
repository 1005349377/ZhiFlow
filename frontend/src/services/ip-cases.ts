import { API_BASE_URL, ApiError, getToken, request, requestData, requestPage } from "@/lib/api"
import type {
  ApiErrorBody,
  ApiResponse,
  IpCase,
  IpCaseAttachment,
  IpCaseDeadlineItem,
  IpCaseEvent,
  IpCaseParty,
} from "@/types/api"

export interface IpCaseQuery {
  keyword?: string
  case_type?: string
  status?: string
  customer_id?: number | string
  order_id?: number | string
  handler_user_id?: number | string
  owner_user_id?: number | string
  department_id?: number | string
  deadline_from?: string
  deadline_to?: string
  filing_date_from?: string
  filing_date_to?: string
  created_from?: string
  created_to?: string
  sort_by?: string
  sort_dir?: "asc" | "desc"
  page?: number
  per_page?: number
}

export interface IpCasePayload {
  case_type: string
  customer_id: number
  order_id?: number | null
  order_item_id?: number | null
  case_name: string
  applicant_name?: string | null
  application_no?: string | null
  category_or_class?: string | null
  jurisdiction?: string | null
  filing_date?: string | null
  handler_user_id?: number | null
  owner_user_id?: number | null
  department_id?: number | null
  next_deadline_at?: string | null
  remark?: string | null
}

export interface IpCasePartyPayload {
  party_type: string
  name: string
  identifier?: string | null
  contact_info?: string | null
  remark?: string | null
}

export interface IpCaseEventPayload {
  event_type: string
  event_date: string
  title: string
  content?: string | null
  next_deadline_at?: string | null
}

export interface IpCaseDeadlineMeta {
  total: number
  overdue: number
  upcoming: number
  days: number
}

export async function fetchIpCases(query: IpCaseQuery = {}) {
  return requestPage<IpCase>("/ip-cases", { query: { ...query } })
}

export async function fetchIpCase(id: number): Promise<IpCase> {
  return requestData<IpCase>(`/ip-cases/${id}`)
}

export async function createIpCase(payload: IpCasePayload): Promise<IpCase> {
  return requestData<IpCase>("/ip-cases", { method: "POST", body: payload })
}

export async function updateIpCase(id: number, payload: IpCasePayload): Promise<IpCase> {
  return requestData<IpCase>(`/ip-cases/${id}`, { method: "PUT", body: payload })
}

export async function updateIpCaseStatus(id: number, status: string): Promise<IpCase> {
  return requestData<IpCase>(`/ip-cases/${id}/status`, {
    method: "PATCH",
    body: { status },
  })
}

export async function updateIpCaseDeadline(
  id: number,
  nextDeadlineAt: string | null
): Promise<IpCase> {
  return requestData<IpCase>(`/ip-cases/${id}/deadline`, {
    method: "PATCH",
    body: { next_deadline_at: nextDeadlineAt },
  })
}

export async function addIpCaseParty(
  caseId: number,
  payload: IpCasePartyPayload
): Promise<IpCaseParty> {
  return requestData<IpCaseParty>(`/ip-cases/${caseId}/parties`, {
    method: "POST",
    body: payload,
  })
}

export async function updateIpCaseParty(
  caseId: number,
  partyId: number,
  payload: IpCasePartyPayload
): Promise<IpCaseParty> {
  return requestData<IpCaseParty>(`/ip-cases/${caseId}/parties/${partyId}`, {
    method: "PUT",
    body: payload,
  })
}

export async function deleteIpCaseParty(caseId: number, partyId: number): Promise<void> {
  await requestData<null>(`/ip-cases/${caseId}/parties/${partyId}`, { method: "DELETE" })
}

export async function fetchIpCaseEvents(caseId: number): Promise<IpCaseEvent[]> {
  return requestData<IpCaseEvent[]>(`/ip-cases/${caseId}/events`)
}

export async function createIpCaseEvent(
  caseId: number,
  payload: IpCaseEventPayload
): Promise<IpCaseEvent> {
  return requestData<IpCaseEvent>(`/ip-cases/${caseId}/events`, {
    method: "POST",
    body: payload,
  })
}

export async function uploadIpCaseAttachment(
  caseId: number,
  file: File
): Promise<IpCaseAttachment> {
  const formData = new FormData()
  formData.append("file", file)

  const token = getToken()
  const headers: Record<string, string> = { Accept: "application/json" }
  if (token) headers.Authorization = `Bearer ${token}`

  let response: Response
  try {
    response = await fetch(`${API_BASE_URL}/ip-cases/${caseId}/attachments`, {
      method: "POST",
      headers,
      body: formData,
    })
  } catch {
    throw new ApiError("网络异常，请检查后端服务是否已启动", "NETWORK_ERROR", 0)
  }

  let payload: ApiResponse<IpCaseAttachment> | ApiErrorBody | null = null
  try {
    payload = (await response.json()) as ApiResponse<IpCaseAttachment> | ApiErrorBody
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

export async function deleteIpCaseAttachment(caseId: number, attachmentId: number): Promise<void> {
  await requestData<null>(`/ip-cases/${caseId}/attachments/${attachmentId}`, {
    method: "DELETE",
  })
}

/** 鉴权下载案件附件（通过 blob 触发浏览器下载，不暴露私有文件地址） */
export async function downloadIpCaseAttachment(
  caseId: number,
  attachmentId: number,
  fileName: string
): Promise<void> {
  const token = getToken()
  const headers: Record<string, string> = {}
  if (token) headers.Authorization = `Bearer ${token}`

  let response: Response
  try {
    response = await fetch(
      `${API_BASE_URL}/ip-cases/${caseId}/attachments/${attachmentId}/download`,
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

export async function fetchIpCaseDeadlines(params: {
  days?: number
  status?: "overdue" | "upcoming"
} = {}): Promise<{ items: IpCaseDeadlineItem[]; meta: IpCaseDeadlineMeta }> {
  const response = await request<IpCaseDeadlineItem[]>("/ip-case-deadlines", {
    query: { ...params },
  })
  const meta = response.meta as unknown as IpCaseDeadlineMeta | undefined
  return {
    items: response.data,
    meta: meta ?? { total: response.data.length, overdue: 0, upcoming: 0, days: params.days ?? 7 },
  }
}
