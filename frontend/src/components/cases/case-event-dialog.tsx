"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQueryClient } from "@tanstack/react-query"
import { format } from "date-fns"
import { Loader2Icon } from "lucide-react"
import { Controller, useForm } from "react-hook-form"
import { toast } from "sonner"
import { z } from "zod"

import { DatePicker } from "@/components/shared/date-picker"
import { Button } from "@/components/ui/button"
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog"
import { Field, FieldError, FieldLabel } from "@/components/ui/field"
import { Input } from "@/components/ui/input"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import { Textarea } from "@/components/ui/textarea"
import { ApiError } from "@/lib/api"
import { EVENT_TYPE_OPTIONS } from "@/lib/constants"
import { createIpCaseEvent } from "@/services/ip-cases"

const eventSchema = z.object({
  event_type: z.string().min(1, "请选择事件类型"),
  event_date: z.string().min(1, "请选择事件日期"),
  title: z.string().trim().min(1, "请输入事件标题").max(200, "标题不能超过 200 个字符"),
  content: z.string(),
  next_deadline_at: z.string(),
})

type EventFormValues = z.infer<typeof eventSchema>

export interface CaseEventDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  caseId: number
}

export function CaseEventDialog({ open, onOpenChange, caseId }: CaseEventDialogProps) {
  const queryClient = useQueryClient()

  const {
    register,
    control,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<EventFormValues>({
    resolver: zodResolver(eventSchema),
    defaultValues: {
      event_type: "submission",
      event_date: format(new Date(), "yyyy-MM-dd"),
      title: "",
      content: "",
      next_deadline_at: "",
    },
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      event_type: "submission",
      event_date: format(new Date(), "yyyy-MM-dd"),
      title: "",
      content: "",
      next_deadline_at: "",
    })
  }, [open, reset])

  const mutation = useMutation({
    mutationFn: (values: EventFormValues) =>
      createIpCaseEvent(caseId, {
        event_type: values.event_type,
        event_date: values.event_date,
        title: values.title,
        content: values.content || null,
        next_deadline_at: values.next_deadline_at || null,
      }),
    onSuccess: () => {
      toast.success("进度事件已登记")
      void queryClient.invalidateQueries({ queryKey: ["ip-case", caseId] })
      void queryClient.invalidateQueries({ queryKey: ["ip-case-deadlines"] })
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "登记失败，请稍后重试")
    },
  })

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>登记案件进度</DialogTitle>
          <DialogDescription>
            进度事件登记后不可修改或删除；填写下一期限将同步更新案件期限并留痕
          </DialogDescription>
        </DialogHeader>

        <form
          className="flex flex-col gap-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.event_type)}>
              <FieldLabel htmlFor="event-type">事件类型</FieldLabel>
              <Controller
                control={control}
                name="event_type"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="event-type" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {EVENT_TYPE_OPTIONS.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                          {option.label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
              <FieldError errors={[errors.event_type]} />
            </Field>

            <Field data-invalid={Boolean(errors.event_date)}>
              <FieldLabel htmlFor="event-date">事件日期</FieldLabel>
              <Controller
                control={control}
                name="event_date"
                render={({ field }) => (
                  <DatePicker
                    id="event-date"
                    value={field.value || null}
                    onChange={(value) => field.onChange(value ?? "")}
                    placeholder="请选择日期"
                  />
                )}
              />
              <FieldError errors={[errors.event_date]} />
            </Field>
          </div>

          <Field data-invalid={Boolean(errors.title)}>
            <FieldLabel htmlFor="event-title">事件标题</FieldLabel>
            <Input id="event-title" aria-invalid={Boolean(errors.title)} {...register("title")} />
            <FieldError errors={[errors.title]} />
          </Field>

          <Field>
            <FieldLabel htmlFor="event-content">事件说明</FieldLabel>
            <Textarea id="event-content" rows={3} {...register("content")} />
          </Field>

          <Field>
            <FieldLabel htmlFor="event-next-deadline">同步下一期限（可选）</FieldLabel>
            <Controller
              control={control}
              name="next_deadline_at"
              render={({ field }) => (
                <DatePicker
                  id="event-next-deadline"
                  value={field.value || null}
                  onChange={(value) => field.onChange(value ?? "")}
                  placeholder="如答复期限"
                />
              )}
            />
          </Field>

          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              取消
            </Button>
            <Button type="submit" disabled={mutation.isPending}>
              {mutation.isPending && (
                <Loader2Icon className="animate-spin" data-icon="inline-start" />
              )}
              保存
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
