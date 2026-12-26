"use client"

import * as React from "react"
import { useMutation, useQueryClient } from "@tanstack/react-query"
import { Loader2Icon } from "lucide-react"
import { toast } from "sonner"

import { Button } from "@/components/ui/button"
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog"
import { Field, FieldLabel } from "@/components/ui/field"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import { Textarea } from "@/components/ui/textarea"
import { ApiError } from "@/lib/api"
import { assignLead } from "@/services/leads"
import type { Lead } from "@/types/api"

export type LeadAssignAction = "assign" | "transfer" | "return"

export interface LeadAssignDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  lead: Lead | null
  action: LeadAssignAction
  users: { id: number; name: string }[]
}

const ACTION_TITLES: Record<LeadAssignAction, string> = {
  assign: "分配线索",
  transfer: "转派线索",
  return: "退回线索池",
}

const ACTION_CONFIRM_TEXTS: Record<LeadAssignAction, string> = {
  assign: "确认分配",
  transfer: "确认转派",
  return: "确认退回",
}

export function LeadAssignDialog({
  open,
  onOpenChange,
  lead,
  action,
  users,
}: LeadAssignDialogProps) {
  const queryClient = useQueryClient()
  const [toUserId, setToUserId] = React.useState("")
  const [reason, setReason] = React.useState("")
  const [error, setError] = React.useState<string | null>(null)

  const mutation = useMutation({
    mutationFn: (payload: { to_user_id: number | null; reason: string | null }) => {
      if (!lead) throw new Error("缺少线索信息")
      return assignLead(lead.id, {
        action,
        to_user_id: payload.to_user_id,
        reason: payload.reason,
      })
    },
    onSuccess: () => {
      const messages: Record<LeadAssignAction, string> = {
        assign: "线索已分配",
        transfer: "线索已转派",
        return: "线索已退回线索池",
      }
      toast.success(messages[action])
      if (lead) {
        void queryClient.invalidateQueries({ queryKey: ["leads"] })
        void queryClient.invalidateQueries({ queryKey: ["lead", lead.id] })
      }
      onOpenChange(false)
    },
    onError: (err) => {
      toast.error(err instanceof ApiError ? err.message : "操作失败，请稍后重试")
    },
  })

  const handleSubmit = (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (action !== "return" && !toUserId) {
      setError("请选择目标负责人")
      return
    }
    setError(null)
    mutation.mutate({
      to_user_id: action === "return" ? null : Number(toUserId),
      reason: reason.trim() || null,
    })
  }

  const targetUsers = users.filter((item) => item.id !== lead?.owner_user_id)

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (mutation.isPending) return
        onOpenChange(next)
      }}
    >
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{ACTION_TITLES[action]}</DialogTitle>
          <DialogDescription>
            {lead
              ? `${action === "return" ? "退回后线索将回到线索池，等待重新分配" : "选择目标负责人"}：${lead.company_name ?? lead.lead_no}`
              : ""}
          </DialogDescription>
        </DialogHeader>

        <form className="flex flex-col gap-4" onSubmit={handleSubmit} noValidate>
          {action !== "return" && (
            <Field data-invalid={Boolean(error)}>
              <FieldLabel htmlFor="lead-assign-user">目标负责人</FieldLabel>
              <Select value={toUserId} onValueChange={setToUserId}>
                <SelectTrigger id="lead-assign-user" className="w-full" aria-invalid={Boolean(error)}>
                  <SelectValue placeholder="请选择负责人" />
                </SelectTrigger>
                <SelectContent>
                  {targetUsers.map((item) => (
                    <SelectItem key={item.id} value={String(item.id)}>
                      {item.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              {error && <p className="text-xs text-destructive">{error}</p>}
            </Field>
          )}

          <Field>
            <FieldLabel htmlFor="lead-assign-reason">原因说明</FieldLabel>
            <Textarea
              id="lead-assign-reason"
              rows={2}
              placeholder="可选，记录分配/转派/退回原因"
              value={reason}
              onChange={(event) => setReason(event.target.value)}
            />
          </Field>

          <DialogFooter>
            <Button
              type="button"
              variant="outline"
              disabled={mutation.isPending}
              onClick={() => onOpenChange(false)}
            >
              取消
            </Button>
            <Button
              type="submit"
              variant={action === "return" ? "destructive" : "default"}
              disabled={mutation.isPending}
            >
              {mutation.isPending && (
                <Loader2Icon className="animate-spin" data-icon="inline-start" />
              )}
              {ACTION_CONFIRM_TEXTS[action]}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
