"use client"

import * as React from "react"
import { format, parse } from "date-fns"
import { zhCN } from "date-fns/locale"
import { CalendarIcon, XIcon } from "lucide-react"

import { Button } from "@/components/ui/button"
import { Calendar } from "@/components/ui/calendar"
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/ui/popover"
import { cn } from "@/lib/utils"

/** 统一日期格式：yyyy-MM-dd（与后端接口约定一致） */
export const DATE_FORMAT = "yyyy-MM-dd"

export interface DatePickerProps {
  /** 受控值，支持 "yyyy-MM-dd" 字符串或 Date */
  value?: string | Date | null
  /** 变更回调，输出 "yyyy-MM-dd" 字符串；清空时为 undefined */
  onChange?: (value: string | undefined) => void
  placeholder?: string
  disabled?: boolean
  clearable?: boolean
  minDate?: Date
  maxDate?: Date
  id?: string
  className?: string
  "aria-invalid"?: boolean
}

function toDate(value?: string | Date | null): Date | undefined {
  if (!value) return undefined
  if (value instanceof Date) return Number.isNaN(value.getTime()) ? undefined : value
  const parsed = parse(value, DATE_FORMAT, new Date())
  return Number.isNaN(parsed.getTime()) ? undefined : parsed
}

/** 通用日期选择器（单日，Popover + Calendar） */
export function DatePicker({
  value,
  onChange,
  placeholder = "请选择日期",
  disabled = false,
  clearable = true,
  minDate,
  maxDate,
  id,
  className,
  "aria-invalid": ariaInvalid,
}: DatePickerProps) {
  const [open, setOpen] = React.useState(false)
  const selected = toDate(value)

  const disabledDays = React.useMemo(() => {
    if (!minDate && !maxDate) return undefined
    return [
      ...(minDate ? [{ before: minDate }] : []),
      ...(maxDate ? [{ after: maxDate }] : []),
    ]
  }, [minDate, maxDate])

  const handleSelect = (date?: Date) => {
    onChange?.(date ? format(date, DATE_FORMAT) : undefined)
    setOpen(false)
  }

  return (
    <div className={cn("relative w-full", className)}>
      <Popover open={open} onOpenChange={setOpen}>
        <PopoverTrigger asChild>
          <Button
            id={id}
            type="button"
            variant="outline"
            disabled={disabled}
            aria-invalid={ariaInvalid}
            data-empty={!selected}
            className={cn(
              "w-full justify-start gap-2 font-normal data-[empty=true]:text-muted-foreground",
              selected && clearable && "pr-8"
            )}
          >
            <CalendarIcon data-icon="inline-start" className="text-muted-foreground" />
            <span className="truncate">
              {selected ? format(selected, DATE_FORMAT) : placeholder}
            </span>
          </Button>
        </PopoverTrigger>
        <PopoverContent align="start" className="w-auto p-0">
          <Calendar
            mode="single"
            locale={zhCN}
            selected={selected}
            defaultMonth={selected}
            onSelect={handleSelect}
            disabled={disabledDays}
          />
        </PopoverContent>
      </Popover>
      {selected && clearable && !disabled && (
        <Button
          type="button"
          variant="ghost"
          size="icon-xs"
          aria-label="清空日期"
          className="absolute top-1/2 right-1.5 -translate-y-1/2 text-muted-foreground"
          onClick={() => onChange?.(undefined)}
        >
          <XIcon />
        </Button>
      )}
    </div>
  )
}
