"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import Link from "next/link"
import { useQuery } from "@tanstack/react-query"
import { CalendarClockIcon } from "lucide-react"

import { CaseDetailSheet } from "@/components/cases/case-detail-sheet"
import { EmptyState } from "@/components/shared/empty-state"
import { LoadingState } from "@/components/shared/loading-state"
import { StatusBadge } from "@/components/shared/status-badge"
import { Button } from "@/components/ui/button"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import { useAuth } from "@/hooks/use-auth"
import {
  CASE_STATUS_OPTIONS,
  REMINDER_STATUS_OPTIONS,
  formatDateTime,
} from "@/lib/constants"
import { fetchIpCaseDeadlines } from "@/services/ip-cases"

export default function CaseDeadlinesPage() {
  const { can } = useAuth()
  const [days, setDays] = useTabState("days", "7")
  const [statusFilter, setStatusFilter] = useTabState<"all" | "overdue" | "upcoming">(
    "statusFilter",
    "all"
  )
  const [detailOpen, setDetailOpen] = React.useState(false)
  const [detailCaseId, setDetailCaseId] = React.useState<number | null>(null)

  const deadlinesQuery = useQuery({
    queryKey: ["ip-case-deadlines", { days, statusFilter }],
    queryFn: () =>
      fetchIpCaseDeadlines({
        days: Number(days),
        status: statusFilter === "all" ? undefined : statusFilter,
      }),
    enabled: can("ip-cases.view"),
  })

  const items = deadlinesQuery.data?.items ?? []
  const meta = deadlinesQuery.data?.meta

  if (!can("ip-cases.view")) {
    return <EmptyState title="无查看案件权限" description="请联系管理员开通案件查看权限" />
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="font-heading text-lg font-semibold">期限提醒</h1>
          <p className="mt-1 text-sm text-muted-foreground">
            根据案件下一期限提醒已逾期与即将到期的案件，已完成/已驳回/已撤回案件不再提醒
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Select value={days} onValueChange={setDays}>
            <SelectTrigger className="w-[130px]" aria-label="提醒天数范围">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="3">未来 3 天</SelectItem>
              <SelectItem value="7">未来 7 天</SelectItem>
              <SelectItem value="14">未来 14 天</SelectItem>
              <SelectItem value="30">未来 30 天</SelectItem>
            </SelectContent>
          </Select>
          <Select
            value={statusFilter}
            onValueChange={(value) => setStatusFilter(value as "all" | "overdue" | "upcoming")}
          >
            <SelectTrigger className="w-[130px]" aria-label="提醒状态筛选">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部提醒</SelectItem>
              <SelectItem value="overdue">已逾期</SelectItem>
              <SelectItem value="upcoming">即将到期</SelectItem>
            </SelectContent>
          </Select>
          <Button type="button" variant="outline" asChild>
            <Link href="/cases">全部案件</Link>
          </Button>
        </div>
      </div>

      <div className="grid gap-3 sm:grid-cols-3">
        <div className="rounded-xl border bg-card p-4">
          <p className="text-xs text-muted-foreground">当前范围内提醒</p>
          <p className="mt-1 font-heading text-xl font-semibold">{meta?.total ?? 0}</p>
        </div>
        <div className="rounded-xl border bg-card p-4">
          <p className="text-xs text-muted-foreground">已逾期</p>
          <p className="mt-1 font-heading text-xl font-semibold text-destructive">
            {meta?.overdue ?? 0}
          </p>
        </div>
        <div className="rounded-xl border bg-card p-4">
          <p className="text-xs text-muted-foreground">即将到期</p>
          <p className="mt-1 font-heading text-xl font-semibold">{meta?.upcoming ?? 0}</p>
        </div>
      </div>

      {deadlinesQuery.isLoading ? (
        <LoadingState />
      ) : deadlinesQuery.isError ? (
        <EmptyState
          title="期限提醒加载失败"
          description={
            deadlinesQuery.error instanceof Error ? deadlinesQuery.error.message : undefined
          }
          action={
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => void deadlinesQuery.refetch()}
            >
              重试
            </Button>
          }
        />
      ) : items.length === 0 ? (
        <EmptyState
          title="暂无期限提醒"
          description="当前范围内没有需要处理的案件期限"
        />
      ) : (
        <div className="flex flex-col gap-3">
          {items.map((item) => (
            <button
              key={item.id}
              type="button"
              className="rounded-xl border bg-card p-4 text-left text-sm transition-colors hover:bg-muted/40"
              onClick={() => {
                setDetailCaseId(item.id)
                setDetailOpen(true)
              }}
            >
              <div className="flex flex-wrap items-center gap-2">
                <CalendarClockIcon className="size-4 text-muted-foreground" />
                <span className="font-medium">{item.case_no}</span>
                <span>{item.case_name}</span>
                <StatusBadge
                  status={item.reminder_status}
                  options={REMINDER_STATUS_OPTIONS}
                />
                <StatusBadge label={item.case_type_label} tone="info" />
                <StatusBadge status={item.status} options={CASE_STATUS_OPTIONS} />
                <span className="ml-auto text-xs text-muted-foreground">
                  {formatDateTime(item.next_deadline_at)}
                </span>
              </div>
              <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                <span>客户：{item.customer?.name ?? "-"}</span>
                <span>经办人：{item.handler?.name ?? "-"}</span>
                <span>
                  {item.days_left !== null && item.days_left < 0
                    ? `已逾期 ${Math.abs(item.days_left)} 天`
                    : item.days_left !== null
                      ? `剩余 ${item.days_left} 天`
                      : ""}
                </span>
              </div>
            </button>
          ))}
        </div>
      )}

      <CaseDetailSheet
        open={detailOpen}
        onOpenChange={setDetailOpen}
        caseId={detailCaseId}
      />
    </div>
  )
}
