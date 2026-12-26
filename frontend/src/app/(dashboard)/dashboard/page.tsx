"use client"

import Link from "next/link"
import { useQuery } from "@tanstack/react-query"
import { BookOpenIcon, NetworkIcon, ShieldCheckIcon, UsersIcon } from "lucide-react"

import { useAuth } from "@/hooks/use-auth"
import { fetchDashboardSummary } from "@/services/dashboard"
import { Button } from "@/components/ui/button"
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card"
import { LoadingState } from "@/components/shared/loading-state"
import type { MenuItem } from "@/types/api"

const SUMMARY_CARDS = [
  { key: "users_count", label: "员工总数", icon: UsersIcon },
  { key: "departments_count", label: "部门总数", icon: NetworkIcon },
  { key: "roles_count", label: "角色总数", icon: ShieldCheckIcon },
  { key: "dictionaries_count", label: "字典总数", icon: BookOpenIcon },
] as const

function collectLeaves(menus: MenuItem[]): MenuItem[] {
  return menus.flatMap((menu) => (menu.children?.length ? collectLeaves(menu.children) : [menu]))
}

export default function DashboardPage() {
  const { user, roles, menus, can } = useAuth()

  const summaryQuery = useQuery({
    queryKey: ["dashboard", "summary"],
    queryFn: fetchDashboardSummary,
    enabled: can("dashboard.view"),
  })

  const shortcuts = collectLeaves(menus).filter((item) => item.path && item.key !== "dashboard")

  return (
    <div className="flex flex-col gap-6">
      <div>
        <h1 className="font-heading text-xl font-semibold">工作台</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          欢迎回来，{user?.name}。当前角色：{roles.length > 0 ? roles.join("、") : "未分配角色"}
        </p>
      </div>

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {SUMMARY_CARDS.map((card) => {
          const Icon = card.icon
          return (
            <Card key={card.key}>
              <CardHeader className="flex flex-row items-center justify-between gap-2">
                <CardDescription>{card.label}</CardDescription>
                <Icon className="size-4 text-muted-foreground" />
              </CardHeader>
              <CardContent>
                {summaryQuery.isLoading ? (
                  <LoadingState text="加载中" className="justify-start py-1" />
                ) : summaryQuery.isError ? (
                  <span className="text-sm text-destructive">加载失败</span>
                ) : (
                  <span className="font-heading text-2xl font-semibold">
                    {summaryQuery.data?.[card.key] ?? 0}
                  </span>
                )}
              </CardContent>
            </Card>
          )
        })}
      </div>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle className="text-base">当前账号</CardTitle>
          </CardHeader>
          <CardContent className="grid gap-2 text-sm sm:grid-cols-2">
            <div className="text-muted-foreground">姓名</div>
            <div>{user?.name}</div>
            <div className="text-muted-foreground">账号</div>
            <div>{user?.email ?? user?.phone ?? "-"}</div>
            <div className="text-muted-foreground">所属部门</div>
            <div>{user?.department?.name ?? "未分配"}</div>
            <div className="text-muted-foreground">数据范围</div>
            <div>{user?.data_scope_label ?? "-"}</div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle className="text-base">快捷入口</CardTitle>
          </CardHeader>
          <CardContent className="flex flex-wrap gap-2">
            {shortcuts.length === 0 ? (
              <span className="text-sm text-muted-foreground">当前没有可用的功能入口</span>
            ) : (
              shortcuts.map((item) => (
                <Button key={item.key} variant="outline" size="sm" asChild>
                  <Link href={item.path ?? "#"}>{item.label}</Link>
                </Button>
              ))
            )}
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
