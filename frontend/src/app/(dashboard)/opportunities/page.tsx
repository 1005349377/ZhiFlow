"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import { useRouter } from "next/navigation"
import { useQuery } from "@tanstack/react-query"
import type { SortingState } from "@tanstack/react-table"
import { PlusIcon } from "lucide-react"

import { OpportunityFormSheet } from "@/components/opportunities/opportunity-form-sheet"
import { OpportunityStageDialog } from "@/components/opportunities/opportunity-stage-dialog"
import { DataTable, type DataTableColumn } from "@/components/shared/data-table"
import { FilterItem } from "@/components/shared/filter-bar"
import { ImportExportActions } from "@/components/shared/import-export-actions"
import { SearchForm } from "@/components/shared/search-form"
import { StatusBadge } from "@/components/shared/status-badge"
import { Button } from "@/components/ui/button"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import { useAuth } from "@/hooks/use-auth"
import {
  OPPORTUNITY_STATUS_OPTIONS,
  SERVICE_TYPE_OPTIONS,
  formatDate,
  formatDateTime,
  formatMoney,
} from "@/lib/constants"
import { fetchOpportunities } from "@/services/opportunities"
import { fetchOpportunityStages } from "@/services/opportunity-stages"
import { fetchOptions } from "@/services/options"
import type { Opportunity } from "@/types/api"

const SORTABLE_FIELDS = ["created_at", "amount", "expected_close_date", "probability"]

