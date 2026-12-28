"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import { useRouter } from "next/navigation"
import { useQuery } from "@tanstack/react-query"
import type { SortingState } from "@tanstack/react-table"
import { PlusIcon } from "lucide-react"

import { CustomerFormSheet } from "@/components/customers/customer-form-sheet"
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
  CUSTOMER_STATUS_OPTIONS,
  CUSTOMER_TYPE_OPTIONS,
  formatDate,
} from "@/lib/constants"
import { fetchCustomers } from "@/services/customers"
import { fetchOptions } from "@/services/options"
import type { Customer } from "@/types/api"

const LEVEL_TONES: Record<string, "danger" | "warning" | "neutral"> = {
  vip: "danger",
  important: "warning",
  normal: "neutral",
}

export default function CustomersPage() {
  const router = useRouter()
  const { can } = useAuth()

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [typeFilter, setTypeFilter] = useTabState("typeFilter", "all")
  const [levelFilter, setLevelFilter] = useTabState("levelFilter", "all")
  const [sourceFilter, setSourceFilter] = useTabState("sourceFilter", "all")
  const [statusFilter, setStatusFilter] = useTabState("statusFilter", "all")
  const [ownerFilter, setOwnerFilter] = useTabState("ownerFilter", "all")
  const [page, setPage] = useTabState("page", 1)
  const [pageSize, setPageSize] = useTabState("pageSize", 20)
  const [sorting, setSorting] = useTabState<SortingState>("sorting", [])
  const [sheetOpen, setSheetOpen] = React.useState(false)
  const [editingCustomer, setEditingCustomer] = React.useState<Customer | null>(null)

  const sortBy = sorting[0]?.id === "name" ? "name" : "created_at"
  const sortDir = sorting[0] ? (sorting[0].desc ? "desc" : "asc") : "desc"

  const optionsQuery = useQuery({
    queryKey: ["options"],
    queryFn: fetchOptions,
  })

  const customersQuery = useQuery({
    queryKey: [
      "customers",
      {
        keyword,
        typeFilter,
        levelFilter,
        sourceFilter,
        statusFilter,
        ownerFilter,
        page,
        pageSize,
        sortBy,
        sortDir,
      },
    ],
    queryFn: () =>
      fetchCustomers({
        keyword,
        customer_type: typeFilter === "all" ? undefined : typeFilter,
        level: levelFilter === "all" ? undefined : levelFilter,
        source: sourceFilter === "all" ? undefined : sourceFilter,
        status: statusFilter === "all" ? undefined : statusFilter,
        owner_user_id: ownerFilter === "all" ? undefined : ownerFilter,
        sort_by: sortBy,
        sort_dir: sortDir,
        page,
        per_page: pageSize,
      }),
    placeholderData: (previous) => previous,
  })

  const options = optionsQuery.data
  const levelOptions = React.useMemo(
    () => options?.dictionaries.customer_level ?? [],
    [options]
  )
  const sourceOptions = React.useMemo(
    () => options?.dictionaries.customer_source ?? [],
    [options]
  )
  const users = options?.users ?? []

  const columns = React.useMemo<DataTableColumn<Customer>[]>(
    () => [
      {
        accessorKey: "name",
        header: "客户名称",
        cell: ({ row }) => (
          <div className="flex flex-col">
            <span className="font-medium">{row.original.name}</span>
            <span className="text-xs text-muted-foreground">
              {row.original.customer_no} · {row.original.customer_type_label}
            </span>
          </div>
        ),
      },
      {
        id: "region",
        header: "省市区",
        enableSorting: false,
        cell: ({ row }) =>
          [row.original.province, row.original.city, row.original.district]
            .filter(Boolean)
            .join(" / ") || "-",
      },
      {
        id: "level",
        header: "客户等级",
        enableSorting: false,
        cell: ({ row }) => (
          <StatusBadge
            label={
              levelOptions.find((item) => item.value === row.original.level)?.label ??
              row.original.level ??
              "-"
            }
            tone={LEVEL_TONES[row.original.level] ?? "neutral"}
          />
        ),
      },
      {
        id: "source",
        header: "客户来源",
        enableSorting: false,
        cell: ({ row }) =>
          sourceOptions.find((item) => item.value === row.original.source)?.label ??
          row.original.source ??
          "-",
      },
      {
        id: "owner",
        header: "负责人",
        enableSorting: false,
        cell: ({ row }) => row.original.owner?.name ?? "-",
      },
      {
        id: "contact",
        header: "主要联系人 / 电话",
        enableSorting: false,
        cell: ({ row }) => {
          const primary = row.original.primary_contact
          if (!primary) {
            return row.original.phone ?? "-"
          }
          return (
            <div className="flex flex-col">
              <span>{primary.name}</span>
              <span className="text-xs text-muted-foreground">
                {primary.phone ?? row.original.phone ?? "-"}
              </span>
            </div>
          )
        },
      },
      {
        id: "last_follow_up_at",
        header: "最近跟进",
        enableSorting: false,
        cell: ({ row }) => formatDate(row.original.last_follow_up_at),
      },
      {
        id: "status",
        header: "状态",
        enableSorting: false,
        cell: ({ row }) => (
          <StatusBadge status={row.original.status} options={CUSTOMER_STATUS_OPTIONS} />
        ),
      },
      {
        accessorKey: "created_at",
        header: "创建时间",
        cell: ({ row }) => formatDate(row.original.created_at),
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
              onClick={() => router.push(`/customers/${row.original.id}`)}
            >
              查看
            </Button>
            {can("customers.update") && (
              <Button
                type="button"
                variant="ghost"
                size="sm"
                onClick={() => {
                  setEditingCustomer(row.original)
                  setSheetOpen(true)
                }}
              >
                编辑
              </Button>
            )}
          </div>
        ),
      },
    ],
    [can, levelOptions, sourceOptions, router]
  )

  const handleReset = () => {
    setKeyword("")
    setTypeFilter("all")
    setLevelFilter("all")
    setSourceFilter("all")
    setStatusFilter("all")
    setOwnerFilter("all")
    setPage(1)
  }

  return (
    <div className="flex flex-col gap-4">
      <div>
        <h1 className="font-heading text-lg font-semibold">客户管理</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          统一管理企业客户与个人客户，支持按类型、来源、等级、负责人筛选
        </p>
      </div>

      <SearchForm
        placeholder="搜索客户名称 / 编号 / 电话 / 联系人"
        loading={customersQuery.isFetching}
        onSearch={(value) => {
          setKeyword(value)
          setPage(1)
        }}
        onReset={handleReset}
        actions={
          <>
            <ImportExportActions
              module="customers"
              query={{
                keyword,
                customer_type: typeFilter === "all" ? undefined : typeFilter,
                level: levelFilter === "all" ? undefined : levelFilter,
                source: sourceFilter === "all" ? undefined : sourceFilter,
                status: statusFilter === "all" ? undefined : statusFilter,
                owner_user_id: ownerFilter === "all" ? undefined : ownerFilter,
                sort_by: sortBy,
                sort_dir: sortDir,
              }}
              canExport={can("customers.export")}
              canImport={can("customers.import")}
              label="客户"
            />
            {can("customers.create") && (
              <Button
                type="button"
                onClick={() => {
                  setEditingCustomer(null)
                  setSheetOpen(true)
                }}
              >
                <PlusIcon data-icon="inline-start" />
                新增客户
              </Button>
            )}
          </>
        }
      >
        <FilterItem label="客户类型" htmlFor="filter-customer-type">
          <Select
            value={typeFilter}
            onValueChange={(value) => {
              setTypeFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-customer-type" className="w-[120px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部类型</SelectItem>
              {CUSTOMER_TYPE_OPTIONS.map((option) => (
                <SelectItem key={option.value} value={option.value}>
                  {option.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </FilterItem>

        <FilterItem label="客户等级" htmlFor="filter-customer-level">
          <Select
            value={levelFilter}
            onValueChange={(value) => {
              setLevelFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-customer-level" className="w-[120px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部等级</SelectItem>
              {levelOptions.map((option) => (
                <SelectItem key={option.value} value={option.value}>
                  {option.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </FilterItem>

        <FilterItem label="客户来源" htmlFor="filter-customer-source">
          <Select
            value={sourceFilter}
            onValueChange={(value) => {
              setSourceFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-customer-source" className="w-[130px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部来源</SelectItem>
              {sourceOptions.map((option) => (
                <SelectItem key={option.value} value={option.value}>
                  {option.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </FilterItem>

        <FilterItem label="负责人" htmlFor="filter-customer-owner">
          <Select
            value={ownerFilter}
            onValueChange={(value) => {
              setOwnerFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-customer-owner" className="w-[130px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部负责人</SelectItem>
              {users.map((user) => (
                <SelectItem key={user.id} value={String(user.id)}>
                  {user.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </FilterItem>

        <FilterItem label="状态" htmlFor="filter-customer-status">
          <Select
            value={statusFilter}
            onValueChange={(value) => {
              setStatusFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-customer-status" className="w-[110px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部状态</SelectItem>
              <SelectItem value="active">启用</SelectItem>
              <SelectItem value="inactive">停用</SelectItem>
            </SelectContent>
          </Select>
        </FilterItem>
      </SearchForm>

      <DataTable
        columns={columns}
        data={customersQuery.data?.items ?? []}
        getRowId={(row) => String(row.id)}
        loading={customersQuery.isLoading}
        error={customersQuery.isError ? customersQuery.error.message : null}
        onRetry={() => void customersQuery.refetch()}
        sorting={sorting}
        onSortingChange={(next) => {
          setSorting(next)
          setPage(1)
        }}
        manualSorting
        page={page}
        pageSize={pageSize}
        total={customersQuery.data?.meta.total ?? 0}
        onPageChange={setPage}
        onPageSizeChange={(size) => {
          setPageSize(size)
          setPage(1)
        }}
        onRowClick={(row) => router.push(`/customers/${row.id}`)}
        emptyTitle="暂无客户"
        emptyDescription="点击右上角「新增客户」录入第一个客户"
      />

      <CustomerFormSheet
        open={sheetOpen}
        onOpenChange={setSheetOpen}
        customer={editingCustomer}
      />
    </div>
  )
}
