"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { Loader2Icon } from "lucide-react"
import { Controller, useForm, useWatch } from "react-hook-form"
import { toast } from "sonner"
import { z } from "zod"

import { RegionCascader } from "@/components/shared/region-cascader"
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
import { Textarea } from "@/components/ui/textarea"
import { useAuth } from "@/hooks/use-auth"
import { ApiError } from "@/lib/api"
import { CUSTOMER_TYPE_OPTIONS } from "@/lib/constants"
import { fetchCustomerTags } from "@/services/customer-tags"
import { createCustomer, updateCustomer, type CustomerPayload } from "@/services/customers"
import { fetchOptions } from "@/services/options"
import type { Customer } from "@/types/api"

const customerSchema = z.object({
  name: z.string().trim().min(1, "请输入客户名称").max(200, "客户名称不能超过 200 个字符"),
  customer_type: z.enum(["company", "individual"]),
  level: z.string(),
  source: z.string(),
  industry: z.string(),
  phone: z.string(),
  email: z.string().trim().email("邮箱格式不正确").or(z.literal("")),
  credit_code: z.string(),
  owner_user_id: z.string(),
  department_id: z.string(),
  province_code: z.string(),
  city_code: z.string(),
  district_code: z.string(),
  address: z.string(),
  remark: z.string(),
  tag_ids: z.array(z.number()),
})

type CustomerFormValues = z.infer<typeof customerSchema>

export interface CustomerFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  customer: Customer | null
  onSaved?: (customer: Customer) => void
}

const FALLBACK_LEVELS = [
  { value: "normal", label: "普通" },
  { value: "important", label: "重点" },
  { value: "vip", label: "VIP" },
]

