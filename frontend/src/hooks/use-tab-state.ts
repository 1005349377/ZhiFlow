"use client"

import * as React from "react"
import { usePathname } from "next/navigation"

export const TAB_STATE_PREFIX = "zhiflow:tab-state:"
export const TAB_LIST_PREFIX = "zhiflow:tabs:"
export const TAB_SCROLL_PREFIX = "zhiflow:tab-scroll:"

/**
 * 按页面路径持久化状态到 sessionStorage：
 * - 切换多标签页时保留筛选、分页、排序等页面状态；
 * - 刷新页面后仍可恢复；
 * - 关闭标签或退出登录时清理。
 */
export function useTabState<T>(key: string, initialValue: T) {
  const pathname = usePathname() ?? "/"
  const storageKey = `${TAB_STATE_PREFIX}${pathname}:${key}`
  const initialRef = React.useRef(initialValue)
  const [value, setValue] = React.useState<T>(initialValue)
  const [loadedKey, setLoadedKey] = React.useState<string | null>(null)

  React.useEffect(() => {
    let next = initialRef.current
    try {
      const raw = window.sessionStorage.getItem(storageKey)
      if (raw !== null) {
        next = JSON.parse(raw) as T
      }
    } catch {
      // 忽略损坏的本地状态
    }
    setValue(next)
    setLoadedKey(storageKey)
  }, [storageKey])

  React.useEffect(() => {
    if (loadedKey !== storageKey) return
    try {
      const serialized = JSON.stringify(value)
      if (serialized === undefined) {
        window.sessionStorage.removeItem(storageKey)
      } else {
        window.sessionStorage.setItem(storageKey, serialized)
      }
    } catch {
      // 忽略存储异常（如隐私模式或配额不足）
    }
  }, [loadedKey, storageKey, value])

  return [value, setValue] as const
}

/** 清理指定页面路径下的全部标签状态 */
export function clearTabState(pathname: string) {
  if (typeof window === "undefined") return
  const prefix = `${TAB_STATE_PREFIX}${pathname}:`
  const keys: string[] = []
  for (let index = 0; index < window.sessionStorage.length; index += 1) {
    const key = window.sessionStorage.key(index)
    if (key?.startsWith(prefix)) keys.push(key)
  }
  keys.forEach((key) => window.sessionStorage.removeItem(key))
}

/** 清理全部多标签页与页面状态（退出登录时调用） */
export function clearAllTabStorage() {
  if (typeof window === "undefined") return
  const keys: string[] = []
  for (let index = 0; index < window.sessionStorage.length; index += 1) {
    const key = window.sessionStorage.key(index)
    if (
      key?.startsWith(TAB_STATE_PREFIX) ||
      key?.startsWith(TAB_LIST_PREFIX) ||
      key?.startsWith(TAB_SCROLL_PREFIX)
    ) {
      keys.push(key)
    }
  }
  keys.forEach((key) => window.sessionStorage.removeItem(key))
}
