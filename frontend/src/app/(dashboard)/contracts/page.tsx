"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import { useQuery } from "@tanstack/react-query"
import type { SortingState } from "@tanstack/react-table"
import { PlusIcon } from "lucide-react"

import { ContractDetailSheet } from "@/components/contracts/contract-detail-sheet"
import { ContractFormSheet } from "@/components/contracts/contract-form-sheet"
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
import { CONTRACT_STATUS_OPTIONS, formatDate, formatDateTime, formatMoney } from "@/lib/constants"
import { fetchContracts } from "@/services/contracts"
import type { Contract } from "@/types/api"

const SORTABLE_FIELDS = ["created_at", "sign_date", "total_amount"]

export default function ContractsPage() {
  const { can } = useAuth()

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [statusFilter, setStatusFilter] = useTabState("statusFilter", "all")
  const [page, setPage] = useTabState("page", 1)
  const [pageSize, setPageSize] = useTabState("pageSize", 20)
  const [sorting, setSorting] = useTabState<SortingState>("sorting", [])

  const [formOpen, setFormOpen] = React.useState(false)
  const [editingContract, setEditingContract] = React.useState<Contract | null>(null)
  const [detailOpen, setDetailOpen] = React.useState(false)
  const [detailContractId, setDetailContractId] = React.useState<number | null>(null)
  const [orderFormOpen, setOrderFormOpen] = React.useState(false)
  const [orderContractId, setOrderContractId] = React.useState<number | undefined>(undefined)

  const sortBy =
    sorting[0] && SORTABLE_FIELDS.includes(sorting[0].id) ? sorting[0].id : "created_at"
  const sortDir = sorting[0] ? (sorting[0].desc ? "desc" : "asc") : "desc"

  const contractsQuery = useQuery({
    queryKey: ["contracts", { keyword, statusFilter, page, pageSize, sortBy, sortDir }],
    queryFn: () =>
      fetchContracts({
        keyword,
        status: statusFilter === "all" ? undefined : statusFilter,
        sort_by: sortBy,
        sort_dir: sortDir,
        page,
        per_page: pageSize,
      }),
    placeholderData: (previous) => previous,
  })

  const columns = React.useMemo<DataTableColumn<Contract>[]>(
    () => [
      {
        id: "contract_no",
        header: "合同编号 / 名称",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex flex-col">
            <span className="font-medium">{row.original.contract_no}</span>
            <span className="text-xs text-muted-foreground">{row.original.name}</span>
          </div>
        ),
      },
      {
        id: "customer",
        header: "客户",
        enableSorting: false,
        cell: ({ row }) => row.original.customer?.name ?? "-",
      },
      {
        id: "quote",
        header: "关联报价",
        enableSorting: false,
        cell: ({ row }) => row.original.quote?.quote_no ?? "-",
      },
      {
        accessorKey: "sign_date",
        header: "签约日期",
        cell: ({ row }) => formatDate(row.original.sign_date),
      },
      {
        accessorKey: "total_amount",
        header: "合同金额",
        cell: ({ row }) => formatMoney(row.original.total_amount),
      },
      {
        id: "status",
        header: "状态",
        enableSorting: false,
        cell: ({ row }) => (
          <StatusBadge status={row.original.status} options={CONTRACT_STATUS_OPTIONS} />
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
                setDetailContractId(row.original.id)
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
        <h1 className="font-heading text-lg font-semibold">合同管理</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          管理客户合同、合同明细与私有附件，支持状态流转与由合同生成订单
        </p>
      </div>

      <SearchForm
        placeholder="搜索合同编号 / 名称 / 客户"
        loading={contractsQuery.isFetching}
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
              module="contracts"
              query={{
                keyword,
                status: statusFilter === "all" ? undefined : statusFilter,
                sort_by: sortBy,
                sort_dir: sortDir,
              }}
              canExport={can("contracts.export")}
              label="合同"
            />
            {can("contracts.create") && (
              <Button
                type="button"
                onClick={() => {
                  setEditingContract(null)
                  setFormOpen(true)
                }}
              >
                <PlusIcon data-icon="inline-start" />
                新增合同
              </Button>
            )}
          </>
        }
      >
        <FilterItem label="状态" htmlFor="filter-contract-status">
          <Select
            value={statusFilter}
            onValueChange={(value) => {
              setStatusFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-contract-status" className="w-[130px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部状态</SelectItem>
              <SelectItem value="draft">草稿</SelectItem>
              <SelectItem value="pending">待签署</SelectItem>
              <SelectItem value="signed">已签署</SelectItem>
              <SelectItem value="terminated">已终止</SelectItem>
              <SelectItem value="expired">已到期</SelectItem>
            </SelectContent>
          </Select>
        </FilterItem>
      </SearchForm>

      <DataTable
        columns={columns}
        data={contractsQuery.data?.items ?? []}
        getRowId={(row) => String(row.id)}
        loading={contractsQuery.isLoading}
        error={contractsQuery.isError ? contractsQuery.error.message : null}
        onRetry={() => void contractsQuery.refetch()}
        sorting={sorting}
        onSortingChange={(next) => {
          setSorting(next)
          setPage(1)
        }}
        manualSorting
        page={page}
        pageSize={pageSize}
        total={contractsQuery.data?.meta.total ?? 0}
        onPageChange={setPage}
        onPageSizeChange={(size) => {
          setPageSize(size)
          setPage(1)
        }}
        onRowClick={(row) => {
          setDetailContractId(row.id)
          setDetailOpen(true)
        }}
        emptyTitle="暂无合同"
        emptyDescription="点击右上角「新增合同」为客户创建服务合同"
      />

      <ContractFormSheet
        open={formOpen}
        onOpenChange={setFormOpen}
        contract={editingContract}
      />

      <ContractDetailSheet
        open={detailOpen}
        onOpenChange={setDetailOpen}
        contractId={detailContractId}
        onEdit={(contract) => {
          setEditingContract(contract)
          setDetailOpen(false)
          setFormOpen(true)
        }}
        onGenerateOrder={(contract) => {
          setDetailOpen(false)
          setOrderContractId(contract.id)
          setOrderFormOpen(true)
        }}
      />

      <OrderFormSheet
        open={orderFormOpen}
        onOpenChange={(open) => {
          setOrderFormOpen(open)
          if (!open) setOrderContractId(undefined)
        }}
        contractId={orderContractId}
      />
    </div>
  )
}