export function CustomerFormSheet({
  open,
  onOpenChange,
  customer,
  onSaved,
}: CustomerFormSheetProps) {
  const { can, user } = useAuth()
  const queryClient = useQueryClient()
  const isEdit = Boolean(customer)

  const {
    register,
    control,
    handleSubmit,
    reset,
    setValue,
    formState: { errors },
  } = useForm<CustomerFormValues>({
    resolver: zodResolver(customerSchema),
    defaultValues: {
      name: "",
      customer_type: "company",
      level: "normal",
      source: "",
      industry: "",
      phone: "",
      email: "",
      credit_code: "",
      owner_user_id: "none",
      department_id: "none",
      province_code: "none",
      city_code: "none",
      district_code: "none",
      address: "",
      remark: "",
      tag_ids: [],
    },
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      name: customer?.name ?? "",
      customer_type: customer?.customer_type ?? "company",
      level: customer?.level ?? "normal",
      source: customer?.source ?? "",
      industry: customer?.industry ?? "",
      phone: customer?.phone ?? "",
      email: customer?.email ?? "",
      credit_code: customer?.credit_code ?? "",
      owner_user_id: customer?.owner_user_id
        ? String(customer.owner_user_id)
        : customer
          ? "none"
          : user
            ? String(user.id)
            : "none",
      department_id: customer?.department_id ? String(customer.department_id) : "none",
      province_code: customer?.province_code ?? "none",
      city_code: customer?.city_code ?? "none",
      district_code: customer?.district_code ?? "none",
      address: customer?.address ?? "",
      remark: customer?.remark ?? "",
      tag_ids: customer?.tags?.map((tag) => tag.id) ?? [],
    })
  }, [open, customer, user, reset])

  const optionsQuery = useQuery({
    queryKey: ["options"],
    queryFn: fetchOptions,
    enabled: open,
  })

  const tagsQuery = useQuery({
    queryKey: ["customer-tags"],
    queryFn: () => fetchCustomerTags(),
    enabled: open && can("customer-tags.view"),
  })

  const provinceCode = useWatch({ control, name: "province_code" })
  const cityCode = useWatch({ control, name: "city_code" })
  const districtCode = useWatch({ control, name: "district_code" })

  const mutation = useMutation({
    mutationFn: async (values: CustomerFormValues) => {
      const hasRegionCodes = Boolean(
        customer?.province_code || customer?.city_code || customer?.district_code
      )
      const hasRegionSelection = [
        values.province_code,
        values.city_code,
        values.district_code,
      ].some((value) => value !== "none")
      const regionPayload =
        hasRegionCodes || hasRegionSelection
          ? {
              province_code: values.province_code === "none" ? null : values.province_code,
              city_code: values.city_code === "none" ? null : values.city_code,
              district_code:
                values.district_code === "none" ? null : values.district_code,
            }
          : {}

      const payload: CustomerPayload = {
        name: values.name,
        customer_type: values.customer_type,
        level: values.level || null,
        source: values.source || null,
        industry: values.industry || null,
        phone: values.phone || null,
        email: values.email || null,
        credit_code: values.credit_code || null,
        address: values.address || null,
        remark: values.remark || null,
        owner_user_id:
          values.owner_user_id === "none" ? null : Number(values.owner_user_id),
        department_id:
          values.department_id === "none" ? null : Number(values.department_id),
        tag_ids: values.tag_ids,
        ...regionPayload,
      }

      if (customer) {
        const updated = await updateCustomer(customer.id, payload)
        return { customer: updated, duplicateName: false }
      }

      const response = await createCustomer(payload)
      return {
        customer: response.data,
        duplicateName: Boolean(response.meta?.duplicate_name),
      }
    },
    onSuccess: (result) => {
      if (result.duplicateName) {
        toast.warning("已存在同名客户，已按新客户创建")
      } else {
        toast.success(isEdit ? "客户信息已更新" : "客户创建成功")
      }
      void queryClient.invalidateQueries({ queryKey: ["customers"] })
      if (customer) {
        void queryClient.invalidateQueries({ queryKey: ["customer", customer.id] })
      }
      onSaved?.(result.customer)
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  const options = optionsQuery.data
  const levelOptions = options?.dictionaries.customer_level ?? FALLBACK_LEVELS
  const sourceOptions = options?.dictionaries.customer_source ?? []
  const tags = (tagsQuery.data ?? []).filter((tag) => tag.status === "active")
  const canAssign = can("customers.assign")
  const legacyRegionNames =
    customer &&
    !customer.province_code &&
    !customer.city_code &&
    !customer.district_code
      ? {
          province: customer.province,
          city: customer.city,
          district: customer.district,
        }
      : undefined

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
        <SheetHeader>
          <SheetTitle>{isEdit ? "编辑客户" : "新增客户"}</SheetTitle>
          <SheetDescription>
            {isEdit ? "修改客户资料、负责人与标签" : "录入客户基础信息，客户编号将自动生成"}
          </SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <Field data-invalid={Boolean(errors.name)}>
            <FieldLabel htmlFor="customer-name">客户名称</FieldLabel>
            <Input
              id="customer-name"
              aria-invalid={Boolean(errors.name)}
              {...register("name")}
            />
            <FieldError errors={[errors.name]} />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="customer-type">客户类型</FieldLabel>
              <Controller
                control={control}
                name="customer_type"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="customer-type" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {CUSTOMER_TYPE_OPTIONS.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                          {option.label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>

            <Field>
              <FieldLabel htmlFor="customer-level">客户等级</FieldLabel>
              <Controller
                control={control}
                name="level"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="customer-level" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {levelOptions.map((option) => (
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

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="customer-source">客户来源</FieldLabel>
              <Controller
                control={control}
                name="source"
                render={({ field }) => (
                  <Select value={field.value || "none"} onValueChange={field.onChange}>
                    <SelectTrigger id="customer-source" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">未填写</SelectItem>
                      {sourceOptions.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                          {option.label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>

            <Field>
              <FieldLabel htmlFor="customer-industry">所属行业</FieldLabel>
              <Input id="customer-industry" {...register("industry")} />
            </Field>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="customer-owner">负责人</FieldLabel>
              <Controller
                control={control}
                name="owner_user_id"
                render={({ field }) => (
                  <Select
                    value={field.value}
                    onValueChange={field.onChange}
                    disabled={isEdit && !canAssign}
                  >
                    <SelectTrigger id="customer-owner" className="w-full">
                      <SelectValue placeholder="请选择负责人" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">未分配</SelectItem>
                      {(options?.users ?? []).map((option) => (
                        <SelectItem key={option.id} value={String(option.id)}>
                          {option.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
              {isEdit && !canAssign && (
                <p className="text-xs text-muted-foreground">当前账号无变更负责人权限</p>
              )}
            </Field>

            <Field>
              <FieldLabel htmlFor="customer-department">所属部门</FieldLabel>
              <Controller
                control={control}
                name="department_id"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="customer-department" className="w-full">
                      <SelectValue placeholder="请选择部门" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">未分配</SelectItem>
                      {(options?.departments ?? []).map((department) => (
                        <SelectItem key={department.id} value={String(department.id)}>
                          {department.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="customer-phone">联系电话</FieldLabel>
              <Input id="customer-phone" {...register("phone")} />
            </Field>
            <Field data-invalid={Boolean(errors.email)}>
              <FieldLabel htmlFor="customer-email">邮箱</FieldLabel>
              <Input
                id="customer-email"
                type="email"
                aria-invalid={Boolean(errors.email)}
                {...register("email")}
              />
              <FieldError errors={[errors.email]} />
            </Field>
          </div>

          <RegionCascader
            active={open}
            idPrefix="customer"
            value={{
              province_code: provinceCode === "none" ? null : provinceCode,
              city_code: cityCode === "none" ? null : cityCode,
              district_code: districtCode === "none" ? null : districtCode,
            }}
            onChange={(next) => {
              setValue("province_code", next.province_code ?? "none")
              setValue("city_code", next.city_code ?? "none")
              setValue("district_code", next.district_code ?? "none")
            }}
            fallbackNames={legacyRegionNames}
          />

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="customer-credit-code">统一社会信用代码</FieldLabel>
              <Input id="customer-credit-code" {...register("credit_code")} />
            </Field>
            <Field>
              <FieldLabel htmlFor="customer-address">联系地址</FieldLabel>
              <Input id="customer-address" {...register("address")} />
            </Field>
          </div>

          {can("customer-tags.view") && (
            <Field>
              <FieldLabel>客户标签</FieldLabel>
              <Controller
                control={control}
                name="tag_ids"
                render={({ field }) => (
                  <div className="flex flex-wrap gap-3 rounded-lg border p-3">
                    {tags.length === 0 ? (
                      <span className="text-sm text-muted-foreground">暂无可用标签</span>
                    ) : (
                      tags.map((tag) => {
                        const checked = field.value.includes(tag.id)
                        return (
                          <label
                            key={tag.id}
                            className="flex cursor-pointer items-center gap-2 text-sm"
                          >
                            <Checkbox
                              checked={checked}
                              onCheckedChange={(next) => {
                                field.onChange(
                                  next
                                    ? [...field.value, tag.id]
                                    : field.value.filter((id) => id !== tag.id)
                                )
                              }}
                            />
                            {tag.name}
                          </label>
                        )
                      })
                    )}
                  </div>
                )}
              />
            </Field>
          )}

          <Field>
            <FieldLabel htmlFor="customer-remark">备注</FieldLabel>
            <Textarea id="customer-remark" rows={3} {...register("remark")} />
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
