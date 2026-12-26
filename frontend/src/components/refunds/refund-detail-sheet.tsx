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
import { useAuth } from "@/hooks/use-auth"
import { ApiError } from "@/lib/api"
import {
  PAYMENT_STATUS_OPTIONS,
  REFUND_STATUS_OPTIONS,
  formatDate,
  formatDateTime,
  formatMoney,
} from "@/lib/constants"
import { fetchRefund, markRefundPaid, updateRefundStatus } from "@/services/refunds"

interface RefundAction {
  type: "approved" | "rejected" | "paid"
  label: string
  confirmTitle: string
  confirmText: string
  destructive?: boolean
}

const PENDING_ACTIONS: RefundAction[] = [
  {
    type: "approved",
    label: "通过审批",
    confirmTitle: "确认通过该退款申请？",
    confirmText: "通过审批",
  },
  {
    type: "rejected",
    label: "驳回申请",
    confirmTitle: "确认驳回该退款申请？",
    confirmText: "确认驳回",
    destructive: true,
  },
]

const APPROVED_ACTION: RefundAction = {
  type: "paid",
  label: "登记退款完成",
  confirmTitle: "确认已完成退款打款？",
  confirmText: "确认已退款",
}

export interface RefundDetailSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  refundId: number | null
}

export function RefundDetailSheet({ open, onOpenChange, refundId }: RefundDetailSheetProps) {
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [pendingAction, setPendingAction] = React.useState<RefundAction | null>(null)

  const refundQuery = useQuery({
    queryKey: ["refund", refundId],
    queryFn: () => fetchRefund(Number(refundId)),
    enabled: open && Boolean(refundId),
  })

  const mutation = useMutation({
    mutationFn: async ({ id, action }: { id: number; action: RefundAction }) => {
      if (action.type === "paid") {
        return markRefundPaid(id)
      }
      return updateRefundStatus(id, action.type)
    },
    onSuccess: (saved, variables) => {
      toast.success(
        variables.action.type === "approved"
          ? "退款审批已通过"
          : variables.action.type === "rejected"
            ? "退款申请已驳回"
            : "退款已完成"
      )
      void queryClient.invalidateQueries({ queryKey: ["refunds"] })
      void queryClient.invalidateQueries({ queryKey: ["refund", saved.id] })
      void queryClient.invalidateQueries({ queryKey: ["payments"] })
      void queryClient.invalidateQueries({ queryKey: ["payment", saved.payment_id] })
      void queryClient.invalidateQueries({ queryKey: ["orders"] })
      void queryClient.invalidateQueries({ queryKey: ["order", saved.order_id] })
      void queryClient.invalidateQueries({ queryKey: ["reports"] })
      setPendingAction(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "操作失败，请稍后重试")
    },
  })

  const refund = refundQuery.data
  const actions =
    refund?.status === "pending" && can("refunds.approve")
      ? PENDING_ACTIONS
      : refund?.status === "approved" && can("refunds.pay")
        ? [APPROVED_ACTION]
        : []

  return (
    <>
      <Sheet open={open} onOpenChange={onOpenChange}>
        <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
          <SheetHeader>
            <SheetTitle>{refund ? `退款 ${refund.refund_no}` : "退款详情"}</SheetTitle>
            <SheetDescription>
              {refund
                ? `原收款 ${refund.payment?.payment_no ?? "-"} · 申请时间 ${formatDateTime(refund.created_at)}`
                : "查看退款申请、审批与退款完成状态"}
            </SheetDescription>
          </SheetHeader>

          {refundQuery.isLoading ? (
            <div className="px-4">
              <LoadingState />
            </div>
          ) : refundQuery.isError || !refund ? (
            <EmptyState
              title="退款记录加载失败"
              description={
                refundQuery.error instanceof Error
                  ? refundQuery.error.message
                  : "退款记录不存在或无权访问"
              }
              action={
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => void refundQuery.refetch()}
                >
                  重试
                </Button>
              }
            />
          ) : (
            <div className="flex flex-col gap-5 px-4 pb-6">
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge status={refund.status} options={REFUND_STATUS_OPTIONS} />
                <span className="text-sm text-muted-foreground">
                  退款金额：{formatMoney(refund.amount)}
                </span>
              </div>

              <div className="grid gap-3 rounded-lg border p-3 text-sm sm:grid-cols-2">
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">原收款记录</span>
                  <span>
                    {refund.payment
                      ? `${refund.payment.payment_no} · ${formatMoney(refund.payment.amount)}`
                      : "-"}
                  </span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">原收款状态</span>
                  {refund.payment ? (
                    <div className="flex items-center gap-2">
                      <StatusBadge
                        status={refund.payment.status}
                        options={PAYMENT_STATUS_OPTIONS}
                      />
                      <span className="text-xs text-muted-foreground">
                        {refund.payment.payment_method_label} ·{" "}
                        {formatDate(refund.payment.paid_at)}
                      </span>
                    </div>
                  ) : (
                    <span>-</span>
                  )}
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">客户</span>
                  {refund.payment?.customer ? (
                    <Link
                      href={`/customers/${refund.payment.customer.id}`}
                      className="text-primary underline-offset-2 hover:underline"
                    >
                      {refund.payment.customer.name}
                    </Link>
                  ) : (
                    <span>-</span>
                  )}
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">关联订单</span>
                  <span>
                    {refund.order
                      ? `${refund.order.order_no}${refund.order.order_date ? ` · ${refund.order.order_date}` : ""}`
                      : "未关联订单"}
                  </span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">申请人</span>
                  <span>{refund.requester?.name ?? "-"}</span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">审批人</span>
                  <span>
                    {refund.approver?.name ?? "-"}
                    {refund.approved_at ? ` · ${formatDateTime(refund.approved_at)}` : ""}
                  </span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">退款完成时间</span>
                  <span>{refund.refunded_at ? formatDateTime(refund.refunded_at) : "-"}</span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">申请时间</span>
                  <span>{formatDateTime(refund.created_at)}</span>
                </div>
              </div>

              {actions.length > 0 && (
                <div className="flex flex-wrap gap-2">
                  {actions.map((action) => (
                    <Button
                      key={action.type}
                      type="button"
                      variant={action.destructive ? "destructive" : "outline"}
                      size="sm"
                      onClick={() => setPendingAction(action)}
                    >
                      {action.label}
                    </Button>
                  ))}
                </div>
              )}

              <div className="flex flex-col gap-1 text-sm">
                <span className="text-xs text-muted-foreground">退款原因</span>
                <span className="whitespace-pre-wrap">{refund.reason || "-"}</span>
              </div>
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
          refund && pendingAction
            ? `退款「${refund.refund_no}」金额 ${formatMoney(refund.amount)}，确认执行「${pendingAction.label}」？`
            : undefined
        }
        variant={pendingAction?.destructive ? "destructive" : "default"}
        confirmText={pendingAction?.confirmText ?? "确认"}
        loading={mutation.isPending}
        onConfirm={() => {
          if (refund && pendingAction) {
            mutation.mutate({ id: refund.id, action: pendingAction })
          }
        }}
      />
    </>
  )
}
