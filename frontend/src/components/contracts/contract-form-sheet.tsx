"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { format } from "date-fns"
import { Loader2Icon, PlusIcon, Trash2Icon } from "lucide-react"
import { Controller, useFieldArray, useForm, useWatch } from "react-hook-form"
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
import { formatMoney } from "@/lib/constants"
import { createContract, updateContract } from "@/services/contracts"
import { fetchCustomers } from "@/services/customers"
import { fetchOptions } from "@/services/options"
import { fetchQuotes } from "@/services/quotes"
import type { Contract } from "@/types/api"

const contractItemSchema = z.object({
  service_item_id: z.string(),
  item_name: z.string().trim().min(1, "请输入项目名称").max(200, "项目名称不能超过 200 个字符"),
  quantity: z
    .string()
    .trim()
    .refine(
      (value) => value !== "" && !Number.isNaN(Number(value)) && Number(value) > 0,
      "数量必须大于 0"
    ),
  unit_price: z
    .string()
    .trim()
    .refine(
      (value) => value !== "" && !Number.isNaN(Number(value)) && Number(value) >= 0,
      "单价不能小于 0"
    ),
  description: z.string(),
})

const contractSchema = z
  .object({
    customer_id: z.string().refine((value) => value !== "none" && value !== "", "请选择客户"),
    quote_id: z.string(),
    name: z.string().trim().min(1, "请输入合同名称").max(200, "合同名称不能超过 200 个字符"),
    sign_date: z.string(),
    start_date: z.string(),
    end_date: z.string(),
    owner_user_id: z.string(),
    remark: z.string(),
    items: z.array(contractItemSchema).min(1, "请至少添加一条合同明细"),
  })
  .superRefine((values, ctx) => {
    if (values.start_date && values.end_date && values.end_date < values.start_date) {
      ctx.addIssue({
        code: "custom",
        path: ["end_date"],
        message: "结束日期不能早于开始日期",
      })
    }
  })

type ContractFormValues = z.infer<typeof contractSchema>

const EMPTY_ITEM = {
  service_item_id: "none",
  item_name: "",
  quantity: "1",
  unit_price: "0",
  description: "",
}

export interface ContractFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  contract?: Contract | null
  /** 预设客户（客户详情页新建合同使用） */
  customerId?: number
  customerLabel?: string
  onSaved?: (contract: Contract) => void
}

