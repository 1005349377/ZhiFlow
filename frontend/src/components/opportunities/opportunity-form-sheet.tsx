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
import { useAuth } from "@/hooks/use-auth"
import { ApiError } from "@/lib/api"
import { SERVICE_TYPE_OPTIONS } from "@/lib/constants"
import { fetchCustomer, fetchCustomers } from "@/services/customers"
import { createOpportunity, updateOpportunity } from "@/services/opportunities"
import { fetchOpportunityStages } from "@/services/opportunity-stages"
import { fetchOptions } from "@/services/options"
import type { Opportunity } from "@/types/api"

const opportunitySchema = z.object({
  customer_id: z.string().refine((value) => value !== "none" && value !== "", "请选择客户"),
  contact_id: z.string(),
  name: z.string().trim().min(1, "请输入商机名称").max(200, "商机名称不能超过 200 个字符"),
  service_type: z.string().min(1, "请选择服务类型"),
  amount: z
    .string()
    .trim()
    .refine(
      (value) => value !== "" && !Number.isNaN(Number(value)) && Number(value) >= 0,
      "请输入大于等于 0 的金额"
    ),
  probability: z
    .string()
    .trim()
    .refine(
      (value) => /^\d+$/.test(value) && Number(value) >= 0 && Number(value) <= 100,
      "请输入 0-100 的整数"
    ),
  stage: z.string().refine((value) => value !== "none" && value !== "", "请选择商机阶段"),
  expected_close_date: z.string(),
  owner_user_id: z.string().refine((value) => value !== "none" && value !== "", "请选择负责人"),
  remark: z.string(),
})

type OpportunityFormValues = z.infer<typeof opportunitySchema>

export interface OpportunityFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  opportunity?: Opportunity | null
  /** 预设客户（客户详情页新建商机使用） */
  customerId?: number
  customerLabel?: string
  onSaved?: (opportunity: Opportunity) => void
}

