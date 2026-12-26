"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import Link from "next/link"
import { useQuery } from "@tanstack/react-query"
import type { SortingState } from "@tanstack/react-table"
import { PlusIcon } from "lucide-react"

import { QuoteDetailSheet } from "@/components/quotes/quote-detail-sheet"
import { QuoteFormSheet } from "@/components/quotes/quote-form-sheet"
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
import { QUOTE_STATUS_OPTIONS, formatDate, formatDateTime, formatMoney } from "@/lib/constants"
import { fetchQuotes } from "@/services/quotes"
import type { Quote } from "@/types/api"

const SORTABLE_FIELDS = ["created_at", "quote_date", "total_amount"]

export default function QuotesPage() {
  const { can } = useAuth()

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [statusFilter, setStatusFilter] = useTabState("statusFilter", "all")
  const [page, setPage] = useTabState("page", 1)
  const [pageSize, setPageSize] = useTabState("pageSize", 20)
  const [sorting, setSorting] = useTabState<SortingState>("sorting", [])

  const [formOpen, setFormOpen] = React.useState(false)
  const [editingQuote, setEditingQuote] = React.useState<Quote | null>(null)
  const [detailOpen, setDetailOpen] = React.useState(false)
  const [detailQuoteId, setDetailQuoteId] = React.useState<number | null>(null)

  const sortBy =
    sorting[0] && SORTABLE_FIELDS.includes(sorting[0].id) ? sorting[0].id : "created_at"
  const sortDir = sorting[0] ? (sorting[0].desc ? "desc" : "asc") : "desc"

  const quotesQuery = useQuery({
    queryKey: ["quotes", { keyword, statusFilter, page, pageSize, sortBy, sortDir }],
    queryFn: () =>
      fetchQuotes({
        keyword,
        status: statusFilter === "all" ? undefined : statusFilter,
        sort_by: sortBy,
        sort_dir: sortDir,
        page,
        per_page: pageSize,
      }),
    placeholderData: (previous) => previous,
  })

  const columns = React.useMemo<DataTableColumn<Quote>[]>(
    () => [
      {
        id: "quote_no",
        header: "报价单号 / 客户",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex flex-col">
            <span className="font-medium">{row.original.quote_no}</span>
            <span className="text-xs text-muted-foreground">
              {row.original.customer?.name ?? "-"}
            </span>
          </div>
        ),
      },
      {
        id: "opportunity",
        header: "关联商机",
        enableSorting: false,
        cell: ({ row }) =>
          row.original.opportunity ? (
            <Link
              href={`/opportunities/${row.original.opportunity.id}`}
              className="text-primary underline-offset-2 hover:underline"
              onClick={(event) => event.stopPropagation()}
            >
              {row.original.opportunity.name}
            </Link>
          ) : (
            "-"
          ),
      },
      {
        accessorKey: "quote_date",
        header: "报价日期",
        cell: ({ row }) => formatDate(row.original.quote_date),
      },
      {
        id: "valid_until",
        header: "有效期至",
        enableSorting: false,
        cell: ({ row }) => formatDate(row.original.valid_until),
      },
      {
        accessorKey: "total_amount",
        header: "总金额",
        cell: ({ row }) => formatMoney(row.original.total_amount),
      },
      {
        id: "status",
        header: "状态",
        enableSorting: false,
        cell: ({ row }) => (
          <StatusBadge status={row.original.status} options={QUOTE_STATUS_OPTIONS} />
        ),
      },
      {
        id: "creator",
        header: "创建人",
        enableSorting: false,
        cell: ({ row }) => row.original.creator?.name ?? "-",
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
                setDetailQuoteId(row.original.id)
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
        <h1 className="font-heading text-lg font-semibold">报价管理</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          管理客户与商机报价单，金额由后端按明细计算，支持草稿编辑与状态流转
        </p>
      </div>

      <SearchForm
        placeholder="搜索报价单号 / 客户 / 商机"
        loading={quotesQuery.isFetching}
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
              module="quotes"
              query={{
                keyword,
                status: statusFilter === "all" ? undefined : statusFilter,
                sort_by: sortBy,
                sort_dir: sortDir,
              }}
              canExport={can("quotes.export")}
              label="报价"
            />
            {can("quotes.create") && (
              <Button
                type="button"
                onClick={() => {
                  setEditingQuote(null)
                  setFormOpen(true)
                }}
              >
                <PlusIcon data-icon="inline-start" />
                新增报价
              </Button>
            )}
          </>
        }
      >
        <FilterItem label="状态" htmlFor="filter-quote-status">
          <Select
            value={statusFilter}
            onValueChange={(value) => {
              setStatusFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-quote-status" className="w-[130px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部状态</SelectItem>
              <SelectItem value="draft">草稿</SelectItem>
              <SelectItem value="sent">已发送</SelectItem>
              <SelectItem value="accepted">已接受</SelectItem>
              <SelectItem value="rejected">已拒绝</SelectItem>
              <SelectItem value="expired">已过期</SelectItem>
            </SelectContent>
          </Select>
        </FilterItem>
      </SearchForm>

      <DataTable
        columns={columns}
        data={quotesQuery.data?.items ?? []}
        getRowId={(row) => String(row.id)}
        loading={quotesQuery.isLoading}
        error={quotesQuery.isError ? quotesQuery.error.message : null}
        onRetry={() => void quotesQuery.refetch()}
        sorting={sorting}
        onSortingChange={(next) => {
          setSorting(next)
          setPage(1)
        }}
        manualSorting
        page={page}
        pageSize={pageSize}
        total={quotesQuery.data?.meta.total ?? 0}
        onPageChange={setPage}
        onPageSizeChange={(size) => {
          setPageSize(size)
          setPage(1)
        }}
        onRowClick={(row) => {
          setDetailQuoteId(row.id)
          setDetailOpen(true)
        }}
        emptyTitle="暂无报价单"
        emptyDescription="点击右上角「新增报价」为客户或商机制作报价单"
      />

      <QuoteFormSheet
        open={formOpen}
        onOpenChange={setFormOpen}
        quote={editingQuote}
      />

      <QuoteDetailSheet
        open={detailOpen}
        onOpenChange={setDetailOpen}
        quoteId={detailQuoteId}
        onEdit={(quote) => {
          setEditingQuote(quote)
          setDetailOpen(false)
          setFormOpen(true)
        }}
      />
    </div>
  )
}
