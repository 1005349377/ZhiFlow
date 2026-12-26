"use client"

import * as React from "react"
import { useRouter } from "next/navigation"

import { LoadingState } from "@/components/shared/loading-state"
import { Sheet, SheetContent, SheetTitle } from "@/components/ui/sheet"
import { useAuth } from "@/hooks/use-auth"
import { UNAUTHORIZED_EVENT, hasToken } from "@/lib/api"

import { PageTabs } from "./page-tabs"
import { Sidebar } from "./sidebar"
import { Topbar } from "./topbar"

const emptySubscribe = () => () => {}
const getClientSnapshot = () => true
const getServerSnapshot = () => false

/** 后台整体布局：侧边导航 + 顶部栏 + 内容区，并负责登录态守卫 */
export function DashboardShell({ children }: { children: React.ReactNode }) {
  const router = useRouter()
  const { user, roles, menus, isLoading, isError, logout } = useAuth()
  const [collapsed, setCollapsed] = React.useState(false)
  const [mobileOpen, setMobileOpen] = React.useState(false)
  // 服务端无法读取 localStorage 中的登录 Token，首屏统一渲染加载占位，避免 hydration 不一致
  const mounted = React.useSyncExternalStore(
    emptySubscribe,
    getClientSnapshot,
    getServerSnapshot
  )

  React.useEffect(() => {
    if (!hasToken() || isError) {
      router.replace("/login")
    }
  }, [isError, router])

  React.useEffect(() => {
    const handleUnauthorized = () => {
      router.replace("/login")
    }
    window.addEventListener(UNAUTHORIZED_EVENT, handleUnauthorized)
    return () => window.removeEventListener(UNAUTHORIZED_EVENT, handleUnauthorized)
  }, [router])

  if (!mounted || isLoading) {
    return (
      <div className="flex min-h-screen items-center justify-center">
        <LoadingState text="正在加载用户信息..." />
      </div>
    )
  }

  if (!user) {
    return null
  }

  return (
    <div className="flex min-h-screen bg-muted/30">
      <Sidebar menus={menus} collapsed={collapsed} className="hidden md:flex" />

      <Sheet open={mobileOpen} onOpenChange={setMobileOpen}>
        <SheetContent side="left" className="w-64 p-0">
          <SheetTitle className="sr-only">导航菜单</SheetTitle>
          <Sidebar
            menus={menus}
            collapsed={false}
            className="w-full border-r-0"
            onNavigate={() => setMobileOpen(false)}
          />
        </SheetContent>
      </Sheet>

      <div className="flex min-w-0 flex-1 flex-col">
        <Topbar
          menus={menus}
          user={user}
          roles={roles}
          onToggleCollapse={() => setCollapsed((prev) => !prev)}
          onOpenMobileMenu={() => setMobileOpen(true)}
          onLogout={() => void logout()}
        />
        <PageTabs key={user.id} menus={menus} userId={user.id} />
        <main className="flex-1 p-4 md:p-6">{children}</main>
      </div>
    </div>
  )
}
