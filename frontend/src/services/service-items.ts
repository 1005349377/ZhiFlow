import { requestData, requestPage } from "@/lib/api"
import type { ServiceItem } from "@/types/api"

export interface ServiceItemQuery {
  keyword?: string
  category?: string
  status?: string
  page?: number
  per_page?: number
}

export interface ServiceItemPayload {
  code: string
  name: string
  category: string
  description?: string | null
  default_price: number
  status?: "active" | "disabled"
}

export async function fetchServiceItems(query: ServiceItemQuery = {}) {
  return requestPage<ServiceItem>("/service-items", { query: { ...query } })
}

export async function createServiceItem(payload: ServiceItemPayload): Promise<ServiceItem> {
  return requestData<ServiceItem>("/service-items", { method: "POST", body: payload })
}

export async function updateServiceItem(
  id: number,
  payload: ServiceItemPayload
): Promise<ServiceItem> {
  return requestData<ServiceItem>(`/service-items/${id}`, { method: "PUT", body: payload })
}
