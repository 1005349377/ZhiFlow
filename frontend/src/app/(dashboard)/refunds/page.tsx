"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import { useQuery } from "@tanstack/react-query"
import type { SortingState } from "@tanstack/react-table"
import { PlusIcon } from "lucide-react"

import { RefundDetailSheet } from "@/components/refunds/refund-detail-sheet"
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
import { REFUND_STATUS_OPTIONS, formatDateTime, formatMoney } from "@/lib/constants"
import { fetchRefunds } from "@/services/refunds"
import type { Refund } from "@/types/api"

const SORTABLE_FIELDS = ["created_at", "amount"]

export default function RefundsPage() {
  const { can } = useAuth()

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [statusFilter, setStatusFilter] = useTabState("statusFilter", "all")
  const [page, setPage] = useTabState("page", 1)
  const [pageSize, setPageSize] = useTabState("pageSize", 20)
  const [sorting, setSorting] = useTabState<SortingState>("sorting", [])

  const [formOpen, setFormOpen] = React.useState(false)
  const [detailOpen, setDetailOpen] = React.useState(false)
  const [detailRefundId, setDetailRefundId] = React.useState<number | null>(null)

  const sortBy =
    sorting[0] && SORTABLE_FIELDS.includes(sorting[0].id) ? sorting[0].id : "created_at"
  const sortDir = sorting[0] ? (sorting[0].desc ? "desc" : "asc") : "desc"

  const refundsQuery = useQuery({
    queryKey: ["refunds", { keyword, statusFilter, page, pageSize, sortBy, sortDir }],
    queryFn: () =>
      fetchRefunds({
        keyword,
        status: statusFilter === "all" ? undefined : statusFilter,
        sort_by: sortBy,
        sort_dir: sortDir,
        page,
        per_page: pageSize,
      }),
    placeholderData: (previous) => previous,
  })

  const columns = React.useMemo<DataTableColumn<Refund>[]>(
    () => [
      {
        id: "refund_no",
        header: "退款编号 / 原收款",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex flex-col">
            <span className="font-medium">{row.original.refund_no}</span>
            <span className="text-xs text-muted-foreground">
              原收款 {row.original.payment?.payment_no ?? "-"}
            </span>
          </div>
        ),
      },
      {
        id: "customer",
        header: "客户",
        enableSorting: false,
        cell: ({ row }) => row.original.payment?.customer?.name ?? "-",
      },
      {
        id: "order",
        header: "关联订单",
        enableSorting: false,
        cell: ({ row }) => row.original.order?.order_no ?? "未关联",
      },
      {
        accessorKey: "amount",
        header: "退款金额",
        cell: ({ row }) => formatMoney(row.original.amount),
      },
      {
        id: "status",
        header: "状态",
        enableSorting: false,
        cell: ({ row }) => (
          <StatusBadge status={row.original.status} options={REFUND_STATUS_OPTIONS} />
        ),
      },
      {
        id: "requester",
        header: "申请人",
        enableSorting: false,
        cell: ({ row }) => row.original.requester?.name ?? "-",
      },
      {
        id: "approver",
        header: "审批人",
        enableSorting: false,
        cell: ({ row }) => row.original.approver?.name ?? "-",
      },
      {
        accessorKey: "created_at",
        header: "申请时间",
        cell: ({ row }) => formatDateTime(row.original.created_at),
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
                setDetailRefundId(row.original.id)
                setDetailOpen(true)
              }}
            >
              查看
            </Button>
          </div>
        ),
      },
    ],
    []
  )

  return (
    <div className="flex flex-col gap-4">
      <div>
        <h1 className="font-heading text-lg font-semibold">退款记录</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          退款申请与审批流转：待审批 → 已批准/已驳回 → 已退款，退款总额不得超过原收款可退余额
        </p>
      </div>

      <SearchForm
        placeholder="搜索退款编号 / 原收款编号 / 客户 / 订单"
        loading={refundsQuery.isFetching}
        onSearch={(value) => {
          setKeyword(value)
          setPage(1)
        }}
        onReset={() => {
          setKeyword("")
          setStatusFilter("all")
          setPage(1)
        }}
        actions={
          <>
            <ImportExportActions
              module="refunds"
              query={{
                keyword,
                status: statusFilter === "all" ? undefined : statusFilter,
                sort_by: sortBy,
                sort_dir: sortDir,
              }}
              canExport={can("refunds.export")}
              label="退款记录"
            />
            {can("refunds.create") && (
              <Button type="button" onClick={() => setFormOpen(true)}>
                <PlusIcon data-icon="inline-start" />
                申请退款
              </Button>
            )}
          </>
        }
      >
        <FilterItem label="状态" htmlFor="filter-refund-status">
          <Select
            value={statusFilter}
            onValueChange={(value) => {
              setStatusFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-refund-status" className="w-[130px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部状态</SelectItem>
              <SelectItem value="pending">待审批</SelectItem>
              <SelectItem value="approved">已批准</SelectItem>
              <SelectItem value="paid">已退款</SelectItem>
              <SelectItem value="rejected">已驳回</SelectItem>
            </SelectContent>
          </Select>
        </FilterItem>
      </SearchForm>

      <DataTable
        columns={columns}
        data={refundsQuery.data?.items ?? []}
        getRowId={(row) => String(row.id)}
        loading={refundsQuery.isLoading}
        error={refundsQuery.isError ? refundsQuery.error.message : null}
        onRetry={() => void refundsQuery.refetch()}
        sorting={sorting}
        onSortingChange={(next) => {
          setSorting(next)
          setPage(1)
        }}
        manualSorting
        page={page}
        pageSize={pageSize}
        total={refundsQuery.data?.meta.total ?? 0}
        onPageChange={setPage}
        onPageSizeChange={(size) => {
          setPageSize(size)
          setPage(1)
        }}
        onRowClick={(row) => {
          setDetailRefundId(row.id)
          setDetailOpen(true)
        }}
        emptyTitle="暂无退款记录"
        emptyDescription="点击右上角「申请退款」，对已确认的收款记录发起退款申请"
      />

      <RefundFormSheet open={formOpen} onOpenChange={setFormOpen} />

      <RefundDetailSheet
        open={detailOpen}
        onOpenChange={setDetailOpen}
        refundId={detailRefundId}
      />
    </div>
  )
}
