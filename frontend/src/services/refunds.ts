import { requestData, requestPage } from "@/lib/api"
import type { Refund, RefundStatus } from "@/types/api"

export interface RefundQuery {
  keyword?: string
  status?: string
  payment_id?: number | string
  order_id?: number | string
  requested_by?: number | string
  approved_by?: number | string
  created_from?: string
  created_to?: string
  sort_by?: string
  sort_dir?: "asc" | "desc"
  page?: number
  per_page?: number
}

export interface RefundPayload {
  payment_id: number
  amount: number
  reason: string
}

export async function fetchRefunds(query: RefundQuery = {}) {
  return requestPage<Refund>("/refunds", { query: { ...query } })
}

export async function fetchRefund(id: number): Promise<Refund> {
  return requestData<Refund>(`/refunds/${id}`)
}

export async function createRefund(payload: RefundPayload): Promise<Refund> {
  return requestData<Refund>("/refunds", { method: "POST", body: payload })
}

export async function updateRefundStatus(
  id: number,
  status: Extract<RefundStatus, "approved" | "rejected">
): Promise<Refund> {
  return requestData<Refund>(`/refunds/${id}/status`, {
    method: "PATCH",
    body: { status },
  })
}

export async function markRefundPaid(id: number): Promise<Refund> {
  return requestData<Refund>(`/refunds/${id}/paid`, { method: "PATCH" })
}
