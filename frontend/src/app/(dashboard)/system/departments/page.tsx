"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { Loader2Icon, PlusIcon } from "lucide-react"
import { Controller, useForm } from "react-hook-form"
import { toast } from "sonner"
import { z } from "zod"

import { DataTable, type DataTableColumn } from "@/components/shared/data-table"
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
import { STATUS_OPTIONS } from "@/lib/constants"
import {
  createDepartment,
  fetchDepartments,
  flattenDepartments,
  updateDepartment,
} from "@/services/departments"
import { fetchUsers } from "@/services/users"
import type { Department } from "@/types/api"

const departmentSchema = z.object({
  name: z.string().trim().min(1, "请输入部门名称").max(100, "部门名称不能超过 100 个字符"),
  code: z
    .string()
    .trim()
    .min(1, "请输入部门编码")
    .max(50, "编码不能超过 50 个字符")
    .regex(/^[A-Za-z0-9_-]+$/, "编码仅支持字母、数字、下划线和短横线"),
  parent_id: z.string(),
  leader_user_id: z.string(),
  sort: z.string().regex(/^\d*$/, "排序必须为非负整数"),
  status: z.enum(["active", "disabled"]),
})

type DepartmentFormValues = z.infer<typeof departmentSchema>

function collectDepartmentIds(department: Department): number[] {
  const ids = [department.id]
  department.children?.forEach((child) => ids.push(...collectDepartmentIds(child)))
  return ids
}

interface DepartmentFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  department: Department | null
  departments: Department[]
  canViewUsers: boolean
}

