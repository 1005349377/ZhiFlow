"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQueryClient } from "@tanstack/react-query"
import { Loader2Icon } from "lucide-react"
import { Controller, useForm } from "react-hook-form"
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
import { FOLLOW_UP_TYPE_OPTIONS } from "@/lib/constants"
import { createFollowUp } from "@/services/follow-ups"
import type { Contact, Customer, Lead, Opportunity } from "@/types/api"

const followUpSchema = z
  .object({
    customer_id: z.string(),
    lead_id: z.string(),
    opportunity_id: z.string(),
    contact_id: z.string(),
    type: z.string().min(1, "请选择跟进方式"),
    content: z.string().trim().min(1, "请输入跟进内容").max(5000, "跟进内容过长"),
    next_follow_at: z.string(),
    result: z.string(),
  })
  .superRefine((values, ctx) => {
    if (
      values.customer_id === "none" &&
      values.lead_id === "none" &&
      values.opportunity_id === "none"
    ) {
      ctx.addIssue({
        code: "custom",
        path: ["customer_id"],
        message: "请至少关联一个客户、线索或商机",
      })
    }
  })

type FollowUpFormValues = z.infer<typeof followUpSchema>

export interface FollowUpFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  /** 预设关联客户（客户详情页使用） */
  customerId?: number
  customerLabel?: string
  /** 预设关联线索（线索详情页使用） */
  leadId?: number
  leadLabel?: string
  /** 预设关联商机（商机详情页/提醒页使用） */
  opportunityId?: number
  opportunityLabel?: string
  /** 预设客户下的联系人（可选关联） */
  contacts?: Contact[]
  /** 全局跟进页面选择客户/线索/商机使用 */
  customers?: Customer[]
  leads?: Lead[]
  opportunities?: Opportunity[]
}

