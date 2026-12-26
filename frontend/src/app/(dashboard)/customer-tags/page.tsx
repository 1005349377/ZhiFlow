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
import { STATUS_OPTIONS, TAG_COLOR_OPTIONS, formatDateTime, tagTone } from "@/lib/constants"
import {
  createCustomerTag,
  deleteCustomerTag,
  fetchCustomerTags,
  updateCustomerTag,
} from "@/services/customer-tags"
import type { CustomerTag } from "@/types/api"

const tagSchema = z.object({
  name: z.string().trim().min(1, "请输入标签名称").max(50, "标签名称不能超过 50 个字符"),
  color: z.string(),
  sort: z.string().regex(/^\d*$/, "排序必须为非负整数"),
  status: z.enum(["active", "disabled"]),
})

type TagFormValues = z.infer<typeof tagSchema>

function TagFormSheet({
  open,
  onOpenChange,
  tag,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  tag: CustomerTag | null
}) {
  const queryClient = useQueryClient()
  const isEdit = Boolean(tag)

  const {
    register,
    control,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<TagFormValues>({
    resolver: zodResolver(tagSchema),
    defaultValues: {
      name: "",
      color: "primary",
      sort: "0",
      status: "active",
    },
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      name: tag?.name ?? "",
      color: tag?.color ?? "primary",
      sort: String(tag?.sort ?? 0),
      status: tag?.status ?? "active",
    })
  }, [open, tag, reset])

  const mutation = useMutation({
    mutationFn: (values: TagFormValues) => {
      const payload = {
        name: values.name,
        color: values.color || null,
        sort: values.sort === "" ? 0 : Number(values.sort),
        status: values.status,
      }
      return tag ? updateCustomerTag(tag.id, payload) : createCustomerTag(payload)
    },
    onSuccess: () => {
      toast.success(isEdit ? "客户标签已更新" : "客户标签已创建")
      void queryClient.invalidateQueries({ queryKey: ["customer-tags"] })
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
          <SheetTitle>{isEdit ? "编辑客户标签" : "新增客户标签"}</SheetTitle>
          <SheetDescription>客户标签用于客户分类筛选与标识</SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <Field data-invalid={Boolean(errors.name)}>
            <FieldLabel htmlFor="tag-name">标签名称</FieldLabel>
            <Input id="tag-name" aria-invalid={Boolean(errors.name)} {...register("name")} />
            <FieldError errors={[errors.name]} />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="tag-color">标签颜色</FieldLabel>
              <Controller
                control={control}
                name="color"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="tag-color" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {TAG_COLOR_OPTIONS.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                          {option.label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>

            <Field data-invalid={Boolean(errors.sort)}>
              <FieldLabel htmlFor="tag-sort">排序</FieldLabel>
              <Input
                id="tag-sort"
                type="number"
                min={0}
                aria-invalid={Boolean(errors.sort)}
                {...register("sort")}
              />
              <FieldError errors={[errors.sort]} />
            </Field>
          </div>

          <Field>
            <FieldLabel htmlFor="tag-status">状态</FieldLabel>
            <Controller
              control={control}
              name="status"
              render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="tag-status" className="w-full">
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

export default function CustomerTagsPage() {
  const { can } = useAuth()
  const queryClient = useQueryClient()

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [statusFilter, setStatusFilter] = useTabState("statusFilter", "all")
  const [sheetOpen, setSheetOpen] = React.useState(false)
  const [editingTag, setEditingTag] = React.useState<CustomerTag | null>(null)
  const [deleteTarget, setDeleteTarget] = React.useState<CustomerTag | null>(null)

  const tagsQuery = useQuery({
    queryKey: ["customer-tags", { keyword, statusFilter }],
    queryFn: () =>
      fetchCustomerTags({
        keyword,
        status: statusFilter === "all" ? undefined : statusFilter,
      }),
  })

  const deleteMutation = useMutation({
    mutationFn: (tag: CustomerTag) => deleteCustomerTag(tag.id),
    onSuccess: () => {
      toast.success("客户标签已删除")
      void queryClient.invalidateQueries({ queryKey: ["customer-tags"] })
      void queryClient.invalidateQueries({ queryKey: ["customers"] })
      setDeleteTarget(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "删除失败，请稍后重试")
    },
  })

  const columns = React.useMemo<DataTableColumn<CustomerTag>[]>(
    () => [
      {
        accessorKey: "name",
        header: "标签名称",
        enableSorting: false,
        cell: ({ row }) => (
          <StatusBadge label={row.original.name} tone={tagTone(row.original.color)} />
        ),
      },
      {
        accessorKey: "sort",
        header: "排序",
        enableSorting: false,
      },
      {
        accessorKey: "customers_count",
        header: "关联客户数",
        enableSorting: false,
        cell: ({ row }) => row.original.customers_count ?? 0,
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
        accessorKey: "created_at",
        header: "创建时间",
        enableSorting: false,
        cell: ({ row }) => formatDateTime(row.original.created_at),
      },
      {
        id: "actions",
        header: "操作",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex items-center gap-1">
            {can("customer-tags.manage") && (
              <>
                <Button
                  type="button"
                  variant="ghost"
                  size="sm"
                  onClick={() => {
                    setEditingTag(row.original)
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
        <h1 className="font-heading text-lg font-semibold">客户标签</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          维护客户标签定义，用于客户列表筛选与客户详情标识
        </p>
      </div>

      <SearchForm
        placeholder="搜索标签名称"
        loading={tagsQuery.isFetching}
        onSearch={(value) => setKeyword(value)}
        onReset={() => {
          setKeyword("")
          setStatusFilter("all")
        }}
        actions={
          <>
            <ImportExportActions
              module="customer-tags"
              query={{
                keyword,
                status: statusFilter === "all" ? undefined : statusFilter,
              }}
              canExport={can("customer-tags.export")}
              canImport={can("customer-tags.import")}
              label="客户标签"
            />
            {can("customer-tags.manage") && (
              <Button
                type="button"
                onClick={() => {
                  setEditingTag(null)
                  setSheetOpen(true)
                }}
              >
                <PlusIcon data-icon="inline-start" />
                新增标签
              </Button>
            )}
          </>
        }
      >
        <FilterItem label="状态" htmlFor="filter-tag-status">
          <Select value={statusFilter} onValueChange={setStatusFilter}>
            <SelectTrigger id="filter-tag-status" className="w-[120px]">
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
        data={tagsQuery.data ?? []}
        getRowId={(row) => String(row.id)}
        loading={tagsQuery.isLoading}
        error={tagsQuery.isError ? tagsQuery.error.message : null}
        onRetry={() => void tagsQuery.refetch()}
        emptyTitle="暂无客户标签"
        emptyDescription="点击右上角「新增标签」创建客户标签"
      />

      <TagFormSheet open={sheetOpen} onOpenChange={setSheetOpen} tag={editingTag} />

      <ConfirmDialog
        open={Boolean(deleteTarget)}
        onOpenChange={(open) => {
          if (!open) setDeleteTarget(null)
        }}
        title="确认删除该客户标签？"
        description={
          deleteTarget
            ? `删除后「${deleteTarget.name}」将从所有关联客户上移除，且无法恢复。`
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
