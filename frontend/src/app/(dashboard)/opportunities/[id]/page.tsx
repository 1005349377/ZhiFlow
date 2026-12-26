"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import Link from "next/link"
import { useParams } from "next/navigation"
import { useQuery } from "@tanstack/react-query"
import { ArrowLeftIcon, PlusIcon } from "lucide-react"

import { FollowUpFormSheet } from "@/components/follow-ups/follow-up-form-sheet"
import { OpportunityFormSheet } from "@/components/opportunities/opportunity-form-sheet"
import { OpportunityStageDialog } from "@/components/opportunities/opportunity-stage-dialog"
import { QuoteDetailSheet } from "@/components/quotes/quote-detail-sheet"
import { QuoteFormSheet } from "@/components/quotes/quote-form-sheet"
import { EmptyState } from "@/components/shared/empty-state"
import { LoadingState } from "@/components/shared/loading-state"
import { StatusBadge } from "@/components/shared/status-badge"
import { Button } from "@/components/ui/button"
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs"
import { useAuth } from "@/hooks/use-auth"
import {
  OPPORTUNITY_STATUS_OPTIONS,
  QUOTE_STATUS_OPTIONS,
  SERVICE_TYPE_OPTIONS,
  formatDate,
  formatDateTime,
  formatMoney,
} from "@/lib/constants"
import { fetchCustomer } from "@/services/customers"
import { fetchFollowUps } from "@/services/follow-ups"
import { fetchOpportunity } from "@/services/opportunities"
import { fetchOpportunityStages } from "@/services/opportunity-stages"
import { fetchOptions } from "@/services/options"
import { fetchQuotes } from "@/services/quotes"
import type { Quote } from "@/types/api"

