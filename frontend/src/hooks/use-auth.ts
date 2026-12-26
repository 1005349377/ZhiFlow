"use client"

import { useCallback } from "react"
import { useQuery, useQueryClient } from "@tanstack/react-query"
import { useRouter } from "next/navigation"

import { clearAllTabStorage } from "@/hooks/use-tab-state"
import { clearToken, hasToken } from "@/lib/api"
import { fetchMe, logout as logoutApi } from "@/services/auth"
import type { MenuItem, User } from "@/types/api"

/**
 * 当前登录用户信息（含角色、权限、菜单）
 */
export function useAuth() {
  const router = useRouter()
  const queryClient = useQueryClient()

  const query = useQuery({
    queryKey: ["auth", "me"],
    queryFn: fetchMe,
    enabled: hasToken(),
    retry: false,
    staleTime: 60_000,
  })

  const can = useCallback(
    (permission: string) => query.data?.permissions.includes(permission) ?? false,
    [query.data]
  )

  const logout = useCallback(async () => {
    try {
      await logoutApi()
    } catch {
      // 退出接口失败时仍清理本地登录态
    }
    clearAllTabStorage()
    clearToken()
    queryClient.clear()
    router.replace("/login")
  }, [queryClient, router])

  return {
    ...query,
    user: query.data?.user as User | undefined,
    roles: query.data?.roles ?? [],
    permissions: query.data?.permissions ?? [],
    menus: (query.data?.menus ?? []) as MenuItem[],
    can,
    logout,
  }
}
