import { request, requestData, requestPage } from "@/lib/api"
import type { FollowUp, FollowUpReminder, FollowUpReminderMeta } from "@/types/api"

export interface FollowUpQuery {
  customer_id?: number | string
  lead_id?: number | string
  opportunity_id?: number | string
  user_id?: number | string
  type?: string
  keyword?: string
  page?: number
  per_page?: number
}

export interface FollowUpPayload {
  customer_id?: number | null
  lead_id?: number | null
  opportunity_id?: number | null
  contact_id?: number | null
  type: string
  content: string
  next_follow_at?: string | null
  result?: string | null
}

export async function fetchFollowUps(query: FollowUpQuery = {}) {
  return requestPage<FollowUp>("/follow-ups", { query: { ...query } })
}

export async function createFollowUp(payload: FollowUpPayload): Promise<FollowUp> {
  return requestData<FollowUp>("/follow-ups", { method: "POST", body: payload })
}

export async function fetchFollowUpReminders(days: number): Promise<{
  items: FollowUpReminder[]
  meta: FollowUpReminderMeta
}> {
  const response = await request<FollowUpReminder[]>("/follow-up-reminders", {
    query: { days },
  })
  const meta = response.meta as unknown as FollowUpReminderMeta
  return {
    items: response.data,
    meta: meta ?? { total: response.data.length, overdue: 0, upcoming: 0, days },
  }
}
