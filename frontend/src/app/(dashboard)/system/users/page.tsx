"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import type { SortingState } from "@tanstack/react-table"
import { Loader2Icon, PlusIcon } from "lucide-react"
import { Controller, useForm } from "react-hook-form"
import { toast } from "sonner"
import { z } from "zod"

import { ConfirmDialog } from "@/components/shared/confirm-dialog"
import { DataTable, type DataTableColumn } from "@/components/shared/data-table"
import { FilterItem } from "@/components/shared/filter-bar"
import { SearchForm } from "@/components/shared/search-form"
import { StatusBadge } from "@/components/shared/status-badge"
import { Button } from "@/components/ui/button"
import { Checkbox } from "@/components/ui/checkbox"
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
import { DATA_SCOPE_OPTIONS, STATUS_OPTIONS, formatDateTime } from "@/lib/constants"
import { fetchDepartments, flattenDepartments } from "@/services/departments"
import { fetchRoles } from "@/services/roles"
import { createUser, fetchUsers, updateUser, updateUserStatus } from "@/services/users"
import type { Department, Role, User } from "@/types/api"

function buildUserSchema(isEdit: boolean) {
  return z
    .object({
      name: z.string().trim().min(1, "请输入姓名").max(100, "姓名不能超过 100 个字符"),
      email: z.string().trim(),
      phone: z.string().trim(),
      password: z.string(),
      department_id: z.string(),
      data_scope: z.enum(["self", "self_and_subordinates", "department", "company"]),
      status: z.enum(["active", "disabled"]),
      role_ids: z.array(z.number()),
    })
    .superRefine((values, ctx) => {
      if (!values.email && !values.phone) {
        ctx.addIssue({ code: "custom", path: ["email"], message: "邮箱与手机号至少填写一项" })
      }
      if (values.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.email)) {
        ctx.addIssue({ code: "custom", path: ["email"], message: "邮箱格式不正确" })
      }
      if (values.phone && !/^[0-9+\-\s]{5,30}$/.test(values.phone)) {
        ctx.addIssue({ code: "custom", path: ["phone"], message: "手机号格式不正确" })
      }
      if (!isEdit && values.password.length < 8) {
        ctx.addIssue({ code: "custom", path: ["password"], message: "初始密码至少 8 位" })
      }
      if (isEdit && values.password && values.password.length < 8) {
        ctx.addIssue({ code: "custom", path: ["password"], message: "密码至少 8 位" })
      }
    })
}

type UserFormValues = z.infer<ReturnType<typeof buildUserSchema>>

interface UserFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  user: User | null
  departments: Department[]
  roles: Role[]
  canManageRoles: boolean
}

