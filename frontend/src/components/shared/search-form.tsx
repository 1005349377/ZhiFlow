"use client"

import * as React from "react"
import { Loader2Icon, RotateCcwIcon, SearchIcon } from "lucide-react"

import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { useTabState } from "@/hooks/use-tab-state"
import { cn } from "@/lib/utils"

export interface SearchFormProps {
  /** 初始关键词 */
  defaultValue?: string
  placeholder?: string
  loading?: boolean
  /** 提交查询（关键词已去除首尾空格） */
  onSearch: (keyword: string) => void
  /** 重置查询，关键词会被清空 */
  onReset?: () => void
  /** 额外筛选控件（配合 FilterBar / FilterItem 使用） */
  children?: React.ReactNode
  /** 右侧操作按钮 */
  actions?: React.ReactNode
  className?: string
}

/** 通用关键词搜索表单：输入框 + 查询 + 重置 */
export function SearchForm({
  defaultValue = "",
  placeholder = "请输入关键词搜索",
  loading = false,
  onSearch,
  onReset,
  children,
  actions,
  className,
}: SearchFormProps) {
  const [keyword, setKeyword] = useTabState(`searchDraft:${placeholder}`, defaultValue)
  const [previousDefaultValue, setPreviousDefaultValue] = React.useState(defaultValue)

  // 外部默认值变化时（如标签页状态恢复）同步输入框内容
  if (defaultValue !== previousDefaultValue) {
    setPreviousDefaultValue(defaultValue)
    setKeyword(defaultValue)
  }

  const handleSubmit = (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    onSearch(keyword.trim())
  }

  const handleReset = () => {
    setKeyword("")
    onReset?.()
  }

  return (
    <form
      onSubmit={handleSubmit}
      className={cn(
        "flex flex-col gap-3 rounded-xl border bg-card p-3 sm:flex-row sm:flex-wrap sm:items-end",
        className
      )}
    >
      <div className="relative min-w-[200px] flex-1 sm:max-w-xs">
        <SearchIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
        <Input
          value={keyword}
          onChange={(event) => setKeyword(event.target.value)}
          placeholder={placeholder}
          aria-label={placeholder}
          className="pl-8"
        />
      </div>

      {children}

      <div className="flex items-center gap-2">
        <Button type="submit" disabled={loading}>
          {loading ? (
            <Loader2Icon className="animate-spin" data-icon="inline-start" />
          ) : (
            <SearchIcon data-icon="inline-start" />
          )}
          查询
        </Button>
        {onReset && (
          <Button type="button" variant="outline" disabled={loading} onClick={handleReset}>
            <RotateCcwIcon data-icon="inline-start" />
            重置
          </Button>
        )}
      </div>

      {actions && <div className="flex items-center gap-2 sm:ml-auto">{actions}</div>}
    </form>
  )
}
