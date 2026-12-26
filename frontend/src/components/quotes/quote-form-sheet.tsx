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
import { fetchCustomer, fetchCustomers } from "@/services/customers"
import { fetchOpportunities } from "@/services/opportunities"
import { createQuote, updateQuote } from "@/services/quotes"
import type { Quote } from "@/types/api"

const quoteItemSchema = z.object({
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
  discount: z
    .string()
    .trim()
    .refine(
      (value) => value === "" || (!Number.isNaN(Number(value)) && Number(value) >= 0),
      "折扣不能小于 0"
    ),
  remark: z.string(),
})

const quoteSchema = z
  .object({
    customer_id: z.string().refine((value) => value !== "none" && value !== "", "请选择客户"),
    opportunity_id: z.string(),
    quote_date: z.string().min(1, "请选择报价日期"),
    valid_until: z.string(),
    discount_amount: z
      .string()
      .trim()
      .refine(
        (value) => value === "" || (!Number.isNaN(Number(value)) && Number(value) >= 0),
        "整单折扣不能小于 0"
      ),
    remark: z.string(),
    items: z.array(quoteItemSchema).min(1, "请至少添加一条报价明细"),
  })
  .superRefine((values, ctx) => {
    if (values.valid_until && values.valid_until < values.quote_date) {
      ctx.addIssue({
        code: "custom",
        path: ["valid_until"],
        message: "有效期不能早于报价日期",
      })
    }

    let subtotal = 0
    values.items.forEach((item, index) => {
      const quantity = Number(item.quantity)
      const unitPrice = Number(item.unit_price)
      const discount = item.discount === "" ? 0 : Number(item.discount)
      if (Number.isNaN(quantity) || Number.isNaN(unitPrice) || Number.isNaN(discount)) return
      const amount = quantity * unitPrice - discount
      if (amount < 0) {
        ctx.addIssue({
          code: "custom",
          path: ["items", index, "discount"],
          message: "明细折扣不能超过数量×单价",
        })
      } else {
        subtotal += amount
      }
    })

    const totalDiscount = values.discount_amount === "" ? 0 : Number(values.discount_amount)
    if (!Number.isNaN(totalDiscount) && totalDiscount > subtotal + 0.0001) {
      ctx.addIssue({
        code: "custom",
        path: ["discount_amount"],
        message: "整单折扣不能超过明细合计",
      })
    }
  })

type QuoteFormValues = z.infer<typeof quoteSchema>

const EMPTY_ITEM = {
  item_name: "",
  quantity: "1",
  unit_price: "0",
  discount: "0",
  remark: "",
}

export interface QuoteFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  quote?: Quote | null
  /** 预设客户（客户/商机详情页新建报价使用） */
  customerId?: number
  customerLabel?: string
  /** 预设商机（商机详情页新建报价使用） */
  opportunityId?: number
  onSaved?: (quote: Quote) => void
}