function DepartmentFormSheet({
  open,
  onOpenChange,
  department,
  departments,
  canViewUsers,
}: DepartmentFormSheetProps) {
  const queryClient = useQueryClient()
  const isEdit = Boolean(department)

  const usersQuery = useQuery({
    queryKey: ["users", "options"],
    queryFn: () => fetchUsers({ per_page: 100 }),
    enabled: open && canViewUsers,
  })

  const {
    register,
    control,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<DepartmentFormValues>({
    resolver: zodResolver(departmentSchema),
    defaultValues: {
      name: "",
      code: "",
      parent_id: "none",
      leader_user_id: "none",
      sort: "0",
      status: "active",
    },
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      name: department?.name ?? "",
      code: department?.code ?? "",
      parent_id: department?.parent_id ? String(department.parent_id) : "none",
      leader_user_id: department?.leader_user_id ? String(department.leader_user_id) : "none",
      sort: String(department?.sort ?? 0),
      status: department?.status ?? "active",
    })
  }, [open, department, reset])

  const mutation = useMutation({
    mutationFn: (values: DepartmentFormValues) => {
      const payload = {
        name: values.name,
        code: values.code,
        parent_id: values.parent_id === "none" ? null : Number(values.parent_id),
        leader_user_id: values.leader_user_id === "none" ? null : Number(values.leader_user_id),
        sort: values.sort === "" ? 0 : Number(values.sort),
        status: values.status,
      }
      return department ? updateDepartment(department.id, payload) : createDepartment(payload)
    },
    onSuccess: () => {
      toast.success(isEdit ? "部门已更新" : "部门创建成功")
      void queryClient.invalidateQueries({ queryKey: ["departments"] })
      void queryClient.invalidateQueries({ queryKey: ["users", "options"] })
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  const excludedIds = department ? collectDepartmentIds(department) : []
  const parentOptions = flattenDepartments(departments).filter(
    ({ department: item }) => !excludedIds.includes(item.id)
  )
  const userOptions = usersQuery.data?.items ?? []

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>{isEdit ? "编辑部门" : "新增部门"}</SheetTitle>
          <SheetDescription>维护部门层级、负责人与排序</SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <Field data-invalid={Boolean(errors.name)}>
            <FieldLabel htmlFor="department-name">部门名称</FieldLabel>
            <Input
              id="department-name"
              aria-invalid={Boolean(errors.name)}
              {...register("name")}
            />
            <FieldError errors={[errors.name]} />
          </Field>

          <Field data-invalid={Boolean(errors.code)}>
            <FieldLabel htmlFor="department-code">部门编码</FieldLabel>
            <Input
              id="department-code"
              aria-invalid={Boolean(errors.code)}
              placeholder="如 SALES、CASES"
              {...register("code")}
            />
            <FieldError errors={[errors.code]} />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="department-parent">上级部门</FieldLabel>
              <Controller
                control={control}
                name="parent_id"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="department-parent" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">无（顶级部门）</SelectItem>
                      {parentOptions.map(({ department: item, depth }) => (
                        <SelectItem key={item.id} value={String(item.id)}>
                          {"　".repeat(depth)}
                          {item.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>

            <Field>
              <FieldLabel htmlFor="department-sort">排序</FieldLabel>
              <Input
                id="department-sort"
                inputMode="numeric"
                aria-invalid={Boolean(errors.sort)}
                {...register("sort")}
              />
              <FieldError errors={[errors.sort]} />
            </Field>
          </div>

          <Field>
            <FieldLabel htmlFor="department-leader">负责人</FieldLabel>
            {canViewUsers ? (
              <Controller
                control={control}
                name="leader_user_id"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="department-leader" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">未指定</SelectItem>
                      {userOptions.map((user) => (
                        <SelectItem key={user.id} value={String(user.id)}>
                          {user.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            ) : (
              <Input id="department-leader" disabled placeholder="无员工查看权限，无法选择负责人" />
            )}
          </Field>

          <Field>
            <FieldLabel htmlFor="department-status">状态</FieldLabel>
            <Controller
              control={control}
              name="status"
              render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="department-status" className="w-full">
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

export default function DepartmentsPage() {
  const { can } = useAuth()
  const [sheetOpen, setSheetOpen] = React.useState(false)
  const [editing, setEditing] = React.useState<Department | null>(null)

  const departmentsQuery = useQuery({
    queryKey: ["departments"],
    queryFn: fetchDepartments,
  })

  const tree = departmentsQuery.data ?? []
  const rows = flattenDepartments(tree)

  const columns = React.useMemo<DataTableColumn<Department>[]>(
    () => [
      {
        id: "name",
        header: "部门名称",
        cell: ({ row }) => {
          const depth = rows.find((item) => item.department.id === row.original.id)?.depth ?? 0
          return (
            <span style={{ paddingLeft: depth * 16 }} className="inline-block">
              {row.original.name}
            </span>
          )
        },
      },
      { accessorKey: "code", header: "编码" },
      {
        id: "leader",
        header: "负责人",
        cell: ({ row }) => row.original.leader?.name ?? "-",
      },
      { accessorKey: "sort", header: "排序" },
      {
        id: "users_count",
        header: "人数",
        cell: ({ row }) => row.original.users_count ?? 0,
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
          can("departments.update") ? (
            <Button
              type="button"
              variant="ghost"
              size="sm"
              onClick={() => {
                setEditing(row.original)
                setSheetOpen(true)
              }}
            >
              编辑
            </Button>
          ) : (
            <span className="text-muted-foreground">-</span>
          ),
      },
    ],
    [can, rows]
  )

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-end justify-between gap-2">
        <div>
          <h1 className="font-heading text-lg font-semibold">部门管理</h1>
          <p className="mt-1 text-sm text-muted-foreground">维护组织架构与部门负责人</p>
        </div>
        {can("departments.create") && (
          <Button
            type="button"
            onClick={() => {
              setEditing(null)
              setSheetOpen(true)
            }}
          >
            <PlusIcon data-icon="inline-start" />
            新增部门
          </Button>
        )}
      </div>

      <DataTable
        columns={columns}
        data={rows.map((item) => item.department)}
        getRowId={(row) => String(row.id)}
        loading={departmentsQuery.isLoading}
        error={departmentsQuery.isError ? departmentsQuery.error.message : null}
        onRetry={() => void departmentsQuery.refetch()}
        emptyTitle="暂无部门"
        emptyDescription="点击右上角「新增部门」创建组织架构"
      />

      <DepartmentFormSheet
        open={sheetOpen}
        onOpenChange={setSheetOpen}
        department={editing}
        departments={tree}
        canViewUsers={can("users.view")}
      />
    </div>
  )
}
