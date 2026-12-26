import { request, requestData, requestPage } from "@/lib/api"
import type { Customer, Lead, LeadAssignment, LeadStatus } from "@/types/api"

export interface LeadQuery {
  keyword?: string
  status?: string
  source?: string
  owner_user_id?: number | string
  department_id?: number | string
  created_from?: string
  created_to?: string
  sort_by?: string
  sort_dir?: "asc" | "desc"
  page?: number
  per_page?: number
}

export interface LeadPayload {
  company_name: string
  contact_name?: string | null
  phone?: string | null
  email?: string | null
  source?: string | null
  demand?: string | null
  owner_user_id?: number | null
  department_id?: number | null
}

export interface AssignLeadPayload {
  action: "assign" | "transfer" | "return"
  to_user_id?: number | null
  reason?: string | null
}

export async function fetchLeads(query: LeadQuery) {
  return requestPage<Lead>("/leads", { query: { ...query } })
}

export async function fetchLead(id: number): Promise<Lead> {
  return requestData<Lead>(`/leads/${id}`)
}

export async function createLead(payload: LeadPayload): Promise<Lead> {
  return requestData<Lead>("/leads", { method: "POST", body: payload })
}

export async function updateLead(id: number, payload: LeadPayload): Promise<Lead> {
  return requestData<Lead>(`/leads/${id}`, { method: "PUT", body: payload })
}

export async function assignLead(id: number, payload: AssignLeadPayload): Promise<Lead> {
  return requestData<Lead>(`/leads/${id}/assign`, { method: "POST", body: payload })
}

export async function updateLeadStatus(id: number, status: LeadStatus): Promise<Lead> {
  return requestData<Lead>(`/leads/${id}/status`, { method: "PATCH", body: { status } })
}

/** 线索转客户：返回完整响应以便读取 already_converted 标记 */
export async function convertLead(id: number) {
  return request<Customer>(`/leads/${id}/convert`, { method: "POST" })
}

export async function fetchLeadAssignments(query: {
  lead_id?: number | string
  page?: number
  per_page?: number
}) {
  return requestPage<LeadAssignment>("/lead-assignments", { query: { ...query } })
}
