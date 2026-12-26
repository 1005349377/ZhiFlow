"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import Link from "next/link"
import { useQuery } from "@tanstack/react-query"
import { PlusIcon } from "lucide-react"

import { FollowUpFormSheet } from "@/components/follow-ups/follow-up-form-sheet"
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
import { FOLLOW_UP_TYPE_OPTIONS, formatDate, formatDateTime } from "@/lib/constants"
import { fetchCustomers } from "@/services/customers"
import { fetchFollowUps } from "@/services/follow-ups"
import { fetchLeads } from "@/services/leads"
import { fetchOpportunities } from "@/services/opportunities"
import type { FollowUp } from "@/types/api"

export default function FollowUpsPage() {
  const { can } = useAuth()

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [typeFilter, setTypeFilter] = useTabState("typeFilter", "all")
  const [page, setPage] = useTabState("page", 1)
  const [pageSize, setPageSize] = useTabState("pageSize", 20)
  const [formOpen, setFormOpen] = React.useState(false)

  const followUpsQuery = useQuery({
    queryKey: ["follow-ups", { keyword, typeFilter, page, pageSize }],
    queryFn: () =>
      fetchFollowUps({
        keyword,
        type: typeFilter === "all" ? undefined : typeFilter,
        page,
        per_page: pageSize,
      }),
    placeholderData: (previous) => previous,
  })

  const customersQuery = useQuery({
    queryKey: ["customers", { forFollowUp: true }],
    queryFn: () => fetchCustomers({ per_page: 100 }),
    enabled: formOpen && can("customers.view"),
  })

  const leadsQuery = useQuery({
    queryKey: ["leads", { forFollowUp: true }],
    queryFn: () => fetchLeads({ per_page: 100 }),
    enabled: formOpen && can("leads.view"),
  })

  const opportunitiesQuery = useQuery({
    queryKey: ["opportunities", { forFollowUp: true }],
    queryFn: () => fetchOpportunities({ per_page: 100 }),
    enabled: formOpen && can("opportunities.view"),
  })

  const columns = React.useMemo<DataTableColumn<FollowUp>[]>(
    () => [
      {
        accessorKey: "created_at",
        header: "跟进时间",
        enableSorting: false,
        cell: ({ row }) => formatDateTime(row.original.created_at),
      },
      {
        id: "type",
        header: "跟进方式",
        enableSorting: false,
        cell: ({ row }) => <StatusBadge label={row.original.type_label} tone="info" />,
      },
      {
        id: "content",
        header: "跟进内容",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="max-w-[320px]">
            <div className="line-clamp-2 whitespace-pre-wrap">{row.original.content}</div>
            {row.original.contact && (
              <div className="text-xs text-muted-foreground">
                联系人：{row.original.contact.name}
              </div>
            )}
          </div>
        ),
      },
      {
        id: "target",
        header: "关联对象",
        enableSorting: false,
        cell: ({ row }) => {
          if (row.original.opportunity) {
            return (
              <div className="flex flex-col">
                <Link
                  href={`/opportunities/${row.original.opportunity.id}`}
                  className="text-primary underline-offset-2 hover:underline"
                >
                  {row.original.opportunity.name}
                </Link>
                <span className="text-xs text-muted-foreground">
                  {row.original.opportunity.opportunity_no}
                  {row.original.customer ? ` · ${row.original.customer.name}` : ""}
                </span>
              </div>
            )
          }
          if (row.original.customer) {
            return (
              <Link
                href={`/customers/${row.original.customer.id}`}
                className="text-primary underline-offset-2 hover:underline"
              >
                {row.original.customer.name}
              </Link>
            )
          }
          if (row.original.lead) {
            return (
              <span>
                {row.original.lead.company_name ?? row.original.lead.lead_no}
                <span className="ml-1 text-xs text-muted-foreground">
                  {row.original.lead.lead_no}
                </span>
              </span>
            )
          }
          return "-"
        },
      },
      {
        id: "user",
        header: "跟进人",
        enableSorting: false,
        cell: ({ row }) => row.original.user?.name ?? "-",
      },
      {
        id: "next_follow_at",
        header: "下次跟进",
        enableSorting: false,
        cell: ({ row }) => formatDate(row.original.next_follow_at),
      },
      {
        id: "result",
        header: "结果",
        enableSorting: false,
        cell: ({ row }) => row.original.result ?? "-",
      },
    ],
    []
  )

  return (
    <div className="flex flex-col gap-4">
      <div>
        <h1 className="font-heading text-lg font-semibold">跟进记录</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          查看权限范围内的客户、线索与商机跟进记录，支持设置下次跟进时间
        </p>
      </div>

      <SearchForm
        placeholder="搜索跟进内容 / 结果"
        loading={followUpsQuery.isFetching}
        onSearch={(value) => {
          setKeyword(value)
          setPage(1)
        }}
        onReset={() => {
          setKeyword("")
          setTypeFilter("all")
          setPage(1)
        }}
        actions={
          <>
            <ImportExportActions
              module="follow-ups"
              query={{
                keyword,
                type: typeFilter === "all" ? undefined : typeFilter,
              }}
              canExport={can("follow-ups.export")}
              canImport={can("follow-ups.import")}
              label="跟进记录"
            />
            {can("follow-ups.create") && (
              <Button type="button" onClick={() => setFormOpen(true)}>
                <PlusIcon data-icon="inline-start" />
                新增跟进
              </Button>
            )}
          </>
        }
      >
        <FilterItem label="跟进方式" htmlFor="filter-follow-up-type">
          <Select
            value={typeFilter}
            onValueChange={(value) => {
              setTypeFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-follow-up-type" className="w-[130px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部方式</SelectItem>
              {FOLLOW_UP_TYPE_OPTIONS.map((option) => (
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
        data={followUpsQuery.data?.items ?? []}
        getRowId={(row) => String(row.id)}
        loading={followUpsQuery.isLoading}
        error={followUpsQuery.isError ? followUpsQuery.error.message : null}
        onRetry={() => void followUpsQuery.refetch()}
        page={page}
        pageSize={pageSize}
        total={followUpsQuery.data?.meta.total ?? 0}
        onPageChange={setPage}
        onPageSizeChange={(size) => {
          setPageSize(size)
          setPage(1)
        }}
        emptyTitle="暂无跟进记录"
        emptyDescription="点击右上角「新增跟进」记录客户、线索或商机的沟通情况"
      />

      <FollowUpFormSheet
        open={formOpen}
        onOpenChange={setFormOpen}
        customers={customersQuery.data?.items ?? []}
        leads={leadsQuery.data?.items ?? []}
        opportunities={opportunitiesQuery.data?.items ?? []}
      />
    </div>
  )
}
