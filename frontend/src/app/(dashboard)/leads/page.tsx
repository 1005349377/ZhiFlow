"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import { useRouter } from "next/navigation"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import type { SortingState } from "@tanstack/react-table"
import { PlusIcon } from "lucide-react"
import { toast } from "sonner"

import {
  LeadAssignDialog,
  type LeadAssignAction,
} from "@/components/leads/lead-assign-dialog"
import { LeadDetailSheet } from "@/components/leads/lead-detail-sheet"
import { LeadFormSheet } from "@/components/leads/lead-form-sheet"
import { ConfirmDialog } from "@/components/shared/confirm-dialog"
import { DataTable, type DataTableColumn } from "@/components/shared/data-table"
import { DatePicker } from "@/components/shared/date-picker"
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
import { ApiError } from "@/lib/api"
import { LEAD_STATUS_OPTIONS, formatDateTime } from "@/lib/constants"
import { convertLead, fetchLeads, updateLeadStatus } from "@/services/leads"
import { fetchOptions } from "@/services/options"
import type { Lead } from "@/types/api"

export default function LeadsPage() {
  const router = useRouter()
  const { can } = useAuth()
  const queryClient = useQueryClient()

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [statusFilter, setStatusFilter] = useTabState("statusFilter", "all")
  const [sourceFilter, setSourceFilter] = useTabState("sourceFilter", "all")
  const [ownerFilter, setOwnerFilter] = useTabState("ownerFilter", "all")
  const [createdFrom, setCreatedFrom] = useTabState("createdFrom", "")
  const [createdTo, setCreatedTo] = useTabState("createdTo", "")
  const [page, setPage] = useTabState("page", 1)
  const [pageSize, setPageSize] = useTabState("pageSize", 20)
  const [sorting, setSorting] = useTabState<SortingState>("sorting", [])

  const [formOpen, setFormOpen] = React.useState(false)
  const [editingLead, setEditingLead] = React.useState<Lead | null>(null)
  const [detailOpen, setDetailOpen] = React.useState(false)
  const [detailLeadId, setDetailLeadId] = React.useState<number | null>(null)
  const [assignState, setAssignState] = React.useState<{
    lead: Lead | null
    action: LeadAssignAction
  }>({ lead: null, action: "assign" })
  const [convertTarget, setConvertTarget] = React.useState<Lead | null>(null)
  const [invalidTarget, setInvalidTarget] = React.useState<Lead | null>(null)

  const sortBy = sorting[0]?.id === "company_name" ? "company_name" : "created_at"
  const sortDir = sorting[0] ? (sorting[0].desc ? "desc" : "asc") : "desc"

  const optionsQuery = useQuery({
    queryKey: ["options"],
    queryFn: fetchOptions,
  })

  const leadsQuery = useQuery({
    queryKey: [
      "leads",
      {
        keyword,
        statusFilter,
        sourceFilter,
        ownerFilter,
        createdFrom,
        createdTo,
        page,
        pageSize,
        sortBy,
        sortDir,
      },
    ],
    queryFn: () =>
      fetchLeads({
        keyword,
        status: statusFilter === "all" ? undefined : statusFilter,
        source: sourceFilter === "all" ? undefined : sourceFilter,
        owner_user_id: ownerFilter === "all" ? undefined : ownerFilter,
        created_from: createdFrom || undefined,
        created_to: createdTo || undefined,
        sort_by: sortBy,
        sort_dir: sortDir,
        page,
        per_page: pageSize,
      }),
    placeholderData: (previous) => previous,
  })

  const statusMutation = useMutation({
    mutationFn: ({ id, status }: { id: number; status: "following" | "invalid" }) =>
      updateLeadStatus(id, status),
    onSuccess: (_, variables) => {
      toast.success(variables.status === "invalid" ? "线索已标记为无效" : "线索已标记为跟进中")
      void queryClient.invalidateQueries({ queryKey: ["leads"] })
      void queryClient.invalidateQueries({ queryKey: ["lead", variables.id] })
      setInvalidTarget(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "操作失败，请稍后重试")
    },
  })

  const convertMutation = useMutation({
    mutationFn: (lead: Lead) => convertLead(lead.id),
    onSuccess: (response) => {
      const already = Boolean(response.meta?.already_converted)
      toast.success(already ? "线索已转化，已打开已有客户" : "线索已成功转化为客户")
      void queryClient.invalidateQueries({ queryKey: ["leads"] })
      void queryClient.invalidateQueries({ queryKey: ["customers"] })
      if (convertTarget) {
        void queryClient.invalidateQueries({ queryKey: ["lead", convertTarget.id] })
      }
      setConvertTarget(null)
      router.push(`/customers/${response.data.id}`)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "转化失败，请稍后重试")
    },
  })

  const options = optionsQuery.data
  const sourceOptions = options?.dictionaries.customer_source ?? []
  const users = options?.users ?? []
  const sourceLabel = (value: string | null) =>
    sourceOptions.find((item) => item.value === value)?.label ?? value ?? "-"

  const openEdit = (lead: Lead) => {
    setEditingLead(lead)
    setFormOpen(true)
  }

  const openAssign = (lead: Lead, action: LeadAssignAction) => {
    setAssignState({ lead, action })
  }

  const handleStatus = (lead: Lead, status: "following" | "invalid") => {
    if (status === "following") {
      statusMutation.mutate({ id: lead.id, status })
    } else {
      setInvalidTarget(lead)
    }
  }

  const handleConvert = (lead: Lead) => {
    setConvertTarget(lead)
  }

  const columns = React.useMemo<DataTableColumn<Lead>[]>(
    () => [
      {
        accessorKey: "company_name",
        header: "线索名称 / 联系人",
        cell: ({ row }) => (
          <div className="flex flex-col">
            <span className="font-medium">{row.original.company_name ?? "-"}</span>
            <span className="text-xs text-muted-foreground">
              {row.original.lead_no} · {row.original.contact_name ?? "-"} · {row.original.phone ?? "-"}
            </span>
          </div>
        ),
      },
      {
        id: "source",
        header: "来源",
        enableSorting: false,
        cell: ({ row }) => sourceLabel(row.original.source),
      },
      {
        id: "status",
        header: "状态",
        enableSorting: false,
        cell: ({ row }) => (
          <StatusBadge status={row.original.status} options={LEAD_STATUS_OPTIONS} />
        ),
      },
      {
        id: "owner",
        header: "负责人",
        enableSorting: false,
        cell: ({ row }) => row.original.owner?.name ?? "未分配",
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
          const lead = row.original
          const converted = lead.status === "converted"
          const invalid = lead.status === "invalid"
          const canEdit = can("leads.update") && !converted
          const canAssign = can("leads.assign") && !converted
          const canAssignNew = canAssign && !lead.owner_user_id
          const canTransferOrReturn = canAssign && Boolean(lead.owner_user_id)
          const canFollowing = can("leads.status") && lead.status === "assigned"
          const canInvalid = can("leads.status") && !converted && !invalid
          const canConvert =
            can("leads.convert") &&
            (lead.status === "assigned" || lead.status === "following")
          const hasMore =
            canEdit ||
            canAssignNew ||
            canTransferOrReturn ||
            canFollowing ||
            canInvalid ||
            canConvert

          return (
            <div className="flex items-center gap-1" onClick={(event) => event.stopPropagation()}>
              <Button
                type="button"
                variant="ghost"
                size="sm"
                onClick={() => {
                  setDetailLeadId(lead.id)
                  setDetailOpen(true)
                }}
              >
                查看
              </Button>
              {hasMore && (
                <DropdownMenu>
                  <DropdownMenuTrigger asChild>
                    <Button type="button" variant="ghost" size="sm">
                      操作
                    </Button>
                  </DropdownMenuTrigger>
                  <DropdownMenuContent align="end">
                    {canEdit && (
                      <DropdownMenuItem onSelect={() => openEdit(lead)}>编辑</DropdownMenuItem>
                    )}
                    {canAssignNew && (
                      <DropdownMenuItem onSelect={() => openAssign(lead, "assign")}>
                        分配
                      </DropdownMenuItem>
                    )}
                    {canTransferOrReturn && (
                      <>
                        <DropdownMenuItem onSelect={() => openAssign(lead, "transfer")}>
                          转派
                        </DropdownMenuItem>
                        <DropdownMenuItem
                          variant="destructive"
                          onSelect={() => openAssign(lead, "return")}
                        >
                          退回线索池
                        </DropdownMenuItem>
                      </>
                    )}
                    {canFollowing && (
                      <DropdownMenuItem onSelect={() => handleStatus(lead, "following")}>
                        标记跟进中
                      </DropdownMenuItem>
                    )}
                    {canInvalid && (
                      <DropdownMenuItem
                        variant="destructive"
                        onSelect={() => handleStatus(lead, "invalid")}
                      >
                        标记无效
                      </DropdownMenuItem>
                    )}
                    {canConvert && (
                      <DropdownMenuItem onSelect={() => handleConvert(lead)}>
                        转客户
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
    [can, sourceOptions]
  )

  const handleReset = () => {
    setKeyword("")
    setStatusFilter("all")
    setSourceFilter("all")
    setOwnerFilter("all")
    setCreatedFrom("")
    setCreatedTo("")
    setPage(1)
  }

  return (
    <div className="flex flex-col gap-4">
      <div>
        <h1 className="font-heading text-lg font-semibold">线索管理</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          统一收集各渠道线索，支持分配、转派、退回、跟进与转客户
        </p>
      </div>

      <SearchForm
        placeholder="搜索线索名称 / 联系人 / 电话 / 编号"
        loading={leadsQuery.isFetching}
        onSearch={(value) => {
          setKeyword(value)
          setPage(1)
        }}
        onReset={handleReset}
        actions={
          <>
            <ImportExportActions
              module="leads"
              query={{
                keyword,
                status: statusFilter === "all" ? undefined : statusFilter,
                source: sourceFilter === "all" ? undefined : sourceFilter,
                owner_user_id: ownerFilter === "all" ? undefined : ownerFilter,
                created_from: createdFrom || undefined,
                created_to: createdTo || undefined,
                sort_by: sortBy,
                sort_dir: sortDir,
              }}
              canExport={can("leads.export")}
              canImport={can("leads.import")}
              label="线索"
            />
            {can("leads.create") && (
              <Button
                type="button"
                onClick={() => {
                  setEditingLead(null)
                  setFormOpen(true)
                }}
              >
                <PlusIcon data-icon="inline-start" />
                新增线索
              </Button>
            )}
          </>
        }
      >
        <FilterItem label="状态" htmlFor="filter-lead-status">
          <Select
            value={statusFilter}
            onValueChange={(value) => {
              setStatusFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-lead-status" className="w-[120px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">全部状态</SelectItem>
              <SelectItem value="new">待分配</SelectItem>
              <SelectItem value="assigned">已分配</SelectItem>
              <SelectItem value="following">跟进中</SelectItem>
              <SelectItem value="converted">已转化</SelectItem>
              <SelectItem value="invalid">无效</SelectItem>
            </SelectContent>
          </Select>
        </FilterItem>

        <FilterItem label="来源" htmlFor="filter-lead-source">
          <Select
            value={sourceFilter}
            onValueChange={(value) => {
              setSourceFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-lead-source" className="w-[130px]">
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

        <FilterItem label="负责人" htmlFor="filter-lead-owner">
          <Select
            value={ownerFilter}
            onValueChange={(value) => {
              setOwnerFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-lead-owner" className="w-[130px]">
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

        <FilterItem label="创建开始日期" htmlFor="filter-lead-from" className="w-[150px]">
          <DatePicker
            id="filter-lead-from"
            value={createdFrom || null}
            onChange={(value) => {
              setCreatedFrom(value ?? "")
              setPage(1)
            }}
            placeholder="开始日期"
          />
        </FilterItem>

        <FilterItem label="创建结束日期" htmlFor="filter-lead-to" className="w-[150px]">
          <DatePicker
            id="filter-lead-to"
            value={createdTo || null}
            onChange={(value) => {
              setCreatedTo(value ?? "")
              setPage(1)
            }}
            placeholder="结束日期"
          />
        </FilterItem>
      </SearchForm>

      <DataTable
        columns={columns}
        data={leadsQuery.data?.items ?? []}
        getRowId={(row) => String(row.id)}
        loading={leadsQuery.isLoading}
        error={leadsQuery.isError ? leadsQuery.error.message : null}
        onRetry={() => void leadsQuery.refetch()}
        sorting={sorting}
        onSortingChange={(next) => {
          setSorting(next)
          setPage(1)
        }}
        manualSorting
        page={page}
        pageSize={pageSize}
        total={leadsQuery.data?.meta.total ?? 0}
        onPageChange={setPage}
        onPageSizeChange={(size) => {
          setPageSize(size)
          setPage(1)
        }}
        onRowClick={(row) => {
          setDetailLeadId(row.id)
          setDetailOpen(true)
        }}
        emptyTitle="暂无线索"
        emptyDescription="点击右上角「新增线索」录入第一条线索"
      />

      <LeadFormSheet open={formOpen} onOpenChange={setFormOpen} lead={editingLead} />

      <LeadDetailSheet
        open={detailOpen}
        onOpenChange={setDetailOpen}
        leadId={detailLeadId}
        onEdit={openEdit}
        onAssign={openAssign}
        onStatus={handleStatus}
        onConvert={handleConvert}
      />

      {assignState.lead && (
        <LeadAssignDialog
          open={Boolean(assignState.lead)}
          onOpenChange={(open) => {
            if (!open) setAssignState({ lead: null, action: "assign" })
          }}
          lead={assignState.lead}
          action={assignState.action}
          users={users}
        />
      )}

      <ConfirmDialog
        open={Boolean(convertTarget)}
        onOpenChange={(open) => {
          if (!open) setConvertTarget(null)
        }}
        title="确认将线索转化为客户？"
        description={
          convertTarget
            ? `将根据「${convertTarget.company_name ?? convertTarget.lead_no}」自动创建客户与主要联系人，重复提交不会产生重复客户。`
            : undefined
        }
        confirmText="确认转化"
        loading={convertMutation.isPending}
        onConfirm={() => {
          if (convertTarget) convertMutation.mutate(convertTarget)
        }}
      />

      <ConfirmDialog
        open={Boolean(invalidTarget)}
        onOpenChange={(open) => {
          if (!open) setInvalidTarget(null)
        }}
        title="确认将线索标记为无效？"
        description={
          invalidTarget
            ? `标记无效后「${invalidTarget.company_name ?? invalidTarget.lead_no}」将不能转化为客户。`
            : undefined
        }
        variant="destructive"
        confirmText="标记无效"
        loading={statusMutation.isPending}
        onConfirm={() => {
          if (invalidTarget) statusMutation.mutate({ id: invalidTarget.id, status: "invalid" })
        }}
      />
    </div>
  )
}
