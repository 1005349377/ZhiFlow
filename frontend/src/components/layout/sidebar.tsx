"use client"

import * as React from "react"
import Link from "next/link"
import { usePathname } from "next/navigation"
import {
  BarChart3,
  BellRing,
  BookOpen,
  Building2,
  ChevronDown,
  Briefcase,
  CalendarClock,
  Circle,
  ClipboardList,
  FileCheck,
  FileText,
  LayoutDashboard,
  Network,
  Package,
  Receipt,
  RotateCcw,
  ScrollText,
  Settings,
  ShieldCheck,
  Tags,
  Target,
  TrendingUp,
  Users,
  Wallet,
  Workflow,
  type LucideIcon,
} from "lucide-react"

import { cn } from "@/lib/utils"
import type { MenuItem } from "@/types/api"

const ICONS: Record<string, LucideIcon> = {
  LayoutDashboard,
  Building2,
  Target,
  ClipboardList,
  Tags,
  Settings,
  Users,
  Network,
  ShieldCheck,
  BookOpen,
  ScrollText,
  TrendingUp,
  FileText,
  BellRing,
  Workflow,
  FileCheck,
  Receipt,
  Package,
  Briefcase,
  CalendarClock,
  Wallet,
  RotateCcw,
  BarChart3,
}

function MenuIcon({ name, className }: { name: string; className?: string }) {
  const Icon = ICONS[name] ?? Circle
  return <Icon className={cn("size-4 shrink-0", className)} />
}

function isActive(pathname: string, path: string | null): boolean {
  if (!path) return false
  return pathname === path || pathname.startsWith(`${path}/`)
}

function flattenLeaves(menus: MenuItem[]): MenuItem[] {
  return menus.flatMap((menu) => (menu.children?.length ? flattenLeaves(menu.children) : [menu]))
}

export interface SidebarProps {
  menus: MenuItem[]
  collapsed: boolean
  onNavigate?: () => void
  className?: string
}

/** 左侧导航栏（可折叠，菜单由后端按权限下发） */
export function Sidebar({ menus, collapsed, onNavigate, className }: SidebarProps) {
  const pathname = usePathname()
  // 记录用户手动展开/收起的分组；未操作过的分组按当前路由自动展开
  const [manualToggles, setManualToggles] = React.useState<Record<string, boolean>>({})

  if (collapsed) {
    return (
      <aside className={cn("flex w-16 shrink-0 flex-col border-r bg-card", className)}>
        <div className="flex h-14 items-center justify-center border-b">
          <span className="font-heading text-base font-semibold">知</span>
        </div>
        <nav className="flex flex-1 flex-col gap-1 p-2">
          {flattenLeaves(menus).map((item) => (
            <Link
              key={item.key}
              href={item.path ?? "#"}
              title={item.label}
              onClick={onNavigate}
              className={cn(
                "flex h-9 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground",
                isActive(pathname, item.path) && "bg-muted text-foreground"
              )}
            >
              <MenuIcon name={item.icon} />
              <span className="sr-only">{item.label}</span>
            </Link>
          ))}
        </nav>
      </aside>
    )
  }

  return (
    <aside className={cn("flex w-60 shrink-0 flex-col border-r bg-card", className)}>
      <div className="flex h-14 items-center gap-2 border-b px-4">
        <div className="flex size-7 items-center justify-center rounded-lg bg-primary text-xs font-semibold text-primary-foreground">
          知
        </div>
        <div className="flex flex-col leading-tight">
          <span className="font-heading text-sm font-semibold">知枢 ZhiFlow</span>
          <span className="text-[10px] text-muted-foreground">IP CRM</span>
        </div>
      </div>

      <nav className="flex flex-1 flex-col gap-1 overflow-y-auto p-2">
        {menus.map((menu) => {
          if (menu.children?.length) {
            const groupActive = menu.children.some((child) => isActive(pathname, child.path))
            const open = manualToggles[menu.key] ?? groupActive

            return (
              <div key={menu.key} className="flex flex-col">
                <button
                  type="button"
                  className={cn(
                    "flex h-9 items-center gap-2 rounded-lg px-2.5 text-sm text-muted-foreground transition-colors hover:bg-muted hover:text-foreground",
                    groupActive && "text-foreground"
                  )}
                  onClick={() => setManualToggles((prev) => ({ ...prev, [menu.key]: !open }))}
                >
                  <MenuIcon name={menu.icon} />
                  <span className="flex-1 text-left">{menu.label}</span>
                  <ChevronDown
                    className={cn("size-4 transition-transform", open && "rotate-180")}
                  />
                </button>
                {open && (
                  <div className="mt-1 flex flex-col gap-1 pl-4">
                    {menu.children.map((child) => (
                      <Link
                        key={child.key}
                        href={child.path ?? "#"}
                        onClick={onNavigate}
                        className={cn(
                          "flex h-9 items-center gap-2 rounded-lg px-2.5 text-sm text-muted-foreground transition-colors hover:bg-muted hover:text-foreground",
                          isActive(pathname, child.path) &&
                            "bg-muted font-medium text-foreground"
                        )}
                      >
                        <MenuIcon name={child.icon} />
                        <span>{child.label}</span>
                      </Link>
                    ))}
                  </div>
                )}
              </div>
            )
          }

          return (
            <Link
              key={menu.key}
              href={menu.path ?? "#"}
              onClick={onNavigate}
              className={cn(
                "flex h-9 items-center gap-2 rounded-lg px-2.5 text-sm text-muted-foreground transition-colors hover:bg-muted hover:text-foreground",
                isActive(pathname, menu.path) && "bg-muted font-medium text-foreground"
              )}
            >
              <MenuIcon name={menu.icon} />
              <span>{menu.label}</span>
            </Link>
          )
        })}
      </nav>
    </aside>
  )
}
