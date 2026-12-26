"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQueryClient } from "@tanstack/react-query"
import { Loader2Icon } from "lucide-react"
import { Controller, useForm } from "react-hook-form"
import { toast } from "sonner"
import { z } from "zod"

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
import { Textarea } from "@/components/ui/textarea"
import { ApiError } from "@/lib/api"
import { createContact, updateContact } from "@/services/contacts"
import type { Contact } from "@/types/api"

const contactSchema = z.object({
  name: z.string().trim().min(1, "请输入联系人姓名").max(100, "姓名不能超过 100 个字符"),
  position: z.string(),
  phone: z.string(),
  email: z.string().trim().email("邮箱格式不正确").or(z.literal("")),
  wechat: z.string(),
  is_primary: z.boolean(),
  remark: z.string(),
})

type ContactFormValues = z.infer<typeof contactSchema>

export interface ContactFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  customerId: number
  contact: Contact | null
}

export function ContactFormSheet({
  open,
  onOpenChange,
  customerId,
  contact,
}: ContactFormSheetProps) {
  const queryClient = useQueryClient()
  const isEdit = Boolean(contact)

  const {
    register,
    control,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<ContactFormValues>({
    resolver: zodResolver(contactSchema),
    defaultValues: {
      name: "",
      position: "",
      phone: "",
      email: "",
      wechat: "",
      is_primary: false,
      remark: "",
    },
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      name: contact?.name ?? "",
      position: contact?.position ?? "",
      phone: contact?.phone ?? "",
      email: contact?.email ?? "",
      wechat: contact?.wechat ?? "",
      is_primary: contact?.is_primary ?? false,
      remark: contact?.remark ?? "",
    })
  }, [open, contact, reset])

  const mutation = useMutation({
    mutationFn: (values: ContactFormValues) => {
      const payload = {
        name: values.name,
        position: values.position || null,
        phone: values.phone || null,
        email: values.email || null,
        wechat: values.wechat || null,
        is_primary: values.is_primary,
        remark: values.remark || null,
      }
      return contact
        ? updateContact(contact.id, payload)
        : createContact({ ...payload, customer_id: customerId })
    },
    onSuccess: () => {
      toast.success(isEdit ? "联系人已更新" : "联系人已添加")
      void queryClient.invalidateQueries({ queryKey: ["customer", customerId] })
      void queryClient.invalidateQueries({ queryKey: ["contacts"] })
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-md">
        <SheetHeader>
          <SheetTitle>{isEdit ? "编辑联系人" : "新增联系人"}</SheetTitle>
          <SheetDescription>维护客户联系人信息，可标记主要联系人</SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <Field data-invalid={Boolean(errors.name)}>
            <FieldLabel htmlFor="contact-name">姓名</FieldLabel>
            <Input
              id="contact-name"
              aria-invalid={Boolean(errors.name)}
              {...register("name")}
            />
            <FieldError errors={[errors.name]} />
          </Field>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel htmlFor="contact-position">职务</FieldLabel>
              <Input id="contact-position" {...register("position")} />
            </Field>
            <Field>
              <FieldLabel htmlFor="contact-phone">手机</FieldLabel>
              <Input id="contact-phone" {...register("phone")} />
            </Field>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.email)}>
              <FieldLabel htmlFor="contact-email">邮箱</FieldLabel>
              <Input
                id="contact-email"
                type="email"
                aria-invalid={Boolean(errors.email)}
                {...register("email")}
              />
              <FieldError errors={[errors.email]} />
            </Field>
            <Field>
              <FieldLabel htmlFor="contact-wechat">微信</FieldLabel>
              <Input id="contact-wechat" {...register("wechat")} />
            </Field>
          </div>

          <Field>
            <Controller
              control={control}
              name="is_primary"
              render={({ field }) => (
                <label className="flex cursor-pointer items-center gap-2 text-sm">
                  <Checkbox checked={field.value} onCheckedChange={field.onChange} />
                  设为主要联系人
                </label>
              )}
            />
          </Field>

          <Field>
            <FieldLabel htmlFor="contact-remark">备注</FieldLabel>
            <Textarea id="contact-remark" rows={2} {...register("remark")} />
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