export function ContractFormSheet({
  open,
  onOpenChange,
  contract,
  customerId,
  customerLabel,
  onSaved,
}: ContractFormSheetProps) {
  const queryClient = useQueryClient()
  const isEdit = Boolean(contract)
  const fixedCustomer = Boolean(customerId) && !contract

  const {
    register,
    control,
    handleSubmit,
    reset,
    setValue,
    formState: { errors },
  } = useForm<ContractFormValues>({
    resolver: zodResolver(contractSchema),
    defaultValues: {
      customer_id: "none",
      quote_id: "none",
      name: "",
      sign_date: format(new Date(), "yyyy-MM-dd"),
      start_date: "",
      end_date: "",
      owner_user_id: "none",
      remark: "",
      items: [EMPTY_ITEM],
    },
  })

  const { fields, append, remove } = useFieldArray({ control, name: "items" })

  const optionsQuery = useQuery({
    queryKey: ["options"],
    queryFn: fetchOptions,
    enabled: open,
  })

  const customersQuery = useQuery({
    queryKey: ["customers", { forContract: true }],
    queryFn: () => fetchCustomers({ per_page: 100 }),
    enabled: open && !fixedCustomer,
  })

  const selectedCustomerId = useWatch({ control, name: "customer_id" })
  const hasCustomer = selectedCustomerId !== "none" && selectedCustomerId !== ""

  const quotesQuery = useQuery({
    queryKey: ["quotes", { forContract: selectedCustomerId }],
    queryFn: () => fetchQuotes({ customer_id: Number(selectedCustomerId), per_page: 100 }),
    enabled: open && hasCustomer,
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      customer_id: String(customerId ?? contract?.customer_id ?? "none"),
      quote_id: String(contract?.quote_id ?? "none"),
      name: contract?.name ?? "",
      sign_date: contract?.sign_date ?? format(new Date(), "yyyy-MM-dd"),
      start_date: contract?.start_date ?? "",
      end_date: contract?.end_date ?? "",
      owner_user_id: String(contract?.owner_user_id ?? "none"),
      remark: contract?.remark ?? "",
      items:
        contract?.items && contract.items.length > 0
          ? contract.items.map((item) => ({
              service_item_id: String(item.service_item_id ?? "none"),
              item_name: item.item_name,
              quantity: String(Number(item.quantity)),
              unit_price: String(Number(item.unit_price)),
              description: item.description ?? "",
            }))
          : [EMPTY_ITEM],
    })
  }, [open, contract, customerId, reset])

  const mutation = useMutation({
    mutationFn: (values: ContractFormValues) => {
      const payload = {
        customer_id: Number(values.customer_id),
        quote_id: values.quote_id === "none" ? null : Number(values.quote_id),
        name: values.name,
        sign_date: values.sign_date || null,
        start_date: values.start_date || null,
        end_date: values.end_date || null,
        owner_user_id: values.owner_user_id === "none" ? null : Number(values.owner_user_id),
        remark: values.remark || null,
        items: values.items.map((item) => ({
          service_item_id:
            item.service_item_id === "none" ? null : Number(item.service_item_id),
          item_name: item.item_name,
          quantity: Number(item.quantity),
          unit_price: Number(item.unit_price),
          description: item.description || null,
        })),
      }

      return contract ? updateContract(contract.id, payload) : createContract(payload)
    },
    onSuccess: (saved) => {
      toast.success(isEdit ? "合同已更新" : "合同创建成功")
      void queryClient.invalidateQueries({ queryKey: ["contracts"] })
      void queryClient.invalidateQueries({ queryKey: ["contract", saved.id] })
      void queryClient.invalidateQueries({ queryKey: ["customer", saved.customer_id] })
      onSaved?.(saved)
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  const watchedItems = useWatch({ control, name: "items" }) ?? []
  const previewTotal = watchedItems.reduce((sum, item) => {
    const quantity = Number(item.quantity) || 0
    const unitPrice = Number(item.unit_price) || 0
    return sum + Math.max(quantity * unitPrice, 0)
  }, 0)

  const customers = customersQuery.data?.items ?? []
  const quotes = quotesQuery.data?.items ?? []
  const users = optionsQuery.data?.users ?? []
  const serviceItems = optionsQuery.data?.service_items ?? []
  const fixedCustomerName =
    customerLabel ?? contract?.customer?.name ?? "当前客户"

  const handleServiceItemChange = (index: number, value: string) => {
    setValue(`items.${index}.service_item_id`, value)
    if (value === "none") return
    const found = serviceItems.find((item) => String(item.id) === value)
    if (!found) return
    setValue(`items.${index}.item_name`, found.name)
    setValue(`items.${index}.unit_price`, String(Number(found.default_price)))
  }

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-3xl">
        <SheetHeader>
          <SheetTitle>{isEdit ? "编辑合同" : "新增合同"}</SheetTitle>
          <SheetDescription>
            {isEdit
              ? "仅草稿状态的合同可编辑，金额由后端按明细重新计算"
              : "填写合同明细，合同总额由后端计算生成"}
          </SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.customer_id)}>
              <FieldLabel htmlFor="contract-customer">客户</FieldLabel>
              {fixedCustomer ? (
                <Input id="contract-customer" value={fixedCustomerName} disabled readOnly />
              ) : (
                <Controller
                  control={control}
                  name="customer_id"
                  render={({ field }) => (
                    <Select
                      value={field.value}
                      onValueChange={(value) => {
                        field.onChange(value)
                        setValue("quote_id", "none")
                      }}
                    >
                      <SelectTrigger id="contract-customer" className="w-full">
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
              <FieldLabel htmlFor="contract-quote">关联报价单</FieldLabel>
              <Controller
                control={control}
                name="quote_id"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="contract-quote" className="w-full">
                      <SelectValue placeholder="可选关联报价单" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">不关联报价单</SelectItem>
                      {quotes.map((quote) => (
                        <SelectItem key={quote.id} value={String(quote.id)}>
                          {quote.quote_no}（{formatMoney(quote.total_amount)}）
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>
          </div>

          <Field data-invalid={Boolean(errors.name)}>
            <FieldLabel htmlFor="contract-name">合同名称</FieldLabel>
            <Input
              id="contract-name"
              aria-invalid={Boolean(errors.name)}
              {...register("name")}
            />
            <FieldError errors={[errors.name]} />
          </Field>

          <div className="grid gap-4 sm:grid-cols-3">
            <Field>
              <FieldLabel htmlFor="contract-sign-date">签约日期</FieldLabel>
              <Controller
                control={control}
                name="sign_date"
                render={({ field }) => (
                  <DatePicker
                    id="contract-sign-date"
                    value={field.value || null}
                    onChange={(value) => field.onChange(value ?? "")}
                    placeholder="请选择签约日期"
                  />
                )}
              />
            </Field>

            <Field data-invalid={Boolean(errors.start_date)}>
              <FieldLabel htmlFor="contract-start-date">开始日期</FieldLabel>
              <Controller
                control={control}
                name="start_date"
                render={({ field }) => (
                  <DatePicker
                    id="contract-start-date"
                    value={field.value || null}
                    onChange={(value) => field.onChange(value ?? "")}
                    placeholder="可选"
                  />
                )}
              />
            </Field>

            <Field data-invalid={Boolean(errors.end_date)}>
              <FieldLabel htmlFor="contract-end-date">结束日期</FieldLabel>
              <Controller
                control={control}
                name="end_date"
                render={({ field }) => (
                  <DatePicker
                    id="contract-end-date"
                    value={field.value || null}
                    onChange={(value) => field.onChange(value ?? "")}
                    placeholder="可选"
                  />
                )}
              />
              <FieldError errors={[errors.end_date]} />
            </Field>
          </div>

          <Field>
            <FieldLabel htmlFor="contract-owner">负责人</FieldLabel>
            <Controller
              control={control}
              name="owner_user_id"
              render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="contract-owner" className="w-full">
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

          <div className="flex flex-col gap-3">
            <div className="flex items-center justify-between">
              <span className="text-sm font-medium">合同明细</span>
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => append(EMPTY_ITEM)}
              >
                <PlusIcon data-icon="inline-start" />
                添加明细
              </Button>
            </div>
            {errors.items?.message && (
              <p className="text-sm text-destructive">{errors.items.message}</p>
            )}

            {fields.map((field, index) => {
              const itemErrors = errors.items?.[index]
              const item = watchedItems[index]
              const quantity = Number(item?.quantity) || 0
              const unitPrice = Number(item?.unit_price) || 0
              const lineAmount = Math.max(quantity * unitPrice, 0)

              return (
                <div key={field.id} className="rounded-lg border p-3">
                  <div className="grid gap-3 sm:grid-cols-12">
                    <Field className="sm:col-span-3">
                      <FieldLabel htmlFor={`contract-item-service-${index}`}>服务项目</FieldLabel>
                      <Controller
                        control={control}
                        name={`items.${index}.service_item_id`}
                        render={({ field: serviceField }) => (
                          <Select
                            value={serviceField.value}
                            onValueChange={(value) =>
                              handleServiceItemChange(index, value)
                            }
                          >
                            <SelectTrigger
                              id={`contract-item-service-${index}`}
                              className="w-full"
                            >
                              <SelectValue placeholder="可选" />
                            </SelectTrigger>
                            <SelectContent>
                              <SelectItem value="none">不关联服务项目</SelectItem>
                              {serviceItems.map((serviceItem) => (
                                <SelectItem
                                  key={serviceItem.id}
                                  value={String(serviceItem.id)}
                                >
                                  {serviceItem.name}
                                </SelectItem>
                              ))}
                            </SelectContent>
                          </Select>
                        )}
                      />
                    </Field>

                    <Field
                      className="sm:col-span-4"
                      data-invalid={Boolean(itemErrors?.item_name)}
                    >
                      <FieldLabel htmlFor={`contract-item-name-${index}`}>项目名称</FieldLabel>
                      <Input
                        id={`contract-item-name-${index}`}
                        aria-invalid={Boolean(itemErrors?.item_name)}
                        {...register(`items.${index}.item_name`)}
                      />
                      <FieldError errors={[itemErrors?.item_name]} />
                    </Field>

                    <Field
                      className="sm:col-span-2"
                      data-invalid={Boolean(itemErrors?.quantity)}
                    >
                      <FieldLabel htmlFor={`contract-item-qty-${index}`}>数量</FieldLabel>
                      <Input
                        id={`contract-item-qty-${index}`}
                        type="number"
                        min={0.01}
                        step="0.01"
                        aria-invalid={Boolean(itemErrors?.quantity)}
                        {...register(`items.${index}.quantity`)}
                      />
                      <FieldError errors={[itemErrors?.quantity]} />
                    </Field>

                    <Field
                      className="sm:col-span-3"
                      data-invalid={Boolean(itemErrors?.unit_price)}
                    >
                      <FieldLabel htmlFor={`contract-item-price-${index}`}>单价</FieldLabel>
                      <Input
                        id={`contract-item-price-${index}`}
                        type="number"
                        min={0}
                        step="0.01"
                        aria-invalid={Boolean(itemErrors?.unit_price)}
                        {...register(`items.${index}.unit_price`)}
                      />
                      <FieldError errors={[itemErrors?.unit_price]} />
                    </Field>
                  </div>

                  <div className="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end">
                    <Field className="flex-1">
                      <FieldLabel htmlFor={`contract-item-desc-${index}`}>服务说明</FieldLabel>
                      <Input
                        id={`contract-item-desc-${index}`}
                        placeholder="可选"
                        {...register(`items.${index}.description`)}
                      />
                    </Field>
                    <div className="flex items-center gap-2 sm:w-48">
                      <span className="text-sm text-muted-foreground">小计</span>
                      <span className="text-sm font-medium">{formatMoney(lineAmount)}</span>
                    </div>
                    {fields.length > 1 && (
                      <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="w-fit text-destructive"
                        onClick={() => remove(index)}
                      >
                        <Trash2Icon data-icon="inline-start" />
                        移除
                      </Button>
                    )}
                  </div>
                </div>
              )
            })}
          </div>

          <div className="flex flex-col gap-1 rounded-lg border bg-muted/40 p-3 text-sm">
            <div className="flex justify-between font-semibold">
              <span>预计合同总额</span>
              <span>{formatMoney(previewTotal)}</span>
            </div>
            <span className="text-xs text-muted-foreground">以上为前端预览，最终金额以后端计算结果为准。</span>
          </div>

          <Field>
            <FieldLabel htmlFor="contract-remark">备注</FieldLabel>
            <Textarea id="contract-remark" rows={2} {...register("remark")} />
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
