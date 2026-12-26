"use client"

import * as React from "react"
import Link from "next/link"
import { useQuery } from "@tanstack/react-query"
import { ArrowRightIcon, PlusIcon } from "lucide-react"

import { FollowUpFormSheet } from "@/components/follow-ups/follow-up-form-sheet"
import { EmptyState } from "@/components/shared/empty-state"
import { LoadingState } from "@/components/shared/loading-state"
import { StatusBadge, type StatusOption } from "@/components/shared/status-badge"
import { Button } from "@/components/ui/button"
import { Separator } from "@/components/ui/separator"
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from "@/components/ui/sheet"
import { useAuth } from "@/hooks/use-auth"
import { LEAD_STATUS_OPTIONS, formatDateTime } from "@/lib/constants"
import { fetchFollowUps } from "@/services/follow-ups"
import { fetchLead } from "@/services/leads"
import type { Lead } from "@/types/api"
import type { LeadAssignAction } from "./lead-assign-dialog"

const ASSIGN_ACTION_OPTIONS: Record<string, StatusOption> = {
  assign: { label: "分配", tone: "info" },
  transfer: { label: "转派", tone: "warning" },
  return: { label: "退回", tone: "neutral" },
}

export interface LeadDetailSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  leadId: number | null
  onEdit: (lead: Lead) => void
  onAssign: (lead: Lead, action: LeadAssignAction) => void
  onStatus: (lead: Lead, status: "following" | "invalid") => void
  onConvert: (lead: Lead) => void
}

