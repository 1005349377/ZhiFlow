"use client"

import * as React from "react"
import { usePathname } from "next/navigation"
import { ChevronRight, LogOutIcon, MenuIcon, PanelLeftIcon } from "lucide-react"

import { Button } from "@/components/ui/button"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import type { MenuItem, User } from "@/types/api"

function buildBreadcrumb(menus: MenuItem[], pathname: string): string[] {
  for (const menu of menus) {
    if (menu.children?.length) {
      const child = menu.children.find(
        (item) => item.path && (pathname === item.path || pathname.startsWith(`${item.path}/`))
      )
      if (child) return [menu.label, child.label]
    }
    if (menu.path && (pathname === menu.path || pathname.startsWith(`${menu.path}/`))) {
      return [menu.label]
    }
  }
  return []
}

export interface TopbarProps {
  menus: MenuItem[]
  user: User
  roles: string[]
  onToggleCollapse: () => void
  onOpenMobileMenu: () => void
  onLogout: () => void
}

/** 顶部导航：折叠按钮、面包屑、当前用户菜单 */
export function Topbar({
  menus,
  user,
  roles,
  onToggleCollapse,
  onOpenMobileMenu,
  onLogout,
}: TopbarProps) {
  const pathname = usePathname()
  const breadcrumb = buildBreadcrumb(menus, pathname)

  return (
    <header className="sticky top-0 z-20 flex h-14 items-center gap-3 border-b bg-card px-3 md:px-4">
      <Button
        type="button"
        variant="ghost"
        size="icon-sm"
        className="md:hidden"
        aria-label="打开菜单"
        onClick={onOpenMobileMenu}
      >
        <MenuIcon />
      </Button>
      <Button
        type="button"
        variant="ghost"
        size="icon-sm"
        className="hidden md:inline-flex"
        aria-label="折叠侧边栏"
        onClick={onToggleCollapse}
      >
        <PanelLeftIcon />
      </Button>

      <nav aria-label="面包屑" className="flex min-w-0 flex-1 items-center gap-1 text-sm">
        {breadcrumb.map((item, index) => (
          <React.Fragment key={item}>
            {index > 0 && <ChevronRight className="size-3.5 text-muted-foreground" />}
            <span
              className={
                index === breadcrumb.length - 1
                  ? "truncate font-medium text-foreground"
                  : "truncate text-muted-foreground"
              }
            >
              {item}
            </span>
          </React.Fragment>
        ))}
      </nav>

      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button type="button" variant="ghost" size="sm" className="gap-2">
            <span className="flex size-6 items-center justify-center rounded-full bg-primary text-xs font-medium text-primary-foreground">
              {user.name.slice(0, 1)}
            </span>
            <span className="hidden sm:inline">{user.name}</span>
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" className="w-56">
          <DropdownMenuLabel className="font-normal">
            <div className="flex flex-col gap-0.5">
              <span className="text-sm font-medium text-foreground">{user.name}</span>
              <span className="text-xs text-muted-foreground">{user.email ?? user.phone ?? "-"}</span>
              <span className="text-xs text-muted-foreground">
                {roles.length > 0 ? roles.join("、") : "未分配角色"}
              </span>
            </div>
          </DropdownMenuLabel>
          <DropdownMenuSeparator />
          <DropdownMenuItem variant="destructive" onSelect={onLogout}>
            <LogOutIcon />
            退出登录
          </DropdownMenuItem>
        </DropdownMenuContent>
      </DropdownMenu>
    </header>
  )
}
