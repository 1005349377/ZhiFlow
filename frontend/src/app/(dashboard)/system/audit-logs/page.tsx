"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import { useQuery } from "@tanstack/react-query"

import { DataTable, type DataTableColumn } from "@/components/shared/data-table"
import { DatePicker } from "@/components/shared/date-picker"
import { FilterItem } from "@/components/shared/filter-bar"
import { SearchForm } from "@/components/shared/search-form"
import { Button } from "@/components/ui/button"
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import {
  AUDIT_ACTION_LABELS,
  AUDIT_ACTION_OPTIONS,
  formatDateTime,
  subjectTypeLabel,
} from "@/lib/constants"
import { fetchAuditLogs } from "@/services/audit-logs"
import type { AuditLog } from "@/types/api"

export default function AuditLogsPage() {
  const [keyword, setKeyword] = useTabState("keyword", "")
  const [action, setAction] = useTabState("action", "all")
  const [dateFrom, setDateFrom] = useTabState<string | undefined>("dateFrom", undefined)
  const [dateTo, setDateTo] = useTabState<string | undefined>("dateTo", undefined)
  const [page, setPage] = useTabState("page", 1)
  const [pageSize, setPageSize] = useTabState("pageSize", 20)
  const [detail, setDetail] = React.useState<AuditLog | null>(null)

  const logsQuery = useQuery({
    queryKey: ["audit-logs", { keyword, action, dateFrom, dateTo, page, pageSize }],
    queryFn: () =>
      fetchAuditLogs({
        keyword,
        action: action === "all" ? undefined : action,
        date_from: dateFrom,
        date_to: dateTo,
        page,
        per_page: pageSize,
      }),
    placeholderData: (previous) => previous,
  })

  const columns = React.useMemo<DataTableColumn<AuditLog>[]>(
    () => [
      {
        accessorKey: "created_at",
        header: "操作时间",
        cell: ({ row }) => formatDateTime(row.original.created_at),
      },
      {
        id: "user",
        header: "操作人",
        cell: ({ row }) => row.original.user?.name ?? "系统",
      },
      {
        accessorKey: "action",
        header: "动作",
        cell: ({ row }) => AUDIT_ACTION_LABELS[row.original.action] ?? row.original.action,
      },
      {
        id: "subject",
        header: "操作对象",
        cell: ({ row }) =>
          row.original.subject_type
            ? `${subjectTypeLabel(row.original.subject_type)} #${row.original.subject_id ?? "-"}`
            : "-",
      },
      {
        accessorKey: "ip_address",
        header: "IP 地址",
        cell: ({ row }) => row.original.ip_address ?? "-",
      },
      {
        id: "actions",
        header: "操作",
        cell: ({ row }) => (
          <Button
            type="button"
            variant="ghost"
            size="sm"
            disabled={!row.original.before && !row.original.after}
            onClick={() => setDetail(row.original)}
          >
            详情
          </Button>
        ),
      },
    ],
    []
  )

  const handleReset = () => {
    setKeyword("")
    setAction("all")
    setDateFrom(undefined)
    setDateTo(undefined)
    setPage(1)
  }

  return (
    <div className="flex flex-col gap-4">
      <div>
        <h1 className="font-heading text-lg font-semibold">操作日志</h1>
        <p className="mt-1 text-sm text-muted-foreground">关键业务操作留痕，用于审计与追溯</p>
      </div>

      <SearchForm
        placeholder="搜索动作标识 / 操作人姓名"
        loading={logsQuery.isFetching}
        onSearch={(value) => {
          setKeyword(value)
          setPage(1)
        }}
        onReset={handleReset}
      >
        <FilterItem label="动作" htmlFor="filter-action">
          <Select
            value={action}
            onValueChange={(value) => {
              setAction(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-action" className="w-[160px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部动作</SelectItem>
              {AUDIT_ACTION_OPTIONS.map((option) => (
                <SelectItem key={option.value} value={option.value}>
                  {option.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </FilterItem>

        <FilterItem label="开始日期" htmlFor="filter-date-from">
          <DatePicker
            id="filter-date-from"
            value={dateFrom}
            onChange={(value) => {
              setDateFrom(value)
              setPage(1)
            }}
            className="w-[170px]"
          />
        </FilterItem>

        <FilterItem label="结束日期" htmlFor="filter-date-to">
          <DatePicker
            id="filter-date-to"
            value={dateTo}
            onChange={(value) => {
              setDateTo(value)
              setPage(1)
            }}
            className="w-[170px]"
          />
        </FilterItem>
      </SearchForm>

      <DataTable
        columns={columns}
        data={logsQuery.data?.items ?? []}
        getRowId={(row) => String(row.id)}
        loading={logsQuery.isLoading}
        error={logsQuery.isError ? logsQuery.error.message : null}
        onRetry={() => void logsQuery.refetch()}
        page={page}
        pageSize={pageSize}
        total={logsQuery.data?.meta.total ?? 0}
        onPageChange={setPage}
        onPageSizeChange={(size) => {
          setPageSize(size)
          setPage(1)
        }}
        emptyTitle="暂无操作日志"
      />

      <Dialog
        open={Boolean(detail)}
        onOpenChange={(open) => {
          if (!open) setDetail(null)
        }}
      >
        <DialogContent className="max-h-[80vh] overflow-y-auto sm:max-w-xl">
          <DialogHeader>
            <DialogTitle>
              {detail ? (AUDIT_ACTION_LABELS[detail.action] ?? detail.action) : ""}
            </DialogTitle>
            <DialogDescription>
              {detail ? `${detail.user?.name ?? "系统"} · ${formatDateTime(detail.created_at)}` : ""}
            </DialogDescription>
          </DialogHeader>
          <div className="flex flex-col gap-4 text-sm">
            <div>
              <p className="mb-1 font-medium">变更前</p>
              <pre className="overflow-x-auto rounded-lg bg-muted p-3 text-xs">
                {JSON.stringify(detail?.before ?? null, null, 2)}
              </pre>
            </div>
            <div>
              <p className="mb-1 font-medium">变更后</p>
              <pre className="overflow-x-auto rounded-lg bg-muted p-3 text-xs">
                {JSON.stringify(detail?.after ?? null, null, 2)}
              </pre>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  )
}
