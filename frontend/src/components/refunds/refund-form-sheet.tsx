"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { Loader2Icon } from "lucide-react"
import { Controller, useForm, useWatch } from "react-hook-form"
import { toast } from "sonner"
import { z } from "zod"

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
import { formatDate, formatMoney } from "@/lib/constants"
import { fetchPayments } from "@/services/payments"
import { createRefund } from "@/services/refunds"
import type { Payment, Refund } from "@/types/api"

const refundSchema = z.object({
  payment_id: z.string().refine((value) => value !== "" && value !== "none", "请选择原收款记录"),
  amount: z.string().refine((value) => {
    const amount = Number(value)
    return value.trim() !== "" && !Number.isNaN(amount) && amount > 0
  }, "请输入大于 0 的退款金额"),
  reason: z.string().trim().min(1, "请填写退款原因"),
})

type RefundFormValues = z.infer<typeof refundSchema>

export interface RefundFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  presetPayment?: Payment | null
  onSaved?: (refund: Refund) => void
}

export function RefundFormSheet({
  open,
  onOpenChange,
  presetPayment,
  onSaved,
}: RefundFormSheetProps) {
  const queryClient = useQueryClient()

  const {
    register,
    control,
    handleSubmit,
    reset,
    setError,
    formState: { errors },
  } = useForm<RefundFormValues>({
    resolver: zodResolver(refundSchema),
    defaultValues: {
      payment_id: presetPayment ? String(presetPayment.id) : "none",
      amount: "",
      reason: "",
    },
  })

  const selectedPaymentId = useWatch({ control, name: "payment_id" })

  const paymentsQuery = useQuery({
    queryKey: ["payments", { forRefund: true }],
    queryFn: () => fetchPayments({ status: "confirmed", per_page: 100, sort_by: "created_at" }),
    enabled: open && !presetPayment,
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      payment_id: presetPayment ? String(presetPayment.id) : "none",
      amount: "",
      reason: "",
    })
  }, [open, presetPayment, reset])

  const payments = paymentsQuery.data?.items ?? []
  const selectedPayment: Payment | null = presetPayment
    ? presetPayment
    : payments.find((payment) => String(payment.id) === selectedPaymentId) ?? null

  const mutation = useMutation({
    mutationFn: (values: RefundFormValues) =>
      createRefund({
        payment_id: Number(values.payment_id),
        amount: Number(values.amount),
        reason: values.reason.trim(),
      }),
    onSuccess: (saved) => {
      toast.success("退款申请已提交，等待审批")
      void queryClient.invalidateQueries({ queryKey: ["refunds"] })
      void queryClient.invalidateQueries({ queryKey: ["payments"] })
      void queryClient.invalidateQueries({ queryKey: ["payment", saved.payment_id] })
      void queryClient.invalidateQueries({ queryKey: ["reports"] })
      onSaved?.(saved)
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "退款申请失败，请稍后重试")
    },
  })

  const submit = (values: RefundFormValues) => {
    if (selectedPayment) {
      const amount = Number(values.amount)
      const refundable = Number(selectedPayment.refundable_amount)
      if (amount > refundable) {
        setError("amount", {
          message: `退款金额不能超过可退余额 ${formatMoney(refundable)}`,
        })
        return
      }
    }
    mutation.mutate(values)
  }

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
        <SheetHeader>
          <SheetTitle>申请退款</SheetTitle>
          <SheetDescription>
            退款申请提交后进入待审批状态，审批通过并登记退款完成后才计入已退款金额
          </SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit(submit)}
          noValidate
        >
          {presetPayment ? (
            <div className="flex flex-col gap-2 rounded-lg border bg-muted/40 p-3 text-sm">
              <div className="flex flex-wrap items-center gap-2">
                <span className="font-medium">{presetPayment.payment_no}</span>
                <span>{presetPayment.customer?.name ?? "-"}</span>
                <span className="ml-auto">{formatMoney(presetPayment.amount)}</span>
              </div>
              <span className="text-xs text-muted-foreground">
                收款时间 {formatDate(presetPayment.paid_at)} · 可退余额{" "}
                {formatMoney(presetPayment.refundable_amount)}
              </span>
            </div>
          ) : (
            <Field data-invalid={Boolean(errors.payment_id)}>
              <FieldLabel htmlFor="refund-payment">原收款记录</FieldLabel>
              <Controller
                control={control}
                name="payment_id"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="refund-payment" className="w-full">
                      <SelectValue placeholder="请选择原收款记录" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">请选择原收款记录</SelectItem>
                      {payments.map((payment) => (
                        <SelectItem key={payment.id} value={String(payment.id)}>
                          {payment.payment_no} · {payment.customer?.name ?? "-"} · 可退{" "}
                          {formatMoney(payment.refundable_amount)}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
              <FieldError errors={[errors.payment_id]} />
            </Field>
          )}

          {!presetPayment && selectedPayment && (
            <div className="flex flex-col gap-1 rounded-lg border bg-muted/40 p-3 text-sm">
              <div className="flex justify-between">
                <span className="text-muted-foreground">收款金额</span>
                <span>{formatMoney(selectedPayment.amount)}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-muted-foreground">已退款</span>
                <span>{formatMoney(selectedPayment.refunded_amount)}</span>
              </div>
              <div className="flex justify-between font-medium">
                <span>可退余额</span>
                <span>{formatMoney(selectedPayment.refundable_amount)}</span>
              </div>
            </div>
          )}

          <Field data-invalid={Boolean(errors.amount)}>
            <FieldLabel htmlFor="refund-amount">退款金额</FieldLabel>
            <Input
              id="refund-amount"
              type="number"
              min={0.01}
              step="0.01"
              aria-invalid={Boolean(errors.amount)}
              {...register("amount")}
            />
            <FieldError errors={[errors.amount]} />
          </Field>

          <Field data-invalid={Boolean(errors.reason)}>
            <FieldLabel htmlFor="refund-reason">退款原因</FieldLabel>
            <Textarea
              id="refund-reason"
              rows={3}
              aria-invalid={Boolean(errors.reason)}
              {...register("reason")}
            />
            <FieldError errors={[errors.reason]} />
          </Field>

          <SheetFooter className="px-0">
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              取消
            </Button>
            <Button type="submit" disabled={mutation.isPending}>
              {mutation.isPending && (
                <Loader2Icon className="animate-spin" data-icon="inline-start" />
              )}
              提交申请
            </Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  )
}
