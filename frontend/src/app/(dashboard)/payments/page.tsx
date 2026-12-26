"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import { useQuery } from "@tanstack/react-query"
import type { SortingState } from "@tanstack/react-table"
import { PlusIcon } from "lucide-react"

import { PaymentDetailSheet } from "@/components/payments/payment-detail-sheet"
import { PaymentFormSheet } from "@/components/payments/payment-form-sheet"
import { RefundFormSheet } from "@/components/refunds/refund-form-sheet"
import { DataTable, type DataTableColumn } from "@/components/shared/data-table"
import { FilterItem } from "@/components/shared/filter-bar"
import { ImportExportActions } from "@/components/shared/import-export-actions"
import { SearchForm } from "@/components/shared/search-form"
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
  PAYMENT_METHOD_OPTIONS,
  PAYMENT_STATUS_OPTIONS,
  formatDate,
  formatMoney,
} from "@/lib/constants"
import { fetchPayments } from "@/services/payments"
import type { Payment } from "@/types/api"

const SORTABLE_FIELDS = ["created_at", "paid_at", "amount"]

export default function PaymentsPage() {
  const { can } = useAuth()

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [statusFilter, setStatusFilter] = useTabState("statusFilter", "all")
  const [methodFilter, setMethodFilter] = useTabState("methodFilter", "all")
  const [page, setPage] = useTabState("page", 1)
  const [pageSize, setPageSize] = useTabState("pageSize", 20)
  const [sorting, setSorting] = useTabState<SortingState>("sorting", [])

  const [formOpen, setFormOpen] = React.useState(false)
  const [detailOpen, setDetailOpen] = React.useState(false)
  const [detailPaymentId, setDetailPaymentId] = React.useState<number | null>(null)
  const [refundOpen, setRefundOpen] = React.useState(false)
  const [refundPayment, setRefundPayment] = React.useState<Payment | null>(null)

  const sortBy =
    sorting[0] && SORTABLE_FIELDS.includes(sorting[0].id) ? sorting[0].id : "created_at"
  const sortDir = sorting[0] ? (sorting[0].desc ? "desc" : "asc") : "desc"

  const paymentsQuery = useQuery({
    queryKey: [
      "payments",
      { keyword, statusFilter, methodFilter, page, pageSize, sortBy, sortDir },
    ],
    queryFn: () =>
      fetchPayments({
        keyword,
        status: statusFilter === "all" ? undefined : statusFilter,
        payment_method: methodFilter === "all" ? undefined : methodFilter,
        sort_by: sortBy,
        sort_dir: sortDir,
        page,
        per_page: pageSize,
      }),
    placeholderData: (previous) => previous,
  })

  const openRefund = (payment: Payment) => {
    setDetailOpen(false)
    setRefundPayment(payment)
    setRefundOpen(true)
  }

  const columns = React.useMemo<DataTableColumn<Payment>[]>(
    () => [
      {
        id: "payment_no",
        header: "收款编号 / 客户",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex flex-col">
            <span className="font-medium">{row.original.payment_no}</span>
            <span className="text-xs text-muted-foreground">
              {row.original.customer?.name ?? "-"}
            </span>
          </div>
        ),
      },
      {
        id: "order",
        header: "关联订单",
        enableSorting: false,
        cell: ({ row }) => row.original.order?.order_no ?? "未关联",
      },
      {
        id: "payment_method",
        header: "收款方式",
        enableSorting: false,
        cell: ({ row }) => row.original.payment_method_label,
      },
      {
        accessorKey: "amount",
        header: "收款金额",
        cell: ({ row }) => formatMoney(row.original.amount),
      },
      {
        id: "refundable",
        header: "已退 / 可退",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex flex-col">
            <span>{formatMoney(row.original.refunded_amount)}</span>
            <span className="text-xs text-muted-foreground">
              可退 {formatMoney(row.original.refundable_amount)}
            </span>
          </div>
        ),
      },
      {
        id: "status",
        header: "状态",
        enableSorting: false,
        cell: ({ row }) => (
          <StatusBadge status={row.original.status} options={PAYMENT_STATUS_OPTIONS} />
        ),
      },
      {
        accessorKey: "paid_at",
        header: "收款时间",
        cell: ({ row }) => formatDate(row.original.paid_at),
      },
      {
        id: "receiver",
        header: "经办人",
        enableSorting: false,
        cell: ({ row }) => row.original.receiver?.name ?? "-",
      },
      {
        id: "actions",
        header: "操作",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex items-center gap-1" onClick={(event) => event.stopPropagation()}>
            <Button
              type="button"
              variant="ghost"
              size="sm"
              onClick={() => {
                setDetailPaymentId(row.original.id)
                setDetailOpen(true)
              }}
            >
              查看
            </Button>
            {can("refunds.create") &&
              row.original.status === "confirmed" &&
              Number(row.original.refundable_amount) > 0 && (
                <Button
                  type="button"
                  variant="ghost"
                  size="sm"
                  onClick={() => openRefund(row.original)}
                >
                  申请退款
                </Button>
              )}
          </div>
        ),
      },
    ],
    [can]
  )

  return (
    <div className="flex flex-col gap-4">
      <div>
        <h1 className="font-heading text-lg font-semibold">收款记录</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          登记客户回款、跟踪订单已收金额与可退余额；财务记录作废后保留留痕，不物理删除
        </p>
      </div>

      <SearchForm
        placeholder="搜索收款编号 / 流水号 / 客户 / 订单"
        loading={paymentsQuery.isFetching}
        onSearch={(value) => {
          setKeyword(value)
          setPage(1)
        }}
        onReset={() => {
          setKeyword("")
          setStatusFilter("all")
          setMethodFilter("all")
          setPage(1)
        }}
        actions={
          <>
            <ImportExportActions
              module="payments"
              query={{
                keyword,
                status: statusFilter === "all" ? undefined : statusFilter,
                payment_method: methodFilter === "all" ? undefined : methodFilter,
                sort_by: sortBy,
                sort_dir: sortDir,
              }}
              canExport={can("payments.export")}
              label="收款记录"
            />
            {can("payments.create") && (
              <Button type="button" onClick={() => setFormOpen(true)}>
                <PlusIcon data-icon="inline-start" />
                登记收款
              </Button>
            )}
          </>
        }
      >
        <FilterItem label="状态" htmlFor="filter-payment-status">
          <Select
            value={statusFilter}
            onValueChange={(value) => {
              setStatusFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-payment-status" className="w-[130px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部状态</SelectItem>
              <SelectItem value="confirmed">已确认</SelectItem>
              <SelectItem value="voided">已作废</SelectItem>
            </SelectContent>
          </Select>
        </FilterItem>
        <FilterItem label="收款方式" htmlFor="filter-payment-method">
          <Select
            value={methodFilter}
            onValueChange={(value) => {
              setMethodFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-payment-method" className="w-[130px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部方式</SelectItem>
              {PAYMENT_METHOD_OPTIONS.map((option) => (
                <SelectItem key={option.value} value={option.value}>
                  {option.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </FilterItem>
      </SearchForm>

      <DataTable
        columns={columns}
        data={paymentsQuery.data?.items ?? []}
        getRowId={(row) => String(row.id)}
        loading={paymentsQuery.isLoading}
        error={paymentsQuery.isError ? paymentsQuery.error.message : null}
        onRetry={() => void paymentsQuery.refetch()}
        sorting={sorting}
        onSortingChange={(next) => {
          setSorting(next)
          setPage(1)
        }}
        manualSorting
        page={page}
        pageSize={pageSize}
        total={paymentsQuery.data?.meta.total ?? 0}
        onPageChange={setPage}
        onPageSizeChange={(size) => {
          setPageSize(size)
          setPage(1)
        }}
        onRowClick={(row) => {
          setDetailPaymentId(row.id)
          setDetailOpen(true)
        }}
        emptyTitle="暂无收款记录"
        emptyDescription="点击右上角「登记收款」，为客户回款建立收款记录"
      />

      <PaymentFormSheet open={formOpen} onOpenChange={setFormOpen} />

      <PaymentDetailSheet
        open={detailOpen}
        onOpenChange={setDetailOpen}
        paymentId={detailPaymentId}
        onRefund={openRefund}
      />

      <RefundFormSheet
        open={refundOpen}
        onOpenChange={(open) => {
          setRefundOpen(open)
          if (!open) setRefundPayment(null)
        }}
        presetPayment={refundPayment}
      />
    </div>
  )
}
