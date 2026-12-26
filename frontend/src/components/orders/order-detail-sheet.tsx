"use client"

import * as React from "react"
import Link from "next/link"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { FilePlus2Icon } from "lucide-react"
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
  CASE_STATUS_OPTIONS,
  ORDER_STATUS_OPTIONS,
  formatDate,
  formatDateTime,
  formatMoney,
} from "@/lib/constants"
import { fetchOrder, generateOrderCases, updateOrderStatus } from "@/services/orders"
import type { Order, OrderStatus } from "@/types/api"

interface StatusAction {
  status: OrderStatus
  label: string
  confirmTitle: string
  confirmText: string
  destructive?: boolean
}

const STATUS_ACTIONS: Record<string, StatusAction[]> = {
  pending: [
    {
      status: "in_progress",
      label: "开始处理",
      confirmTitle: "确认开始处理该订单？",
      confirmText: "开始处理",
    },
    {
      status: "cancelled",
      label: "取消订单",
      confirmTitle: "确认取消该订单？",
      confirmText: "确认取消",
      destructive: true,
    },
  ],
  in_progress: [
    {
      status: "completed",
      label: "完成订单",
      confirmTitle: "确认完成该订单？",
      confirmText: "确认完成",
    },
    {
      status: "cancelled",
      label: "取消订单",
      confirmTitle: "确认取消该订单？",
      confirmText: "确认取消",
      destructive: true,
    },
  ],
}

export interface OrderDetailSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  orderId: number | null
  onEdit?: (order: Order) => void
}

