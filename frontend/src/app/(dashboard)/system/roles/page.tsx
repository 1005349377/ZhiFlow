"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { Loader2Icon, PlusIcon } from "lucide-react"
import { Controller, useForm } from "react-hook-form"
import { toast } from "sonner"
import { z } from "zod"

import { ConfirmDialog } from "@/components/shared/confirm-dialog"
import { DataTable, type DataTableColumn } from "@/components/shared/data-table"
import { EmptyState } from "@/components/shared/empty-state"
import { Button } from "@/components/ui/button"
import { Checkbox } from "@/components/ui/checkbox"
import { Field, FieldError, FieldLabel } from "@/components/ui/field"
import { Input } from "@/components/ui/input"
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
import { createRole, deleteRole, fetchPermissions, fetchRoles, updateRole } from "@/services/roles"
import type { PermissionItem, Role } from "@/types/api"

const roleSchema = z.object({
  name: z.string().trim().min(1, "请输入角色名称").max(50, "角色名称不能超过 50 个字符"),
  permissions: z.array(z.string()),
})

type RoleFormValues = z.infer<typeof roleSchema>

interface RoleFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  role: Role | null
  permissions: PermissionItem[]
  canViewPermissions: boolean
}

function RoleFormSheet({
  open,
  onOpenChange,
  role,
  permissions,
  canViewPermissions,
}: RoleFormSheetProps) {
  const queryClient = useQueryClient()
  const isEdit = Boolean(role)

  const {
    register,
    control,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<RoleFormValues>({
    resolver: zodResolver(roleSchema),
    defaultValues: { name: "", permissions: [] },
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      name: role?.name ?? "",
      permissions: role?.permissions ?? [],
    })
  }, [open, role, reset])

  const mutation = useMutation({
    mutationFn: (values: RoleFormValues) =>
      role ? updateRole(role.id, values) : createRole(values),
    onSuccess: () => {
      toast.success(isEdit ? "角色已更新" : "角色创建成功")
      void queryClient.invalidateQueries({ queryKey: ["roles"] })
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  const grouped = React.useMemo(() => {
    const map = new Map<string, { label: string; items: PermissionItem[] }>()
    permissions.forEach((item) => {
      const group = map.get(item.group) ?? { label: item.group_label, items: [] }
      group.items.push(item)
      map.set(item.group, group)
    })
    return Array.from(map.entries()).map(([code, group]) => ({ code, ...group }))
  }, [permissions])

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
        <SheetHeader>
          <SheetTitle>{isEdit ? "编辑角色" : "新增角色"}</SheetTitle>
          <SheetDescription>角色是权限集合，业务授权以权限点为准</SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <Field data-invalid={Boolean(errors.name)}>
            <FieldLabel htmlFor="role-name">角色名称</FieldLabel>
            <Input id="role-name" aria-invalid={Boolean(errors.name)} {...register("name")} />
            <FieldError errors={[errors.name]} />
          </Field>

          <Field>
            <FieldLabel>权限配置</FieldLabel>
            {!canViewPermissions ? (
              <EmptyState
                title="无法加载权限列表"
                description="当前账号缺少「查看权限列表」权限，保存时将保留原有权限配置"
              />
            ) : (
              <Controller
                control={control}
                name="permissions"
                render={({ field }) => (
                  <div className="flex flex-col gap-4">
                    {grouped.map((group) => {
                      const groupValues = group.items.map((item) => item.name)
                      const allChecked = groupValues.every((name) => field.value.includes(name))
                      return (
                        <div key={group.code} className="rounded-lg border p-3">
                          <label className="flex cursor-pointer items-center gap-2 text-sm font-medium">
                            <Checkbox
                              checked={allChecked}
                              onCheckedChange={(next) => {
                                const others = field.value.filter(
                                  (name) => !groupValues.includes(name)
                                )
                                field.onChange(next ? [...others, ...groupValues] : others)
                              }}
                            />
                            {group.label}
                          </label>
                          <div className="mt-2 grid gap-2 pl-6 sm:grid-cols-2">
                            {group.items.map((item) => (
                              <label
                                key={item.name}
                                className="flex cursor-pointer items-center gap-2 text-sm text-muted-foreground"
                              >
                                <Checkbox
                                  checked={field.value.includes(item.name)}
                                  onCheckedChange={(next) => {
                                    field.onChange(
                                      next
                                        ? [...field.value, item.name]
                                        : field.value.filter((name) => name !== item.name)
                                    )
                                  }}
                                />
                                {item.label}
                              </label>
                            ))}
                          </div>
                        </div>
                      )
                    })}
                  </div>
                )}
              />
            )}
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

export default function RolesPage() {
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [sheetOpen, setSheetOpen] = React.useState(false)
  const [editing, setEditing] = React.useState<Role | null>(null)
  const [deleteTarget, setDeleteTarget] = React.useState<Role | null>(null)

  const rolesQuery = useQuery({ queryKey: ["roles"], queryFn: fetchRoles })

  const permissionsQuery = useQuery({
    queryKey: ["permissions"],
    queryFn: fetchPermissions,
    enabled: can("permissions.view"),
  })

  const deleteMutation = useMutation({
    mutationFn: (role: Role) => deleteRole(role.id),
    onSuccess: () => {
      toast.success("角色已删除")
      void queryClient.invalidateQueries({ queryKey: ["roles"] })
      setDeleteTarget(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "删除失败，请稍后重试")
    },
  })

  const columns = React.useMemo<DataTableColumn<Role>[]>(
    () => [
      { accessorKey: "name", header: "角色名称" },
      {
        id: "permissions",
        header: "权限数量",
        cell: ({ row }) => row.original.permissions?.length ?? 0,
      },
      {
        id: "users_count",
        header: "员工数",
        cell: ({ row }) => row.original.users_count ?? 0,
      },
      {
        id: "actions",
        header: "操作",
        cell: ({ row }) => (
          <div className="flex items-center gap-1">
            {can("roles.update") && (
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
            )}
            {can("roles.delete") && !row.original.is_protected && (
              <Button
                type="button"
                variant="ghost"
                size="sm"
                className="text-destructive"
                onClick={() => setDeleteTarget(row.original)}
              >
                删除
              </Button>
            )}
          </div>
        ),
      },
    ],
    [can]
  )

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-end justify-between gap-2">
        <div>
          <h1 className="font-heading text-lg font-semibold">角色权限</h1>
          <p className="mt-1 text-sm text-muted-foreground">
            配置角色及其可访问的功能权限，菜单与接口权限同步生效
          </p>
        </div>
        {can("roles.create") && (
          <Button
            type="button"
            onClick={() => {
              setEditing(null)
              setSheetOpen(true)
            }}
          >
            <PlusIcon data-icon="inline-start" />
            新增角色
          </Button>
        )}
      </div>

      <DataTable
        columns={columns}
        data={rolesQuery.data ?? []}
        getRowId={(row) => String(row.id)}
        loading={rolesQuery.isLoading}
        error={rolesQuery.isError ? rolesQuery.error.message : null}
        onRetry={() => void rolesQuery.refetch()}
        emptyTitle="暂无角色"
      />

      <RoleFormSheet
        open={sheetOpen}
        onOpenChange={setSheetOpen}
        role={editing}
        permissions={permissionsQuery.data?.permissions ?? []}
        canViewPermissions={can("permissions.view")}
      />

      <ConfirmDialog
        open={Boolean(deleteTarget)}
        onOpenChange={(open) => {
          if (!open) setDeleteTarget(null)
        }}
        title="确认删除该角色？"
        description={`删除后「${deleteTarget?.name ?? ""}」将无法恢复，请确认该角色下已无员工。`}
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
