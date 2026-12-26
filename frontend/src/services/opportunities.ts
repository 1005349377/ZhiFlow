import { requestData, requestPage } from "@/lib/api"
import type { Opportunity } from "@/types/api"

export interface OpportunityQuery {
  keyword?: string
  stage?: string
  status?: string
  service_type?: string
  customer_id?: number | string
  owner_user_id?: number | string
  department_id?: number | string
  expected_close_from?: string
  expected_close_to?: string
  created_from?: string
  created_to?: string
  sort_by?: string
  sort_dir?: "asc" | "desc"
  page?: number
  per_page?: number
}

export interface OpportunityPayload {
  customer_id: number
  contact_id?: number | null
  name: string
  service_type: string
  amount: number
  probability: number
  stage?: string
  expected_close_date?: string | null
  owner_user_id?: number | null
  department_id?: number | null
  lost_reason?: string | null
  remark?: string | null
}

export interface ChangeOpportunityStagePayload {
  stage: string
  lost_reason?: string | null
}

export async function fetchOpportunities(query: OpportunityQuery = {}) {
  return requestPage<Opportunity>("/opportunities", { query: { ...query } })
}

export async function fetchOpportunity(id: number): Promise<Opportunity> {
  return requestData<Opportunity>(`/opportunities/${id}`)
}

export async function createOpportunity(payload: OpportunityPayload): Promise<Opportunity> {
  return requestData<Opportunity>("/opportunities", { method: "POST", body: payload })
}

export async function updateOpportunity(
  id: number,
  payload: OpportunityPayload
): Promise<Opportunity> {
  return requestData<Opportunity>(`/opportunities/${id}`, { method: "PUT", body: payload })
}

export async function changeOpportunityStage(
  id: number,
  payload: ChangeOpportunityStagePayload
): Promise<Opportunity> {
  return requestData<Opportunity>(`/opportunities/${id}/stage`, {
    method: "PATCH",
    body: payload,
  })
}