export function OrderDetailSheet({
  open,
  onOpenChange,
  orderId,
  onEdit,
}: OrderDetailSheetProps) {
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [pendingAction, setPendingAction] = React.useState<StatusAction | null>(null)
  const [generateOpen, setGenerateOpen] = React.useState(false)

  const orderQuery = useQuery({
    queryKey: ["order", orderId],
    queryFn: () => fetchOrder(Number(orderId)),
    enabled: open && Boolean(orderId),
  })

  const statusMutation = useMutation({
    mutationFn: ({ id, status }: { id: number; status: OrderStatus }) =>
      updateOrderStatus(id, status),
    onSuccess: (saved) => {
      toast.success("订单状态已更新")
      void queryClient.invalidateQueries({ queryKey: ["orders"] })
      void queryClient.invalidateQueries({ queryKey: ["order", saved.id] })
      void queryClient.invalidateQueries({ queryKey: ["customer", saved.customer_id] })
      setPendingAction(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "操作失败，请稍后重试")
    },
  })

  const generateMutation = useMutation({
    mutationFn: (id: number) => generateOrderCases(id),
    onSuccess: (result) => {
      if (result.generated_count > 0) {
        toast.success(
          `已生成 ${result.generated_count} 个待办理案件${
            result.skipped_count > 0 ? `，跳过 ${result.skipped_count} 个已生成明细` : ""
          }`
        )
      } else {
        toast.info("订单明细均已生成案件，无需重复生成")
      }
      void queryClient.invalidateQueries({ queryKey: ["order", orderId] })
      void queryClient.invalidateQueries({ queryKey: ["orders"] })
      setGenerateOpen(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "生成案件失败，请稍后重试")
    },
  })

  const order = orderQuery.data
  const items = order?.items ?? []
  const cases = order?.cases ?? []
  const actions = order ? STATUS_ACTIONS[order.status] ?? [] : []
  const canEdit =
    order &&
    order.status === "pending" &&
    !order.contract_id &&
    can("orders.update") &&
    onEdit
  const canGenerate = order && order.status !== "cancelled" && can("orders.generate_cases")

  return (
    <>
      <Sheet open={open} onOpenChange={onOpenChange}>
        <SheetContent className="w-full overflow-y-auto sm:max-w-3xl">
          <SheetHeader>
            <SheetTitle>{order ? `订单 ${order.order_no}` : "订单详情"}</SheetTitle>
            <SheetDescription>
              {order
                ? `订单日期 ${formatDate(order.order_date)} · 负责人 ${order.owner?.name ?? "-"}`
                : "查看订单明细、状态流转与案件生成"}
            </SheetDescription>
          </SheetHeader>

          {orderQuery.isLoading ? (
            <div className="px-4">
              <LoadingState />
            </div>
          ) : orderQuery.isError || !order ? (
            <EmptyState
              title="订单加载失败"
              description={
                orderQuery.error instanceof Error
                  ? orderQuery.error.message
                  : "订单不存在或无权访问"
              }
              action={
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => void orderQuery.refetch()}
                >
                  重试
                </Button>
              }
            />
          ) : (
            <div className="flex flex-col gap-5 px-4 pb-6">
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge status={order.status} options={ORDER_STATUS_OPTIONS} />
                <span className="text-sm text-muted-foreground">
                  订单金额：{formatMoney(order.total_amount)}
                </span>
                <span className="text-sm text-muted-foreground">
                  已收金额：{formatMoney(order.received_amount)}
                </span>
                <span className="ml-auto text-xs text-muted-foreground">
                  创建于 {formatDateTime(order.created_at)}
                </span>
              </div>

              <div className="grid gap-3 rounded-lg border p-3 text-sm sm:grid-cols-2">
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">客户</span>
                  {order.customer ? (
                    <Link
                      href={`/customers/${order.customer.id}`}
                      className="text-primary underline-offset-2 hover:underline"
                    >
                      {order.customer.name}
                    </Link>
                  ) : (
                    <span>-</span>
                  )}
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">来源合同</span>
                  {order.contract ? (
                    <span>
                      {order.contract.contract_no} · {order.contract.name}
                    </span>
                  ) : (
                    <span>手动创建</span>
                  )}
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">负责人</span>
                  <span>{order.owner?.name ?? "-"}</span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">所属部门</span>
                  <span>{order.department?.name ?? "-"}</span>
                </div>
              </div>

              <div className="flex flex-wrap gap-2">
                {canEdit && (
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => onEdit?.(order)}
                  >
                    编辑订单
                  </Button>
                )}
                {can("orders.status") &&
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
                {canGenerate && (
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setGenerateOpen(true)}
                  >
                    <FilePlus2Icon data-icon="inline-start" />
                    生成待办理案件
                  </Button>
                )}
              </div>

              <div className="rounded-lg border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>项目名称</TableHead>
                      <TableHead>类别</TableHead>
                      <TableHead className="text-right">数量</TableHead>
                      <TableHead className="text-right">单价</TableHead>
                      <TableHead className="text-right">金额</TableHead>
                      <TableHead className="text-right">案件</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {items.map((item) => (
                      <TableRow key={item.id}>
                        <TableCell>
                          <div className="flex flex-col">
                            <span className="font-medium">{item.item_name}</span>
                            {item.delivery_note && (
                              <span className="text-xs text-muted-foreground">
                                {item.delivery_note}
                              </span>
                            )}
                          </div>
                        </TableCell>
                        <TableCell>{item.service_category_label}</TableCell>
                        <TableCell className="text-right">{Number(item.quantity)}</TableCell>
                        <TableCell className="text-right">{formatMoney(item.unit_price)}</TableCell>
                        <TableCell className="text-right">{formatMoney(item.amount)}</TableCell>
                        <TableCell className="text-right">
                          {item.cases_count && item.cases_count > 0 ? (
                            <StatusBadge label={`已生成 ${item.cases_count}`} tone="success" />
                          ) : (
                            <StatusBadge label="未生成" tone="neutral" />
                          )}
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>

              <div className="flex flex-col gap-1 rounded-lg border bg-muted/40 p-3 text-sm">
                <div className="flex justify-between">
                  <span className="text-muted-foreground">订单总额</span>
                  <span>{formatMoney(order.total_amount)}</span>
                </div>
                <div className="flex justify-between">
                  <span className="text-muted-foreground">已收金额</span>
                  <span>{formatMoney(order.received_amount)}</span>
                </div>
                <div className="flex justify-between border-t pt-2 font-semibold">
                  <span>待收金额</span>
                  <span>
                    {formatMoney(
                      Math.max(Number(order.total_amount) - Number(order.received_amount), 0)
                    )}
                  </span>
                </div>
              </div>

              {cases.length > 0 && (
                <div className="flex flex-col gap-2">
                  <span className="text-sm font-medium">已生成案件（{cases.length}）</span>
                  <div className="flex flex-col gap-2">
                    {cases.map((item) => (
                      <div
                        key={item.id}
                        className="flex flex-wrap items-center gap-2 rounded-lg border p-3 text-sm"
                      >
                        <span className="font-medium">{item.case_no}</span>
                        <span>{item.case_name}</span>
                        <StatusBadge label={item.case_type_label} tone="info" />
                        <StatusBadge status={item.status} options={CASE_STATUS_OPTIONS} />
                        <span className="ml-auto text-xs text-muted-foreground">
                          {formatDateTime(item.created_at)}
                        </span>
                      </div>
                    ))}
                  </div>
                </div>
              )}

              {order.remark && (
                <div className="flex flex-col gap-1 text-sm">
                  <span className="text-xs text-muted-foreground">备注</span>
                  <span className="whitespace-pre-wrap">{order.remark}</span>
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
          order && pendingAction
            ? `订单「${order.order_no}」当前状态为「${order.status_label}」，确认变更为「${pendingAction.label}」？`
            : undefined
        }
        variant={pendingAction?.destructive ? "destructive" : "default"}
        confirmText={pendingAction?.confirmText ?? "确认"}
        loading={statusMutation.isPending}
        onConfirm={() => {
          if (order && pendingAction) {
            statusMutation.mutate({ id: order.id, status: pendingAction.status })
          }
        }}
      />

      <ConfirmDialog
        open={generateOpen}
        onOpenChange={setGenerateOpen}
        title="确认为订单明细生成待办理案件？"
        description={
          order
            ? `将按订单「${order.order_no}」的 ${order.items?.length ?? 0} 条明细生成待办理案件，已生成案件的明细会自动跳过，不会重复创建。`
            : undefined
        }
        confirmText="生成案件"
        loading={generateMutation.isPending}
        onConfirm={() => {
          if (order) generateMutation.mutate(order.id)
        }}
      />
    </>
  )
}
