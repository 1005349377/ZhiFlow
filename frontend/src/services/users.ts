import { requestData, requestPage } from "@/lib/api"
import type { User } from "@/types/api"

export interface UserQuery {
  keyword?: string
  department_id?: number | string
  status?: string
  role_id?: number | string
  sort_by?: string
  sort_dir?: "asc" | "desc"
  page?: number
  per_page?: number
}

export interface UserPayload {
  name: string
  email?: string | null
  phone?: string | null
  password?: string
  department_id?: number | null
  status: "active" | "disabled"
  data_scope: string
  role_ids?: number[]
}

export async function fetchUsers(query: UserQuery) {
  return requestPage<User>("/users", { query: { ...query } })
}

export async function createUser(payload: UserPayload): Promise<User> {
  return requestData<User>("/users", { method: "POST", body: payload })
}

export async function updateUser(id: number, payload: UserPayload): Promise<User> {
  return requestData<User>(`/users/${id}`, { method: "PUT", body: payload })
}

export async function updateUserStatus(id: number, status: "active" | "disabled"): Promise<User> {
  return requestData<User>(`/users/${id}/status`, { method: "PATCH", body: { status } })
}
