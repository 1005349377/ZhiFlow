import { requestData } from "@/lib/api"
import type { DashboardSummary } from "@/types/api"

export async function fetchDashboardSummary(): Promise<DashboardSummary> {
  return requestData<DashboardSummary>("/dashboard/summary")
}
