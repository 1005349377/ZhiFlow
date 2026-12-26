"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { Loader2Icon } from "lucide-react"
import { Controller, useForm } from "react-hook-form"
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
import { useAuth } from "@/hooks/use-auth"
import { ApiError } from "@/lib/api"
import { createLead, updateLead } from "@/services/leads"
import { fetchOptions } from "@/services/options"
import type { Lead } from "@/types/api"

const leadSchema = z.object({
  company_name: z.string().trim().min(1, "请输入线索名称/公司").max(200, "名称不能超过 200 个字符"),
  contact_name: z.string(),
  phone: z.string(),
  email: z.string().trim().email("邮箱格式不正确").or(z.literal("")),
  source: z.string(),
  owner_user_id: z.string(),
  demand: z.string(),
})

type LeadFormValues = z.infer<typeof leadSchema>

export interface LeadFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  lead: Lead | null
  onSaved?: (lead: Lead) => void
}

export function LeadFormSheet({ open, onOpenChange, lead, onSaved }: LeadFormSheetProps) {
  const { user } = useAuth()
  const queryClient = useQueryClient()
  const isEdit = Boolean(lead)

  const {
    register,
    control,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<LeadFormValues>({
    resolver: zodResolver(leadSchema),
    defaultValues: {
      company_name: "",
      contact_name: "",
      phone: "",
      email: "",
      source: "",
      owner_user_id: "none",
      demand: "",
    },
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      company_name: lead?.company_name ?? "",
      contact_name: lead?.contact_name ?? "",
      phone: lead?.phone ?? "",
      email: lead?.email ?? "",
      source: lead?.source ?? "",
      owner_user_id: lead
        ? lead.owner_user_id
          ? String(lead.owner_user_id)
          : "none"
        : user
          ? String(user.id)
          : "none",
      demand: lead?.demand ?? "",
    })
  }, [open, lead, user, reset])

  const optionsQuery = useQuery({
    queryKey: ["options"],
    queryFn: fetchOptions,
    enabled: open,
  })

  const mutation = useMutation({
    mutationFn: (values: LeadFormValues) => {
      if (lead) {
        return updateLead(lead.id, {
          company_name: values.company_name,
          contact_name: values.contact_name || null,
          phone: values.phone || null,
          email: values.email || null,
          source: values.source || null,
          demand: values.demand || null,
        })
      }

      return createLead({
        company_name: values.company_name,
        contact_name: values.contact_name || null,
        phone: values.phone || null,
        email: values.email || null,
        source: values.source || null,
        demand: values.demand || null,
        owner_user_id:
          values.owner_user_id === "none" ? null : Number(values.owner_user_id),
      })
    },
    onSuccess: (saved) => {
      toast.success(isEdit ? "线索已更新" : "线索创建成功")
      void queryClient.invalidateQueries({ queryKey: ["leads"] })
      if (lead) {
        void queryClient.invalidateQueries({ queryKey: ["lead", lead.id] })
      }
      onSaved?.(saved)
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  const sourceOptions = optionsQuery.data?.dictionaries.customer_source ?? []
  const users = optionsQuery.data?.users ?? []

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>{isEdit ? "编辑线索" : "新增线索"}</SheetTitle>
          <SheetDescription>
            {isEdit ? "修改线索基础信息，负责人请通过分配/转派变更" : "录入线索信息，线索编号将自动生成"}
          </SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <Field data-invalid={Boolean(errors.company_name)}>
            <FieldLabel htmlFor="lead-company">线索名称 / 公司</FieldLabel>
            <Input
              id="lead-company"
              aria-invalid={Boolean(errors.company_name)}
              {...register("company_name")}
            />
            <FieldError errors={[errors.company_name]} />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="lead-contact">联系人</FieldLabel>
              <Input id="lead-contact" {...register("contact_name")} />
            </Field>
            <Field>
              <FieldLabel htmlFor="lead-phone">联系电话</FieldLabel>
              <Input id="lead-phone" {...register("phone")} />
            </Field>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.email)}>
              <FieldLabel htmlFor="lead-email">邮箱</FieldLabel>
              <Input
                id="lead-email"
                type="email"
                aria-invalid={Boolean(errors.email)}
                {...register("email")}
              />
              <FieldError errors={[errors.email]} />
            </Field>
            <Field>
              <FieldLabel htmlFor="lead-source">线索来源</FieldLabel>
              <Controller
                control={control}
                name="source"
                render={({ field }) => (
                  <Select value={field.value || "none"} onValueChange={field.onChange}>
                    <SelectTrigger id="lead-source" className="w-full">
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
          </div>

          <Field>
            <FieldLabel htmlFor="lead-owner">负责人</FieldLabel>
            <Controller
              control={control}
              name="owner_user_id"
              render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange} disabled={isEdit}>
                  <SelectTrigger id="lead-owner" className="w-full">
                    <SelectValue placeholder="请选择负责人" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="none">暂不分配</SelectItem>
                    {users.map((option) => (
                      <SelectItem key={option.id} value={String(option.id)}>
                        {option.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
            />
            {isEdit && (
              <p className="text-xs text-muted-foreground">负责人变更请使用分配 / 转派操作</p>
            )}
          </Field>

          <Field>
            <FieldLabel htmlFor="lead-demand">需求描述</FieldLabel>
            <Textarea id="lead-demand" rows={3} {...register("demand")} />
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
