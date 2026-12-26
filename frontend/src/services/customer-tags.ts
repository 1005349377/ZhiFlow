import { requestData } from "@/lib/api"
import type { CustomerTag } from "@/types/api"

export interface CustomerTagQuery {
  keyword?: string
  status?: string
}

export interface CustomerTagPayload {
  name: string
  color?: string | null
  sort?: number
  status?: "active" | "disabled"
}

export async function fetchCustomerTags(query: CustomerTagQuery = {}): Promise<CustomerTag[]> {
  return requestData<CustomerTag[]>("/customer-tags", { query: { ...query } })
}

export async function createCustomerTag(payload: CustomerTagPayload): Promise<CustomerTag> {
  return requestData<CustomerTag>("/customer-tags", { method: "POST", body: payload })
}

export async function updateCustomerTag(
  id: number,
  payload: CustomerTagPayload
): Promise<CustomerTag> {
  return requestData<CustomerTag>(`/customer-tags/${id}`, { method: "PUT", body: payload })
}

export async function deleteCustomerTag(id: number): Promise<null> {
  return requestData<null>(`/customer-tags/${id}`, { method: "DELETE" })
}
