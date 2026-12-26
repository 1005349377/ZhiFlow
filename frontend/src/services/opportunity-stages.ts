import { requestData } from "@/lib/api"
import type { OpportunityStage } from "@/types/api"

export interface OpportunityStageQuery {
  status?: string
}

export interface OpportunityStagePayload {
  code: string
  name: string
  sort: number
  is_won: boolean
  is_lost: boolean
  status: "active" | "disabled"
}

export async function fetchOpportunityStages(
  query: OpportunityStageQuery = {}
): Promise<OpportunityStage[]> {
  return requestData<OpportunityStage[]>("/opportunity-stages", { query: { ...query } })
}

export async function createOpportunityStage(
  payload: OpportunityStagePayload
): Promise<OpportunityStage> {
  return requestData<OpportunityStage>("/opportunity-stages", { method: "POST", body: payload })
}

export async function updateOpportunityStage(
  id: number,
  payload: OpportunityStagePayload
): Promise<OpportunityStage> {
  return requestData<OpportunityStage>(`/opportunity-stages/${id}`, {
    method: "PUT",
    body: payload,
  })
}

export async function deleteOpportunityStage(id: number): Promise<void> {
  await requestData<null>(`/opportunity-stages/${id}`, { method: "DELETE" })
}
