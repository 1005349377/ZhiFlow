"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { Loader2Icon } from "lucide-react"
import { Controller, useForm, useWatch } from "react-hook-form"
import { toast } from "sonner"
import { z } from "zod"

import { DatePicker } from "@/components/shared/date-picker"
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
import { ApiError } from "@/lib/api"
import { SERVICE_CATEGORY_OPTIONS, caseTypeFieldLabels } from "@/lib/constants"
import { fetchCustomers } from "@/services/customers"
import { createIpCase, fetchIpCase, updateIpCase } from "@/services/ip-cases"
import { fetchOptions } from "@/services/options"
import { fetchOrder, fetchOrders } from "@/services/orders"
import type { IpCase } from "@/types/api"

const caseSchema = z.object({
  case_type: z.string().min(1, "请选择案件类型"),
  customer_id: z.string().refine((value) => value !== "none" && value !== "", "请选择客户"),
  order_id: z.string(),
  order_item_id: z.string(),
  case_name: z.string().trim().min(1, "请输入案件名称").max(200, "案件名称不能超过 200 个字符"),
  applicant_name: z.string(),
  application_no: z.string(),
  category_or_class: z.string(),
  jurisdiction: z.string(),
  filing_date: z.string(),
  handler_user_id: z.string(),
  owner_user_id: z.string(),
  next_deadline_at: z.string(),
  remark: z.string(),
})

type CaseFormValues = z.infer<typeof caseSchema>

export interface CaseFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  ipCase?: IpCase | null
  /** 预设客户（客户详情页新建案件使用） */
  customerId?: number
  customerLabel?: string
  onSaved?: (ipCase: IpCase) => void
}