function UserFormSheet({
  open,
  onOpenChange,
  user,
  departments,
  roles,
  canManageRoles,
}: UserFormSheetProps) {
  const queryClient = useQueryClient()
  const isEdit = Boolean(user)
  const schema = React.useMemo(() => buildUserSchema(isEdit), [isEdit])

  const {
    register,
    control,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<UserFormValues>({
    resolver: zodResolver(schema),
    defaultValues: {
      name: "",
      email: "",
      phone: "",
      password: "",
      department_id: "none",
      data_scope: "self",
      status: "active",
      role_ids: [],
    },
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      name: user?.name ?? "",
      email: user?.email ?? "",
      phone: user?.phone ?? "",
      password: "",
      department_id: user?.department_id ? String(user.department_id) : "none",
      data_scope: user?.data_scope ?? "self",
      status: user?.status ?? "active",
      role_ids: user?.roles?.map((role) => role.id) ?? [],
    })
  }, [open, user, reset])

  const mutation = useMutation({
    mutationFn: (values: UserFormValues) => {
      const payload = {
        name: values.name,
        email: values.email || null,
        phone: values.phone || null,
        password: values.password || undefined,
        department_id: values.department_id === "none" ? null : Number(values.department_id),
        status: values.status,
        data_scope: values.data_scope,
        role_ids: canManageRoles ? values.role_ids : undefined,
      }
      return user ? updateUser(user.id, payload) : createUser(payload)
    },
    onSuccess: () => {
      toast.success(isEdit ? "员工信息已更新" : "员工创建成功")
      void queryClient.invalidateQueries({ queryKey: ["users"] })
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  const departmentOptions = flattenDepartments(departments)

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>{isEdit ? "编辑员工" : "新增员工"}</SheetTitle>
          <SheetDescription>
            {isEdit ? "修改员工基础信息、角色与数据范围" : "创建员工账号并分配角色"}
          </SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <Field data-invalid={Boolean(errors.name)}>
            <FieldLabel htmlFor="user-name">姓名</FieldLabel>
            <Input id="user-name" aria-invalid={Boolean(errors.name)} {...register("name")} />
            <FieldError errors={[errors.name]} />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.email)}>
              <FieldLabel htmlFor="user-email">邮箱</FieldLabel>
              <Input
                id="user-email"
                type="email"
                aria-invalid={Boolean(errors.email)}
                {...register("email")}
              />
              <FieldError errors={[errors.email]} />
            </Field>
            <Field data-invalid={Boolean(errors.phone)}>
              <FieldLabel htmlFor="user-phone">手机号</FieldLabel>
              <Input
                id="user-phone"
                aria-invalid={Boolean(errors.phone)}
                {...register("phone")}
              />
              <FieldError errors={[errors.phone]} />
            </Field>
          </div>

          <Field data-invalid={Boolean(errors.password)}>
            <FieldLabel htmlFor="user-password">
              {isEdit ? "重置密码（留空则不修改）" : "初始密码"}
            </FieldLabel>
            <Input
              id="user-password"
              type="password"
              autoComplete="new-password"
              aria-invalid={Boolean(errors.password)}
              {...register("password")}
            />
            <FieldError errors={[errors.password]} />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="user-department">所属部门</FieldLabel>
              <Controller
                control={control}
                name="department_id"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="user-department" className="w-full">
                      <SelectValue placeholder="请选择部门" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">未分配</SelectItem>
                      {departmentOptions.map(({ department, depth }) => (
                        <SelectItem key={department.id} value={String(department.id)}>
                          {"　".repeat(depth)}
                          {department.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>

            <Field>
              <FieldLabel htmlFor="user-data-scope">数据范围</FieldLabel>
              <Controller
                control={control}
                name="data_scope"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="user-data-scope" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {DATA_SCOPE_OPTIONS.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                          {option.label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>
          </div>

          <Field>
            <FieldLabel htmlFor="user-status">状态</FieldLabel>
            <Controller
              control={control}
              name="status"
              render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="user-status" className="w-full">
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

          {canManageRoles && (
            <Field>
              <FieldLabel>角色</FieldLabel>
              <Controller
                control={control}
                name="role_ids"
                render={({ field }) => (
                  <div className="flex flex-col gap-2 rounded-lg border p-3">
                    {roles.length === 0 ? (
                      <span className="text-sm text-muted-foreground">暂无可分配角色</span>
                    ) : (
                      roles.map((role) => {
                        const checked = field.value.includes(role.id)
                        return (
                          <label
                            key={role.id}
                            className="flex cursor-pointer items-center gap-2 text-sm"
                          >
                            <Checkbox
                              checked={checked}
                              onCheckedChange={(next) => {
                                field.onChange(
                                  next
                                    ? [...field.value, role.id]
                                    : field.value.filter((id) => id !== role.id)
                                )
                              }}
                            />
                            {role.name}
                          </label>
                        )
                      })
                    )}
                  </div>
                )}
              />
            </Field>
          )}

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

export default function UsersPage() {
  const { can } = useAuth()
  const queryClient = useQueryClient()

  const [keyword, setKeyword] = useTabState("keyword", "")
  const [departmentId, setDepartmentId] = useTabState("departmentId", "all")
  const [statusFilter, setStatusFilter] = useTabState("statusFilter", "all")
  const [page, setPage] = useTabState("page", 1)
  const [pageSize, setPageSize] = useTabState("pageSize", 20)
  const [sorting, setSorting] = useTabState<SortingState>("sorting", [])
  const [sheetOpen, setSheetOpen] = React.useState(false)
  const [editingUser, setEditingUser] = React.useState<User | null>(null)
  const [statusTarget, setStatusTarget] = React.useState<User | null>(null)

  const sortBy = sorting[0]?.id === "name" ? "name" : "created_at"
  const sortDir = sorting[0] ? (sorting[0].desc ? "desc" : "asc") : "desc"

  const usersQuery = useQuery({
    queryKey: ["users", { keyword, departmentId, statusFilter, page, pageSize, sortBy, sortDir }],
    queryFn: () =>
      fetchUsers({
        keyword,
        department_id: departmentId === "all" ? undefined : departmentId,
        status: statusFilter === "all" ? undefined : statusFilter,
        sort_by: sortBy,
        sort_dir: sortDir,
        page,
        per_page: pageSize,
      }),
    placeholderData: (previous) => previous,
  })

  const departmentsQuery = useQuery({
    queryKey: ["departments"],
    queryFn: fetchDepartments,
    enabled: can("departments.view"),
  })

  const rolesQuery = useQuery({
    queryKey: ["roles"],
    queryFn: fetchRoles,
    enabled: can("roles.view"),
  })

  const statusMutation = useMutation({
    mutationFn: (target: User) =>
      updateUserStatus(target.id, target.status === "active" ? "disabled" : "active"),
    onSuccess: () => {
      toast.success("员工状态已更新")
      void queryClient.invalidateQueries({ queryKey: ["users"] })
      setStatusTarget(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "操作失败，请稍后重试")
    },
  })

  const departmentOptions = flattenDepartments(departmentsQuery.data ?? [])
  const canManageRoles = can("roles.view")

  const columns = React.useMemo<DataTableColumn<User>[]>(
    () => [
      { accessorKey: "name", header: "姓名" },
      {
        accessorKey: "email",
        header: "邮箱",
        enableSorting: false,
        cell: ({ row }) => row.original.email ?? "-",
      },
      {
        accessorKey: "phone",
        header: "手机号",
        enableSorting: false,
        cell: ({ row }) => row.original.phone ?? "-",
      },
      {
        id: "department",
        header: "部门",
        enableSorting: false,
        cell: ({ row }) => row.original.department?.name ?? "未分配",
      },
      {
        id: "roles",
        header: "角色",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex flex-wrap gap-1">
            {row.original.roles && row.original.roles.length > 0 ? (
              row.original.roles.map((role) => (
                <StatusBadge key={role.id} label={role.name} tone="primary" />
              ))
            ) : (
              <span className="text-muted-foreground">-</span>
            )}
          </div>
        ),
      },
      {
        accessorKey: "data_scope_label",
        header: "数据范围",
        enableSorting: false,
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
        accessorKey: "last_login_at",
        header: "最近登录",
        enableSorting: false,
        cell: ({ row }) => formatDateTime(row.original.last_login_at),
      },
      {
        id: "actions",
        header: "操作",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex items-center gap-1">
            {can("users.update") && (
              <Button
                type="button"
                variant="ghost"
                size="sm"
                onClick={() => {
                  setEditingUser(row.original)
                  setSheetOpen(true)
                }}
              >
                编辑
              </Button>
            )}
            {can("users.status") && (
              <Button
                type="button"
                variant="ghost"
                size="sm"
                className={row.original.status === "active" ? "text-destructive" : undefined}
                onClick={() => setStatusTarget(row.original)}
              >
                {row.original.status === "active" ? "停用" : "启用"}
              </Button>
            )}
          </div>
        ),
      },
    ],
    [can]
  )

  const handleReset = () => {
    setKeyword("")
    setDepartmentId("all")
    setStatusFilter("all")
    setPage(1)
  }

  return (
    <div className="flex flex-col gap-4">
      <div>
        <h1 className="font-heading text-lg font-semibold">员工管理</h1>
        <p className="mt-1 text-sm text-muted-foreground">维护员工账号、部门归属、角色与数据范围</p>
      </div>

      <SearchForm
        placeholder="搜索姓名 / 邮箱 / 手机号"
        loading={usersQuery.isFetching}
        onSearch={(value) => {
          setKeyword(value)
          setPage(1)
        }}
        onReset={handleReset}
        actions={
          can("users.create") ? (
            <Button
              type="button"
              onClick={() => {
                setEditingUser(null)
                setSheetOpen(true)
              }}
            >
              <PlusIcon data-icon="inline-start" />
              新增员工
            </Button>
          ) : undefined
        }
      >
        {can("departments.view") && (
          <FilterItem label="所属部门" htmlFor="filter-department">
            <Select
              value={departmentId}
              onValueChange={(value) => {
                setDepartmentId(value)
                setPage(1)
              }}
            >
              <SelectTrigger id="filter-department" className="w-[170px]">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="all">全部部门</SelectItem>
                {departmentOptions.map(({ department, depth }) => (
                  <SelectItem key={department.id} value={String(department.id)}>
                    {"　".repeat(depth)}
                    {department.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </FilterItem>
        )}
        <FilterItem label="状态" htmlFor="filter-status">
          <Select
            value={statusFilter}
            onValueChange={(value) => {
              setStatusFilter(value)
              setPage(1)
            }}
          >
            <SelectTrigger id="filter-status" className="w-[130px]">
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
        data={usersQuery.data?.items ?? []}
        getRowId={(row) => String(row.id)}
        loading={usersQuery.isLoading}
        error={usersQuery.isError ? usersQuery.error.message : null}
        onRetry={() => void usersQuery.refetch()}
        sorting={sorting}
        onSortingChange={(next) => {
          setSorting(next)
          setPage(1)
        }}
        manualSorting
        page={page}
        pageSize={pageSize}
        total={usersQuery.data?.meta.total ?? 0}
        onPageChange={setPage}
        onPageSizeChange={(size) => {
          setPageSize(size)
          setPage(1)
        }}
        emptyTitle="暂无员工"
        emptyDescription="点击右上角「新增员工」创建账号"
      />

      <UserFormSheet
        open={sheetOpen}
        onOpenChange={setSheetOpen}
        user={editingUser}
        departments={departmentsQuery.data ?? []}
        roles={rolesQuery.data ?? []}
        canManageRoles={canManageRoles}
      />

      <ConfirmDialog
        open={Boolean(statusTarget)}
        onOpenChange={(open) => {
          if (!open) setStatusTarget(null)
        }}
        title={statusTarget?.status === "active" ? "确认停用该员工？" : "确认启用该员工？"}
        description={
          statusTarget?.status === "active"
            ? `停用后「${statusTarget?.name}」将无法登录，且现有登录令牌会立即失效。`
            : `启用后「${statusTarget?.name}」可以重新登录系统。`
        }
        variant={statusTarget?.status === "active" ? "destructive" : "default"}
        confirmText={statusTarget?.status === "active" ? "停用" : "启用"}
        loading={statusMutation.isPending}
        onConfirm={() => {
          if (statusTarget) statusMutation.mutate(statusTarget)
        }}
      />
    </div>
  )
}
