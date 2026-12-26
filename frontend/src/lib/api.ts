import type { ApiErrorBody, ApiResponse, PaginationMeta } from "@/types/api"

export const API_BASE_URL = process.env.NEXT_PUBLIC_API_BASE_URL ?? "http://localhost:8000/api/v1"
const TOKEN_KEY = "zhiflow_token"

/** 登录失效事件名（由 DashboardShell 监听并跳转登录页） */
export const UNAUTHORIZED_EVENT = "zhiflow:unauthorized"

export function getToken(): string | null {
  if (typeof window === "undefined") return null
  return window.localStorage.getItem(TOKEN_KEY)
}

export function setToken(token: string): void {
  if (typeof window === "undefined") return
  window.localStorage.setItem(TOKEN_KEY, token)
}

export function clearToken(): void {
  if (typeof window === "undefined") return
  window.localStorage.removeItem(TOKEN_KEY)
}

export function hasToken(): boolean {
  return Boolean(getToken())
}

export class ApiError extends Error {
  code: string
  status: number
  errors?: Record<string, string[]>

  constructor(message: string, code: string, status: number, errors?: Record<string, string[]>) {
    super(message)
    this.name = "ApiError"
    this.code = code
    this.status = status
    this.errors = errors
  }
}

type QueryValue = string | number | boolean | null | undefined

export interface RequestOptions {
  method?: "GET" | "POST" | "PUT" | "PATCH" | "DELETE"
  body?: unknown
  query?: Record<string, QueryValue>
  /** 不自动处理 401 跳转（如登录接口） */
  skipAuthRedirect?: boolean
}

function buildUrl(path: string, query?: Record<string, QueryValue>): string {
  const url = `${API_BASE_URL}${path.startsWith("/") ? path : `/${path}`}`
  if (!query) return url

  const params = new URLSearchParams()
  Object.entries(query).forEach(([key, value]) => {
    if (value === undefined || value === null || value === "") return
    params.append(key, String(value))
  })
  const queryString = params.toString()
  return queryString ? `${url}?${queryString}` : url
}

/**
 * 统一 API 请求封装：注入 Bearer Token、解析统一响应、抛出 ApiError
 */
export async function request<T>(path: string, options: RequestOptions = {}): Promise<ApiResponse<T>> {
  const { method = "GET", body, query, skipAuthRedirect = false } = options

  const headers: Record<string, string> = {
    Accept: "application/json",
  }
  if (body !== undefined) {
    headers["Content-Type"] = "application/json"
  }

  const token = getToken()
  if (token) {
    headers.Authorization = `Bearer ${token}`
  }

  let response: Response
  try {
    response = await fetch(buildUrl(path, query), {
      method,
      headers,
      body: body !== undefined ? JSON.stringify(body) : undefined,
    })
  } catch {
    throw new ApiError("网络异常，请检查后端服务是否已启动", "NETWORK_ERROR", 0)
  }

  let payload: ApiResponse<T> | ApiErrorBody | null = null
  try {
    payload = (await response.json()) as ApiResponse<T> | ApiErrorBody
  } catch {
    payload = null
  }

  if (!response.ok || !payload || payload.success === false) {
    const errorBody = payload && payload.success === false ? payload : null
    const error = new ApiError(
      errorBody?.message ?? `请求失败（${response.status}）`,
      errorBody?.code ?? "REQUEST_FAILED",
      response.status,
      errorBody?.errors
    )

    if (response.status === 401 && !skipAuthRedirect && typeof window !== "undefined") {
      clearToken()
      // 由后台布局监听该事件并跳转登录页，避免在请求层直接操作路由
      window.dispatchEvent(new Event(UNAUTHORIZED_EVENT))
    }

    throw error
  }

  return payload as ApiResponse<T>
}

export async function requestData<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const response = await request<T>(path, options)
  return response.data
}

export async function requestPage<T>(
  path: string,
  options: RequestOptions = {}
): Promise<{ items: T[]; meta: PaginationMeta }> {
  const response = await request<T[]>(path, options)
  return {
    items: response.data,
    meta: response.meta ?? { current_page: 1, per_page: 20, total: response.data.length, last_page: 1 },
  }
}
