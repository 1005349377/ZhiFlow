"use client"

import * as React from "react"
import Link from "next/link"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { toast } from "sonner"

import { ConfirmDialog } from "@/components/shared/confirm-dialog"
import { EmptyState } from "@/components/shared/empty-state"
import { LoadingState } from "@/components/shared/loading-state"
import { StatusBadge } from "@/components/shared/status-badge"
import { Button } from "@/components/ui/button"
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from "@/components/ui/sheet"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"
import { useAuth } from "@/hooks/use-auth"
import { ApiError } from "@/lib/api"
import { QUOTE_STATUS_OPTIONS, formatDate, formatDateTime, formatMoney } from "@/lib/constants"
import { fetchQuote, updateQuoteStatus } from "@/services/quotes"
import type { Quote, QuoteStatus } from "@/types/api"

interface StatusAction {
  status: QuoteStatus
  label: string
  confirmTitle: string
  confirmText: string
  destructive?: boolean
}

const STATUS_ACTIONS: Record<string, StatusAction[]> = {
  draft: [
    {
      status: "sent",
      label: "标记已发送",
      confirmTitle: "确认将报价单标记为已发送？",
      confirmText: "标记已发送",
    },
  ],
  sent: [
    {
      status: "accepted",
      label: "接受",
      confirmTitle: "确认客户已接受该报价单？",
      confirmText: "确认接受",
    },
    {
      status: "rejected",
      label: "拒绝",
      confirmTitle: "确认客户已拒绝该报价单？",
      confirmText: "确认拒绝",
      destructive: true,
    },
    {
      status: "expired",
      label: "标记过期",
      confirmTitle: "确认将该报价单标记为已过期？",
      confirmText: "标记过期",
    },
  ],
}

export interface QuoteDetailSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  quoteId: number | null
  onEdit?: (quote: Quote) => void
}

