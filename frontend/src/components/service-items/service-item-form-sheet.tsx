"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQueryClient } from "@tanstack/react-query"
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
import { ApiError } from "@/lib/api"
import { SERVICE_CATEGORY_OPTIONS } from "@/lib/constants"
import { createServiceItem, updateServiceItem } from "@/services/service-items"
import type { ServiceItem } from "@/types/api"

const serviceItemSchema = z.object({
  code: z.string().trim().min(1, "请输入服务项目编码").max(50, "编码不能超过 50 个字符"),
  name: z.string().trim().min(1, "请输入服务项目名称").max(100, "名称不能超过 100 个字符"),
  category: z.string().min(1, "请选择服务类别"),
  default_price: z
    .string()
    .trim()
    .refine(
      (value) => value !== "" && !Number.isNaN(Number(value)) && Number(value) >= 0,
      "默认价格不能小于 0"
    ),
  status: z.enum(["active", "disabled"]),
  description: z.string(),
})

type ServiceItemFormValues = z.infer<typeof serviceItemSchema>

export interface ServiceItemFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  serviceItem?: ServiceItem | null
}

export function ServiceItemFormSheet({
  open,
  onOpenChange,
  serviceItem,
}: ServiceItemFormSheetProps) {
  const queryClient = useQueryClient()
  const isEdit = Boolean(serviceItem)

  const {
    register,
    control,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<ServiceItemFormValues>({
    resolver: zodResolver(serviceItemSchema),
    defaultValues: {
      code: "",
      name: "",
      category: "trademark",
      default_price: "0",
      status: "active",
      description: "",
    },
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      code: serviceItem?.code ?? "",
      name: serviceItem?.name ?? "",
      category: serviceItem?.category ?? "trademark",
      default_price: serviceItem ? String(Number(serviceItem.default_price)) : "0",
      status: serviceItem?.status ?? "active",
      description: serviceItem?.description ?? "",
    })
  }, [open, serviceItem, reset])

  const mutation = useMutation({
    mutationFn: (values: ServiceItemFormValues) => {
      const payload = {
        code: values.code,
        name: values.name,
        category: values.category,
        description: values.description || null,
        default_price: Number(values.default_price),
        status: values.status,
      }
      return serviceItem
        ? updateServiceItem(serviceItem.id, payload)
        : createServiceItem(payload)
    },
    onSuccess: () => {
      toast.success(isEdit ? "服务项目已更新" : "服务项目创建成功")
      void queryClient.invalidateQueries({ queryKey: ["service-items"] })
      void queryClient.invalidateQueries({ queryKey: ["options"] })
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
          <SheetTitle>{isEdit ? "编辑服务项目" : "新增服务项目"}</SheetTitle>
          <SheetDescription>
            维护可销售的知识产权服务项目及默认价格，供合同、订单与报价引用
          </SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.code)}>
              <FieldLabel htmlFor="service-item-code">项目编码</FieldLabel>
              <Input
                id="service-item-code"
                placeholder="如 TM-REG"
                aria-invalid={Boolean(errors.code)}
                {...register("code")}
              />
              <FieldError errors={[errors.code]} />
            </Field>

            <Field data-invalid={Boolean(errors.name)}>
              <FieldLabel htmlFor="service-item-name">项目名称</FieldLabel>
              <Input
                id="service-item-name"
                aria-invalid={Boolean(errors.name)}
                {...register("name")}
              />
              <FieldError errors={[errors.name]} />
            </Field>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.category)}>
              <FieldLabel htmlFor="service-item-category">服务类别</FieldLabel>
              <Controller
                control={control}
                name="category"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="service-item-category" className="w-full">
                      <SelectValue placeholder="请选择服务类别" />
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
              <FieldError errors={[errors.category]} />
            </Field>

            <Field data-invalid={Boolean(errors.default_price)}>
              <FieldLabel htmlFor="service-item-price">默认价格（元）</FieldLabel>
              <Input
                id="service-item-price"
                type="number"
                min={0}
                step="0.01"
                aria-invalid={Boolean(errors.default_price)}
                {...register("default_price")}
              />
              <FieldError errors={[errors.default_price]} />
            </Field>
          </div>

          <Field>
            <FieldLabel htmlFor="service-item-status">状态</FieldLabel>
            <Controller
              control={control}
              name="status"
              render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="service-item-status" className="w-full">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="active">启用</SelectItem>
                    <SelectItem value="disabled">停用</SelectItem>
                  </SelectContent>
                </Select>
              )}
            />
          </Field>

          <Field>
            <FieldLabel htmlFor="service-item-description">服务说明</FieldLabel>
            <Textarea id="service-item-description" rows={3} {...register("description")} />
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
