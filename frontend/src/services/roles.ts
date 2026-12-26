import { requestData } from "@/lib/api"
import type { PermissionGroups, Role } from "@/types/api"

export interface RolePayload {
  name: string
  permissions?: string[]
}

export async function fetchRoles(): Promise<Role[]> {
  return requestData<Role[]>("/roles")
}

export async function fetchPermissions(): Promise<PermissionGroups> {
  return requestData<PermissionGroups>("/permissions")
}

export async function createRole(payload: RolePayload): Promise<Role> {
  return requestData<Role>("/roles", { method: "POST", body: payload })
}

export async function updateRole(id: number, payload: RolePayload): Promise<Role> {
  return requestData<Role>(`/roles/${id}`, { method: "PUT", body: payload })
}

export async function deleteRole(id: number): Promise<void> {
  await requestData<null>(`/roles/${id}`, { method: "DELETE" })
}