export function QuoteDetailSheet({
  open,
  onOpenChange,
  quoteId,
  onEdit,
}: QuoteDetailSheetProps) {
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [pendingAction, setPendingAction] = React.useState<StatusAction | null>(null)

  const quoteQuery = useQuery({
    queryKey: ["quote", quoteId],
    queryFn: () => fetchQuote(Number(quoteId)),
    enabled: open && Boolean(quoteId),
  })

  const statusMutation = useMutation({
    mutationFn: ({ id, status }: { id: number; status: QuoteStatus }) =>
      updateQuoteStatus(id, status),
    onSuccess: (saved) => {
      toast.success("报价状态已更新")
      void queryClient.invalidateQueries({ queryKey: ["quotes"] })
      void queryClient.invalidateQueries({ queryKey: ["quote", saved.id] })
      if (saved.opportunity_id) {
        void queryClient.invalidateQueries({ queryKey: ["opportunity", saved.opportunity_id] })
      }
      void queryClient.invalidateQueries({ queryKey: ["opportunities"] })
      setPendingAction(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "操作失败，请稍后重试")
    },
  })

  const quote = quoteQuery.data
  const items = quote?.items ?? []
  const actions = quote ? STATUS_ACTIONS[quote.status] ?? [] : []

  return (
    <>
      <Sheet open={open} onOpenChange={onOpenChange}>
        <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
          <SheetHeader>
            <SheetTitle>
              {quote ? `报价单 ${quote.quote_no}` : "报价单详情"}
            </SheetTitle>
            <SheetDescription>
              {quote
                ? `报价日期 ${formatDate(quote.quote_date)} · 创建人 ${quote.creator?.name ?? "-"}`
                : "查看报价明细与状态流转"}
            </SheetDescription>
          </SheetHeader>

          {quoteQuery.isLoading ? (
            <div className="px-4">
              <LoadingState />
            </div>
          ) : quoteQuery.isError || !quote ? (
            <EmptyState
              title="报价单加载失败"
              description={
                quoteQuery.error instanceof Error ? quoteQuery.error.message : "报价单不存在或无权访问"
              }
              action={
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => void quoteQuery.refetch()}
                >
                  重试
                </Button>
              }
            />
          ) : (
            <div className="flex flex-col gap-5 px-4 pb-6">
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge status={quote.status} options={QUOTE_STATUS_OPTIONS} />
                <span className="text-sm text-muted-foreground">
                  有效期至：{formatDate(quote.valid_until)}
                </span>
                <span className="ml-auto text-xs text-muted-foreground">
                  创建于 {formatDateTime(quote.created_at)}
                </span>
              </div>

              <div className="grid gap-3 rounded-lg border p-3 text-sm sm:grid-cols-2">
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">客户</span>
                  {quote.customer ? (
                    <Link
                      href={`/customers/${quote.customer.id}`}
                      className="text-primary underline-offset-2 hover:underline"
                    >
                      {quote.customer.name}
                    </Link>
                  ) : (
                    <span>-</span>
                  )}
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">关联商机</span>
                  {quote.opportunity ? (
                    <Link
                      href={`/opportunities/${quote.opportunity.id}`}
                      className="text-primary underline-offset-2 hover:underline"
                    >
                      {quote.opportunity.name}（{quote.opportunity.opportunity_no}）
                    </Link>
                  ) : (
                    <span>-</span>
                  )}
                </div>
              </div>

              <div className="flex flex-wrap gap-2">
                {quote.status === "draft" && can("quotes.update") && onEdit && (
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => onEdit(quote)}
                  >
                    编辑报价
                  </Button>
                )}
                {can("quotes.status") &&
                  actions.map((action) => (
                    <Button
                      key={action.status}
                      type="button"
                      variant={action.destructive ? "destructive" : "outline"}
                      size="sm"
                      onClick={() => setPendingAction(action)}
                    >
                      {action.label}
                    </Button>
                  ))}
              </div>

              <div className="rounded-lg border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>项目名称</TableHead>
                      <TableHead className="text-right">数量</TableHead>
                      <TableHead className="text-right">单价</TableHead>
                      <TableHead className="text-right">折扣</TableHead>
                      <TableHead className="text-right">金额</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {items.map((item) => (
                      <TableRow key={item.id}>
                        <TableCell>
                          <div className="flex flex-col">
                            <span className="font-medium">{item.item_name}</span>
                            {item.remark && (
                              <span className="text-xs text-muted-foreground">{item.remark}</span>
                            )}
                          </div>
                        </TableCell>
                        <TableCell className="text-right">{Number(item.quantity)}</TableCell>
                        <TableCell className="text-right">{formatMoney(item.unit_price)}</TableCell>
                        <TableCell className="text-right">{formatMoney(item.discount)}</TableCell>
                        <TableCell className="text-right">{formatMoney(item.amount)}</TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>

              <div className="flex flex-col gap-1 rounded-lg border bg-muted/40 p-3 text-sm">
                <div className="flex justify-between">
                  <span className="text-muted-foreground">明细合计</span>
                  <span>{formatMoney(quote.subtotal)}</span>
                </div>
                <div className="flex justify-between">
                  <span className="text-muted-foreground">整单折扣</span>
                  <span>-{formatMoney(quote.discount_amount)}</span>
                </div>
                <div className="flex justify-between border-t pt-2 font-semibold">
                  <span>总金额</span>
                  <span>{formatMoney(quote.total_amount)}</span>
                </div>
              </div>

              {quote.remark && (
                <div className="flex flex-col gap-1 text-sm">
                  <span className="text-xs text-muted-foreground">备注</span>
                  <span className="whitespace-pre-wrap">{quote.remark}</span>
                </div>
              )}
            </div>
          )}
        </SheetContent>
      </Sheet>

      <ConfirmDialog
        open={Boolean(pendingAction)}
        onOpenChange={(next) => {
          if (!next) setPendingAction(null)
        }}
        title={pendingAction?.confirmTitle ?? "确认操作"}
        description={
          quote && pendingAction
            ? `报价单「${quote.quote_no}」当前状态为「${quote.status_label}」，确认变更为「${pendingAction.label}」？`
            : undefined
        }
        variant={pendingAction?.destructive ? "destructive" : "default"}
        confirmText={pendingAction?.confirmText ?? "确认"}
        loading={statusMutation.isPending}
        onConfirm={() => {
          if (quote && pendingAction) {
            statusMutation.mutate({ id: quote.id, status: pendingAction.status })
          }
        }}
      />
    </>
  )
}
