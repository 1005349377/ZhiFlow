import * as React from "react"
import { InboxIcon, type LucideIcon } from "lucide-react"

import {
  Empty,
  EmptyContent,
  EmptyDescription,
  EmptyHeader,
  EmptyMedia,
  EmptyTitle,
} from "@/components/ui/empty"
import { cn } from "@/lib/utils"

export interface EmptyStateProps {
  icon?: LucideIcon
  title?: string
  description?: React.ReactNode
  action?: React.ReactNode
  className?: string
}

/** 统一空状态 */
export function EmptyState({
  icon: Icon = InboxIcon,
  title = "暂无数据",
  description,
  action,
  className,
}: EmptyStateProps) {
  return (
    <Empty className={cn("border-0 p-8", className)}>
      <EmptyHeader>
        <EmptyMedia variant="icon">
          <Icon />
        </EmptyMedia>
        <EmptyTitle>{title}</EmptyTitle>
        {description && <EmptyDescription>{description}</EmptyDescription>}
      </EmptyHeader>
      {action && <EmptyContent>{action}</EmptyContent>}
    </Empty>
  )
}
