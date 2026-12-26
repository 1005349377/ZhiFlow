"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { Loader2Icon, PlusIcon } from "lucide-react"
import { Controller, useForm } from "react-hook-form"
import { toast } from "sonner"
import { z } from "zod"

import { ConfirmDialog } from "@/components/shared/confirm-dialog"
import { DataTable, type DataTableColumn } from "@/components/shared/data-table"
import { FilterItem } from "@/components/shared/filter-bar"
import { ImportExportActions } from "@/components/shared/import-export-actions"
import { SearchForm } from "@/components/shared/search-form"
import { StatusBadge } from "@/components/shared/status-badge"
import { Button } from "@/components/ui/button"
import { Field, FieldError, FieldLabel } from "@/components/ui/field"
import { Input } from "@/components/ui/input"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from "@/components/ui/sheet"
import { useAuth } from "@/hooks/use-auth"
import { ApiError } from "@/lib/api"
import { STATUS_OPTIONS, formatDateTime } from "@/lib/constants"
import {
  createOpportunityStage,
  deleteOpportunityStage,
  fetchOpportunityStages,
  updateOpportunityStage,
} from "@/services/opportunity-stages"
import type { OpportunityStage } from "@/types/api"

const stageSchema = z.object({
  code: z
    .string()
    .trim()
    .min(1, "请输入阶段编码")
    .max(30, "阶段编码不能超过 30 个字符")
    .regex(/^[a-z][a-z0-9_]*$/, "编码仅支持小写字母、数字和下划线，且以字母开头"),
  name: z.string().trim().min(1, "请输入阶段名称").max(50, "阶段名称不能超过 50 个字符"),
  sort: z.string().regex(/^\d*$/, "排序必须为非负整数"),
  type: z.enum(["normal", "won", "lost"]),
  status: z.enum(["active", "disabled"]),
})

type StageFormValues = z.infer<typeof stageSchema>

function StageFormSheet({
  open,
  onOpenChange,
  stage,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  stage: OpportunityStage | null
}) {
  const queryClient = useQueryClient()
  const isEdit = Boolean(stage)

  const {
    register,
    control,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<StageFormValues>({
    resolver: zodResolver(stageSchema),
    defaultValues: {
      code: "",
      name: "",
      sort: "0",
      type: "normal",
      status: "active",
    },
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      code: stage?.code ?? "",
      name: stage?.name ?? "",
      sort: String(stage?.sort ?? 0),
      type: stage?.is_won ? "won" : stage?.is_lost ? "lost" : "normal",
      status: stage?.status ?? "active",
    })
  }, [open, stage, reset])

  const mutation = useMutation({
    mutationFn: (values: StageFormValues) => {
      const payload = {
        code: values.code,
        name: values.name,
        sort: values.sort === "" ? 0 : Number(values.sort),
        is_won: values.type === "won",
        is_lost: values.type === "lost",
        status: values.status,
      }
      return stage
        ? updateOpportunityStage(stage.id, payload)
        : createOpportunityStage(payload)
    },
    onSuccess: () => {
      toast.success(isEdit ? "商机阶段已更新" : "商机阶段已创建")
      void queryClient.invalidateQueries({ queryKey: ["opportunity-stages"] })
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-md">
        <SheetHeader>
          <SheetTitle>{isEdit ? "编辑商机阶段" : "新增商机阶段"}</SheetTitle>
          <SheetDescription>
            阶段编码创建后不可修改；赢单阶段自动将商机标记为赢单，输单阶段需填写输单原因
          </SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <Field data-invalid={Boolean(errors.code)}>
            <FieldLabel htmlFor="stage-code">阶段编码</FieldLabel>
            <Input
              id="stage-code"
              disabled={isEdit}
              aria-invalid={Boolean(errors.code)}
              placeholder="如 initial"
              {...register("code")}
            />
            <FieldError errors={[errors.code]} />
          </Field>

          <Field data-invalid={Boolean(errors.name)}>
            <FieldLabel htmlFor="stage-name">阶段名称</FieldLabel>
            <Input
              id="stage-name"
              aria-invalid={Boolean(errors.name)}
              placeholder="如 初步接洽"
              {...register("name")}
            />
            <FieldError errors={[errors.name]} />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.sort)}>
              <FieldLabel htmlFor="stage-sort">排序</FieldLabel>
              <Input
                id="stage-sort"
                type="number"
                min={0}
                aria-invalid={Boolean(errors.sort)}
                {...register("sort")}
              />
              <FieldError errors={[errors.sort]} />
            </Field>

            <Field>
              <FieldLabel htmlFor="stage-type">阶段类型</FieldLabel>
              <Controller
                control={control}
                name="type"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="stage-type" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="normal">普通阶段</SelectItem>
                      <SelectItem value="won">赢单阶段</SelectItem>
                      <SelectItem value="lost">输单阶段</SelectItem>
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>
          </div>

          <Field>
            <FieldLabel htmlFor="stage-status">状态</FieldLabel>
            <Controller
              control={control}
              name="status"
              render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="stage-status" className="w-full">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="active">启用</SelectItem>
                    <SelectItem value="disabled">停用</SelectItem>
                  </SelectContent>
                </Select>
              )}
            />
          </Field>

          <SheetFooter className="px-0">
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              取消
            </Button>
            <Button type="submit" disabled={mutation.isPending}>
              {mutation.isPending && (
                <Loader2Icon className="animate-spin" data-icon="inline-start" />
              )}
              保存
            </Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  )
}