export default function OpportunityDetailPage() {
  const params = useParams<{ id: string }>()
  const opportunityId = Number(params.id)
  const { can } = useAuth()
  const [activeTab, setActiveTab] = useTabState("activeTab", "basic")

  const [editOpen, setEditOpen] = React.useState(false)
  const [stageOpen, setStageOpen] = React.useState(false)
  const [followUpOpen, setFollowUpOpen] = React.useState(false)
  const [quoteFormOpen, setQuoteFormOpen] = React.useState(false)
  const [editingQuote, setEditingQuote] = React.useState<Quote | null>(null)
  const [quoteDetailOpen, setQuoteDetailOpen] = React.useState(false)
  const [detailQuoteId, setDetailQuoteId] = React.useState<number | null>(null)

  const opportunityQuery = useQuery({
    queryKey: ["opportunity", opportunityId],
    queryFn: () => fetchOpportunity(opportunityId),
    enabled: Number.isFinite(opportunityId),
  })

  const stagesQuery = useQuery({
    queryKey: ["opportunity-stages"],
    queryFn: () => fetchOpportunityStages(),
  })

  const optionsQuery = useQuery({
    queryKey: ["options"],
    queryFn: fetchOptions,
  })

  const opportunity = opportunityQuery.data

  const followUpsQuery = useQuery({
    queryKey: ["follow-ups", { opportunity_id: opportunityId }],
    queryFn: () => fetchFollowUps({ opportunity_id: opportunityId, per_page: 50 }),
    enabled: Number.isFinite(opportunityId) && can("follow-ups.view"),
  })

  const quotesQuery = useQuery({
    queryKey: ["quotes", { opportunity_id: opportunityId }],
    queryFn: () => fetchQuotes({ opportunity_id: opportunityId, per_page: 50 }),
    enabled: Number.isFinite(opportunityId) && can("quotes.view"),
  })

  const customerDetailQuery = useQuery({
    queryKey: ["customer", opportunity?.customer_id],
    queryFn: () => fetchCustomer(Number(opportunity?.customer_id)),
    enabled: followUpOpen && Boolean(opportunity?.customer_id) && can("customers.view"),
  })

  const serviceTypes = optionsQuery.data?.dictionaries.service_type?.length
    ? optionsQuery.data.dictionaries.service_type
    : SERVICE_TYPE_OPTIONS
  const serviceTypeLabel =
    serviceTypes.find((item) => item.value === opportunity?.service_type)?.label ??
    opportunity?.service_type ??
    "-"

  if (opportunityQuery.isLoading) {
    return <LoadingState text="正在加载商机详情" />
  }

  if (opportunityQuery.isError || !opportunity) {
    return (
      <EmptyState
        title="商机加载失败"
        description={
          opportunityQuery.error instanceof Error
            ? opportunityQuery.error.message
            : "商机不存在或无权访问"
        }
        action={
          <div className="flex gap-2">
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => void opportunityQuery.refetch()}
            >
              重试
            </Button>
            <Button type="button" variant="outline" size="sm" asChild>
              <Link href="/opportunities">返回商机列表</Link>
            </Button>
          </div>
        }
      />
    )
  }

  const followUps = followUpsQuery.data?.items ?? []
  const quotes = quotesQuery.data?.items ?? []
  const contacts = customerDetailQuery.data?.contacts ?? []

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex flex-col gap-2">
          <Link
            href="/opportunities"
            className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
          >
            <ArrowLeftIcon className="size-4" />
            返回商机列表
          </Link>
          <div className="flex flex-wrap items-center gap-2">
            <h1 className="font-heading text-lg font-semibold">{opportunity.name}</h1>
            <StatusBadge status={opportunity.status} options={OPPORTUNITY_STATUS_OPTIONS} />
            <StatusBadge
              label={opportunity.stage_name ?? opportunity.stage}
              tone={
                opportunity.stage_config?.is_won
                  ? "success"
                  : opportunity.stage_config?.is_lost
                    ? "danger"
                    : "primary"
              }
            />
          </div>
          <p className="text-sm text-muted-foreground">
            {opportunity.opportunity_no} · 负责人 {opportunity.owner?.name ?? "-"} · 创建于{" "}
            {formatDate(opportunity.created_at)}
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {can("opportunities.update") && (
            <Button type="button" variant="outline" onClick={() => setEditOpen(true)}>
              编辑
            </Button>
          )}
          {can("opportunities.stage") && (
            <Button type="button" variant="outline" onClick={() => setStageOpen(true)}>
              变更阶段
            </Button>
          )}
          {can("follow-ups.create") && (
            <Button type="button" variant="outline" onClick={() => setFollowUpOpen(true)}>
              <PlusIcon data-icon="inline-start" />
              新增跟进
            </Button>
          )}
          {can("quotes.create") && (
            <Button
              type="button"
              onClick={() => {
                setEditingQuote(null)
                setQuoteFormOpen(true)
              }}
            >
              <PlusIcon data-icon="inline-start" />
              新增报价
            </Button>
          )}
        </div>
      </div>

      <Tabs value={activeTab} onValueChange={setActiveTab} className="gap-4">
        <TabsList>
          <TabsTrigger value="basic">基本信息</TabsTrigger>
          <TabsTrigger value="followups">跟进记录（{followUps.length}）</TabsTrigger>
          <TabsTrigger value="quotes">报价单（{quotes.length}）</TabsTrigger>
        </TabsList>

        <TabsContent value="basic">
          <div className="flex flex-col gap-4 rounded-xl border bg-card p-4">
            <div className="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
              <InfoItem
                label="所属客户"
                value={
                  opportunity.customer ? (
                    <Link
                      href={`/customers/${opportunity.customer.id}`}
                      className="text-primary underline-offset-2 hover:underline"
                    >
                      {opportunity.customer.name}
                    </Link>
                  ) : (
                    "-"
                  )
                }
              />
              <InfoItem label="联系人" value={opportunity.contact?.name} />
              <InfoItem label="服务类型" value={serviceTypeLabel} />
              <InfoItem label="预计金额" value={formatMoney(opportunity.amount)} />
              <InfoItem label="赢单概率" value={`${opportunity.probability}%`} />
              <InfoItem label="商机阶段" value={opportunity.stage_name ?? opportunity.stage} />
              <InfoItem label="预计成交日期" value={formatDate(opportunity.expected_close_date)} />
              <InfoItem label="负责人" value={opportunity.owner?.name} />
              <InfoItem label="所属部门" value={opportunity.department?.name} />
              <InfoItem label="创建时间" value={formatDateTime(opportunity.created_at)} />
              <InfoItem label="更新时间" value={formatDateTime(opportunity.updated_at)} />
            </div>

            {opportunity.lost_reason && (
              <div className="flex flex-col gap-1 text-sm">
                <span className="text-xs text-muted-foreground">输单原因</span>
                <span className="whitespace-pre-wrap text-destructive">
                  {opportunity.lost_reason}
                </span>
              </div>
            )}

            <div className="flex flex-col gap-1 text-sm">
              <span className="text-xs text-muted-foreground">备注</span>
              <span className="whitespace-pre-wrap">{opportunity.remark || "-"}</span>
            </div>
          </div>
        </TabsContent>

        <TabsContent value="followups">
          {!can("follow-ups.view") ? (
            <EmptyState title="无查看跟进记录权限" />
          ) : (
            <div className="flex flex-col gap-3">
              <div className="flex items-center justify-between">
                <p className="text-sm text-muted-foreground">共 {followUps.length} 条跟进记录</p>
                {can("follow-ups.create") && (
                  <Button type="button" size="sm" onClick={() => setFollowUpOpen(true)}>
                    <PlusIcon data-icon="inline-start" />
                    新增跟进
                  </Button>
                )}
              </div>
              {followUpsQuery.isLoading ? (
                <LoadingState />
              ) : followUpsQuery.isError ? (
                <EmptyState
                  title="跟进记录加载失败"
                  description={
                    followUpsQuery.error instanceof Error ? followUpsQuery.error.message : undefined
                  }
                  action={
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => void followUpsQuery.refetch()}
                    >
                      重试
                    </Button>
                  }
                />
              ) : followUps.length === 0 ? (
                <EmptyState title="暂无跟进记录" description="点击「新增跟进」记录商机沟通情况" />
              ) : (
                <div className="flex flex-col gap-3">
                  {followUps.map((item) => (
                    <div key={item.id} className="rounded-xl border bg-card p-4 text-sm">
                      <div className="flex flex-wrap items-center gap-2">
                        <StatusBadge label={item.type_label} tone="info" />
                        <span className="text-muted-foreground">{item.user?.name ?? "-"}</span>
                        {item.contact && (
                          <span className="text-muted-foreground">联系人：{item.contact.name}</span>
                        )}
                        <span className="ml-auto text-xs text-muted-foreground">
                          {formatDateTime(item.created_at)}
                        </span>
                      </div>
                      <div className="mt-2 whitespace-pre-wrap">{item.content}</div>
                      {item.result && (
                        <div className="mt-1 text-xs text-muted-foreground">
                          结果：{item.result}
                        </div>
                      )}
                      {item.next_follow_at && (
                        <div className="mt-1 text-xs text-muted-foreground">
                          下次跟进：{formatDateTime(item.next_follow_at)}
                        </div>
                      )}
                    </div>
                  ))}
                </div>
              )}
            </div>
          )}
        </TabsContent>

        <TabsContent value="quotes">
          {!can("quotes.view") ? (
            <EmptyState title="无查看报价单权限" />
          ) : (
            <div className="flex flex-col gap-3">
              <div className="flex items-center justify-between">
                <p className="text-sm text-muted-foreground">共 {quotes.length} 份报价单</p>
                {can("quotes.create") && (
                  <Button
                    type="button"
                    size="sm"
                    onClick={() => {
                      setEditingQuote(null)
                      setQuoteFormOpen(true)
                    }}
                  >
                    <PlusIcon data-icon="inline-start" />
                    新增报价
                  </Button>
                )}
              </div>
              {quotesQuery.isLoading ? (
                <LoadingState />
              ) : quotesQuery.isError ? (
                <EmptyState
                  title="报价单加载失败"
                  description={
                    quotesQuery.error instanceof Error ? quotesQuery.error.message : undefined
                  }
                  action={
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => void quotesQuery.refetch()}
                    >
                      重试
                    </Button>
                  }
                />
              ) : quotes.length === 0 ? (
                <EmptyState title="暂无报价单" description="点击「新增报价」为该商机制作报价单" />
              ) : (
                <div className="flex flex-col gap-3">
                  {quotes.map((item) => (
                    <div
                      key={item.id}
                      className="flex flex-wrap items-center gap-3 rounded-xl border bg-card p-4 text-sm"
                    >
                      <div className="flex flex-col">
                        <span className="font-medium">{item.quote_no}</span>
                        <span className="text-xs text-muted-foreground">
                          报价日期 {formatDate(item.quote_date)} · 有效期至{" "}
                          {formatDate(item.valid_until)}
                        </span>
                      </div>
                      <StatusBadge status={item.status} options={QUOTE_STATUS_OPTIONS} />
                      <span className="font-medium">{formatMoney(item.total_amount)}</span>
                      <span className="text-xs text-muted-foreground">
                        创建人 {item.creator?.name ?? "-"}
                      </span>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="ml-auto"
                        onClick={() => {
                          setDetailQuoteId(item.id)
                          setQuoteDetailOpen(true)
                        }}
                      >
                        查看
                      </Button>
                    </div>
                  ))}
                </div>
              )}
            </div>
          )}
        </TabsContent>
      </Tabs>

      <OpportunityFormSheet open={editOpen} onOpenChange={setEditOpen} opportunity={opportunity} />

      <OpportunityStageDialog
        open={stageOpen}
        onOpenChange={setStageOpen}
        opportunity={opportunity}
        stages={stagesQuery.data ?? []}
      />

      <FollowUpFormSheet
        open={followUpOpen}
        onOpenChange={setFollowUpOpen}
        opportunityId={opportunity.id}
        opportunityLabel={opportunity.name}
        customerId={opportunity.customer_id}
        customerLabel={opportunity.customer?.name}
        contacts={contacts}
      />

      <QuoteFormSheet
        open={quoteFormOpen}
        onOpenChange={setQuoteFormOpen}
        quote={editingQuote}
        customerId={opportunity.customer_id}
        customerLabel={opportunity.customer?.name}
        opportunityId={opportunity.id}
      />

      <QuoteDetailSheet
        open={quoteDetailOpen}
        onOpenChange={setQuoteDetailOpen}
        quoteId={detailQuoteId}
        onEdit={(quote) => {
          setEditingQuote(quote)
          setQuoteDetailOpen(false)
          setQuoteFormOpen(true)
        }}
      />
    </div>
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
