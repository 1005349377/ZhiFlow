"use client"

import * as React from "react"
import Link from "next/link"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { RotateCcwIcon } from "lucide-react"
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
import {
  PAYMENT_STATUS_OPTIONS,
  REFUND_STATUS_OPTIONS,
  formatDate,
  formatDateTime,
  formatMoney,
} from "@/lib/constants"
import { fetchPayment, voidPayment } from "@/services/payments"
import type { Payment } from "@/types/api"

export interface PaymentDetailSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  paymentId: number | null
  onRefund?: (payment: Payment) => void
}

export function PaymentDetailSheet({
  open,
  onOpenChange,
  paymentId,
  onRefund,
}: PaymentDetailSheetProps) {
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [voidOpen, setVoidOpen] = React.useState(false)

  const paymentQuery = useQuery({
    queryKey: ["payment", paymentId],
    queryFn: () => fetchPayment(Number(paymentId)),
    enabled: open && Boolean(paymentId),
  })

  const voidMutation = useMutation({
    mutationFn: (id: number) => voidPayment(id),
    onSuccess: (saved) => {
      toast.success("收款已作废")
      void queryClient.invalidateQueries({ queryKey: ["payments"] })
      void queryClient.invalidateQueries({ queryKey: ["payment", saved.id] })
      void queryClient.invalidateQueries({ queryKey: ["orders"] })
      void queryClient.invalidateQueries({ queryKey: ["order", saved.order_id] })
      void queryClient.invalidateQueries({ queryKey: ["reports"] })
      setVoidOpen(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "作废失败，请稍后重试")
    },
  })

  const payment = paymentQuery.data
  const refunds = payment?.refunds ?? []
  const canVoid = payment && payment.status === "confirmed" && can("payments.void")
  const canRefund =
    payment &&
    payment.status === "confirmed" &&
    Number(payment.refundable_amount) > 0 &&
    can("refunds.create") &&
    onRefund

  return (
    <>
      <Sheet open={open} onOpenChange={onOpenChange}>
        <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
          <SheetHeader>
            <SheetTitle>{payment ? `收款 ${payment.payment_no}` : "收款详情"}</SheetTitle>
            <SheetDescription>
              {payment
                ? `客户 ${payment.customer?.name ?? "-"} · 收款时间 ${formatDate(payment.paid_at)}`
                : "查看收款信息、可退余额与退款记录"}
            </SheetDescription>
          </SheetHeader>

          {paymentQuery.isLoading ? (
            <div className="px-4">
              <LoadingState />
            </div>
          ) : paymentQuery.isError || !payment ? (
            <EmptyState
              title="收款记录加载失败"
              description={
                paymentQuery.error instanceof Error
                  ? paymentQuery.error.message
                  : "收款记录不存在或无权访问"
              }
              action={
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => void paymentQuery.refetch()}
                >
                  重试
                </Button>
              }
            />
          ) : (
            <div className="flex flex-col gap-5 px-4 pb-6">
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge status={payment.status} options={PAYMENT_STATUS_OPTIONS} />
                <span className="text-sm text-muted-foreground">
                  收款金额：{formatMoney(payment.amount)}
                </span>
                <span className="ml-auto text-xs text-muted-foreground">
                  创建于 {formatDateTime(payment.created_at)}
                </span>
              </div>

              <div className="grid gap-3 rounded-lg border p-3 text-sm sm:grid-cols-2">
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">客户</span>
                  {payment.customer ? (
                    <Link
                      href={`/customers/${payment.customer.id}`}
                      className="text-primary underline-offset-2 hover:underline"
                    >
                      {payment.customer.name}
                    </Link>
                  ) : (
                    <span>-</span>
                  )}
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">关联订单</span>
                  <span>
                    {payment.order
                      ? `${payment.order.order_no}${payment.order.order_date ? ` · ${payment.order.order_date}` : ""}`
                      : "未关联订单"}
                  </span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">收款方式</span>
                  <span>{payment.payment_method_label}</span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">经办人</span>
                  <span>{payment.receiver?.name ?? "-"}</span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">外部流水号</span>
                  <span>{payment.reference_no || "-"}</span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">收款时间</span>
                  <span>{formatDate(payment.paid_at)}</span>
                </div>
              </div>

              <div className="grid gap-3 rounded-lg border bg-muted/40 p-3 text-sm sm:grid-cols-3">
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">已退款</span>
                  <span className="font-medium">{formatMoney(payment.refunded_amount)}</span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">退款占用中</span>
                  <span className="font-medium">
                    {formatMoney(
                      Math.max(
                        Number(payment.reserved_refund_amount) - Number(payment.refunded_amount),
                        0
                      )
                    )}
                  </span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">可退余额</span>
                  <span className="font-semibold text-primary">
                    {formatMoney(payment.refundable_amount)}
                  </span>
                </div>
              </div>

              <div className="flex flex-wrap gap-2">
                {canRefund && (
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => onRefund?.(payment)}
                  >
                    <RotateCcwIcon data-icon="inline-start" />
                    申请退款
                  </Button>
                )}
                {canVoid && (
                  <Button
                    type="button"
                    variant="destructive"
                    size="sm"
                    onClick={() => setVoidOpen(true)}
                  >
                    作废收款
                  </Button>
                )}
              </div>

              <div className="flex flex-col gap-2">
                <span className="text-sm font-medium">退款记录（{refunds.length}）</span>
                {refunds.length === 0 ? (
                  <div className="rounded-lg border p-4 text-center text-sm text-muted-foreground">
                    暂无退款记录
                  </div>
                ) : (
                  <div className="rounded-lg border">
                    <Table>
                      <TableHeader>
                        <TableRow>
                          <TableHead>退款编号</TableHead>
                          <TableHead className="text-right">退款金额</TableHead>
                          <TableHead>状态</TableHead>
                          <TableHead>申请人</TableHead>
                          <TableHead>申请时间</TableHead>
                        </TableRow>
                      </TableHeader>
                      <TableBody>
                        {refunds.map((refund) => (
                          <TableRow key={refund.id}>
                            <TableCell className="font-medium">{refund.refund_no}</TableCell>
                            <TableCell className="text-right">
                              {formatMoney(refund.amount)}
                            </TableCell>
                            <TableCell>
                              <StatusBadge status={refund.status} options={REFUND_STATUS_OPTIONS} />
                            </TableCell>
                            <TableCell>{refund.requester?.name ?? "-"}</TableCell>
                            <TableCell>{formatDateTime(refund.created_at)}</TableCell>
                          </TableRow>
                        ))}
                      </TableBody>
                    </Table>
                  </div>
                )}
              </div>

              {payment.remark && (
                <div className="flex flex-col gap-1 text-sm">
                  <span className="text-xs text-muted-foreground">备注</span>
                  <span className="whitespace-pre-wrap">{payment.remark}</span>
                </div>
              )}
            </div>
          )}
        </SheetContent>
      </Sheet>

      <ConfirmDialog
        open={voidOpen}
        onOpenChange={setVoidOpen}
        title="确认作废该收款记录？"
        description={
          payment
            ? `作废后收款「${payment.payment_no}」不再计入订单已收金额；若存在未驳回的退款记录将无法作废。`
            : undefined
        }
        variant="destructive"
        confirmText="确认作废"
        loading={voidMutation.isPending}
        onConfirm={() => {
          if (payment) voidMutation.mutate(payment.id)
        }}
      />
    </>
  )
}
