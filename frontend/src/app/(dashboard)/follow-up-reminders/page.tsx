"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import Link from "next/link"
import { useQuery } from "@tanstack/react-query"
import { BellRingIcon, PlusIcon } from "lucide-react"

import { FollowUpFormSheet } from "@/components/follow-ups/follow-up-form-sheet"
import { EmptyState } from "@/components/shared/empty-state"
import { FilterItem } from "@/components/shared/filter-bar"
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
  REMINDER_STATUS_OPTIONS,
  formatDateTime,
} from "@/lib/constants"
import { fetchCustomers } from "@/services/customers"
import { fetchFollowUpReminders } from "@/services/follow-ups"
import { fetchLeads } from "@/services/leads"
import { fetchOpportunities } from "@/services/opportunities"
import type { FollowUpReminder } from "@/types/api"

interface FollowUpPreset {
  customerId?: number
  customerLabel?: string
  leadId?: number
  leadLabel?: string
  opportunityId?: number
  opportunityLabel?: string
}

function reminderTarget(reminder: FollowUpReminder): FollowUpPreset {
  if (reminder.opportunity) {
    return {
      opportunityId: reminder.opportunity.id,
      opportunityLabel: reminder.opportunity.name,
    }
  }
  if (reminder.customer) {
    return { customerId: reminder.customer.id, customerLabel: reminder.customer.name }
  }
  if (reminder.lead) {
    return {
      leadId: reminder.lead.id,
      leadLabel: reminder.lead.company_name ?? reminder.lead.lead_no,
    }
  }
  return {}
}