export function FollowUpFormSheet({
  open,
  onOpenChange,
  customerId,
  customerLabel,
  leadId,
  leadLabel,
  opportunityId,
  opportunityLabel,
  contacts = [],
  customers = [],
  leads = [],
  opportunities = [],
}: FollowUpFormSheetProps) {
  const queryClient = useQueryClient()

  const {
    register,
    control,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<FollowUpFormValues>({
    resolver: zodResolver(followUpSchema),
    defaultValues: {
      customer_id: "none",
      lead_id: "none",
      opportunity_id: "none",
      contact_id: "none",
      type: "call",
      content: "",
      next_follow_at: "",
      result: "",
    },
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      customer_id: customerId ? String(customerId) : "none",
      lead_id: leadId ? String(leadId) : "none",
      opportunity_id: opportunityId ? String(opportunityId) : "none",
      contact_id: "none",
      type: "call",
      content: "",
      next_follow_at: "",
      result: "",
    })
  }, [open, customerId, leadId, opportunityId, reset])

  const mutation = useMutation({
    mutationFn: (values: FollowUpFormValues) =>
      createFollowUp({
        customer_id:
          customerId ?? (values.customer_id === "none" ? null : Number(values.customer_id)),
        lead_id: leadId ?? (values.lead_id === "none" ? null : Number(values.lead_id)),
        opportunity_id:
          opportunityId ??
          (values.opportunity_id === "none" ? null : Number(values.opportunity_id)),
        contact_id: values.contact_id === "none" ? null : Number(values.contact_id),
        type: values.type,
        content: values.content,
        next_follow_at: values.next_follow_at || null,
        result: values.result || null,
      }),
    onSuccess: () => {
      toast.success("跟进记录已添加")
      void queryClient.invalidateQueries({ queryKey: ["follow-ups"] })
      void queryClient.invalidateQueries({ queryKey: ["follow-up-reminders"] })
      if (customerId) {
        void queryClient.invalidateQueries({ queryKey: ["customer", customerId] })
        void queryClient.invalidateQueries({ queryKey: ["customers"] })
      }
      if (leadId) {
        void queryClient.invalidateQueries({ queryKey: ["lead", leadId] })
        void queryClient.invalidateQueries({ queryKey: ["leads"] })
      }
      if (opportunityId) {
        void queryClient.invalidateQueries({ queryKey: ["opportunity", opportunityId] })
        void queryClient.invalidateQueries({ queryKey: ["opportunities"] })
      }
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>新增跟进记录</SheetTitle>
          <SheetDescription>
            {customerLabel
              ? `关联客户：${customerLabel}`
              : leadLabel
                ? `关联线索：${leadLabel}`
                : opportunityLabel
                  ? `关联商机：${opportunityLabel}`
                  : "选择关联客户、线索或商机并填写跟进内容"}
          </SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          {!customerId && !leadId && !opportunityId && (
            <div className="grid gap-4 sm:grid-cols-2">
              <Field data-invalid={Boolean(errors.customer_id)}>
                <FieldLabel htmlFor="follow-up-customer">关联客户</FieldLabel>
                <Controller
                  control={control}
                  name="customer_id"
                  render={({ field }) => (
                    <Select value={field.value} onValueChange={field.onChange}>
                      <SelectTrigger id="follow-up-customer" className="w-full">
                        <SelectValue placeholder="请选择客户" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="none">不关联客户</SelectItem>
                        {customers.map((customer) => (
                          <SelectItem key={customer.id} value={String(customer.id)}>
                            {customer.name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  )}
                />
                <FieldError errors={[errors.customer_id]} />
              </Field>

              <Field>
                <FieldLabel htmlFor="follow-up-lead">关联线索</FieldLabel>
                <Controller
                  control={control}
                  name="lead_id"
                  render={({ field }) => (
                    <Select value={field.value} onValueChange={field.onChange}>
                      <SelectTrigger id="follow-up-lead" className="w-full">
                        <SelectValue placeholder="请选择线索" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="none">不关联线索</SelectItem>
                        {leads.map((lead) => (
                          <SelectItem key={lead.id} value={String(lead.id)}>
                            {lead.company_name ?? lead.lead_no}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  )}
                />
              </Field>

              <Field className="sm:col-span-2">
                <FieldLabel htmlFor="follow-up-opportunity">关联商机</FieldLabel>
                <Controller
                  control={control}
                  name="opportunity_id"
                  render={({ field }) => (
                    <Select value={field.value} onValueChange={field.onChange}>
                      <SelectTrigger id="follow-up-opportunity" className="w-full">
                        <SelectValue placeholder="请选择商机" />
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
          )}

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="follow-up-type">跟进方式</FieldLabel>
              <Controller
                control={control}
                name="type"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="follow-up-type" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {FOLLOW_UP_TYPE_OPTIONS.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                          {option.label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>

            {customerId && contacts.length > 0 && (
              <Field>
                <FieldLabel htmlFor="follow-up-contact">关联联系人</FieldLabel>
                <Controller
                  control={control}
                  name="contact_id"
                  render={({ field }) => (
                    <Select value={field.value} onValueChange={field.onChange}>
                      <SelectTrigger id="follow-up-contact" className="w-full">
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
            )}
          </div>

          <Field data-invalid={Boolean(errors.content)}>
            <FieldLabel htmlFor="follow-up-content">跟进内容</FieldLabel>
            <Textarea
              id="follow-up-content"
              rows={4}
              aria-invalid={Boolean(errors.content)}
              {...register("content")}
            />
            <FieldError errors={[errors.content]} />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="follow-up-next">下次跟进时间</FieldLabel>
              <Controller
                control={control}
                name="next_follow_at"
                render={({ field }) => (
                  <DatePicker
                    id="follow-up-next"
                    value={field.value || null}
                    onChange={(value) => field.onChange(value ?? "")}
                    placeholder="可选"
                  />
                )}
              />
            </Field>
            <Field>
              <FieldLabel htmlFor="follow-up-result">跟进结果</FieldLabel>
              <Input id="follow-up-result" placeholder="如：有意向 / 待报价" {...register("result")} />
            </Field>
          </div>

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
