import { requestPage } from "@/lib/api"
import type { AuditLog } from "@/types/api"

export interface AuditLogQuery {
  keyword?: string
  action?: string
  user_id?: number | string
  date_from?: string
  date_to?: string
  page?: number
  per_page?: number
}

export async function fetchAuditLogs(query: AuditLogQuery) {
  return requestPage<AuditLog>("/audit-logs", { query: { ...query } })
}
