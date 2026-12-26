"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import { useQuery } from "@tanstack/react-query"
import type { SortingState } from "@tanstack/react-table"
import { PlusIcon } from "lucide-react"

import { OrderDetailSheet } from "@/components/orders/order-detail-sheet"
import { OrderFormSheet } from "@/components/orders/order-form-sheet"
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
import { ORDER_STATUS_OPTIONS, formatDate, formatDateTime, formatMoney } from "@/lib/constants"
import { fetchOrders } from "@/services/orders"
import type { Order } from "@/types/api"

const SORTABLE_FIELDS = ["created_at", "order_date", "total_amount"]

export default function OrdersPage() {
  const { can } = useAuth()

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [statusFilter, setStatusFilter] = useTabState("statusFilter", "all")
  const [page, setPage] = useTabState("page", 1)
  const [pageSize, setPageSize] = useTabState("pageSize", 20)
  const [sorting, setSorting] = useTabState<SortingState>("sorting", [])

  const [formOpen, setFormOpen] = React.useState(false)
  const [editingOrder, setEditingOrder] = React.useState<Order | null>(null)
  const [detailOpen, setDetailOpen] = React.useState(false)
  const [detailOrderId, setDetailOrderId] = React.useState<number | null>(null)

  const sortBy =
    sorting[0] && SORTABLE_FIELDS.includes(sorting[0].id) ? sorting[0].id : "created_at"
  const sortDir = sorting[0] ? (sorting[0].desc ? "desc" : "asc") : "desc"

  const ordersQuery = useQuery({
    queryKey: ["orders", { keyword, statusFilter, page, pageSize, sortBy, sortDir }],
    queryFn: () =>
      fetchOrders({
        keyword,
        status: statusFilter === "all" ? undefined : statusFilter,
        sort_by: sortBy,
        sort_dir: sortDir,
        page,
        per_page: pageSize,
      }),
    placeholderData: (previous) => previous,
  })

  const columns = React.useMemo<DataTableColumn<Order>[]>(
    () => [
      {
        id: "order_no",
        header: "订单编号 / 客户",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex flex-col">
            <span className="font-medium">{row.original.order_no}</span>
            <span className="text-xs text-muted-foreground">
              {row.original.customer?.name ?? "-"}
            </span>
          </div>
        ),
      },
      {
        id: "contract",
        header: "来源合同",
        enableSorting: false,
        cell: ({ row }) =>
          row.original.contract
            ? `${row.original.contract.contract_no} · ${row.original.contract.name}`
            : "手动创建",
      },
      {
        accessorKey: "order_date",
        header: "订单日期",
        cell: ({ row }) => formatDate(row.original.order_date),
      },
      {
        accessorKey: "total_amount",
        header: "订单金额",
        cell: ({ row }) => formatMoney(row.original.total_amount),
      },
      {
        id: "received_amount",
        header: "已收金额",
        enableSorting: false,
        cell: ({ row }) => formatMoney(row.original.received_amount),
      },
      {
        id: "status",
        header: "状态",
        enableSorting: false,
        cell: ({ row }) => (
          <StatusBadge status={row.original.status} options={ORDER_STATUS_OPTIONS} />
        ),
      },
      {
        id: "owner",
        header: "负责人",
        enableSorting: false,
        cell: ({ row }) => row.original.owner?.name ?? "-",
      },
      {
        accessorKey: "created_at",
        header: "创建时间",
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
                setDetailOrderId(row.original.id)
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
        <h1 className="font-heading text-lg font-semibold">订单管理</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          管理合同转化订单与手动订单，支持状态流转与订单明细生成待办理案件
        </p>
      </div>

      <SearchForm
        placeholder="搜索订单编号 / 客户 / 合同"
        loading={ordersQuery.isFetching}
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
              module="orders"
              query={{
                keyword,
                status: statusFilter === "all" ? undefined : statusFilter,
                sort_by: sortBy,
                sort_dir: sortDir,
              }}
              canExport={can("orders.export")}
              label="订单"
            />
            {can("orders.create") && (
              <Button
                type="button"
                onClick={() => {
                  setEditingOrder(null)
                  setFormOpen(true)
                }}
              >
                <PlusIcon data-icon="inline-start" />
                新增订单
              </Button>
            )}
          </>
        }
      >
        <FilterItem label="状态" htmlFor="filter-order-status">
          <Select
            value={statusFilter}
            onValueChange={(value) => {
              setStatusFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-order-status" className="w-[130px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部状态</SelectItem>
              <SelectItem value="pending">待处理</SelectItem>
              <SelectItem value="in_progress">进行中</SelectItem>
              <SelectItem value="completed">已完成</SelectItem>
              <SelectItem value="cancelled">已取消</SelectItem>
            </SelectContent>
          </Select>
        </FilterItem>
      </SearchForm>

      <DataTable
        columns={columns}
        data={ordersQuery.data?.items ?? []}
        getRowId={(row) => String(row.id)}
        loading={ordersQuery.isLoading}
        error={ordersQuery.isError ? ordersQuery.error.message : null}
        onRetry={() => void ordersQuery.refetch()}
        sorting={sorting}
        onSortingChange={(next) => {
          setSorting(next)
          setPage(1)
        }}
        manualSorting
        page={page}
        pageSize={pageSize}
        total={ordersQuery.data?.meta.total ?? 0}
        onPageChange={setPage}
        onPageSizeChange={(size) => {
          setPageSize(size)
          setPage(1)
        }}
        onRowClick={(row) => {
          setDetailOrderId(row.id)
          setDetailOpen(true)
        }}
        emptyTitle="暂无订单"
        emptyDescription="点击右上角「新增订单」，可由已签署合同生成或手动创建订单"
      />

      <OrderFormSheet open={formOpen} onOpenChange={setFormOpen} order={editingOrder} />

      <OrderDetailSheet
        open={detailOpen}
        onOpenChange={setDetailOpen}
        orderId={detailOrderId}
        onEdit={(order) => {
          setEditingOrder(order)
          setDetailOpen(false)
          setFormOpen(true)
        }}
      />
    </div>
  )
}
