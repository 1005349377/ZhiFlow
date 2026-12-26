import { request, requestData } from "@/lib/api"
import type { AuthPayload } from "@/types/api"

export interface LoginParams {
  account: string
  password: string
  tenant_code?: string
}

export async function login(params: LoginParams): Promise<AuthPayload> {
  const response = await request<AuthPayload>("/auth/login", {
    method: "POST",
    body: params,
    skipAuthRedirect: true,
  })
  return response.data
}

export async function fetchMe(): Promise<AuthPayload> {
  return requestData<AuthPayload>("/auth/me")
}

export async function logout(): Promise<void> {
  await request("/auth/logout", { method: "POST", skipAuthRedirect: true })
}
