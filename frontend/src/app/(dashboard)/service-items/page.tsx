"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import { useQuery } from "@tanstack/react-query"
import { PlusIcon } from "lucide-react"

import { DataTable, type DataTableColumn } from "@/components/shared/data-table"
import { FilterItem } from "@/components/shared/filter-bar"
import { ImportExportActions } from "@/components/shared/import-export-actions"
import { SearchForm } from "@/components/shared/search-form"
import { StatusBadge } from "@/components/shared/status-badge"
import { ServiceItemFormSheet } from "@/components/service-items/service-item-form-sheet"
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
  SERVICE_CATEGORY_OPTIONS,
  STATUS_OPTIONS,
  formatDateTime,
  formatMoney,
} from "@/lib/constants"
import { fetchServiceItems } from "@/services/service-items"
import type { ServiceItem } from "@/types/api"

export default function ServiceItemsPage() {
  const { can } = useAuth()

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [categoryFilter, setCategoryFilter] = useTabState("categoryFilter", "all")
  const [statusFilter, setStatusFilter] = useTabState("statusFilter", "all")
  const [page, setPage] = useTabState("page", 1)
  const [pageSize, setPageSize] = useTabState("pageSize", 20)

  const [formOpen, setFormOpen] = React.useState(false)
  const [editingItem, setEditingItem] = React.useState<ServiceItem | null>(null)

  const itemsQuery = useQuery({
    queryKey: ["service-items", { keyword, categoryFilter, statusFilter, page, pageSize }],
    queryFn: () =>
      fetchServiceItems({
        keyword,
        category: categoryFilter === "all" ? undefined : categoryFilter,
        status: statusFilter === "all" ? undefined : statusFilter,
        page,
        per_page: pageSize,
      }),
    placeholderData: (previous) => previous,
  })

  const columns = React.useMemo<DataTableColumn<ServiceItem>[]>(
    () => [
      {
        accessorKey: "code",
        header: "项目编码",
        enableSorting: false,
        cell: ({ row }) => <span className="font-medium">{row.original.code}</span>,
      },
      {
        accessorKey: "name",
        header: "项目名称",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex flex-col">
            <span>{row.original.name}</span>
            {row.original.description && (
              <span className="line-clamp-1 text-xs text-muted-foreground">
                {row.original.description}
              </span>
            )}
          </div>
        ),
      },
      {
        accessorKey: "category",
        header: "服务类别",
        enableSorting: false,
        cell: ({ row }) => row.original.category_label,
      },
      {
        accessorKey: "default_price",
        header: "默认价格",
        enableSorting: false,
        cell: ({ row }) => formatMoney(row.original.default_price),
      },
      {
        id: "status",
        header: "状态",
        enableSorting: false,
        cell: ({ row }) => (
          <StatusBadge status={row.original.status} options={STATUS_OPTIONS} />
        ),
      },
      {
        accessorKey: "updated_at",
        header: "更新时间",
        enableSorting: false,
        cell: ({ row }) => formatDateTime(row.original.updated_at),
      },
      {
        id: "actions",
        header: "操作",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex items-center gap-1" onClick={(event) => event.stopPropagation()}>
            {can("service-items.manage") && (
              <Button
                type="button"
                variant="ghost"
                size="sm"
                onClick={() => {
                  setEditingItem(row.original)
                  setFormOpen(true)
                }}
              >
                编辑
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
        <h1 className="font-heading text-lg font-semibold">服务项目</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          维护商标、专利、版权等可销售服务项目及默认价格，供合同与订单引用
        </p>
      </div>

      <SearchForm
        placeholder="搜索项目编码 / 名称"
        loading={itemsQuery.isFetching}
        onSearch={(value) => {
          setKeyword(value)
          setPage(1)
        }}
        onReset={() => {
          setKeyword("")
          setCategoryFilter("all")
          setStatusFilter("all")
          setPage(1)
        }}
        actions={
          <>
            <ImportExportActions
              module="service-items"
              query={{
                keyword,
                category: categoryFilter === "all" ? undefined : categoryFilter,
                status: statusFilter === "all" ? undefined : statusFilter,
              }}
              canExport={can("service-items.export")}
              canImport={can("service-items.import")}
              label="服务项目"
            />
            {can("service-items.manage") && (
              <Button
                type="button"
                onClick={() => {
                  setEditingItem(null)
                  setFormOpen(true)
                }}
              >
                <PlusIcon data-icon="inline-start" />
                新增服务项目
              </Button>
            )}
          </>
        }
      >
        <FilterItem label="服务类别" htmlFor="filter-service-category">
          <Select
            value={categoryFilter}
            onValueChange={(value) => {
              setCategoryFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-service-category" className="w-[120px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部类别</SelectItem>
              {SERVICE_CATEGORY_OPTIONS.map((option) => (
                <SelectItem key={option.value} value={option.value}>
                  {option.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </FilterItem>
        <FilterItem label="状态" htmlFor="filter-service-status">
          <Select
            value={statusFilter}
            onValueChange={(value) => {
              setStatusFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-service-status" className="w-[120px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部状态</SelectItem>
              <SelectItem value="active">启用</SelectItem>
              <SelectItem value="disabled">停用</SelectItem>
            </SelectContent>
          </Select>
        </FilterItem>
      </SearchForm>

      <DataTable
        columns={columns}
        data={itemsQuery.data?.items ?? []}
        getRowId={(row) => String(row.id)}
        loading={itemsQuery.isLoading}
        error={itemsQuery.isError ? itemsQuery.error.message : null}
        onRetry={() => void itemsQuery.refetch()}
        page={page}
        pageSize={pageSize}
        total={itemsQuery.data?.meta.total ?? 0}
        onPageChange={setPage}
        onPageSizeChange={(size) => {
          setPageSize(size)
          setPage(1)
        }}
        emptyTitle="暂无服务项目"
        emptyDescription="点击右上角「新增服务项目」维护可销售服务目录"
      />

      <ServiceItemFormSheet
        open={formOpen}
        onOpenChange={setFormOpen}
        serviceItem={editingItem}
      />
    </div>
  )
}
