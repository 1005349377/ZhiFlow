"use client"

import * as React from "react"
import { useMutation, useQueryClient } from "@tanstack/react-query"
import { Loader2Icon } from "lucide-react"
import { toast } from "sonner"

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
import { ApiError } from "@/lib/api"
import { updateIpCaseDeadline } from "@/services/ip-cases"
import type { IpCase } from "@/types/api"

export interface CaseDeadlineDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  ipCase: IpCase
}

export function CaseDeadlineDialog(props: CaseDeadlineDialogProps) {
  // 关闭时卸载内部表单，重新打开时以最新期限初始化
  if (!props.open) return null
  return <CaseDeadlineDialogContent {...props} />
}

function CaseDeadlineDialogContent({ open, onOpenChange, ipCase }: CaseDeadlineDialogProps) {
  const queryClient = useQueryClient()
  const [value, setValue] = React.useState<string | null>(
    ipCase.next_deadline_at ? ipCase.next_deadline_at.slice(0, 10) : null
  )

  const mutation = useMutation({
    mutationFn: () => updateIpCaseDeadline(ipCase.id, value || null),
    onSuccess: () => {
      toast.success("下一期限已更新")
      void queryClient.invalidateQueries({ queryKey: ["ip-case", ipCase.id] })
      void queryClient.invalidateQueries({ queryKey: ["ip-cases"] })
      void queryClient.invalidateQueries({ queryKey: ["ip-case-deadlines"] })
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "更新失败，请稍后重试")
    },
  })

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>调整下一期限</DialogTitle>
          <DialogDescription>
            期限变更会记录审计日志；留空并保存可清除下一期限
          </DialogDescription>
        </DialogHeader>

        <div className="flex flex-col gap-2">
          <DatePicker
            id="case-deadline-dialog"
            value={value}
            onChange={(next) => setValue(next ?? null)}
            placeholder="请选择下一期限日期"
          />
          <Button type="button" variant="ghost" size="sm" className="w-fit" onClick={() => setValue(null)}>
            清除期限
          </Button>
        </div>

        <DialogFooter>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            取消
          </Button>
          <Button type="button" disabled={mutation.isPending} onClick={() => mutation.mutate()}>
            {mutation.isPending && (
              <Loader2Icon className="animate-spin" data-icon="inline-start" />
            )}
            保存
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