export function LeadDetailSheet({
  open,
  onOpenChange,
  leadId,
  onEdit,
  onAssign,
  onStatus,
  onConvert,
}: LeadDetailSheetProps) {
  const { can } = useAuth()
  const [followUpOpen, setFollowUpOpen] = React.useState(false)

  const leadQuery = useQuery({
    queryKey: ["lead", leadId],
    queryFn: () => fetchLead(Number(leadId)),
    enabled: open && Boolean(leadId),
  })

  const followUpsQuery = useQuery({
    queryKey: ["follow-ups", { lead_id: leadId }],
    queryFn: () => fetchFollowUps({ lead_id: leadId ?? undefined, per_page: 50 }),
    enabled: open && Boolean(leadId) && can("follow-ups.view"),
  })

  const lead = leadQuery.data
  const converted = lead?.status === "converted"
  const invalid = lead?.status === "invalid"

  return (
    <>
      <Sheet open={open} onOpenChange={onOpenChange}>
        <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
          <SheetHeader>
            <SheetTitle>{lead?.company_name ?? lead?.lead_no ?? "线索详情"}</SheetTitle>
            <SheetDescription>
              {lead ? `${lead.lead_no} · 创建于 ${formatDateTime(lead.created_at)}` : "查看线索详情与分配历史"}
            </SheetDescription>
          </SheetHeader>

          {leadQuery.isLoading ? (
            <div className="px-4">
              <LoadingState />
            </div>
          ) : leadQuery.isError || !lead ? (
            <EmptyState
              title="线索加载失败"
              description={leadQuery.error instanceof Error ? leadQuery.error.message : "请稍后重试"}
              action={
                <Button type="button" variant="outline" size="sm" onClick={() => void leadQuery.refetch()}>
                  重试
                </Button>
              }
            />
          ) : (
            <div className="flex flex-col gap-5 px-4 pb-6">
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge status={lead.status} options={LEAD_STATUS_OPTIONS} />
                <span className="text-sm text-muted-foreground">
                  负责人：{lead.owner?.name ?? "未分配"}
                </span>
              </div>

              <div className="flex flex-wrap gap-2">
                {can("leads.update") && !converted && (
                  <Button type="button" variant="outline" size="sm" onClick={() => onEdit(lead)}>
                    编辑
                  </Button>
                )}
                {can("leads.assign") && !converted && !lead.owner_user_id && (
                  <Button type="button" variant="outline" size="sm" onClick={() => onAssign(lead, "assign")}>
                    分配
                  </Button>
                )}
                {can("leads.assign") && !converted && lead.owner_user_id && (
                  <>
                    <Button type="button" variant="outline" size="sm" onClick={() => onAssign(lead, "transfer")}>
                      转派
                    </Button>
                    <Button type="button" variant="outline" size="sm" onClick={() => onAssign(lead, "return")}>
                      退回
                    </Button>
                  </>
                )}
                {can("leads.status") && lead.status === "assigned" && (
                  <Button type="button" variant="outline" size="sm" onClick={() => onStatus(lead, "following")}>
                    标记跟进中
                  </Button>
                )}
                {can("leads.status") && !converted && !invalid && (
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="text-destructive"
                    onClick={() => onStatus(lead, "invalid")}
                  >
                    标记无效
                  </Button>
                )}
                {can("leads.convert") && (lead.status === "assigned" || lead.status === "following") && (
                  <Button type="button" size="sm" onClick={() => onConvert(lead)}>
                    转客户
                  </Button>
                )}
              </div>

              <div className="grid gap-3 rounded-xl border bg-card p-4 text-sm sm:grid-cols-2">
                <InfoItem label="联系人" value={lead.contact_name} />
                <InfoItem label="联系电话" value={lead.phone} />
                <InfoItem label="邮箱" value={lead.email} />
                <InfoItem label="线索来源" value={lead.source} />
                <InfoItem label="所属部门" value={lead.department?.name} />
                <InfoItem label="创建时间" value={formatDateTime(lead.created_at)} />
                <InfoItem
                  label="转化客户"
                  value={
                    lead.customer ? (
                      <Link
                        href={`/customers/${lead.customer.id}`}
                        className="text-primary underline-offset-2 hover:underline"
                        onClick={() => onOpenChange(false)}
                      >
                        {lead.customer.name}
                      </Link>
                    ) : (
                      "-"
                    )
                  }
                />
                <InfoItem label="转化时间" value={formatDateTime(lead.converted_at)} />
                <div className="sm:col-span-2">
                  <InfoItem label="需求描述" value={lead.demand} />
                </div>
              </div>

              <Separator />

              <section className="flex flex-col gap-3">
                <h3 className="text-sm font-medium">分配历史</h3>
                {lead.assignments && lead.assignments.length > 0 ? (
                  <div className="flex flex-col gap-2">
                    {lead.assignments.map((item) => (
                      <div key={item.id} className="rounded-lg border p-3 text-sm">
                        <div className="flex flex-wrap items-center gap-2">
                          <StatusBadge
                            status={item.action}
                            options={ASSIGN_ACTION_OPTIONS}
                          />
                          <span className="text-muted-foreground">
                            {item.from_user?.name ?? "未分配"}
                            <ArrowRightIcon className="mx-1 inline size-3" />
                            {item.to_user?.name ?? "线索池"}
                          </span>
                          <span className="ml-auto text-xs text-muted-foreground">
                            {formatDateTime(item.created_at)}
                          </span>
                        </div>
                        {item.reason && (
                          <div className="mt-1 text-muted-foreground">原因：{item.reason}</div>
                        )}
                        <div className="mt-1 text-xs text-muted-foreground">
                          操作人：{item.operator?.name ?? "-"}
                        </div>
                      </div>
                    ))}
                  </div>
                ) : (
                  <p className="text-sm text-muted-foreground">暂无分配记录</p>
                )}
              </section>

              <Separator />

              <section className="flex flex-col gap-3">
                <div className="flex items-center justify-between">
                  <h3 className="text-sm font-medium">跟进记录</h3>
                  {can("follow-ups.create") && (
                    <Button type="button" variant="outline" size="sm" onClick={() => setFollowUpOpen(true)}>
                      <PlusIcon data-icon="inline-start" />
                      新增跟进
                    </Button>
                  )}
                </div>
                {followUpsQuery.isLoading ? (
                  <LoadingState />
                ) : followUpsQuery.isError ? (
                  <p className="text-sm text-destructive">跟进记录加载失败</p>
                ) : (followUpsQuery.data?.items ?? []).length === 0 ? (
                  <p className="text-sm text-muted-foreground">暂无跟进记录</p>
                ) : (
                  <div className="flex flex-col gap-2">
                    {followUpsQuery.data?.items.map((item) => (
                      <div key={item.id} className="rounded-lg border p-3 text-sm">
                        <div className="flex flex-wrap items-center gap-2">
                          <StatusBadge label={item.type_label} tone="info" />
                          <span className="text-muted-foreground">{item.user?.name ?? "-"}</span>
                          <span className="ml-auto text-xs text-muted-foreground">
                            {formatDateTime(item.created_at)}
                          </span>
                        </div>
                        <div className="mt-2 whitespace-pre-wrap">{item.content}</div>
                        {item.next_follow_at && (
                          <div className="mt-1 text-xs text-muted-foreground">
                            下次跟进：{formatDateTime(item.next_follow_at)}
                          </div>
                        )}
                        {item.result && (
                          <div className="mt-1 text-xs text-muted-foreground">结果：{item.result}</div>
                        )}
                      </div>
                    ))}
                  </div>
                )}
              </section>
            </div>
          )}
        </SheetContent>
      </Sheet>

      {leadId && (
        <FollowUpFormSheet
          open={followUpOpen}
          onOpenChange={setFollowUpOpen}
          leadId={leadId}
          leadLabel={lead?.company_name ?? lead?.lead_no}
        />
      )}
    </>
  )
}

function InfoItem({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div className="flex flex-col gap-1">
      <span className="text-xs text-muted-foreground">{label}</span>
      <span className="break-words">{value || "-"}</span>
    </div>
  )
}
