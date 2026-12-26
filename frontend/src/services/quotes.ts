import { requestData, requestPage } from "@/lib/api"
import type { Quote, QuoteStatus } from "@/types/api"

export interface QuoteQuery {
  keyword?: string
  status?: string
  customer_id?: number | string
  opportunity_id?: number | string
  quote_date_from?: string
  quote_date_to?: string
  created_from?: string
  created_to?: string
  sort_by?: string
  sort_dir?: "asc" | "desc"
  page?: number
  per_page?: number
}

export interface QuoteItemPayload {
  service_item_id?: number | null
  item_name: string
  quantity: number
  unit_price: number
  discount?: number
  remark?: string | null
}

export interface QuotePayload {
  customer_id: number
  opportunity_id?: number | null
  quote_date: string
  valid_until?: string | null
  discount_amount?: number
  remark?: string | null
  items: QuoteItemPayload[]
}

export async function fetchQuotes(query: QuoteQuery = {}) {
  return requestPage<Quote>("/quotes", { query: { ...query } })
}

export async function fetchQuote(id: number): Promise<Quote> {
  return requestData<Quote>(`/quotes/${id}`)
}

export async function createQuote(payload: QuotePayload): Promise<Quote> {
  return requestData<Quote>("/quotes", { method: "POST", body: payload })
}

export async function updateQuote(id: number, payload: QuotePayload): Promise<Quote> {
  return requestData<Quote>(`/quotes/${id}`, { method: "PUT", body: payload })
}

export async function updateQuoteStatus(id: number, status: QuoteStatus): Promise<Quote> {
  return requestData<Quote>(`/quotes/${id}/status`, {
    method: "PATCH",
    body: { status },
  })
}
