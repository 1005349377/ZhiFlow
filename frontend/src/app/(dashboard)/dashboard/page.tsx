"use client"

import Link from "next/link"
import { useQuery } from "@tanstack/react-query"
import {
  ArrowRightIcon,
  BellRingIcon,
  BookOpenIcon,
  BriefcaseIcon,
  CalendarClockIcon,
  ClipboardListIcon,
  FileTextIcon,
  HandshakeIcon,
  NetworkIcon,
  RotateCcwIcon,
  ShieldCheckIcon,
  TargetIcon,
  UsersIcon,
  WalletIcon,
} from "lucide-react"

import { useAuth } from "@/hooks/use-auth"
import { fetchDashboardSummary } from "@/services/dashboard"
import { fetchFollowUpReminders, fetchFollowUps } from "@/services/follow-ups"
import { fetchIpCaseDeadlines, fetchIpCases } from "@/services/ip-cases"
import { fetchReportSummary } from "@/services/reports"
import { Button } from "@/components/ui/button"
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card"
import { LoadingState } from "@/components/shared/loading-state"
import { StatusBadge } from "@/components/shared/status-badge"
import {
  CASE_STATUS_OPTIONS,
  REMINDER_STATUS_OPTIONS,
  formatDateTime,
  formatMoney,
} from "@/lib/constants"
import type {
  FollowUp,
  FollowUpReminder,
  IpCase,
  IpCaseDeadlineItem,
  MenuItem,
  ReportSummary,
} from "@/types/api"

const SUMMARY_CARDS = [
  { key: "users_count", label: "员工总数", icon: UsersIcon },
  { key: "departments_count", label: "部门总数", icon: NetworkIcon },
  { key: "roles_count", label: "角色总数", icon: ShieldCheckIcon },
  { key: "dictionaries_count", label: "字典总数", icon: BookOpenIcon },
] as const

function collectLeaves(menus: MenuItem[]): MenuItem[] {
  return menus.flatMap((menu) => (menu.children?.length ? collectLeaves(menu.children) : [menu]))
}

function followUpTarget(followUp: FollowUp): { label: string; href: string | null } {
  if (followUp.opportunity) {
    return {
      label: followUp.opportunity.name,
      href: `/opportunities/${followUp.opportunity.id}`,
    }
  }
  if (followUp.customer) {
    return { label: followUp.customer.name, href: `/customers/${followUp.customer.id}` }
  }
  if (followUp.lead) {
    return { label: followUp.lead.company_name ?? followUp.lead.lead_no, href: "/leads" }
  }
  return { label: "-", href: null }
}

function deadlineDaysText(daysLeft: number | null): string {
  if (daysLeft === null) return ""
  if (daysLeft < 0) return `已逾期 ${Math.abs(daysLeft)} 天`
  if (daysLeft === 0) return "今天到期"
  return `剩余 ${daysLeft} 天`
}

function buildOverviewCards(report: ReportSummary) {
  return [
    {
      label: "客户总数",
      value: report.customers.total,
      hint: `统计区间新增 ${report.customers.new_count} 位`,
      href: "/customers",
      icon: UsersIcon,
    },
    {
      label: "线索转化率",
      value: `${report.leads.conversion_rate}%`,
      hint: `线索 ${report.leads.total} 条，已转化 ${report.leads.converted} 条`,
      href: "/leads",
      icon: TargetIcon,
    },
    {
      label: "商机金额",
      value: formatMoney(report.opportunities.total_amount),
      hint: `${report.opportunities.count} 个，赢单 ${report.opportunities.won_count} 个 / ${formatMoney(report.opportunities.won_amount)}`,
      href: "/opportunities",
      icon: HandshakeIcon,
    },
    {
      label: "合同金额",
      value: formatMoney(report.contracts.total_amount),
      hint: `${report.contracts.count} 份，已签署 ${report.contracts.signed_count} 份`,
      href: "/contracts",
      icon: FileTextIcon,
    },
    {
      label: "订单待收",
      value: formatMoney(report.orders.outstanding_amount),
      hint: `订单总额 ${formatMoney(report.orders.total_amount)}，已收 ${formatMoney(report.orders.received_amount)}`,
      href: "/orders",
      icon: ClipboardListIcon,
    },
    {
      label: "回款净额",
      value: formatMoney(report.finance.net_received),
      hint: `已确认收款 ${formatMoney(report.finance.payment_total)} / 已退款 ${formatMoney(report.finance.refund_paid_total)}`,
      href: "/payments",
      icon: WalletIcon,
    },
    {
      label: "案件总数",
      value: report.cases.total,
      hint: `商标 ${report.cases.by_type.find((item) => item.case_type === "trademark")?.count ?? 0}，专利 ${report.cases.by_type.find((item) => item.case_type === "patent")?.count ?? 0}，版权 ${report.cases.by_type.find((item) => item.case_type === "copyright")?.count ?? 0}`,
      href: "/cases",
      icon: BriefcaseIcon,
    },
    {
      label: "待审批退款",
      value: `${report.finance.refund_pending_count} 笔`,
      hint: `待审批金额 ${formatMoney(report.finance.refund_pending_amount)}`,
      href: "/refunds",
      icon: RotateCcwIcon,
    },
  ]
}

