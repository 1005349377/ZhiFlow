"use client"

import * as React from "react"
import { usePathname, useRouter } from "next/navigation"
import { XIcon } from "lucide-react"

import {
  clearTabState,
  TAB_LIST_PREFIX,
  TAB_SCROLL_PREFIX,
} from "@/hooks/use-tab-state"
import { cn } from "@/lib/utils"
import type { MenuItem } from "@/types/api"

const DASHBOARD_PATH = "/dashboard"

const DETAIL_TITLES: Record<string, string> = {
  "/customers": "客户详情",
  "/opportunities": "商机详情",
}

function flattenLeaves(menus: MenuItem[]): MenuItem[] {
  return menus.flatMap((menu) => (menu.children?.length ? flattenLeaves(menu.children) : [menu]))
}

function isPathAllowed(path: string, leaves: MenuItem[]): boolean {
  if (path === DASHBOARD_PATH) return true
  return leaves.some(
    (item) => item.path && (path === item.path || path.startsWith(`${item.path}/`))
  )
}

function resolveTabTitle(path: string, leaves: MenuItem[]): string {
  const exact = leaves.find((item) => item.path === path)
  if (exact) return exact.label
  if (path === DASHBOARD_PATH) return "工作台"

  for (const [prefix, label] of Object.entries(DETAIL_TITLES)) {
    if (path.startsWith(`${prefix}/`)) {
      const id = path.slice(prefix.length + 1).split("/")[0]
      return id ? `${label} #${id}` : label
    }
  }

  const parent = leaves.find((item) => item.path && path.startsWith(`${item.path}/`))
  return parent?.label ?? path
}

function loadStoredTabs(storageKey: string): string[] {
  if (typeof window === "undefined") return [DASHBOARD_PATH]
  let stored: string[] = []
  try {
    const raw = window.sessionStorage.getItem(storageKey)
    if (raw) {
      const parsed: unknown = JSON.parse(raw)
      if (Array.isArray(parsed)) {
        stored = parsed.filter(
          (item): item is string => typeof item === "string" && item.startsWith("/")
        )
      }
    }
  } catch {
    // 忽略损坏的本地标签数据
  }
  return [DASHBOARD_PATH, ...stored.filter((path) => path !== DASHBOARD_PATH)]
}

export interface PageTabsProps {
  menus: MenuItem[]
  userId: number
}

