"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQueryClient } from "@tanstack/react-query"
import { Loader2Icon } from "lucide-react"
import { Controller, useForm } from "react-hook-form"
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
import { PARTY_TYPE_OPTIONS } from "@/lib/constants"
import { addIpCaseParty, updateIpCaseParty } from "@/services/ip-cases"
import type { IpCaseParty } from "@/types/api"

const partySchema = z.object({
  party_type: z.string().min(1, "请选择主体类型"),
  name: z.string().trim().min(1, "请输入主体名称").max(200, "名称不能超过 200 个字符"),
  identifier: z.string(),
  contact_info: z.string(),
  remark: z.string(),
})

type PartyFormValues = z.infer<typeof partySchema>

export interface CasePartyDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  caseId: number
  party?: IpCaseParty | null
}

export function CasePartyDialog({ open, onOpenChange, caseId, party }: CasePartyDialogProps) {
  const queryClient = useQueryClient()
  const isEdit = Boolean(party)

  const {
    register,
    control,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<PartyFormValues>({
    resolver: zodResolver(partySchema),
    defaultValues: {
      party_type: "applicant",
      name: "",
      identifier: "",
      contact_info: "",
      remark: "",
    },
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      party_type: party?.party_type ?? "applicant",
      name: party?.name ?? "",
      identifier: party?.identifier ?? "",
      contact_info: party?.contact_info ?? "",
      remark: party?.remark ?? "",
    })
  }, [open, party, reset])

  const mutation = useMutation({
    mutationFn: (values: PartyFormValues) => {
      const payload = {
        party_type: values.party_type,
        name: values.name,
        identifier: values.identifier || null,
        contact_info: values.contact_info || null,
        remark: values.remark || null,
      }
      return party ? updateIpCaseParty(caseId, party.id, payload) : addIpCaseParty(caseId, payload)
    },
    onSuccess: () => {
      toast.success(isEdit ? "主体已更新" : "主体添加成功")
      void queryClient.invalidateQueries({ queryKey: ["ip-case", caseId] })
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{isEdit ? "编辑案件主体" : "添加案件主体"}</DialogTitle>
          <DialogDescription>
            申请主体/权利人与客户相互独立，请按案件实际情况登记
          </DialogDescription>
        </DialogHeader>

        <form
          className="flex flex-col gap-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.party_type)}>
              <FieldLabel htmlFor="party-type">主体类型</FieldLabel>
              <Controller
                control={control}
                name="party_type"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="party-type" className="w-full">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {PARTY_TYPE_OPTIONS.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                          {option.label}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
              <FieldError errors={[errors.party_type]} />
            </Field>

            <Field data-invalid={Boolean(errors.name)}>
              <FieldLabel htmlFor="party-name">主体名称</FieldLabel>
              <Input id="party-name" aria-invalid={Boolean(errors.name)} {...register("name")} />
              <FieldError errors={[errors.name]} />
            </Field>
          </div>

          <Field>
            <FieldLabel htmlFor="party-identifier">证件号/统一社会信用代码（可选）</FieldLabel>
            <Input id="party-identifier" {...register("identifier")} />
          </Field>

          <Field>
            <FieldLabel htmlFor="party-contact">联系方式（可选）</FieldLabel>
            <Input id="party-contact" {...register("contact_info")} />
          </Field>

          <Field>
            <FieldLabel htmlFor="party-remark">备注</FieldLabel>
            <Textarea id="party-remark" rows={2} {...register("remark")} />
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
