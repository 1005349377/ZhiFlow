"use client"

import * as React from "react"
import { ChevronLeftIcon, ChevronRightIcon, MoreHorizontalIcon } from "lucide-react"

import { Button } from "@/components/ui/button"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import { cn } from "@/lib/utils"

const DEFAULT_PAGE_SIZE_OPTIONS = [10, 20, 50, 100]

export interface PaginationProps {
  /** 当前页，从 1 开始 */
  page: number
  pageSize: number
  total: number
  onPageChange: (page: number) => void
  onPageSizeChange?: (pageSize: number) => void
  pageSizeOptions?: number[]
  disabled?: boolean
  className?: string
}

type PageItem = number | "ellipsis"

function getPageItems(page: number, totalPages: number): PageItem[] {
  if (totalPages <= 7) {
    return Array.from({ length: totalPages }, (_, index) => index + 1)
  }

  const items: PageItem[] = [1]
  const start = Math.max(2, page - 1)
  const end = Math.min(totalPages - 1, page + 1)

  if (start > 2) items.push("ellipsis")
  for (let current = start; current <= end; current += 1) items.push(current)
  if (end < totalPages - 1) items.push("ellipsis")
  items.push(totalPages)

  return items
}

/** 统一分页组件（服务端分页） */
export function Pagination({
  page,
  pageSize,
  total,
  onPageChange,
  onPageSizeChange,
  pageSizeOptions = DEFAULT_PAGE_SIZE_OPTIONS,
  disabled = false,
  className,
}: PaginationProps) {
  const totalPages = Math.max(1, Math.ceil(total / pageSize))
  const currentPage = Math.min(Math.max(1, page), totalPages)
  const pageItems = getPageItems(currentPage, totalPages)

  const handlePageSizeChange = (value: string) => {
    const nextSize = Number(value)
    if (!onPageSizeChange || Number.isNaN(nextSize) || nextSize === pageSize) return
    onPageSizeChange(nextSize)
    if (currentPage !== 1) onPageChange(1)
  }

  return (
    <div
      className={cn(
        "flex flex-col gap-3 text-sm sm:flex-row sm:items-center sm:justify-between",
        className
      )}
    >
      <div className="flex items-center gap-3 text-muted-foreground">
        <span>共 {total} 条</span>
        {onPageSizeChange && (
          <div className="flex items-center gap-1.5">
            <span className="hidden sm:inline">每页</span>
            <Select
              value={String(pageSize)}
              onValueChange={handlePageSizeChange}
              disabled={disabled}
            >
              <SelectTrigger size="sm" className="w-[84px]" aria-label="每页条数">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {pageSizeOptions.map((size) => (
                  <SelectItem key={size} value={String(size)}>
                    {size} 条
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        )}
      </div>

      <div className="flex items-center gap-1">
        <Button
          type="button"
          variant="outline"
          size="sm"
          disabled={disabled || currentPage <= 1}
          onClick={() => onPageChange(currentPage - 1)}
        >
          <ChevronLeftIcon data-icon="inline-start" />
          上一页
        </Button>

        <div className="hidden items-center gap-1 sm:flex">
          {pageItems.map((item, index) =>
            item === "ellipsis" ? (
              <span
                key={`ellipsis-${index}`}
                className="flex size-8 items-center justify-center text-muted-foreground"
                aria-hidden
              >
                <MoreHorizontalIcon className="size-4" />
              </span>
            ) : (
              <Button
                key={item}
                type="button"
                variant={item === currentPage ? "outline" : "ghost"}
                size="icon"
                disabled={disabled}
                aria-current={item === currentPage ? "page" : undefined}
                aria-label={`第 ${item} 页`}
                onClick={() => item !== currentPage && onPageChange(item)}
              >
                {item}
              </Button>
            )
          )}
        </div>

        <span className="px-1 text-muted-foreground sm:hidden">
          {currentPage} / {totalPages}
        </span>

        <Button
          type="button"
          variant="outline"
          size="sm"
          disabled={disabled || currentPage >= totalPages}
          onClick={() => onPageChange(currentPage + 1)}
        >
          下一页
          <ChevronRightIcon data-icon="inline-end" />
        </Button>
      </div>
    </div>
  )
}
