import * as React from "react"

import { Badge } from "@/components/ui/badge"
import { cn } from "@/lib/utils"

/** 状态语义色调 */
export type StatusTone =
  | "success"
  | "warning"
  | "danger"
  | "info"
  | "primary"
  | "neutral"

export interface StatusOption {
  label: string
  tone?: StatusTone
}

const toneClassNames: Record<StatusTone, string> = {
  success:
    "border-emerald-500/25 bg-emerald-500/12 text-emerald-700 dark:text-emerald-400",
  warning:
    "border-amber-500/25 bg-amber-500/12 text-amber-700 dark:text-amber-400",
  danger:
    "border-destructive/25 bg-destructive/10 text-destructive dark:text-destructive",
  info: "border-sky-500/25 bg-sky-500/12 text-sky-700 dark:text-sky-400",
  primary: "border-primary/20 bg-primary/10 text-primary",
  neutral: "border-border bg-muted text-muted-foreground",
}

export interface StatusBadgeProps {
  /** 状态英文枚举值 */
  status?: string | null
  /** 直接指定展示文案（优先级高于 status） */
  label?: React.ReactNode
  /** 直接指定色调（优先级高于字典映射） */
  tone?: StatusTone
  /** 状态字典映射：{ value: { label, tone } }，各业务模块自行维护 */
  options?: Record<string, StatusOption>
  className?: string
}

/** 统一状态标签，状态值→中文文案与颜色由调用方字典决定 */
export function StatusBadge({
  status,
  label,
  tone,
  options,
  className,
}: StatusBadgeProps) {
  const option = status ? options?.[status] : undefined
  const resolvedLabel = label ?? option?.label ?? status ?? "-"
  const resolvedTone = tone ?? option?.tone ?? "neutral"

  return (
    <Badge
      variant="outline"
      className={cn(toneClassNames[resolvedTone], className)}
    >
      {resolvedLabel}
    </Badge>
  )
}
