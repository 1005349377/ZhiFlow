"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import { useQuery } from "@tanstack/react-query"
import type { SortingState } from "@tanstack/react-table"
import { PlusIcon } from "lucide-react"

import { CaseDetailSheet } from "@/components/cases/case-detail-sheet"
import { CaseFormSheet } from "@/components/cases/case-form-sheet"
import { DataTable, type DataTableColumn } from "@/components/shared/data-table"
import { DatePicker } from "@/components/shared/date-picker"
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
  CASE_STATUS_OPTIONS,
  SERVICE_CATEGORY_OPTIONS,
  formatDate,
  formatDateTime,
} from "@/lib/constants"
import { fetchIpCases } from "@/services/ip-cases"
import { fetchOptions } from "@/services/options"
import type { IpCase } from "@/types/api"

const SORTABLE_FIELDS = ["created_at", "filing_date", "next_deadline_at"]

export default function CasesPage() {
  const { can } = useAuth()

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [typeFilter, setTypeFilter] = useTabState("typeFilter", "all")
  const [statusFilter, setStatusFilter] = useTabState("statusFilter", "all")
  const [handlerFilter, setHandlerFilter] = useTabState("handlerFilter", "all")
  const [deadlineFrom, setDeadlineFrom] = useTabState<string | null>("deadlineFrom", null)
  const [deadlineTo, setDeadlineTo] = useTabState<string | null>("deadlineTo", null)
  const [page, setPage] = useTabState("page", 1)
  const [pageSize, setPageSize] = useTabState("pageSize", 20)
  const [sorting, setSorting] = useTabState<SortingState>("sorting", [])

  const [formOpen, setFormOpen] = React.useState(false)
  const [editingCase, setEditingCase] = React.useState<IpCase | null>(null)
  const [detailOpen, setDetailOpen] = React.useState(false)
  const [detailCaseId, setDetailCaseId] = React.useState<number | null>(null)

  const sortBy =
    sorting[0] && SORTABLE_FIELDS.includes(sorting[0].id) ? sorting[0].id : "created_at"
  const sortDir = sorting[0] ? (sorting[0].desc ? "desc" : "asc") : "desc"

  const optionsQuery = useQuery({
    queryKey: ["options"],
    queryFn: fetchOptions,
  })
  const users = optionsQuery.data?.users ?? []

  const casesQuery = useQuery({
    queryKey: [
      "ip-cases",
      {
        keyword,
        typeFilter,
        statusFilter,
        handlerFilter,
        deadlineFrom,
        deadlineTo,
        page,
        pageSize,
        sortBy,
        sortDir,
      },
    ],
    queryFn: () =>
      fetchIpCases({
        keyword,
        case_type: typeFilter === "all" ? undefined : typeFilter,
        status: statusFilter === "all" ? undefined : statusFilter,
        handler_user_id: handlerFilter === "all" ? undefined : handlerFilter,
        deadline_from: deadlineFrom ?? undefined,
        deadline_to: deadlineTo ?? undefined,
        sort_by: sortBy,
        sort_dir: sortDir,
        page,
        per_page: pageSize,
      }),
    placeholderData: (previous) => previous,
  })

  const columns = React.useMemo<DataTableColumn<IpCase>[]>(
    () => [
      {
        id: "case_no",
        header: "案件编号 / 名称",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex flex-col">
            <span className="font-medium">{row.original.case_no}</span>
            <span className="text-xs text-muted-foreground">{row.original.case_name}</span>
          </div>
        ),
      },
      {
        id: "case_type",
        header: "类型",
        enableSorting: false,
        cell: ({ row }) => <StatusBadge label={row.original.case_type_label} tone="info" />,
      },
      {
        id: "customer",
        header: "客户",
        enableSorting: false,
        cell: ({ row }) => row.original.customer?.name ?? "-",
      },
      {
        id: "applicant",
        header: "申请主体 / 申请号",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex flex-col">
            <span>{row.original.applicant_name || "-"}</span>
            {row.original.application_no && (
              <span className="text-xs text-muted-foreground">
                {row.original.application_no}
              </span>
            )}
          </div>
        ),
      },
      {
        id: "status",
        header: "状态",
        enableSorting: false,
        cell: ({ row }) => (
          <StatusBadge status={row.original.status} options={CASE_STATUS_OPTIONS} />
        ),
      },
      {
        id: "handler",
        header: "经办人",
        enableSorting: false,
        cell: ({ row }) => row.original.handler?.name ?? "-",
      },
      {
        accessorKey: "next_deadline_at",
        header: "下一期限",
        cell: ({ row }) => formatDate(row.original.next_deadline_at),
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
                setDetailCaseId(row.original.id)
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
        <h1 className="font-heading text-lg font-semibold">案件列表</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          管理商标、专利、版权等案件，跟踪案件主体、进度事件、期限与私有附件
        </p>
      </div>

      <SearchForm
        placeholder="搜索案件编号 / 名称 / 申请主体 / 申请号 / 客户"
        loading={casesQuery.isFetching}
        onSearch={(value) => {
          setKeyword(value)
          setPage(1)
        }}
        onReset={() => {
          setKeyword("")
          setTypeFilter("all")
          setStatusFilter("all")
          setHandlerFilter("all")
          setDeadlineFrom(null)
          setDeadlineTo(null)
          setPage(1)
        }}
        actions={
          <>
            <ImportExportActions
              module="ip-cases"
              query={{
                keyword,
                case_type: typeFilter === "all" ? undefined : typeFilter,
                status: statusFilter === "all" ? undefined : statusFilter,
                handler_user_id: handlerFilter === "all" ? undefined : handlerFilter,
                deadline_from: deadlineFrom ?? undefined,
                deadline_to: deadlineTo ?? undefined,
                sort_by: sortBy,
                sort_dir: sortDir,
              }}
              canExport={can("ip-cases.export")}
              label="案件"
            />
            {can("ip-cases.create") && (
              <Button
                type="button"
                onClick={() => {
                  setEditingCase(null)
                  setFormOpen(true)
                }}
              >
                <PlusIcon data-icon="inline-start" />
                新增案件
              </Button>
            )}
          </>
        }
      >
        <FilterItem label="案件类型" htmlFor="filter-case-type">
          <Select
            value={typeFilter}
            onValueChange={(value) => {
              setTypeFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-case-type" className="w-[120px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部类型</SelectItem>
              {SERVICE_CATEGORY_OPTIONS.map((option) => (
                <SelectItem key={option.value} value={option.value}>
                  {option.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </FilterItem>

        <FilterItem label="状态" htmlFor="filter-case-status">
          <Select
            value={statusFilter}
            onValueChange={(value) => {
              setStatusFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-case-status" className="w-[120px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部状态</SelectItem>
              <SelectItem value="draft">草稿</SelectItem>
              <SelectItem value="preparing">准备中</SelectItem>
              <SelectItem value="submitted">已提交</SelectItem>
              <SelectItem value="in_review">审查中</SelectItem>
              <SelectItem value="completed">已完成</SelectItem>
              <SelectItem value="rejected">已驳回</SelectItem>
              <SelectItem value="withdrawn">已撤回</SelectItem>
            </SelectContent>
          </Select>
        </FilterItem>

        <FilterItem label="经办人" htmlFor="filter-case-handler">
          <Select
            value={handlerFilter}
            onValueChange={(value) => {
              setHandlerFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-case-handler" className="w-[130px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部经办人</SelectItem>
              {users.map((user) => (
                <SelectItem key={user.id} value={String(user.id)}>
                  {user.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </FilterItem>

        <FilterItem label="期限从" htmlFor="filter-case-deadline-from">
          <DatePicker
            id="filter-case-deadline-from"
            className="w-[140px]"
            value={deadlineFrom}
            onChange={(value) => {
              setDeadlineFrom(value ?? null)
              setPage(1)
            }}
            placeholder="开始日期"
          />
        </FilterItem>

        <FilterItem label="期限至" htmlFor="filter-case-deadline-to">
          <DatePicker
            id="filter-case-deadline-to"
            className="w-[140px]"
            value={deadlineTo}
            onChange={(value) => {
              setDeadlineTo(value ?? null)
              setPage(1)
            }}
            placeholder="结束日期"
          />
        </FilterItem>
      </SearchForm>

      <DataTable
        columns={columns}
        data={casesQuery.data?.items ?? []}
        getRowId={(row) => String(row.id)}
        loading={casesQuery.isLoading}
        error={casesQuery.isError ? casesQuery.error.message : null}
        onRetry={() => void casesQuery.refetch()}
        sorting={sorting}
        onSortingChange={(next) => {
          setSorting(next)
          setPage(1)
        }}
        manualSorting
        page={page}
        pageSize={pageSize}
        total={casesQuery.data?.meta.total ?? 0}
        onPageChange={setPage}
        onPageSizeChange={(size) => {
          setPageSize(size)
          setPage(1)
        }}
        onRowClick={(row) => {
          setDetailCaseId(row.id)
          setDetailOpen(true)
        }}
        emptyTitle="暂无案件"
        emptyDescription="点击右上角「新增案件」登记商标、专利、版权案件，或由订单生成案件"
      />

      <CaseFormSheet open={formOpen} onOpenChange={setFormOpen} ipCase={editingCase} />

      <CaseDetailSheet
        open={detailOpen}
        onOpenChange={setDetailOpen}
        caseId={detailCaseId}
        onEdit={(ipCase) => {
          setEditingCase(ipCase)
          setDetailOpen(false)
          setFormOpen(true)
        }}
      />
    </div>
  )
}