export function CaseFormSheet({
  open,
  onOpenChange,
  ipCase,
  customerId,
  customerLabel,
  onSaved,
}: CaseFormSheetProps) {
  const queryClient = useQueryClient()
  const isEdit = Boolean(ipCase)
  const fixedCustomer = Boolean(customerId) && !ipCase

  const {
    register,
    control,
    handleSubmit,
    reset,
    setValue,
    formState: { errors },
  } = useForm<CaseFormValues>({
    resolver: zodResolver(caseSchema),
    defaultValues: {
      case_type: "trademark",
      customer_id: fixedCustomer ? String(customerId) : "none",
      order_id: "none",
      order_item_id: "none",
      case_name: "",
      applicant_name: "",
      application_no: "",
      category_or_class: "",
      jurisdiction: "",
      filing_date: "",
      handler_user_id: "none",
      owner_user_id: "none",
      next_deadline_at: "",
      remark: "",
    },
  })

  const caseType = useWatch({ control, name: "case_type" }) || "trademark"
  const selectedCustomerId = useWatch({ control, name: "customer_id" })
  const selectedOrderId = useWatch({ control, name: "order_id" })
  const labels = caseTypeFieldLabels(caseType)

  const optionsQuery = useQuery({
    queryKey: ["options"],
    queryFn: fetchOptions,
    enabled: open,
  })

  const customersQuery = useQuery({
    queryKey: ["customers", { forCase: true }],
    queryFn: () => fetchCustomers({ per_page: 100 }),
    enabled: open && !fixedCustomer && !ipCase,
  })

  const ordersQuery = useQuery({
    queryKey: ["orders", { forCase: selectedCustomerId }],
    queryFn: () => fetchOrders({ customer_id: Number(selectedCustomerId), per_page: 100 }),
    enabled: open && !isEdit && selectedCustomerId !== "none" && selectedCustomerId !== "",
  })

  const orderDetailQuery = useQuery({
    queryKey: ["order", selectedOrderId],
    queryFn: () => fetchOrder(Number(selectedOrderId)),
    enabled: open && !isEdit && selectedOrderId !== "none" && selectedOrderId !== "",
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      case_type: ipCase?.case_type ?? "trademark",
      customer_id: fixedCustomer
        ? String(customerId)
        : String(ipCase?.customer_id ?? "none"),
      order_id: "none",
      order_item_id: "none",
      case_name: ipCase?.case_name ?? "",
      applicant_name: ipCase?.applicant_name ?? "",
      application_no: ipCase?.application_no ?? "",
      category_or_class: ipCase?.category_or_class ?? "",
      jurisdiction: ipCase?.jurisdiction ?? "",
      filing_date: ipCase?.filing_date ?? "",
      handler_user_id: String(ipCase?.handler_user_id ?? "none"),
      owner_user_id: String(ipCase?.owner_user_id ?? "none"),
      next_deadline_at: "",
      remark: ipCase?.remark ?? "",
    })
  }, [open, ipCase, customerId, fixedCustomer, reset])

  const mutation = useMutation({
    mutationFn: (values: CaseFormValues) => {
      const base = {
        case_type: values.case_type,
        customer_id: Number(values.customer_id),
        case_name: values.case_name,
        applicant_name: values.applicant_name || null,
        application_no: values.application_no || null,
        category_or_class: values.category_or_class || null,
        jurisdiction: values.jurisdiction || null,
        filing_date: values.filing_date || null,
        handler_user_id: values.handler_user_id === "none" ? null : Number(values.handler_user_id),
        owner_user_id: values.owner_user_id === "none" ? null : Number(values.owner_user_id),
        remark: values.remark || null,
      }

      if (ipCase) {
        return updateIpCase(ipCase.id, base)
      }

      return createIpCase({
        ...base,
        order_id: values.order_id === "none" ? null : Number(values.order_id),
        order_item_id: values.order_item_id === "none" ? null : Number(values.order_item_id),
        next_deadline_at: values.next_deadline_at || null,
      })
    },
    onSuccess: (saved) => {
      toast.success(isEdit ? "案件已更新" : "案件创建成功")
      void queryClient.invalidateQueries({ queryKey: ["ip-cases"] })
      void queryClient.invalidateQueries({ queryKey: ["ip-case", saved.id] })
      void queryClient.invalidateQueries({ queryKey: ["ip-case-deadlines"] })
      void queryClient.invalidateQueries({ queryKey: ["customer", saved.customer_id] })
      onSaved?.(saved)
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  const customers = customersQuery.data?.items ?? []
  const users = optionsQuery.data?.users ?? []
  const orders = ordersQuery.data?.items ?? []
  const orderItems = orderDetailQuery.data?.items ?? []
  const fixedCustomerName = customerLabel ?? ipCase?.customer?.name ?? "当前客户"

  // 编辑时若需展示客户名称，单独加载
  const editCaseQuery = useQuery({
    queryKey: ["ip-case", ipCase?.id],
    queryFn: () => fetchIpCase(Number(ipCase?.id)),
    enabled: open && Boolean(ipCase?.id),
    initialData: ipCase ?? undefined,
  })

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
        <SheetHeader>
          <SheetTitle>{isEdit ? "编辑案件" : "新增案件"}</SheetTitle>
          <SheetDescription>
            {isEdit
              ? "修改案件基础信息；状态、期限与来源订单请在案件详情中操作"
              : "登记商标、专利、版权等案件基础信息，可关联客户订单与订单明细"}
          </SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.case_type)}>
              <FieldLabel htmlFor="case-type">案件类型</FieldLabel>
              <Controller
                control={control}
                name="case_type"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="case-type" className="w-full">
                      <SelectValue placeholder="请选择案件类型" />
                    </SelectTrigger>
                    <SelectContent>
                      {SERVICE_CATEGORY_OPTIONS.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                          {option.label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
              <FieldError errors={[errors.case_type]} />
            </Field>

            <Field data-invalid={Boolean(errors.customer_id)}>
              <FieldLabel htmlFor="case-customer">客户</FieldLabel>
              {fixedCustomer || ipCase ? (
                <Input
                  id="case-customer"
                  value={fixedCustomerName}
                  disabled
                  readOnly
                />
              ) : (
                <Controller
                  control={control}
                  name="customer_id"
                  render={({ field }) => (
                    <Select
                      value={field.value}
                      onValueChange={(value) => {
                        field.onChange(value)
                        setValue("order_id", "none")
                        setValue("order_item_id", "none")
                      }}
                    >
                      <SelectTrigger id="case-customer" className="w-full">
                        <SelectValue placeholder="请选择客户" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="none">请选择客户</SelectItem>
                        {customers.map((customer) => (
                          <SelectItem key={customer.id} value={String(customer.id)}>
                            {customer.name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  )}
                />
              )}
              <FieldError errors={[errors.customer_id]} />
            </Field>
          </div>

          {!isEdit && (
            <div className="grid gap-4 sm:grid-cols-2">
              <Field>
                <FieldLabel htmlFor="case-order">关联订单（可选）</FieldLabel>
                <Controller
                  control={control}
                  name="order_id"
                  render={({ field }) => (
                    <Select
                      value={field.value}
                      onValueChange={(value) => {
                        field.onChange(value)
                        setValue("order_item_id", "none")
                      }}
                    >
                      <SelectTrigger id="case-order" className="w-full">
                        <SelectValue placeholder="不关联订单" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="none">不关联订单</SelectItem>
                        {orders.map((order) => (
                          <SelectItem key={order.id} value={String(order.id)}>
                            {order.order_no}（{order.status_label}）
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  )}
                />
              </Field>

              <Field>
                <FieldLabel htmlFor="case-order-item">关联订单明细（可选）</FieldLabel>
                <Controller
                  control={control}
                  name="order_item_id"
                  render={({ field }) => (
                    <Select
                      value={field.value}
                      onValueChange={field.onChange}
                      disabled={selectedOrderId === "none" || selectedOrderId === ""}
                    >
                      <SelectTrigger id="case-order-item" className="w-full">
                        <SelectValue placeholder="不关联订单明细" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="none">不关联订单明细</SelectItem>
                        {orderItems.map((item) => (
                          <SelectItem key={item.id} value={String(item.id)}>
                            {item.item_name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  )}
                />
              </Field>
            </div>
          )}

          <Field data-invalid={Boolean(errors.case_name)}>
            <FieldLabel htmlFor="case-name">案件名称</FieldLabel>
            <Input
              id="case-name"
              placeholder="如：某某公司商标注册申请"
              aria-invalid={Boolean(errors.case_name)}
              {...register("case_name")}
            />
            <FieldError errors={[errors.case_name]} />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="case-applicant">申请主体</FieldLabel>
              <Input
                id="case-applicant"
                placeholder="申请人/权利人名称"
                {...register("applicant_name")}
              />
            </Field>

            <Field>
              <FieldLabel htmlFor="case-application-no">{labels.applicationNo}</FieldLabel>
              <Input id="case-application-no" {...register("application_no")} />
            </Field>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="case-category">{labels.categoryOrClass}</FieldLabel>
              <Input id="case-category" {...register("category_or_class")} />
            </Field>

            <Field>
              <FieldLabel htmlFor="case-jurisdiction">{labels.jurisdiction}</FieldLabel>
              <Input id="case-jurisdiction" {...register("jurisdiction")} />
            </Field>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="case-filing-date">申请/登记日期</FieldLabel>
              <Controller
                control={control}
                name="filing_date"
                render={({ field }) => (
                  <DatePicker
                    id="case-filing-date"
                    value={field.value || null}
                    onChange={(value) => field.onChange(value ?? "")}
                    placeholder="可选"
                  />
                )}
              />
            </Field>

            {!isEdit && (
              <Field>
                <FieldLabel htmlFor="case-deadline">下一期限（可选）</FieldLabel>
                <Controller
                  control={control}
                  name="next_deadline_at"
                  render={({ field }) => (
                    <DatePicker
                      id="case-deadline"
                      value={field.value || null}
                      onChange={(value) => field.onChange(value ?? "")}
                      placeholder="如答复期限、续展期限"
                    />
                  )}
                />
              </Field>
            )}
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="case-handler">经办人</FieldLabel>
              <Controller
                control={control}
                name="handler_user_id"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="case-handler" className="w-full">
                      <SelectValue placeholder="可选" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">暂不指定</SelectItem>
                      {users.map((user) => (
                        <SelectItem key={user.id} value={String(user.id)}>
                          {user.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>

            <Field>
              <FieldLabel htmlFor="case-owner">负责人</FieldLabel>
              <Controller
                control={control}
                name="owner_user_id"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="case-owner" className="w-full">
                      <SelectValue placeholder="默认当前用户" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">默认当前用户</SelectItem>
                      {users.map((user) => (
                        <SelectItem key={user.id} value={String(user.id)}>
                          {user.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>
          </div>

          {isEdit && editCaseQuery.data?.next_deadline_at && (
            <p className="text-xs text-muted-foreground">
              当前下一期限请在案件详情中使用「调整期限」修改，以保证期限变更留痕。
            </p>
          )}

          <Field>
            <FieldLabel htmlFor="case-remark">备注</FieldLabel>
            <Textarea id="case-remark" rows={3} {...register("remark")} />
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
