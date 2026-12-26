import * as React from "react"
import { Loader2Icon } from "lucide-react"

import { Skeleton } from "@/components/ui/skeleton"
import { cn } from "@/lib/utils"

export interface LoadingStateProps {
  text?: string
  /** spinner：居中转圈；skeleton：占位骨架 */
  variant?: "spinner" | "skeleton"
  /** skeleton 行数 */
  rows?: number
  className?: string
}

/** 统一加载状态 */
export function LoadingState({
  text = "加载中...",
  variant = "spinner",
  rows = 3,
  className,
}: LoadingStateProps) {
  if (variant === "skeleton") {
    return (
      <div className={cn("flex w-full flex-col gap-3", className)} aria-busy="true">
        {Array.from({ length: rows }).map((_, index) => (
          <Skeleton key={index} className="h-9 w-full" />
        ))}
      </div>
    )
  }

  return (
    <div
      className={cn(
        "flex w-full items-center justify-center gap-2 py-10 text-sm text-muted-foreground",
        className
      )}
      role="status"
      aria-live="polite"
    >
      <Loader2Icon className="size-4 animate-spin" />
      <span>{text}</span>
    </div>
  )
}
