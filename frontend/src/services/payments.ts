import { requestData, requestPage } from "@/lib/api"
import type { Payment, PaymentFormOptions, PaymentMethod } from "@/types/api"

export interface PaymentQuery {
  keyword?: string
  status?: string
  payment_method?: string
  customer_id?: number | string
  order_id?: number | string
  received_by?: number | string
  paid_at_from?: string
  paid_at_to?: string
  created_from?: string
  created_to?: string
  sort_by?: string
  sort_dir?: "asc" | "desc"
  page?: number
  per_page?: number
}

export interface PaymentPayload {
  customer_id: number
  order_id?: number | null
  amount: number
  payment_method: PaymentMethod
  paid_at: string
  reference_no?: string | null
  remark?: string | null
}

export async function fetchPayments(query: PaymentQuery = {}) {
  return requestPage<Payment>("/payments", { query: { ...query } })
}

export async function fetchPayment(id: number): Promise<Payment> {
  return requestData<Payment>(`/payments/${id}`)
}

export async function createPayment(payload: PaymentPayload): Promise<Payment> {
  return requestData<Payment>("/payments", { method: "POST", body: payload })
}

export async function voidPayment(id: number): Promise<Payment> {
  return requestData<Payment>(`/payments/${id}/void`, { method: "PATCH" })
}

export async function fetchPaymentOptions(customerId?: number): Promise<PaymentFormOptions> {
  return requestData<PaymentFormOptions>("/payments/options", {
    query: { customer_id: customerId },
  })
}
