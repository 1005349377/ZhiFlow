"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { format } from "date-fns"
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
import { PAYMENT_METHOD_OPTIONS, formatMoney } from "@/lib/constants"
import { createPayment, fetchPaymentOptions } from "@/services/payments"
import type { Payment, PaymentMethod } from "@/types/api"

const paymentSchema = z.object({
  customer_id: z.string().refine((value) => value !== "" && value !== "none", "请选择客户"),
  order_id: z.string(),
  amount: z.string().refine((value) => {
    const amount = Number(value)
    return value.trim() !== "" && !Number.isNaN(amount) && amount > 0
  }, "请输入大于 0 的收款金额"),
  payment_method: z.string().min(1, "请选择收款方式"),
  paid_at: z.string().min(1, "请选择收款时间"),
  reference_no: z.string(),
  remark: z.string(),
})

type PaymentFormValues = z.infer<typeof paymentSchema>

export interface PaymentFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  onSaved?: (payment: Payment) => void
}

export function PaymentFormSheet({ open, onOpenChange, onSaved }: PaymentFormSheetProps) {
  const queryClient = useQueryClient()

  const {
    register,
    control,
    handleSubmit,
    reset,
    setValue,
    formState: { errors },
  } = useForm<PaymentFormValues>({
    resolver: zodResolver(paymentSchema),
    defaultValues: {
      customer_id: "none",
      order_id: "none",
      amount: "",
      payment_method: "bank",
      paid_at: format(new Date(), "yyyy-MM-dd"),
      reference_no: "",
      remark: "",
    },
  })

  const selectedCustomerId = useWatch({ control, name: "customer_id" })
  const selectedOrderId = useWatch({ control, name: "order_id" })

  const optionsQuery = useQuery({
    queryKey: ["payments", "options"],
    queryFn: () => fetchPaymentOptions(),
    enabled: open,
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      customer_id: "none",
      order_id: "none",
      amount: "",
      payment_method: "bank",
      paid_at: format(new Date(), "yyyy-MM-dd"),
      reference_no: "",
      remark: "",
    })
  }, [open, reset])

  const customers = optionsQuery.data?.customers ?? []
  const orders = (optionsQuery.data?.orders ?? []).filter(
    (order) => String(order.customer_id) === selectedCustomerId
  )
  const selectedOrder = orders.find((order) => String(order.id) === selectedOrderId)

  const mutation = useMutation({
    mutationFn: (values: PaymentFormValues) =>
      createPayment({
        customer_id: Number(values.customer_id),
        order_id: values.order_id === "none" ? null : Number(values.order_id),
        amount: Number(values.amount),
        payment_method: values.payment_method as PaymentMethod,
        paid_at: values.paid_at,
        reference_no: values.reference_no.trim() || null,
        remark: values.remark.trim() || null,
      }),
    onSuccess: (saved) => {
      toast.success("收款登记成功")
      void queryClient.invalidateQueries({ queryKey: ["payments"] })
      void queryClient.invalidateQueries({ queryKey: ["orders"] })
      void queryClient.invalidateQueries({ queryKey: ["order", saved.order_id] })
      void queryClient.invalidateQueries({ queryKey: ["reports"] })
      onSaved?.(saved)
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "收款登记失败，请稍后重试")
    },
  })

  const handleOrderChange = (value: string) => {
    setValue("order_id", value)
    if (value === "none") return
    const found = orders.find((order) => String(order.id) === value)
    if (!found) return
    const outstanding = Math.max(Number(found.total_amount) - Number(found.received_amount), 0)
    if (outstanding > 0) {
      setValue("amount", String(outstanding))
    }
  }

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
        <SheetHeader>
          <SheetTitle>登记收款</SheetTitle>
          <SheetDescription>
            登记客户回款；关联订单后会自动同步订单已收金额，金额由后端校验并记录审计
          </SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <Field data-invalid={Boolean(errors.customer_id)}>
            <FieldLabel htmlFor="payment-customer">客户</FieldLabel>
            <Controller
              control={control}
              name="customer_id"
              render={({ field }) => (
                <Select
                  value={field.value}
                  onValueChange={(value) => {
                    field.onChange(value)
                    setValue("order_id", "none")
                  }}
                >
                  <SelectTrigger id="payment-customer" className="w-full">
                    <SelectValue placeholder="请选择客户" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="none">请选择客户</SelectItem>
                    {customers.map((customer) => (
                      <SelectItem key={customer.id} value={String(customer.id)}>
                        {customer.name}（{customer.customer_no}）
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
            />
            <FieldError errors={[errors.customer_id]} />
          </Field>

          <Field>
            <FieldLabel htmlFor="payment-order">关联订单（可选）</FieldLabel>
            <Controller
              control={control}
              name="order_id"
              render={({ field }) => (
                <Select
                  value={field.value}
                  onValueChange={handleOrderChange}
                  disabled={selectedCustomerId === "none"}
                >
                  <SelectTrigger id="payment-order" className="w-full">
                    <SelectValue placeholder="不关联订单" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="none">不关联订单</SelectItem>
                    {orders.map((order) => (
                      <SelectItem key={order.id} value={String(order.id)}>
                        {order.order_no} · {order.status_label} · 待收{" "}
                        {formatMoney(
                          Math.max(
                            Number(order.total_amount) - Number(order.received_amount),
                            0
                          )
                        )}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
            />
            <p className="text-xs text-muted-foreground">
              未选择客户时不可选订单；选择订单后默认带出待收金额
            </p>
          </Field>

          {selectedOrder && (
            <div className="flex flex-col gap-1 rounded-lg border bg-muted/40 p-3 text-sm">
              <div className="flex justify-between">
                <span className="text-muted-foreground">订单金额</span>
                <span>{formatMoney(selectedOrder.total_amount)}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-muted-foreground">已收金额</span>
                <span>{formatMoney(selectedOrder.received_amount)}</span>
              </div>
              <div className="flex justify-between font-medium">
                <span>待收金额</span>
                <span>
                  {formatMoney(
                    Math.max(
                      Number(selectedOrder.total_amount) - Number(selectedOrder.received_amount),
                      0
                    )
                  )}
                </span>
              </div>
            </div>
          )}

          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.amount)}>
              <FieldLabel htmlFor="payment-amount">收款金额</FieldLabel>
              <Input
                id="payment-amount"
                type="number"
                min={0.01}
                step="0.01"
                aria-invalid={Boolean(errors.amount)}
                {...register("amount")}
              />
              <FieldError errors={[errors.amount]} />
            </Field>

            <Field data-invalid={Boolean(errors.payment_method)}>
              <FieldLabel htmlFor="payment-method">收款方式</FieldLabel>
              <Controller
                control={control}
                name="payment_method"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="payment-method" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {PAYMENT_METHOD_OPTIONS.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                          {option.label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
              <FieldError errors={[errors.payment_method]} />
            </Field>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.paid_at)}>
              <FieldLabel htmlFor="payment-paid-at">收款时间</FieldLabel>
              <Controller
                control={control}
                name="paid_at"
                render={({ field }) => (
                  <DatePicker
                    id="payment-paid-at"
                    value={field.value || null}
                    onChange={(value) => field.onChange(value ?? "")}
                    placeholder="请选择收款时间"
                  />
                )}
              />
              <FieldError errors={[errors.paid_at]} />
            </Field>

            <Field>
              <FieldLabel htmlFor="payment-reference">外部流水号</FieldLabel>
              <Input
                id="payment-reference"
                placeholder="可选，如银行流水号"
                {...register("reference_no")}
              />
            </Field>
          </div>

          <Field>
            <FieldLabel htmlFor="payment-remark">备注</FieldLabel>
            <Textarea id="payment-remark" rows={2} {...register("remark")} />
          </Field>

          <SheetFooter className="px-0">
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              取消
            </Button>
            <Button type="submit" disabled={mutation.isPending || optionsQuery.isLoading}>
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