export function OpportunityFormSheet({
  open,
  onOpenChange,
  opportunity,
  customerId,
  customerLabel,
  onSaved,
}: OpportunityFormSheetProps) {
  const { user } = useAuth()
  const queryClient = useQueryClient()
  const isEdit = Boolean(opportunity)

  const {
    register,
    control,
    handleSubmit,
    reset,
    setValue,
    formState: { errors },
  } = useForm<OpportunityFormValues>({
    resolver: zodResolver(opportunitySchema),
    defaultValues: {
      customer_id: "none",
      contact_id: "none",
      name: "",
      service_type: "trademark",
      amount: "0",
      probability: "10",
      stage: "none",
      expected_close_date: "",
      owner_user_id: "none",
      remark: "",
    },
  })

  const optionsQuery = useQuery({
    queryKey: ["options"],
    queryFn: fetchOptions,
    enabled: open,
  })

  const stagesQuery = useQuery({
    queryKey: ["opportunity-stages", { status: "active" }],
    queryFn: () => fetchOpportunityStages({ status: "active" }),
    enabled: open,
  })

  const customersQuery = useQuery({
    queryKey: ["customers", { forOpportunity: true }],
    queryFn: () => fetchCustomers({ per_page: 100 }),
    enabled: open && !customerId && !opportunity,
  })

  const activeStages = React.useMemo(
    () => stagesQuery.data ?? [],
    [stagesQuery.data]
  )
  const creatableStages = React.useMemo(
    () => activeStages.filter((stage) => !stage.is_won && !stage.is_lost),
    [activeStages]
  )

  const selectedCustomerId = useWatch({ control, name: "customer_id" })
  const currentStage = useWatch({ control, name: "stage" })
  const hasCustomer = selectedCustomerId !== "none" && selectedCustomerId !== ""

  const customerDetailQuery = useQuery({
    queryKey: ["customer", Number(selectedCustomerId)],
    queryFn: () => fetchCustomer(Number(selectedCustomerId)),
    enabled: open && hasCustomer,
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      customer_id: String(customerId ?? opportunity?.customer_id ?? "none"),
      contact_id: opportunity?.contact_id ? String(opportunity.contact_id) : "none",
      name: opportunity?.name ?? "",
      service_type: opportunity?.service_type ?? "trademark",
      amount: opportunity ? String(Number(opportunity.amount)) : "0",
      probability: String(opportunity?.probability ?? 10),
      stage: opportunity?.stage ?? "none",
      expected_close_date: opportunity?.expected_close_date ?? "",
      owner_user_id: String(opportunity?.owner_user_id ?? user?.id ?? "none"),
      remark: opportunity?.remark ?? "",
    })
  }, [open, opportunity, customerId, user, reset])

  React.useEffect(() => {
    if (!open || opportunity) return
    if (currentStage !== "none") return
    const firstStage = creatableStages[0]
    if (firstStage) {
      setValue("stage", firstStage.code)
    }
  }, [open, opportunity, creatableStages, currentStage, setValue])

  const mutation = useMutation({
    mutationFn: (values: OpportunityFormValues) => {
      const basePayload = {
        customer_id: Number(values.customer_id),
        contact_id: values.contact_id === "none" ? null : Number(values.contact_id),
        name: values.name,
        service_type: values.service_type,
        amount: Number(values.amount),
        probability: Number(values.probability),
        expected_close_date: values.expected_close_date || null,
        owner_user_id: Number(values.owner_user_id),
        remark: values.remark || null,
      }

      if (opportunity) {
        return updateOpportunity(opportunity.id, basePayload)
      }

      return createOpportunity({
        ...basePayload,
        stage: values.stage,
      })
    },
    onSuccess: (saved) => {
      toast.success(isEdit ? "商机已更新" : "商机创建成功")
      void queryClient.invalidateQueries({ queryKey: ["opportunities"] })
      void queryClient.invalidateQueries({ queryKey: ["opportunity", saved.id] })
      void queryClient.invalidateQueries({ queryKey: ["customer", saved.customer_id] })
      onSaved?.(saved)
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  const serviceTypes = optionsQuery.data?.dictionaries.service_type?.length
    ? optionsQuery.data.dictionaries.service_type
    : SERVICE_TYPE_OPTIONS
  const users = optionsQuery.data?.users ?? []
  const contacts = customerDetailQuery.data?.contacts ?? []
  const customers = customersQuery.data?.items ?? []
  const fixedCustomerLabel =
    customerLabel ?? customerDetailQuery.data?.name ?? opportunity?.customer?.name ?? "当前客户"
  const fixedCustomer = Boolean(customerId || opportunity)

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>{isEdit ? "编辑商机" : "新增商机"}</SheetTitle>
          <SheetDescription>
            {isEdit
              ? "修改商机基础信息，阶段变更请使用「变更阶段」操作"
              : "录入商机信息，商机编号将自动生成"}
          </SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <Field data-invalid={Boolean(errors.customer_id)}>
            <FieldLabel htmlFor="opportunity-customer">所属客户</FieldLabel>
            {fixedCustomer ? (
              <Input id="opportunity-customer" value={fixedCustomerLabel} disabled readOnly />
            ) : (
              <Controller
                control={control}
                name="customer_id"
                render={({ field }) => (
                  <Select
                    value={field.value}
                    onValueChange={(value) => {
                      field.onChange(value)
                      setValue("contact_id", "none")
                    }}
                  >
                    <SelectTrigger id="opportunity-customer" className="w-full">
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

          <Field>
            <FieldLabel htmlFor="opportunity-name">商机名称</FieldLabel>
            <Input
              id="opportunity-name"
              aria-invalid={Boolean(errors.name)}
              {...register("name")}
            />
            <FieldError errors={[errors.name]} />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="opportunity-service">服务类型</FieldLabel>
              <Controller
                control={control}
                name="service_type"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="opportunity-service" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {serviceTypes.map((option) => (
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
              <FieldLabel htmlFor="opportunity-contact">联系人</FieldLabel>
              <Controller
                control={control}
                name="contact_id"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="opportunity-contact" className="w-full">
                      <SelectValue placeholder="不指定联系人" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">不指定联系人</SelectItem>
                      {contacts.map((contact) => (
                        <SelectItem key={contact.id} value={String(contact.id)}>
                          {contact.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.amount)}>
              <FieldLabel htmlFor="opportunity-amount">预计金额（元）</FieldLabel>
              <Input
                id="opportunity-amount"
                type="number"
                min={0}
                step="0.01"
                aria-invalid={Boolean(errors.amount)}
                {...register("amount")}
              />
              <FieldError errors={[errors.amount]} />
            </Field>

            <Field data-invalid={Boolean(errors.probability)}>
              <FieldLabel htmlFor="opportunity-probability">赢单概率（%）</FieldLabel>
              <Input
                id="opportunity-probability"
                type="number"
                min={0}
                max={100}
                step={1}
                aria-invalid={Boolean(errors.probability)}
                {...register("probability")}
              />
              <FieldError errors={[errors.probability]} />
            </Field>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.stage)}>
              <FieldLabel htmlFor="opportunity-stage">商机阶段</FieldLabel>
              {isEdit ? (
                <Input
                  id="opportunity-stage"
                  value={opportunity?.stage_name ?? opportunity?.stage ?? "-"}
                  disabled
                  readOnly
                />
              ) : (
                <Controller
                  control={control}
                  name="stage"
                  render={({ field }) => (
                    <Select value={field.value} onValueChange={field.onChange}>
                      <SelectTrigger id="opportunity-stage" className="w-full">
                        <SelectValue placeholder="请选择阶段" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="none">请选择阶段</SelectItem>
                        {creatableStages.map((stage) => (
                          <SelectItem key={stage.id} value={stage.code}>
                            {stage.name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  )}
                />
              )}
              <FieldError errors={[errors.stage]} />
            </Field>

            <Field>
              <FieldLabel htmlFor="opportunity-expected">预计成交日期</FieldLabel>
              <Controller
                control={control}
                name="expected_close_date"
                render={({ field }) => (
                  <DatePicker
                    id="opportunity-expected"
                    value={field.value || null}
                    onChange={(value) => field.onChange(value ?? "")}
                    placeholder="可选"
                  />
                )}
              />
            </Field>
          </div>

          <Field data-invalid={Boolean(errors.owner_user_id)}>
            <FieldLabel htmlFor="opportunity-owner">负责人</FieldLabel>
            <Controller
              control={control}
              name="owner_user_id"
              render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="opportunity-owner" className="w-full">
                    <SelectValue placeholder="请选择负责人" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="none">请选择负责人</SelectItem>
                    {users.map((option) => (
                      <SelectItem key={option.id} value={String(option.id)}>
                        {option.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
            />
            <FieldError errors={[errors.owner_user_id]} />
          </Field>

          <Field>
            <FieldLabel htmlFor="opportunity-remark">备注</FieldLabel>
            <Textarea id="opportunity-remark" rows={3} {...register("remark")} />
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
