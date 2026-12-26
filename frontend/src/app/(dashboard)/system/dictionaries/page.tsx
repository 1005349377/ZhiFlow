"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { Loader2Icon, PlusIcon, Trash2Icon } from "lucide-react"
import { Controller, useForm } from "react-hook-form"
import { toast } from "sonner"
import { z } from "zod"

import { DataTable, type DataTableColumn } from "@/components/shared/data-table"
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
import { Textarea } from "@/components/ui/textarea"
import { useAuth } from "@/hooks/use-auth"
import { ApiError } from "@/lib/api"
import { STATUS_OPTIONS } from "@/lib/constants"
import {
  createDictionary,
  fetchDictionaries,
  syncDictionaryItems,
  updateDictionary,
} from "@/services/dictionaries"
import type { Dictionary, DictionaryItem } from "@/types/api"

const dictionarySchema = z.object({
  code: z
    .string()
    .trim()
    .regex(/^[a-z][a-z0-9_]*$/, "编码需以小写字母开头，仅支持小写字母、数字和下划线")
    .max(50, "编码不能超过 50 个字符"),
  name: z.string().trim().min(1, "请输入字典名称").max(100, "名称不能超过 100 个字符"),
  status: z.enum(["active", "disabled"]),
  remark: z.string().max(255, "备注不能超过 255 个字符"),
})

type DictionaryFormValues = z.infer<typeof dictionarySchema>

interface ItemRow {
  key: string
  value: string
  label: string
  sort: string
  status: "active" | "disabled"
}

function toItemRows(items?: DictionaryItem[]): ItemRow[] {
  return (items ?? []).map((item) => ({
    key: `item-${item.id}`,
    value: item.value,
    label: item.label,
    sort: String(item.sort),
    status: item.status,
  }))
}