export function QuoteFormSheet({
  open,
  onOpenChange,
  quote,
  customerId,
  customerLabel,
  opportunityId,
  onSaved,
}: QuoteFormSheetProps) {
  const queryClient = useQueryClient()
  const isEdit = Boolean(quote)
  const fixedCustomer = Boolean(customerId) && !quote

  const {
    register,
    control,
    handleSubmit,
    reset,
    setValue,
    formState: { errors },
  } = useForm<QuoteFormValues>({
    resolver: zodResolver(quoteSchema),
    defaultValues: {
      customer_id: "none",
      opportunity_id: "none",
      quote_date: format(new Date(), "yyyy-MM-dd"),
      valid_until: "",
      discount_amount: "0",
      remark: "",
      items: [EMPTY_ITEM],
    },
  })

  const { fields, append, remove } = useFieldArray({ control, name: "items" })

  const customersQuery = useQuery({
    queryKey: ["customers", { forQuote: true }],
    queryFn: () => fetchCustomers({ per_page: 100 }),
    enabled: open && !fixedCustomer,
  })

  const fixedCustomerQuery = useQuery({
    queryKey: ["customer", customerId],
    queryFn: () => fetchCustomer(Number(customerId)),
    enabled: open && fixedCustomer && Boolean(customerId),
  })

  const selectedCustomerId = useWatch({ control, name: "customer_id" })
  const hasCustomer = selectedCustomerId !== "none" && selectedCustomerId !== ""

  const opportunitiesQuery = useQuery({
    queryKey: ["opportunities", { forQuote: selectedCustomerId }],
    queryFn: () =>
      fetchOpportunities({ customer_id: Number(selectedCustomerId), per_page: 100 }),
    enabled: open && hasCustomer,
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      customer_id: String(customerId ?? quote?.customer_id ?? "none"),
      opportunity_id: String(opportunityId ?? quote?.opportunity_id ?? "none"),
      quote_date: quote?.quote_date ?? format(new Date(), "yyyy-MM-dd"),
      valid_until: quote?.valid_until ?? "",
      discount_amount: quote ? String(Number(quote.discount_amount)) : "0",
      remark: quote?.remark ?? "",
      items:
        quote?.items && quote.items.length > 0
          ? quote.items.map((item) => ({
              item_name: item.item_name,
              quantity: String(Number(item.quantity)),
              unit_price: String(Number(item.unit_price)),
              discount: String(Number(item.discount)),
              remark: item.remark ?? "",
            }))
          : [EMPTY_ITEM],
    })
  }, [open, quote, customerId, opportunityId, reset])

  const mutation = useMutation({
    mutationFn: (values: QuoteFormValues) => {
      const payload = {
        customer_id: Number(values.customer_id),
        opportunity_id:
          values.opportunity_id === "none" ? null : Number(values.opportunity_id),
        quote_date: values.quote_date,
        valid_until: values.valid_until || null,
        discount_amount: values.discount_amount === "" ? 0 : Number(values.discount_amount),
        remark: values.remark || null,
        items: values.items.map((item) => ({
          item_name: item.item_name,
          quantity: Number(item.quantity),
          unit_price: Number(item.unit_price),
          discount: item.discount === "" ? 0 : Number(item.discount),
          remark: item.remark || null,
        })),
      }

      return quote ? updateQuote(quote.id, payload) : createQuote(payload)
    },
    onSuccess: (saved) => {
      toast.success(isEdit ? "报价单已更新" : "报价单创建成功")
      void queryClient.invalidateQueries({ queryKey: ["quotes"] })
      void queryClient.invalidateQueries({ queryKey: ["quote", saved.id] })
      void queryClient.invalidateQueries({ queryKey: ["opportunities"] })
      if (saved.opportunity_id) {
        void queryClient.invalidateQueries({ queryKey: ["opportunity", saved.opportunity_id] })
      }
      void queryClient.invalidateQueries({ queryKey: ["customer", saved.customer_id] })
      onSaved?.(saved)
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  const watchedItems = useWatch({ control, name: "items" }) ?? []
  const watchedDiscount = useWatch({ control, name: "discount_amount" }) ?? ""
  const previewSubtotal = watchedItems.reduce((sum, item) => {
    const quantity = Number(item.quantity) || 0
    const unitPrice = Number(item.unit_price) || 0
    const discount = item.discount === "" ? 0 : Number(item.discount) || 0
    return sum + Math.max(quantity * unitPrice - discount, 0)
  }, 0)
  const previewDiscount = Number(watchedDiscount) || 0
  const previewTotal = Math.max(previewSubtotal - previewDiscount, 0)

  const customers = customersQuery.data?.items ?? []
  const opportunities = React.useMemo(
    () => opportunitiesQuery.data?.items ?? [],
    [opportunitiesQuery.data]
  )
  const fixedCustomerName =
    customerLabel ?? fixedCustomerQuery.data?.name ?? quote?.customer?.name ?? "当前客户"

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-3xl">
        <SheetHeader>
          <SheetTitle>{isEdit ? "编辑报价单" : "新增报价单"}</SheetTitle>
          <SheetDescription>
            {isEdit
              ? "仅草稿状态的报价单可编辑，金额由后端按明细重新计算"
              : "填写报价明细，合计金额由后端计算生成"}
          </SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.customer_id)}>
              <FieldLabel htmlFor="quote-customer">客户</FieldLabel>
              {fixedCustomer ? (
                <Input id="quote-customer" value={fixedCustomerName} disabled readOnly />
              ) : (
                <Controller
                  control={control}
                  name="customer_id"
                  render={({ field }) => (
                    <Select
                      value={field.value}
                      onValueChange={(value) => {
                        field.onChange(value)
                        setValue("opportunity_id", "none")
                      }}
                    >
                      <SelectTrigger id="quote-customer" className="w-full">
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
              <FieldLabel htmlFor="quote-opportunity">关联商机</FieldLabel>
              <Controller
                control={control}
                name="opportunity_id"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="quote-opportunity" className="w-full">
                      <SelectValue placeholder="可选关联商机" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">不关联商机</SelectItem>
                      {opportunities.map((opportunity) => (
                        <SelectItem key={opportunity.id} value={String(opportunity.id)}>
                          {opportunity.name}（{opportunity.opportunity_no}）
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.quote_date)}>
              <FieldLabel htmlFor="quote-date">报价日期</FieldLabel>
              <Controller
                control={control}
                name="quote_date"
                render={({ field }) => (
                  <DatePicker
                    id="quote-date"
                    value={field.value || null}
                    onChange={(value) => field.onChange(value ?? "")}
                    placeholder="请选择报价日期"
                  />
                )}
              />
              <FieldError errors={[errors.quote_date]} />
            </Field>

            <Field data-invalid={Boolean(errors.valid_until)}>
              <FieldLabel htmlFor="quote-valid-until">有效期至</FieldLabel>
              <Controller
                control={control}
                name="valid_until"
                render={({ field }) => (
                  <DatePicker
                    id="quote-valid-until"
                    value={field.value || null}
                    onChange={(value) => field.onChange(value ?? "")}
                    placeholder="可选"
                  />
                )}
              />
              <FieldError errors={[errors.valid_until]} />
            </Field>
          </div>

          <div className="flex flex-col gap-3">
            <div className="flex items-center justify-between">
              <span className="text-sm font-medium">报价明细</span>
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
              const discount =
                item?.discount === "" ? 0 : Number(item?.discount) || 0
              const lineAmount = Math.max(quantity * unitPrice - discount, 0)

              return (
                <div key={field.id} className="rounded-lg border p-3">
                  <div className="grid gap-3 sm:grid-cols-12">
                    <Field
                      className="sm:col-span-4"
                      data-invalid={Boolean(itemErrors?.item_name)}
                    >
                      <FieldLabel htmlFor={`quote-item-name-${index}`}>项目名称</FieldLabel>
                      <Input
                        id={`quote-item-name-${index}`}
                        aria-invalid={Boolean(itemErrors?.item_name)}
                        {...register(`items.${index}.item_name`)}
                      />
                      <FieldError errors={[itemErrors?.item_name]} />
                    </Field>

                    <Field
                      className="sm:col-span-2"
                      data-invalid={Boolean(itemErrors?.quantity)}
                    >
                      <FieldLabel htmlFor={`quote-item-qty-${index}`}>数量</FieldLabel>
                      <Input
                        id={`quote-item-qty-${index}`}
                        type="number"
                        min={0.01}
                        step="0.01"
                        aria-invalid={Boolean(itemErrors?.quantity)}
                        {...register(`items.${index}.quantity`)}
                      />
                      <FieldError errors={[itemErrors?.quantity]} />
                    </Field>

                    <Field
                      className="sm:col-span-2"
                      data-invalid={Boolean(itemErrors?.unit_price)}
                    >
                      <FieldLabel htmlFor={`quote-item-price-${index}`}>单价</FieldLabel>
                      <Input
                        id={`quote-item-price-${index}`}
                        type="number"
                        min={0}
                        step="0.01"
                        aria-invalid={Boolean(itemErrors?.unit_price)}
                        {...register(`items.${index}.unit_price`)}
                      />
                      <FieldError errors={[itemErrors?.unit_price]} />
                    </Field>

                    <Field
                      className="sm:col-span-2"
                      data-invalid={Boolean(itemErrors?.discount)}
                    >
                      <FieldLabel htmlFor={`quote-item-discount-${index}`}>折扣</FieldLabel>
                      <Input
                        id={`quote-item-discount-${index}`}
                        type="number"
                        min={0}
                        step="0.01"
                        aria-invalid={Boolean(itemErrors?.discount)}
                        {...register(`items.${index}.discount`)}
                      />
                      <FieldError errors={[itemErrors?.discount]} />
                    </Field>

                    <div className="flex flex-col gap-2 sm:col-span-2">
                      <span className="text-sm font-medium">小计</span>
                      <span className="flex h-9 items-center text-sm">{formatMoney(lineAmount)}</span>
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

                  <Field className="mt-3">
                    <FieldLabel htmlFor={`quote-item-remark-${index}`}>明细备注</FieldLabel>
                    <Input
                      id={`quote-item-remark-${index}`}
                      placeholder="可选"
                      {...register(`items.${index}.remark`)}
                    />
                  </Field>
                </div>
              )
            })}
          </div>

          <Field data-invalid={Boolean(errors.discount_amount)}>
            <FieldLabel htmlFor="quote-discount">整单折扣（元）</FieldLabel>
            <Input
              id="quote-discount"
              type="number"
              min={0}
              step="0.01"
              aria-invalid={Boolean(errors.discount_amount)}
              {...register("discount_amount")}
            />
            <FieldError errors={[errors.discount_amount]} />
          </Field>

          <div className="flex flex-col gap-1 rounded-lg border bg-muted/40 p-3 text-sm">
            <div className="flex justify-between">
              <span className="text-muted-foreground">明细合计</span>
              <span>{formatMoney(previewSubtotal)}</span>
            </div>
            <div className="flex justify-between">
              <span className="text-muted-foreground">整单折扣</span>
              <span>-{formatMoney(previewDiscount)}</span>
            </div>
            <div className="flex justify-between border-t pt-2 font-semibold">
              <span>预计总金额</span>
              <span>{formatMoney(previewTotal)}</span>
            </div>
            <span className="text-xs text-muted-foreground">以上为前端预览，最终金额以后端计算结果为准。</span>
          </div>

          <Field>
            <FieldLabel htmlFor="quote-remark">备注</FieldLabel>
            <Textarea id="quote-remark" rows={2} {...register("remark")} />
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