export default function FollowUpRemindersPage() {
  const { can } = useAuth()

  const [days, setDays] = useTabState("days", "7")
  const [statusFilter, setStatusFilter] = useTabState("statusFilter", "all")
  const [formOpen, setFormOpen] = React.useState(false)
  const [preset, setPreset] = React.useState<FollowUpPreset>({})

  const remindersQuery = useQuery({
    queryKey: ["follow-up-reminders", { days }],
    queryFn: () => fetchFollowUpReminders(Number(days)),
  })

  const customersQuery = useQuery({
    queryKey: ["customers", { forFollowUp: true }],
    queryFn: () => fetchCustomers({ per_page: 100 }),
    enabled: formOpen && !preset.customerId && !preset.leadId && !preset.opportunityId && can("customers.view"),
  })

  const leadsQuery = useQuery({
    queryKey: ["leads", { forFollowUp: true }],
    queryFn: () => fetchLeads({ per_page: 100 }),
    enabled: formOpen && !preset.customerId && !preset.leadId && !preset.opportunityId && can("leads.view"),
  })

  const opportunitiesQuery = useQuery({
    queryKey: ["opportunities", { forFollowUp: true }],
    queryFn: () => fetchOpportunities({ per_page: 100 }),
    enabled: formOpen && !preset.customerId && !preset.leadId && !preset.opportunityId && can("opportunities.view"),
  })

  const meta = remindersQuery.data?.meta
  const reminders = React.useMemo(() => {
    const items = remindersQuery.data?.items ?? []
    if (statusFilter === "all") return items
    return items.filter((item) => item.reminder_status === statusFilter)
  }, [remindersQuery.data, statusFilter])

  const openFollowUp = (target: FollowUpPreset) => {
    setPreset(target)
    setFormOpen(true)
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="font-heading text-lg font-semibold">跟进提醒</h1>
          <p className="mt-1 text-sm text-muted-foreground">
            根据最新跟进记录的下次跟进时间，提醒已逾期与即将到期的客户、线索与商机
          </p>
        </div>
        <div className="flex items-center gap-2">
          <Button type="button" variant="outline" asChild>
            <Link href="/follow-ups">全部跟进记录</Link>
          </Button>
          {can("follow-ups.create") && (
            <Button
              type="button"
              onClick={() => openFollowUp({})}
            >
              <PlusIcon data-icon="inline-start" />
              新增跟进
            </Button>
          )}
        </div>
      </div>

      <div className="flex flex-col gap-3 rounded-xl border bg-card p-3 sm:flex-row sm:flex-wrap sm:items-end">
        <FilterItem label="提醒范围" htmlFor="filter-reminder-days">
          <Select value={days} onValueChange={setDays}>
            <SelectTrigger id="filter-reminder-days" className="w-[130px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="7">未来 7 天</SelectItem>
              <SelectItem value="14">未来 14 天</SelectItem>
              <SelectItem value="30">未来 30 天</SelectItem>
            </SelectContent>
          </Select>
        </FilterItem>

        <FilterItem label="提醒状态" htmlFor="filter-reminder-status">
          <Select value={statusFilter} onValueChange={setStatusFilter}>
            <SelectTrigger id="filter-reminder-status" className="w-[130px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部</SelectItem>
              <SelectItem value="overdue">已逾期</SelectItem>
              <SelectItem value="upcoming">即将到期</SelectItem>
            </SelectContent>
          </Select>
        </FilterItem>

        <div className="flex items-center gap-4 text-sm sm:ml-auto">
          <span>
            已逾期 <span className="font-semibold text-destructive">{meta?.overdue ?? 0}</span>
          </span>
          <span>
            即将到期 <span className="font-semibold text-amber-600">{meta?.upcoming ?? 0}</span>
          </span>
          <span>
            共 <span className="font-semibold">{meta?.total ?? 0}</span> 条
          </span>
        </div>
      </div>

      {remindersQuery.isLoading ? (
        <LoadingState />
      ) : remindersQuery.isError ? (
        <EmptyState
          title="跟进提醒加载失败"
          description={
            remindersQuery.error instanceof Error ? remindersQuery.error.message : "请稍后重试"
          }
          action={
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => void remindersQuery.refetch()}
            >
              重试
            </Button>
          }
        />
      ) : reminders.length === 0 ? (
        <EmptyState
          icon={BellRingIcon}
          title="暂无待跟进提醒"
          description="当前范围内没有需要提醒的跟进记录，可在新增跟进时设置下次跟进时间"
        />
      ) : (
        <div className="flex flex-col gap-3">
          {reminders.map((item) => (
            <div key={item.id} className="rounded-xl border bg-card p-4 text-sm">
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge
                  status={item.reminder_status}
                  options={REMINDER_STATUS_OPTIONS}
                />
                <StatusBadge label={item.type_label} tone="info" />
                <span className="font-medium">
                  下次跟进：{formatDateTime(item.next_follow_at)}
                </span>
                <span className="ml-auto text-xs text-muted-foreground">
                  跟进人：{item.user?.name ?? "-"}
                </span>
              </div>

              <div className="mt-2 flex flex-wrap items-center gap-2">
                <span className="text-xs text-muted-foreground">关联对象：</span>
                {item.opportunity ? (
                  <Link
                    href={`/opportunities/${item.opportunity.id}`}
                    className="text-primary underline-offset-2 hover:underline"
                  >
                    {item.opportunity.name}（{item.opportunity.opportunity_no}）
                  </Link>
                ) : item.customer ? (
                  <Link
                    href={`/customers/${item.customer.id}`}
                    className="text-primary underline-offset-2 hover:underline"
                  >
                    {item.customer.name}
                  </Link>
                ) : item.lead ? (
                  <span>
                    {item.lead.company_name ?? item.lead.lead_no}（{item.lead.lead_no}）
                  </span>
                ) : (
                  <span>-</span>
                )}
                {item.opportunity && item.customer && (
                  <Link
                    href={`/customers/${item.customer.id}`}
                    className="text-xs text-muted-foreground underline-offset-2 hover:underline"
                  >
                    客户：{item.customer.name}
                  </Link>
                )}
                {item.contact && (
                  <span className="text-xs text-muted-foreground">
                    联系人：{item.contact.name}
                  </span>
                )}
              </div>

              <div className="mt-2 whitespace-pre-wrap">{item.content}</div>
              {item.result && (
                <div className="mt-1 text-xs text-muted-foreground">结果：{item.result}</div>
              )}

              {can("follow-ups.create") && (
                <div className="mt-3">
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => openFollowUp(reminderTarget(item))}
                  >
                    <PlusIcon data-icon="inline-start" />
                    新增跟进
                  </Button>
                </div>
              )}
            </div>
          ))}
        </div>
      )}

      <FollowUpFormSheet
        open={formOpen}
        onOpenChange={(open) => {
          setFormOpen(open)
          if (!open) setPreset({})
        }}
        customerId={preset.customerId}
        customerLabel={preset.customerLabel}
        leadId={preset.leadId}
        leadLabel={preset.leadLabel}
        opportunityId={preset.opportunityId}
        opportunityLabel={preset.opportunityLabel}
        customers={customersQuery.data?.items ?? []}
        leads={leadsQuery.data?.items ?? []}
        opportunities={opportunitiesQuery.data?.items ?? []}
      />
    </div>
  )
}