export default function DictionariesPage() {
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const canManage = can("dictionaries.manage")

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [formOpen, setFormOpen] = React.useState(false)
  const [editing, setEditing] = React.useState<Dictionary | null>(null)
  const [itemsTarget, setItemsTarget] = React.useState<Dictionary | null>(null)
  const [rows, setRows] = React.useState<ItemRow[]>([])

  const dictionariesQuery = useQuery({
    queryKey: ["dictionaries", keyword],
    queryFn: () => fetchDictionaries({ keyword }),
  })

  const {
    register,
    control,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<DictionaryFormValues>({
    resolver: zodResolver(dictionarySchema),
    defaultValues: { code: "", name: "", status: "active", remark: "" },
  })

  React.useEffect(() => {
    if (!formOpen) return
    reset({
      code: editing?.code ?? "",
      name: editing?.name ?? "",
      status: editing?.status ?? "active",
      remark: editing?.remark ?? "",
    })
  }, [formOpen, editing, reset])

  const formMutation = useMutation({
    mutationFn: (values: DictionaryFormValues) => {
      const payload = {
        code: values.code,
        name: values.name,
        status: values.status,
        remark: values.remark || null,
      }
      return editing ? updateDictionary(editing.id, payload) : createDictionary(payload)
    },
    onSuccess: () => {
      toast.success(editing ? "字典已更新" : "字典创建成功")
      void queryClient.invalidateQueries({ queryKey: ["dictionaries"] })
      setFormOpen(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  const itemsMutation = useMutation({
    mutationFn: () => {
      if (!itemsTarget) throw new Error("missing dictionary")
      return syncDictionaryItems(
        itemsTarget.id,
        rows.map((row, index) => ({
          value: row.value.trim(),
          label: row.label.trim(),
          sort: row.sort === "" ? index : Number(row.sort),
          status: row.status,
        }))
      )
    },
    onSuccess: () => {
      toast.success("字典项已保存")
      void queryClient.invalidateQueries({ queryKey: ["dictionaries"] })
      setItemsTarget(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  const openItems = (dictionary: Dictionary) => {
    setItemsTarget(dictionary)
    setRows(toItemRows(dictionary.items))
  }

  const itemsValid =
    rows.length > 0 &&
    rows.every((row) => row.value.trim() !== "" && row.label.trim() !== "") &&
    new Set(rows.map((row) => row.value.trim())).size === rows.length

  const columns = React.useMemo<DataTableColumn<Dictionary>[]>(
    () => [
      { accessorKey: "name", header: "字典名称" },
      { accessorKey: "code", header: "字典编码" },
      {
        id: "items",
        header: "字典项",
        cell: ({ row }) => row.original.items?.length ?? 0,
      },
      {
        id: "remark",
        header: "备注",
        cell: ({ row }) => row.original.remark || "-",
      },
      {
        accessorKey: "status",
        header: "状态",
        cell: ({ row }) => (
          <StatusBadge status={row.original.status} options={STATUS_OPTIONS} />
        ),
      },
      {
        id: "actions",
        header: "操作",
        cell: ({ row }) =>
          canManage ? (
            <div className="flex items-center gap-1">
              <Button
                type="button"
                variant="ghost"
                size="sm"
                onClick={() => openItems(row.original)}
              >
                管理字典项
              </Button>
              <Button
                type="button"
                variant="ghost"
                size="sm"
                onClick={() => {
                  setEditing(row.original)
                  setFormOpen(true)
                }}
              >
                编辑
              </Button>
            </div>
          ) : (
            <span className="text-muted-foreground">-</span>
          ),
      },
    ],
    [canManage]
  )

  return (
    <div className="flex flex-col gap-4">
      <div>
        <h1 className="font-heading text-lg font-semibold">字典管理</h1>
        <p className="mt-1 text-sm text-muted-foreground">维护系统下拉选项等基础数据</p>
      </div>

      <SearchForm
        placeholder="搜索字典名称 / 编码"
        loading={dictionariesQuery.isFetching}
        onSearch={(value) => setKeyword(value)}
        onReset={() => setKeyword("")}
        actions={
          canManage ? (
            <Button
              type="button"
              onClick={() => {
                setEditing(null)
                setFormOpen(true)
              }}
            >
              <PlusIcon data-icon="inline-start" />
              新增字典
            </Button>
          ) : undefined
        }
      />

      <DataTable
        columns={columns}
        data={dictionariesQuery.data ?? []}
        getRowId={(row) => String(row.id)}
        loading={dictionariesQuery.isLoading}
        error={dictionariesQuery.isError ? dictionariesQuery.error.message : null}
        onRetry={() => void dictionariesQuery.refetch()}
        emptyTitle="暂无字典"
        emptyDescription="点击右上角「新增字典」创建基础数据"
      />

      {/* 字典基础信息 */}
      <Sheet open={formOpen} onOpenChange={setFormOpen}>
        <SheetContent className="w-full overflow-y-auto sm:max-w-md">
          <SheetHeader>
            <SheetTitle>{editing ? "编辑字典" : "新增字典"}</SheetTitle>
            <SheetDescription>字典编码创建后不可修改</SheetDescription>
          </SheetHeader>
          <form
            className="flex flex-col gap-4 px-4 pb-4"
            onSubmit={handleSubmit((values) => formMutation.mutate(values))}
            noValidate
          >
            <Field data-invalid={Boolean(errors.code)}>
              <FieldLabel htmlFor="dictionary-code">字典编码</FieldLabel>
              <Input
                id="dictionary-code"
                placeholder="如 customer_source"
                disabled={Boolean(editing)}
                aria-invalid={Boolean(errors.code)}
                {...register("code")}
              />
              <FieldError errors={[errors.code]} />
            </Field>

            <Field data-invalid={Boolean(errors.name)}>
              <FieldLabel htmlFor="dictionary-name">字典名称</FieldLabel>
              <Input
                id="dictionary-name"
                aria-invalid={Boolean(errors.name)}
                {...register("name")}
              />
              <FieldError errors={[errors.name]} />
            </Field>

            <Field>
              <FieldLabel htmlFor="dictionary-status">状态</FieldLabel>
              <Controller
                control={control}
                name="status"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="dictionary-status" className="w-full">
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

            <Field data-invalid={Boolean(errors.remark)}>
              <FieldLabel htmlFor="dictionary-remark">备注</FieldLabel>
              <Textarea id="dictionary-remark" {...register("remark")} />
              <FieldError errors={[errors.remark]} />
            </Field>

            <SheetFooter className="px-0">
              <Button type="button" variant="outline" onClick={() => setFormOpen(false)}>
                取消
              </Button>
              <Button type="submit" disabled={formMutation.isPending}>
                {formMutation.isPending && (
                  <Loader2Icon className="animate-spin" data-icon="inline-start" />
                )}
                保存
              </Button>
            </SheetFooter>
          </form>
        </SheetContent>
      </Sheet>

      {/* 字典项维护 */}
      <Sheet
        open={Boolean(itemsTarget)}
        onOpenChange={(open) => {
          if (!open) setItemsTarget(null)
        }}
      >
        <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
          <SheetHeader>
            <SheetTitle>管理字典项 · {itemsTarget?.name}</SheetTitle>
            <SheetDescription>字典项的值在字典内唯一，保存时会同步增删改</SheetDescription>
          </SheetHeader>
          <div className="flex flex-col gap-3 px-4 pb-4">
            {rows.map((row, index) => (
              <div key={row.key} className="grid gap-2 rounded-lg border p-3 sm:grid-cols-12">
                <Input
                  className="sm:col-span-3"
                  placeholder="值（如 website）"
                  value={row.value}
                  onChange={(event) =>
                    setRows((prev) =>
                      prev.map((item, i) =>
                        i === index ? { ...item, value: event.target.value } : item
                      )
                    )
                  }
                />
                <Input
                  className="sm:col-span-3"
                  placeholder="名称（如 官网）"
                  value={row.label}
                  onChange={(event) =>
                    setRows((prev) =>
                      prev.map((item, i) =>
                        i === index ? { ...item, label: event.target.value } : item
                      )
                    )
                  }
                />
                <Input
                  className="sm:col-span-2"
                  inputMode="numeric"
                  placeholder="排序"
                  value={row.sort}
                  onChange={(event) =>
                    setRows((prev) =>
                      prev.map((item, i) =>
                        i === index ? { ...item, sort: event.target.value } : item
                      )
                    )
                  }
                />
                <Select
                  value={row.status}
                  onValueChange={(value) =>
                    setRows((prev) =>
                      prev.map((item, i) =>
                        i === index
                          ? { ...item, status: value as "active" | "disabled" }
                          : item
                      )
                    )
                  }
                >
                  <SelectTrigger className="sm:col-span-2">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="active">启用</SelectItem>
                    <SelectItem value="disabled">停用</SelectItem>
                  </SelectContent>
                </Select>
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  className="text-destructive sm:col-span-2"
                  aria-label="删除字典项"
                  onClick={() => setRows((prev) => prev.filter((_, i) => i !== index))}
                >
                  <Trash2Icon />
                </Button>
              </div>
            ))}

            <Button
              type="button"
              variant="outline"
              onClick={() =>
                setRows((prev) => [
                  ...prev,
                  {
                    key: `new-${Date.now()}`,
                    value: "",
                    label: "",
                    sort: String(prev.length * 10),
                    status: "active",
                  },
                ])
              }
            >
              <PlusIcon data-icon="inline-start" />
              添加字典项
            </Button>

            {!itemsValid && rows.length > 0 && (
              <p className="text-xs text-destructive">
                请确保每项的名称和值均不为空，且值不重复
              </p>
            )}

            <SheetFooter className="px-0">
              <Button type="button" variant="outline" onClick={() => setItemsTarget(null)}>
                取消
              </Button>
              <Button
                type="button"
                disabled={!itemsValid || itemsMutation.isPending}
                onClick={() => itemsMutation.mutate()}
              >
                {itemsMutation.isPending && (
                  <Loader2Icon className="animate-spin" data-icon="inline-start" />
                )}
                保存字典项
              </Button>
            </SheetFooter>
          </div>
        </SheetContent>
      </Sheet>
    </div>
  )
}
