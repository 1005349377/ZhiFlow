import * as React from "react"

import { cn } from "@/lib/utils"

export interface FilterBarProps {
  children: React.ReactNode
  /** 右侧操作区，如新增、导出按钮 */
  actions?: React.ReactNode
  className?: string
}

/** 列表页筛选区容器：统一间距与响应式换行 */
export function FilterBar({ children, actions, className }: FilterBarProps) {
  return (
    <div
      className={cn(
        "flex flex-col gap-3 rounded-xl border bg-card p-3 sm:flex-row sm:flex-wrap sm:items-end",
        className
      )}
    >
      <div className="flex flex-1 flex-wrap items-end gap-3">{children}</div>
      {actions && <div className="flex items-center gap-2">{actions}</div>}
    </div>
  )
}

export interface FilterItemProps {
  label?: string
  htmlFor?: string
  children: React.ReactNode
  className?: string
}

/** 筛选区单项：标签 + 控件 */
export function FilterItem({ label, htmlFor, children, className }: FilterItemProps) {
  return (
    <div className={cn("flex min-w-[160px] flex-col gap-1.5", className)}>
      {label && (
        <label htmlFor={htmlFor} className="text-xs text-muted-foreground">
          {label}
        </label>
      )}
      {children}
    </div>
  )
}