export default function OpportunitiesPage() {
  const router = useRouter()
  const { can } = useAuth()

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [stageFilter, setStageFilter] = useTabState("stageFilter", "all")
  const [statusFilter, setStatusFilter] = useTabState("statusFilter", "all")
  const [ownerFilter, setOwnerFilter] = useTabState("ownerFilter", "all")
  const [page, setPage] = useTabState("page", 1)
  const [pageSize, setPageSize] = useTabState("pageSize", 20)
  const [sorting, setSorting] = useTabState<SortingState>("sorting", [])

  const [formOpen, setFormOpen] = React.useState(false)
  const [editingOpportunity, setEditingOpportunity] = React.useState<Opportunity | null>(null)
  const [stageTarget, setStageTarget] = React.useState<Opportunity | null>(null)

  const sortBy =
    sorting[0] && SORTABLE_FIELDS.includes(sorting[0].id) ? sorting[0].id : "created_at"
  const sortDir = sorting[0] ? (sorting[0].desc ? "desc" : "asc") : "desc"

  const optionsQuery = useQuery({
    queryKey: ["options"],
    queryFn: fetchOptions,
  })

  const stagesQuery = useQuery({
    queryKey: ["opportunity-stages"],
    queryFn: () => fetchOpportunityStages(),
  })

  const opportunitiesQuery = useQuery({
    queryKey: [
      "opportunities",
      { keyword, stageFilter, statusFilter, ownerFilter, page, pageSize, sortBy, sortDir },
    ],
    queryFn: () =>
      fetchOpportunities({
        keyword,
        stage: stageFilter === "all" ? undefined : stageFilter,
        status: statusFilter === "all" ? undefined : statusFilter,
        owner_user_id: ownerFilter === "all" ? undefined : ownerFilter,
        sort_by: sortBy,
        sort_dir: sortDir,
        page,
        per_page: pageSize,
      }),
    placeholderData: (previous) => previous,
  })

  const stages = React.useMemo(() => stagesQuery.data ?? [], [stagesQuery.data])
  const users = optionsQuery.data?.users ?? []
  const serviceTypes = optionsQuery.data?.dictionaries.service_type?.length
    ? optionsQuery.data.dictionaries.service_type
    : SERVICE_TYPE_OPTIONS

  const serviceTypeLabel = (value: string) =>
    serviceTypes.find((item) => item.value === value)?.label ?? value

  const columns = React.useMemo<DataTableColumn<Opportunity>[]>(
    () => [
      {
        id: "name",
        header: "商机名称 / 客户",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex flex-col">
            <span className="font-medium">{row.original.name}</span>
            <span className="text-xs text-muted-foreground">
              {row.original.opportunity_no} · {row.original.customer?.name ?? "-"}
            </span>
          </div>
        ),
      },
      {
        id: "service_type",
        header: "服务类型",
        enableSorting: false,
        cell: ({ row }) => serviceTypeLabel(row.original.service_type),
      },
      {
        id: "stage",
        header: "阶段",
        enableSorting: false,
        cell: ({ row }) => (
          <StatusBadge
            label={row.original.stage_name ?? row.original.stage}
            tone={
              row.original.stage_config?.is_won
                ? "success"
                : row.original.stage_config?.is_lost
                  ? "danger"
                  : "primary"
            }
          />
        ),
      },
      {
        id: "status",
        header: "状态",
        enableSorting: false,
        cell: ({ row }) => (
          <StatusBadge status={row.original.status} options={OPPORTUNITY_STATUS_OPTIONS} />
        ),
      },
      {
        accessorKey: "amount",
        header: "预计金额",
        cell: ({ row }) => formatMoney(row.original.amount),
      },
      {
        accessorKey: "probability",
        header: "概率",
        cell: ({ row }) => `${row.original.probability}%`,
      },
      {
        id: "owner",
        header: "负责人",
        enableSorting: false,
        cell: ({ row }) => row.original.owner?.name ?? "-",
      },
      {
        accessorKey: "expected_close_date",
        header: "预计成交",
        cell: ({ row }) => formatDate(row.original.expected_close_date),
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
        cell: ({ row }) => {
          const opportunity = row.original
          const canEdit = can("opportunities.update")
          const canStage = can("opportunities.stage")

          return (
            <div className="flex items-center gap-1" onClick={(event) => event.stopPropagation()}>
              <Button
                type="button"
                variant="ghost"
                size="sm"
                onClick={() => router.push(`/opportunities/${opportunity.id}`)}
              >
                查看
              </Button>
              {(canEdit || canStage) && (
                <DropdownMenu>
                  <DropdownMenuTrigger asChild>
                    <Button type="button" variant="ghost" size="sm">
                      操作
                    </Button>
                  </DropdownMenuTrigger>
                  <DropdownMenuContent align="end">
                    {canEdit && (
                      <DropdownMenuItem
                        onSelect={() => {
                          setEditingOpportunity(opportunity)
                          setFormOpen(true)
                        }}
                      >
                        编辑
                      </DropdownMenuItem>
                    )}
                    {canStage && (
                      <DropdownMenuItem onSelect={() => setStageTarget(opportunity)}>
                        变更阶段
                      </DropdownMenuItem>
                    )}
                  </DropdownMenuContent>
                </DropdownMenu>
              )}
            </div>
          )
        },
      },
    ],
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [can, serviceTypes, router]
  )

  return (
    <div className="flex flex-col gap-4">
      <div>
        <h1 className="font-heading text-lg font-semibold">商机管理</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          跟进销售商机、推进阶段变更并联动报价与跟进提醒
        </p>
      </div>

      <SearchForm
        placeholder="搜索商机名称 / 编号 / 客户"
        loading={opportunitiesQuery.isFetching}
        onSearch={(value) => {
          setKeyword(value)
          setPage(1)
        }}
        onReset={() => {
          setKeyword("")
          setStageFilter("all")
          setStatusFilter("all")
          setOwnerFilter("all")
          setPage(1)
        }}
        actions={
          <>
            <ImportExportActions
              module="opportunities"
              query={{
                keyword,
                stage: stageFilter === "all" ? undefined : stageFilter,
                status: statusFilter === "all" ? undefined : statusFilter,
                owner_user_id: ownerFilter === "all" ? undefined : ownerFilter,
                sort_by: sortBy,
                sort_dir: sortDir,
              }}
              canExport={can("opportunities.export")}
              canImport={can("opportunities.import")}
              label="商机"
            />
            {can("opportunities.create") && (
              <Button
                type="button"
                onClick={() => {
                  setEditingOpportunity(null)
                  setFormOpen(true)
                }}
              >
                <PlusIcon data-icon="inline-start" />
                新增商机
              </Button>
            )}
          </>
        }
      >
        <FilterItem label="阶段" htmlFor="filter-opportunity-stage">
          <Select
            value={stageFilter}
            onValueChange={(value) => {
              setStageFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-opportunity-stage" className="w-[130px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部阶段</SelectItem>
              {stages.map((stage) => (
                <SelectItem key={stage.id} value={stage.code}>
                  {stage.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </FilterItem>

        <FilterItem label="状态" htmlFor="filter-opportunity-status">
          <Select
            value={statusFilter}
            onValueChange={(value) => {
              setStatusFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-opportunity-status" className="w-[120px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部状态</SelectItem>
              <SelectItem value="open">进行中</SelectItem>
              <SelectItem value="won">赢单</SelectItem>
              <SelectItem value="lost">输单</SelectItem>
            </SelectContent>
          </Select>
        </FilterItem>

        <FilterItem label="负责人" htmlFor="filter-opportunity-owner">
          <Select
            value={ownerFilter}
            onValueChange={(value) => {
              setOwnerFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-opportunity-owner" className="w-[130px]">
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
      </SearchForm>

      <DataTable
        columns={columns}
        data={opportunitiesQuery.data?.items ?? []}
        getRowId={(row) => String(row.id)}
        loading={opportunitiesQuery.isLoading}
        error={opportunitiesQuery.isError ? opportunitiesQuery.error.message : null}
        onRetry={() => void opportunitiesQuery.refetch()}
        sorting={sorting}
        onSortingChange={(next) => {
          setSorting(next)
          setPage(1)
        }}
        manualSorting
        page={page}
        pageSize={pageSize}
        total={opportunitiesQuery.data?.meta.total ?? 0}
        onPageChange={setPage}
        onPageSizeChange={(size) => {
          setPageSize(size)
          setPage(1)
        }}
        onRowClick={(row) => router.push(`/opportunities/${row.id}`)}
        emptyTitle="暂无商机"
        emptyDescription="点击右上角「新增商机」录入第一条销售商机"
      />

      <OpportunityFormSheet
        open={formOpen}
        onOpenChange={setFormOpen}
        opportunity={editingOpportunity}
      />

      {stageTarget && (
        <OpportunityStageDialog
          open={Boolean(stageTarget)}
          onOpenChange={(open) => {
            if (!open) setStageTarget(null)
          }}
          opportunity={stageTarget}
          stages={stages}
        />
      )}
    </div>
  )
}