function DashboardCard({
  title,
  description,
  icon: Icon,
  action,
  loading,
  error,
  onRetry,
  empty,
  emptyText,
  children,
}: {
  title: string
  description?: string
  icon: React.ComponentType<{ className?: string }>
  action?: React.ReactNode
  loading?: boolean
  error?: boolean
  onRetry?: () => void
  empty?: boolean
  emptyText?: string
  children: React.ReactNode
}) {
  return (
    <Card className="gap-3 py-4">
      <CardHeader className="px-4">
        <div className="flex items-center justify-between gap-2">
          <CardTitle className="flex items-center gap-2 text-sm font-semibold">
            <Icon className="size-4 text-muted-foreground" />
            {title}
          </CardTitle>
          {action}
        </div>
        {description && <CardDescription className="text-xs">{description}</CardDescription>}
      </CardHeader>
      <CardContent className="px-4">
        {loading ? (
          <LoadingState text="加载中" className="justify-start py-2" />
        ) : error ? (
          <div className="flex items-center gap-2 text-sm text-destructive">
            <span>加载失败</span>
            {onRetry && (
              <Button type="button" variant="outline" size="sm" onClick={onRetry}>
                重试
              </Button>
            )}
          </div>
        ) : empty ? (
          <p className="py-2 text-sm text-muted-foreground">{emptyText ?? "暂无数据"}</p>
        ) : (
          children
        )}
      </CardContent>
    </Card>
  )
}

function ReminderStatusBadges({
  overdue,
  upcoming,
}: {
  overdue: number
  upcoming: number
}) {
  return (
    <div className="flex flex-wrap items-center gap-1.5">
      <StatusBadge label={`已逾期 ${overdue}`} tone="danger" />
      <StatusBadge label={`即将到期 ${upcoming}`} tone="warning" />
    </div>
  )
}

function FollowUpReminderList({ items }: { items: FollowUpReminder[] }) {
  return (
    <div className="flex flex-col divide-y">
      {items.map((item) => {
        const target = followUpTarget(item)
        const option = REMINDER_STATUS_OPTIONS[item.reminder_status]
        return (
          <div key={item.id} className="flex flex-col gap-1 py-2 first:pt-0 last:pb-0">
            <div className="flex items-start justify-between gap-2">
              {target.href ? (
                <Link
                  href={target.href}
                  className="truncate text-sm font-medium text-primary underline-offset-2 hover:underline"
                >
                  {target.label}
                </Link>
              ) : (
                <span className="truncate text-sm font-medium">{target.label}</span>
              )}
              <StatusBadge label={option.label} tone={option.tone} />
            </div>
            <p className="line-clamp-2 text-xs text-muted-foreground">{item.content}</p>
            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
              <span>{item.type_label}</span>
              <span>·</span>
              <span>下次跟进 {formatDateTime(item.next_follow_at)}</span>
              {item.user?.name && (
                <>
                  <span>·</span>
                  <span>{item.user.name}</span>
                </>
              )}
            </div>
          </div>
        )
      })}
    </div>
  )
}

