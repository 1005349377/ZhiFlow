import { requestData, requestPage } from "@/lib/api"
import type { Contact } from "@/types/api"

export interface ContactQuery {
  customer_id?: number | string
  keyword?: string
  page?: number
  per_page?: number
}

export interface ContactPayload {
  customer_id?: number
  name: string
  position?: string | null
  phone?: string | null
  email?: string | null
  wechat?: string | null
  is_primary?: boolean
  remark?: string | null
}

export async function fetchContacts(query: ContactQuery = {}) {
  return requestPage<Contact>("/contacts", { query: { ...query } })
}

export async function createContact(payload: ContactPayload): Promise<Contact> {
  return requestData<Contact>("/contacts", { method: "POST", body: payload })
}

export async function updateContact(id: number, payload: ContactPayload): Promise<Contact> {
  return requestData<Contact>(`/contacts/${id}`, { method: "PUT", body: payload })
}

export async function deleteContact(id: number): Promise<null> {
  return requestData<null>(`/contacts/${id}`, { method: "DELETE" })
}