/** 多标签页栏：保留已打开页面，支持快速切换、单独关闭与滚动位置恢复 */
export function PageTabs({ menus, userId }: PageTabsProps) {
  const pathname = usePathname() || DASHBOARD_PATH
  const router = useRouter()
  const storageKey = `${TAB_LIST_PREFIX}${userId}`
  const scrollStorageKey = `${TAB_SCROLL_PREFIX}${userId}`

  const leaves = React.useMemo(() => flattenLeaves(menus), [menus])
  const [tabs, setTabs] = React.useState<string[]>(() => loadStoredTabs(storageKey))
  const scrollPositionsRef = React.useRef<Record<string, number>>({})
  const previousPathRef = React.useRef(pathname)
  const tabRefs = React.useRef<Record<string, HTMLButtonElement | null>>({})

  // 根据当前路由与菜单权限推导实际展示的标签
  const visibleTabs = React.useMemo(() => {
    const next = tabs.filter((path) => path === DASHBOARD_PATH || isPathAllowed(path, leaves))
    if (!next.includes(DASHBOARD_PATH)) next.unshift(DASHBOARD_PATH)
    return next
  }, [tabs, leaves])

  // 访问新路由时把当前页面加入标签列表，保留此前已打开的标签
  React.useEffect(() => {
    if (pathname === DASHBOARD_PATH || !isPathAllowed(pathname, leaves)) return
    // eslint-disable-next-line react-hooks/set-state-in-effect -- 与路由变化同步标签列表
    setTabs((prev) => (prev.includes(pathname) ? prev : [...prev, pathname]))
  }, [pathname, leaves])

  // 持久化标签列表
  React.useEffect(() => {
    try {
      window.sessionStorage.setItem(storageKey, JSON.stringify(visibleTabs))
    } catch {
      // 忽略存储异常
    }
  }, [visibleTabs, storageKey])

  // 读取已保存的滚动位置
  React.useEffect(() => {
    try {
      const raw = window.sessionStorage.getItem(scrollStorageKey)
      if (raw) {
        const parsed: unknown = JSON.parse(raw)
        if (parsed && typeof parsed === "object") {
          scrollPositionsRef.current = parsed as Record<string, number>
        }
      }
    } catch {
      // 忽略损坏的滚动位置数据
    }
  }, [scrollStorageKey])

  // 路由切换时保存上一个页面的滚动位置，并恢复目标页面滚动位置
  React.useEffect(() => {
    const previousPath = previousPathRef.current
    if (previousPath !== pathname) {
      scrollPositionsRef.current[previousPath] = window.scrollY
      try {
        window.sessionStorage.setItem(
          scrollStorageKey,
          JSON.stringify(scrollPositionsRef.current)
        )
      } catch {
        // 忽略存储异常
      }
      previousPathRef.current = pathname
    }

    const targetScroll = scrollPositionsRef.current[pathname] ?? 0
    const frame = window.requestAnimationFrame(() => {
      window.scrollTo({ top: targetScroll, behavior: "auto" })
    })
    return () => window.cancelAnimationFrame(frame)
  }, [pathname, scrollStorageKey])

  // 滚动时按节流频率记录当前标签的滚动位置
  React.useEffect(() => {
    let timer: number | undefined
    const handleScroll = () => {
      if (timer !== undefined) return
      timer = window.setTimeout(() => {
        timer = undefined
        scrollPositionsRef.current[pathname] = window.scrollY
        try {
          window.sessionStorage.setItem(
            scrollStorageKey,
            JSON.stringify(scrollPositionsRef.current)
          )
        } catch {
          // 忽略存储异常
        }
      }, 200)
    }
    window.addEventListener("scroll", handleScroll, { passive: true })
    return () => {
      window.removeEventListener("scroll", handleScroll)
      if (timer !== undefined) window.clearTimeout(timer)
    }
  }, [pathname, scrollStorageKey])

  // 当前标签滚动到可见区域
  React.useEffect(() => {
    tabRefs.current[pathname]?.scrollIntoView({ block: "nearest", inline: "nearest" })
  }, [pathname, visibleTabs])

  const closeTab = (target: string) => {
    if (target === DASHBOARD_PATH) return
    const index = visibleTabs.indexOf(target)
    if (index < 0) return

    const nextTabs = visibleTabs.filter((path) => path !== target)
    setTabs(nextTabs)
    clearTabState(target)
    delete scrollPositionsRef.current[target]
    try {
      window.sessionStorage.setItem(scrollStorageKey, JSON.stringify(scrollPositionsRef.current))
    } catch {
      // 忽略存储异常
    }

    if (target === pathname) {
      const nextPath = nextTabs[Math.min(index, nextTabs.length - 1)] ?? DASHBOARD_PATH
      router.push(nextPath)
    }
  }

  return (
    <div
      role="tablist"
      aria-label="已打开页面"
      className="flex items-center gap-1 overflow-x-auto border-b bg-muted/30 px-2 py-1.5 md:px-4"
    >
      {visibleTabs.map((path) => {
        const active = path === pathname
        const title = resolveTabTitle(path, leaves)
        const closable = path !== DASHBOARD_PATH

        return (
          <div
            key={path}
            className={cn(
              "flex h-8 shrink-0 items-center rounded-md border text-xs transition-colors",
              active
                ? "border-border bg-background text-foreground shadow-sm"
                : "border-transparent text-muted-foreground hover:bg-muted hover:text-foreground"
            )}
          >
            <button
              ref={(node) => {
                tabRefs.current[path] = node
              }}
              type="button"
              role="tab"
              aria-selected={active}
              title={title}
              onClick={() => {
                if (!active) router.push(path)
              }}
              className="flex h-full max-w-[180px] items-center px-2.5"
            >
              <span className="truncate">{title}</span>
            </button>
            {closable && (
              <button
                type="button"
                aria-label={`关闭 ${title}`}
                title="关闭标签"
                onClick={(event) => {
                  event.stopPropagation()
                  closeTab(path)
                }}
                className="mr-1 flex size-5 items-center justify-center rounded-sm text-muted-foreground/70 transition-colors hover:bg-muted hover:text-foreground"
              >
                <XIcon className="size-3" />
              </button>
            )}
          </div>
        )
      })}
    </div>
  )
}