function CaseDeadlineList({ items }: { items: IpCaseDeadlineItem[] }) {
  return (
    <div className="flex flex-col divide-y">
      {items.map((item) => {
        const daysText = deadlineDaysText(item.days_left)
        return (
          <div key={item.id} className="flex flex-col gap-1 py-2 first:pt-0 last:pb-0">
            <div className="flex items-start justify-between gap-2">
              <Link
                href="/cases"
                className="truncate text-sm font-medium text-primary underline-offset-2 hover:underline"
              >
                {item.case_no} · {item.case_name}
              </Link>
              <StatusBadge label={item.reminder_status_label} tone={item.reminder_status === "overdue" ? "danger" : "warning"} />
            </div>
            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
              <span>{item.customer?.name ?? "-"}</span>
              <span>·</span>
              <span>{item.case_type_label}</span>
              <span>·</span>
              <span>期限 {formatDateTime(item.next_deadline_at)}</span>
              {daysText && (
                <>
                  <span>·</span>
                  <span>{daysText}</span>
                </>
              )}
            </div>
          </div>
        )
      })}
    </div>
  )
}

function RecentFollowUpList({ items }: { items: FollowUp[] }) {
  return (
    <div className="flex flex-col divide-y">
      {items.map((item) => {
        const target = followUpTarget(item)
        return (
          <div key={item.id} className="flex flex-col gap-1 py-2 first:pt-0 last:pb-0">
            <div className="flex items-start justify-between gap-2">
              {target.href ? (
                <Link
                  href={target.href}
                  className="truncate text-sm font-medium text-primary underline-offset-2 hover:underline"
                >
                  {target.label}
                </Link>
              ) : (
                <span className="truncate text-sm font-medium">{target.label}</span>
              )}
              <StatusBadge label={item.type_label} tone="info" />
            </div>
            <p className="line-clamp-2 text-xs text-muted-foreground">{item.content}</p>
            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
              <span>{item.user?.name ?? "-"}</span>
              <span>·</span>
              <span>{formatDateTime(item.created_at)}</span>
            </div>
          </div>
        )
      })}
    </div>
  )
}

function RecentCaseList({ items }: { items: IpCase[] }) {
  return (
    <div className="flex flex-col divide-y">
      {items.map((item) => {
        const option = CASE_STATUS_OPTIONS[item.status as keyof typeof CASE_STATUS_OPTIONS]
        return (
          <div key={item.id} className="flex flex-col gap-1 py-2 first:pt-0 last:pb-0">
            <div className="flex items-start justify-between gap-2">
              <Link
                href="/cases"
                className="truncate text-sm font-medium text-primary underline-offset-2 hover:underline"
              >
                {item.case_no} · {item.case_name}
              </Link>
              <StatusBadge label={item.status_label} tone={option?.tone ?? "neutral"} />
            </div>
            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
              <span>{item.customer?.name ?? "-"}</span>
              <span>·</span>
              <span>{item.case_type_label}</span>
              {item.handler?.name && (
                <>
                  <span>·</span>
                  <span>承办 {item.handler.name}</span>
                </>
              )}
            </div>
          </div>
        )
      })}
    </div>
  )
}

function PaymentTrend({ report }: { report: ReportSummary }) {
  const monthly = report.finance.monthly
  const maxAmount = Math.max(
    ...monthly.map((item) => Math.max(Number(item.payment_amount), Number(item.refund_amount))),
    1
  )

  return (
    <div className="flex flex-col gap-3">
      {monthly.map((item) => (
        <div key={item.month} className="grid grid-cols-[56px_1fr] items-center gap-2 text-xs">
          <span className="text-muted-foreground">{item.month}</span>
          <div className="flex flex-col gap-1.5">
            <div className="flex items-center gap-2">
              <div className="h-2 flex-1 overflow-hidden rounded-full bg-muted">
                <div
                  className="h-full rounded-full bg-primary"
                  style={{ width: `${(Number(item.payment_amount) / maxAmount) * 100}%` }}
                />
              </div>
              <span className="w-24 shrink-0 text-right tabular-nums">
                {formatMoney(item.payment_amount)}
              </span>
            </div>
            <div className="flex items-center gap-2">
              <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
                <div
                  className="h-full rounded-full bg-destructive/70"
                  style={{ width: `${(Number(item.refund_amount) / maxAmount) * 100}%` }}
                />
              </div>
              <span className="w-24 shrink-0 text-right tabular-nums text-muted-foreground">
                {formatMoney(item.refund_amount)}
              </span>
            </div>
          </div>
        </div>
      ))}
      <div className="flex items-center gap-4 text-xs text-muted-foreground">
        <span className="flex items-center gap-1.5">
          <span className="size-2 rounded-full bg-primary" />
          收款金额
        </span>
        <span className="flex items-center gap-1.5">
          <span className="size-2 rounded-full bg-destructive/70" />
          退款金额
        </span>
      </div>
    </div>
  )
}