export default function OpportunityStagesPage() {
  const { can } = useAuth()
  const queryClient = useQueryClient()

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [statusFilter, setStatusFilter] = useTabState("statusFilter", "all")
  const [sheetOpen, setSheetOpen] = React.useState(false)
  const [editingStage, setEditingStage] = React.useState<OpportunityStage | null>(null)
  const [deleteTarget, setDeleteTarget] = React.useState<OpportunityStage | null>(null)

  const stagesQuery = useQuery({
    queryKey: ["opportunity-stages"],
    queryFn: () => fetchOpportunityStages(),
  })

  const deleteMutation = useMutation({
    mutationFn: (stage: OpportunityStage) => deleteOpportunityStage(stage.id),
    onSuccess: () => {
      toast.success("商机阶段已删除")
      void queryClient.invalidateQueries({ queryKey: ["opportunity-stages"] })
      setDeleteTarget(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "删除失败，请稍后重试")
    },
  })

  const stages = React.useMemo(() => {
    const list = stagesQuery.data ?? []
    const lowerKeyword = keyword.trim().toLowerCase()
    return list.filter((stage) => {
      const matchStatus = statusFilter === "all" || stage.status === statusFilter
      const matchKeyword =
        lowerKeyword === "" ||
        stage.name.toLowerCase().includes(lowerKeyword) ||
        stage.code.toLowerCase().includes(lowerKeyword)
      return matchStatus && matchKeyword
    })
  }, [stagesQuery.data, keyword, statusFilter])

  const columns = React.useMemo<DataTableColumn<OpportunityStage>[]>(
    () => [
      {
        accessorKey: "name",
        header: "阶段名称",
        enableSorting: false,
        cell: ({ row }) => <span className="font-medium">{row.original.name}</span>,
      },
      {
        accessorKey: "code",
        header: "阶段编码",
        enableSorting: false,
      },
      {
        accessorKey: "sort",
        header: "排序",
        enableSorting: false,
      },
      {
        id: "type",
        header: "阶段类型",
        enableSorting: false,
        cell: ({ row }) => (
          <StatusBadge
            label={row.original.is_won ? "赢单" : row.original.is_lost ? "输单" : "普通"}
            tone={row.original.is_won ? "success" : row.original.is_lost ? "danger" : "neutral"}
          />
        ),
      },
      {
        accessorKey: "status",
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
          <div className="flex items-center gap-1">
            {can("opportunity-stages.manage") && (
              <>
                <Button
                  type="button"
                  variant="ghost"
                  size="sm"
                  onClick={() => {
                    setEditingStage(row.original)
                    setSheetOpen(true)
                  }}
                >
                  编辑
                </Button>
                <Button
                  type="button"
                  variant="ghost"
                  size="sm"
                  className="text-destructive"
                  onClick={() => setDeleteTarget(row.original)}
                >
                  删除
                </Button>
              </>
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
        <h1 className="font-heading text-lg font-semibold">商机阶段</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          维护商机阶段定义，控制阶段顺序、赢单/输单属性与启用状态
        </p>
      </div>

      <SearchForm
        placeholder="搜索阶段名称 / 编码"
        loading={stagesQuery.isFetching}
        onSearch={(value) => setKeyword(value)}
        onReset={() => {
          setKeyword("")
          setStatusFilter("all")
        }}
        actions={
          <>
            <ImportExportActions
              module="opportunity-stages"
              query={{
                keyword,
                status: statusFilter === "all" ? undefined : statusFilter,
              }}
              canExport={can("opportunity-stages.export")}
              canImport={can("opportunity-stages.import")}
              label="商机阶段"
            />
            {can("opportunity-stages.manage") && (
              <Button
                type="button"
                onClick={() => {
                  setEditingStage(null)
                  setSheetOpen(true)
                }}
              >
                <PlusIcon data-icon="inline-start" />
                新增阶段
              </Button>
            )}
          </>
        }
      >
        <FilterItem label="状态" htmlFor="filter-stage-status">
          <Select value={statusFilter} onValueChange={setStatusFilter}>
            <SelectTrigger id="filter-stage-status" className="w-[120px]">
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
        data={stages}
        getRowId={(row) => String(row.id)}
        loading={stagesQuery.isLoading}
        error={stagesQuery.isError ? stagesQuery.error.message : null}
        onRetry={() => void stagesQuery.refetch()}
        emptyTitle="暂无商机阶段"
        emptyDescription="点击右上角「新增阶段」配置商机阶段"
      />

      <StageFormSheet open={sheetOpen} onOpenChange={setSheetOpen} stage={editingStage} />

      <ConfirmDialog
        open={Boolean(deleteTarget)}
        onOpenChange={(open) => {
          if (!open) setDeleteTarget(null)
        }}
        title="确认删除该商机阶段？"
        description={
          deleteTarget
            ? `删除后「${deleteTarget.name}」将不可再用于商机阶段变更，已被商机使用的阶段不能删除。`
            : undefined
        }
        variant="destructive"
        confirmText="删除"
        loading={deleteMutation.isPending}
        onConfirm={() => {
          if (deleteTarget) deleteMutation.mutate(deleteTarget)
        }}
      />
    </div>
  )
}
