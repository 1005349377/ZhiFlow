"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQueryClient } from "@tanstack/react-query"
import { Loader2Icon } from "lucide-react"
import { Controller, useForm, useWatch } from "react-hook-form"
import { toast } from "sonner"
import { z } from "zod"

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
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import { Textarea } from "@/components/ui/textarea"
import { ApiError } from "@/lib/api"
import { changeOpportunityStage } from "@/services/opportunities"
import type { Opportunity, OpportunityStage } from "@/types/api"

const stageSchema = z.object({
  stage: z.string().refine((value) => value !== "none" && value !== "", "请选择商机阶段"),
  lost_reason: z.string(),
})

type StageFormValues = z.infer<typeof stageSchema>

export interface OpportunityStageDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  opportunity: Opportunity | null
  stages: OpportunityStage[]
}

export function OpportunityStageDialog({
  open,
  onOpenChange,
  opportunity,
  stages,
}: OpportunityStageDialogProps) {
  const queryClient = useQueryClient()

  const {
    control,
    handleSubmit,
    reset,
    setError,
    formState: { errors },
  } = useForm<StageFormValues>({
    resolver: zodResolver(stageSchema),
    defaultValues: { stage: "none", lost_reason: "" },
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      stage: opportunity?.stage ?? "none",
      lost_reason: opportunity?.lost_reason ?? "",
    })
  }, [open, opportunity, reset])

  const activeStages = React.useMemo(
    () => stages.filter((stage) => stage.status === "active"),
    [stages]
  )
  const selectedCode = useWatch({ control, name: "stage" })
  const selectedStage = activeStages.find((stage) => stage.code === selectedCode)

  const mutation = useMutation({
    mutationFn: (values: StageFormValues) => {
      if (!opportunity) throw new Error("缺少商机信息")
      return changeOpportunityStage(opportunity.id, {
        stage: values.stage,
        lost_reason: selectedStage?.is_lost ? values.lost_reason.trim() : null,
      })
    },
    onSuccess: (saved) => {
      toast.success("商机阶段已更新")
      void queryClient.invalidateQueries({ queryKey: ["opportunities"] })
      void queryClient.invalidateQueries({ queryKey: ["opportunity", saved.id] })
      void queryClient.invalidateQueries({ queryKey: ["customer", saved.customer_id] })
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "操作失败，请稍后重试")
    },
  })

  const onSubmit = (values: StageFormValues) => {
    if (selectedStage?.is_lost && !values.lost_reason.trim()) {
      setError("lost_reason", { message: "输单必须填写输单原因" })
      return
    }
    mutation.mutate(values)
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>变更商机阶段</DialogTitle>
          <DialogDescription>
            {opportunity
              ? `商机「${opportunity.name}」当前阶段：${opportunity.stage_name ?? opportunity.stage}`
              : "选择新的商机阶段"}
          </DialogDescription>
        </DialogHeader>

        <form className="flex flex-col gap-4" onSubmit={handleSubmit(onSubmit)} noValidate>
          <Field data-invalid={Boolean(errors.stage)}>
            <FieldLabel htmlFor="stage-change-select">目标阶段</FieldLabel>
            <Controller
              control={control}
              name="stage"
              render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="stage-change-select" className="w-full">
                    <SelectValue placeholder="请选择阶段" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="none">请选择阶段</SelectItem>
                    {activeStages.map((stage) => (
                      <SelectItem key={stage.id} value={stage.code}>
                        {stage.name}
                        {stage.is_won ? "（赢单）" : stage.is_lost ? "（输单）" : ""}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
            />
            <FieldError errors={[errors.stage]} />
          </Field>

          {selectedStage?.is_lost && (
            <Field data-invalid={Boolean(errors.lost_reason)}>
              <FieldLabel htmlFor="stage-lost-reason">输单原因</FieldLabel>
              <Controller
                control={control}
                name="lost_reason"
                render={({ field }) => (
                  <Textarea
                    id="stage-lost-reason"
                    rows={3}
                    aria-invalid={Boolean(errors.lost_reason)}
                    placeholder="请输入输单原因"
                    value={field.value}
                    onChange={field.onChange}
                  />
                )}
              />
              <FieldError errors={[errors.lost_reason]} />
            </Field>
          )}

          {selectedStage?.is_won && (
            <p className="text-xs text-muted-foreground">
              变更为赢单阶段后，商机状态将更新为赢单，赢单概率自动设为 100%。
            </p>
          )}

          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              取消
            </Button>
            <Button type="submit" disabled={mutation.isPending}>
              {mutation.isPending && (
                <Loader2Icon className="animate-spin" data-icon="inline-start" />
              )}
              确认变更
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