export default function DashboardPage() {
  const { user, roles, menus, can } = useAuth()

  const canViewReports = can("reports.view")
  const canViewFollowUps = can("follow-ups.view")
  const canViewCases = can("ip-cases.view")

  const summaryQuery = useQuery({
    queryKey: ["dashboard", "summary"],
    queryFn: fetchDashboardSummary,
    enabled: can("dashboard.view"),
  })

  const reportQuery = useQuery({
    queryKey: ["dashboard", "reports"],
    queryFn: () => fetchReportSummary(),
    enabled: canViewReports,
  })

  const remindersQuery = useQuery({
    queryKey: ["dashboard", "follow-up-reminders"],
    queryFn: () => fetchFollowUpReminders(7),
    enabled: canViewFollowUps,
  })

  const deadlinesQuery = useQuery({
    queryKey: ["dashboard", "case-deadlines"],
    queryFn: () => fetchIpCaseDeadlines({ days: 7 }),
    enabled: canViewCases,
  })

  const recentFollowUpsQuery = useQuery({
    queryKey: ["dashboard", "recent-follow-ups"],
    queryFn: () => fetchFollowUps({ page: 1, per_page: 5 }),
    enabled: canViewFollowUps,
  })

  const recentCasesQuery = useQuery({
    queryKey: ["dashboard", "recent-cases"],
    queryFn: () => fetchIpCases({ page: 1, per_page: 5 }),
    enabled: canViewCases,
  })

  const shortcuts = collectLeaves(menus).filter((item) => item.path && item.key !== "dashboard")
  const report = reportQuery.data
  const overviewCards = report ? buildOverviewCards(report) : []
  const reminderItems = (remindersQuery.data?.items ?? []).slice(0, 5)
  const deadlineItems = (deadlinesQuery.data?.items ?? []).slice(0, 5)
  const recentFollowUps = recentFollowUpsQuery.data?.items ?? []
  const recentCases = recentCasesQuery.data?.items ?? []

  return (
    <div className="flex flex-col gap-6">
      <div>
        <h1 className="font-heading text-xl font-semibold">工作台</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          欢迎回来，{user?.name}。当前角色：{roles.length > 0 ? roles.join("、") : "未分配角色"}
        </p>
      </div>

      <section className="flex flex-col gap-3">
        <div className="flex items-center justify-between gap-2">
          <h2 className="font-heading text-base font-semibold">
            {canViewReports ? "经营概览" : "系统概览"}
          </h2>
          {canViewReports && (
            <Link
              href="/reports"
              className="flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
            >
              查看统计报表
              <ArrowRightIcon className="size-3.5" />
            </Link>
          )}
        </div>

        {canViewReports ? (
          reportQuery.isLoading ? (
            <LoadingState text="加载经营数据" />
          ) : reportQuery.isError || !report ? (
            <div className="flex items-center gap-2 rounded-xl border bg-card p-4 text-sm text-destructive">
              <span>经营概览加载失败</span>
              <Button type="button" variant="outline" size="sm" onClick={() => void reportQuery.refetch()}>
                重试
              </Button>
            </div>
          ) : (
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
              {overviewCards.map((card) => {
                const Icon = card.icon
                return (
                  <Link key={card.label} href={card.href} className="block">
                    <Card className="h-full gap-2 py-4 transition-colors hover:border-primary/50">
                      <CardHeader className="flex flex-row items-center justify-between gap-2 px-4">
                        <CardDescription className="text-xs">{card.label}</CardDescription>
                        <Icon className="size-4 text-muted-foreground" />
                      </CardHeader>
                      <CardContent className="flex flex-col gap-1 px-4">
                        <span className="font-heading text-xl font-semibold">{card.value}</span>
                        <span className="line-clamp-2 text-xs text-muted-foreground">{card.hint}</span>
                      </CardContent>
                    </Card>
                  </Link>
                )
              })}
            </div>
          )
        ) : (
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
        )}
      </section>

      {(canViewFollowUps || canViewCases) && (
        <section className="flex flex-col gap-3">
          <h2 className="font-heading text-base font-semibold">待办与提醒</h2>
          <div className="grid gap-4 lg:grid-cols-2">
            {canViewFollowUps && (
              <DashboardCard
                title="跟进提醒"
                description="近 7 天已逾期与即将到期的客户、线索、商机跟进"
                icon={BellRingIcon}
                action={
                  <Link
                    href="/follow-up-reminders"
                    className="flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                  >
                    查看全部
                    <ArrowRightIcon className="size-3.5" />
                  </Link>
                }
                loading={remindersQuery.isLoading}
                error={remindersQuery.isError}
                onRetry={() => void remindersQuery.refetch()}
                empty={reminderItems.length === 0}
                emptyText="近 7 天暂无跟进提醒"
              >
                <div className="flex flex-col gap-2">
                  {remindersQuery.data?.meta && (
                    <ReminderStatusBadges
                      overdue={remindersQuery.data.meta.overdue}
                      upcoming={remindersQuery.data.meta.upcoming}
                    />
                  )}
                  <FollowUpReminderList items={reminderItems} />
                </div>
              </DashboardCard>
            )}

            {canViewCases && (
              <DashboardCard
                title="案件期限"
                description="近 7 天已逾期与即将到期的案件期限"
                icon={CalendarClockIcon}
                action={
                  <Link
                    href="/case-deadlines"
                    className="flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                  >
                    查看全部
                    <ArrowRightIcon className="size-3.5" />
                  </Link>
                }
                loading={deadlinesQuery.isLoading}
                error={deadlinesQuery.isError}
                onRetry={() => void deadlinesQuery.refetch()}
                empty={deadlineItems.length === 0}
                emptyText="近 7 天暂无案件期限提醒"
              >
                <div className="flex flex-col gap-2">
                  {deadlinesQuery.data?.meta && (
                    <ReminderStatusBadges
                      overdue={deadlinesQuery.data.meta.overdue}
                      upcoming={deadlinesQuery.data.meta.upcoming}
                    />
                  )}
                  <CaseDeadlineList items={deadlineItems} />
                </div>
              </DashboardCard>
            )}
          </div>
        </section>
      )}

      {(canViewReports || canViewFollowUps || canViewCases) && (
        <section className="flex flex-col gap-3">
          <h2 className="font-heading text-base font-semibold">趋势与动态</h2>
          <div className="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
            {canViewReports && (
              <DashboardCard
                title="近 6 个月回款趋势"
                description="已确认收款与已退款金额按月份汇总"
                icon={WalletIcon}
                loading={reportQuery.isLoading}
                error={reportQuery.isError}
                onRetry={() => void reportQuery.refetch()}
                empty={!report || report.finance.monthly.length === 0}
                emptyText="暂无回款数据"
              >
                {report && <PaymentTrend report={report} />}
              </DashboardCard>
            )}

            {canViewFollowUps && (
              <DashboardCard
                title="最近跟进"
                description="权限范围内最新 5 条跟进记录"
                icon={BellRingIcon}
                action={
                  <Link
                    href="/follow-ups"
                    className="flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                  >
                    查看全部
                    <ArrowRightIcon className="size-3.5" />
                  </Link>
                }
                loading={recentFollowUpsQuery.isLoading}
                error={recentFollowUpsQuery.isError}
                onRetry={() => void recentFollowUpsQuery.refetch()}
                empty={recentFollowUps.length === 0}
                emptyText="暂无跟进记录"
              >
                <RecentFollowUpList items={recentFollowUps} />
              </DashboardCard>
            )}

            {canViewCases && (
              <DashboardCard
                title="最近案件"
                description="权限范围内最新 5 条知识产权案件"
                icon={BriefcaseIcon}
                action={
                  <Link
                    href="/cases"
                    className="flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                  >
                    查看全部
                    <ArrowRightIcon className="size-3.5" />
                  </Link>
                }
                loading={recentCasesQuery.isLoading}
                error={recentCasesQuery.isError}
                onRetry={() => void recentCasesQuery.refetch()}
                empty={recentCases.length === 0}
                emptyText="暂无案件数据"
              >
                <RecentCaseList items={recentCases} />
              </DashboardCard>
            )}
          </div>
        </section>
      )}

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
