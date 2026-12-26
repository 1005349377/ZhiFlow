"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import { useQuery } from "@tanstack/react-query"
import { DownloadIcon, Loader2Icon, RotateCcwIcon, SearchIcon } from "lucide-react"
import { toast } from "sonner"

import { DatePicker } from "@/components/shared/date-picker"
import { EmptyState } from "@/components/shared/empty-state"
import { LoadingState } from "@/components/shared/loading-state"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"
import { useAuth } from "@/hooks/use-auth"
import { ApiError } from "@/lib/api"
import { formatMoney } from "@/lib/constants"
import {
  REPORT_EXPORT_TYPES,
  downloadReportExport,
  fetchReportSummary,
  type ReportFilters,
} from "@/services/reports"

function StatCard({
  label,
  value,
  hints = [],
}: {
  label: string
  value: React.ReactNode
  hints?: string[]
}) {
  return (
    <Card className="gap-2 py-4">
      <CardHeader className="px-4">
        <CardTitle className="text-xs font-medium text-muted-foreground">{label}</CardTitle>
      </CardHeader>
      <CardContent className="flex flex-col gap-1 px-4">
        <span className="font-heading text-xl font-semibold">{value}</span>
        {hints.map((hint) => (
          <span key={hint} className="text-xs text-muted-foreground">
            {hint}
          </span>
        ))}
      </CardContent>
    </Card>
  )
}

function SectionCard({
  title,
  description,
  children,
}: {
  title: string
  description?: string
  children: React.ReactNode
}) {
  return (
    <Card className="gap-3 py-4">
      <CardHeader className="px-4">
        <CardTitle className="text-sm font-semibold">{title}</CardTitle>
        {description && <p className="text-xs text-muted-foreground">{description}</p>}
      </CardHeader>
      <CardContent className="px-4">{children}</CardContent>
    </Card>
  )
}

export default function ReportsPage() {
  const { can } = useAuth()

  const [dateFrom, setDateFrom] = useTabState("dateFrom", "")
  const [dateTo, setDateTo] = useTabState("dateTo", "")
  const [appliedFilters, setAppliedFilters] = useTabState<ReportFilters>("appliedFilters", {})
  const [exportType, setExportType] = useTabState("exportType", "payments")
  const [exporting, setExporting] = React.useState(false)

  const summaryQuery = useQuery({
    queryKey: ["reports", "summary", appliedFilters],
    queryFn: () => fetchReportSummary(appliedFilters),
  })

  const handleSearch = () => {
    if (dateFrom && dateTo && dateFrom > dateTo) {
      toast.error("开始日期不能晚于结束日期")
      return
    }
    setAppliedFilters({
      date_from: dateFrom || undefined,
      date_to: dateTo || undefined,
    })
  }

  const handleReset = () => {
    setDateFrom("")
    setDateTo("")
    setAppliedFilters({})
  }

  const handleExport = async () => {
    setExporting(true)
    try {
      await downloadReportExport(exportType, appliedFilters)
      toast.success("导出成功，请查看浏览器下载")
    } catch (error) {
      toast.error(error instanceof ApiError ? error.message : "导出失败，请稍后重试")
    } finally {
      setExporting(false)
    }
  }

  const summary = summaryQuery.data
  const maxTrend = Math.max(...(summary?.customers.trend.map((item) => item.count) ?? [0]), 1)

  return (
    <div className="flex flex-col gap-4">
      <div>
        <h1 className="font-heading text-lg font-semibold">统计报表</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          客户、销售、合同、订单、回款与案件经营统计，全部数据按当前账号租户与数据范围过滤
        </p>
      </div>

      <div className="flex flex-col gap-3 rounded-xl border bg-card p-3 sm:flex-row sm:flex-wrap sm:items-end">
        <div className="flex w-full flex-col gap-1 sm:w-44">
          <span className="text-xs text-muted-foreground">开始日期</span>
          <DatePicker value={dateFrom || null} onChange={(value) => setDateFrom(value ?? "")} />
        </div>
        <div className="flex w-full flex-col gap-1 sm:w-44">
          <span className="text-xs text-muted-foreground">结束日期</span>
          <DatePicker value={dateTo || null} onChange={(value) => setDateTo(value ?? "")} />
        </div>
        <div className="flex items-center gap-2">
          <Button type="button" onClick={handleSearch} disabled={summaryQuery.isFetching}>
            {summaryQuery.isFetching ? (
              <Loader2Icon className="animate-spin" data-icon="inline-start" />
            ) : (
              <SearchIcon data-icon="inline-start" />
            )}
            查询
          </Button>
          <Button type="button" variant="outline" onClick={handleReset}>
            <RotateCcwIcon data-icon="inline-start" />
            重置
          </Button>
        </div>

        {can("reports.export") && (
          <div className="flex flex-1 flex-wrap items-end justify-end gap-2">
            <div className="flex w-40 flex-col gap-1">
              <span className="text-xs text-muted-foreground">导出内容</span>
              <Select value={exportType} onValueChange={setExportType}>
                <SelectTrigger className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {REPORT_EXPORT_TYPES.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                      {option.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <Button type="button" variant="outline" disabled={exporting} onClick={handleExport}>
              {exporting ? (
                <Loader2Icon className="animate-spin" data-icon="inline-start" />
              ) : (
                <DownloadIcon data-icon="inline-start" />
              )}
              导出 CSV
            </Button>
          </div>
        )}
      </div>

      {summaryQuery.isLoading ? (
        <LoadingState />
      ) : summaryQuery.isError || !summary ? (
        <EmptyState
          title="报表加载失败"
          description={
            summaryQuery.error instanceof Error
              ? summaryQuery.error.message
              : "无法获取统计数据，请稍后重试"
          }
          action={
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => void summaryQuery.refetch()}
            >
              重试
            </Button>
          }
        />
      ) : (
        <>
          <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
              label="客户"
              value={summary.customers.total}
              hints={[`统计区间新增 ${summary.customers.new_count} 位`]}
            />
            <StatCard
              label="线索转化"
              value={`${summary.leads.conversion_rate}%`}
              hints={[`线索 ${summary.leads.total} 条，已转化 ${summary.leads.converted} 条`]}
            />
            <StatCard
              label="商机"
              value={formatMoney(summary.opportunities.total_amount)}
              hints={[
                `共 ${summary.opportunities.count} 个，赢单 ${summary.opportunities.won_count} 个 / ${formatMoney(summary.opportunities.won_amount)}`,
              ]}
            />
            <StatCard
              label="合同金额"
              value={formatMoney(summary.contracts.total_amount)}
              hints={[
                `共 ${summary.contracts.count} 份，已签署 ${summary.contracts.signed_count} 份 / ${formatMoney(summary.contracts.signed_amount)}`,
              ]}
            />
            <StatCard
              label="订单金额"
              value={formatMoney(summary.orders.total_amount)}
              hints={[
                `共 ${summary.orders.count} 笔，已收 ${formatMoney(summary.orders.received_amount)}，待收 ${formatMoney(summary.orders.outstanding_amount)}`,
              ]}
            />
            <StatCard
              label="回款净额"
              value={formatMoney(summary.finance.net_received)}
              hints={[
                `已确认收款 ${formatMoney(summary.finance.payment_total)}（${summary.finance.payment_count} 笔）`,
                `已退款 ${formatMoney(summary.finance.refund_paid_total)}，待审批 ${summary.finance.refund_pending_count} 笔 / ${formatMoney(summary.finance.refund_pending_amount)}`,
              ]}
            />
            <StatCard
              label="案件总数"
              value={summary.cases.total}
              hints={[
                `商标 ${summary.cases.by_type.find((item) => item.case_type === "trademark")?.count ?? 0}，专利 ${summary.cases.by_type.find((item) => item.case_type === "patent")?.count ?? 0}`,
              ]}
            />
            <StatCard
              label="已作废收款"
              value={summary.finance.voided_count}
              hints={["作废记录不计入回款净额，保留审计留痕"]}
            />
          </div>

          <div className="grid gap-4 lg:grid-cols-2">
            <SectionCard
              title="客户新增趋势"
              description={
                appliedFilters.date_from || appliedFilters.date_to
                  ? "统计区间内按月份汇总（最多 12 个月）"
                  : "近 6 个月新增客户数"
              }
            >
              <div className="flex flex-col gap-2">
                {summary.customers.trend.map((item) => (
                  <div key={item.month} className="flex items-center gap-2 text-sm">
                    <span className="w-16 shrink-0 text-muted-foreground">{item.month}</span>
                    <div className="h-2 flex-1 overflow-hidden rounded-full bg-muted">
                      <div
                        className="h-full rounded-full bg-primary"
                        style={{ width: `${(item.count / maxTrend) * 100}%` }}
                      />
                    </div>
                    <span className="w-8 text-right font-medium">{item.count}</span>
                  </div>
                ))}
              </div>
            </SectionCard>

            <SectionCard title="收款与退款月度汇总" description="已确认收款与已退款金额按月份汇总">
              <div className="rounded-lg border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>月份</TableHead>
                      <TableHead className="text-right">收款金额</TableHead>
                      <TableHead className="text-right">退款金额</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {summary.finance.monthly.map((item) => (
                      <TableRow key={item.month}>
                        <TableCell>{item.month}</TableCell>
                        <TableCell className="text-right">
                          {formatMoney(item.payment_amount)}
                        </TableCell>
                        <TableCell className="text-right">
                          {formatMoney(item.refund_amount)}
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            </SectionCard>

            <SectionCard title="商机阶段分布">
              {summary.opportunities.stages.length === 0 ? (
                <p className="text-sm text-muted-foreground">暂无商机数据</p>
              ) : (
                <div className="rounded-lg border">
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>阶段</TableHead>
                        <TableHead className="text-right">数量</TableHead>
                        <TableHead className="text-right">金额</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {summary.opportunities.stages.map((item) => (
                        <TableRow key={item.stage}>
                          <TableCell>{item.stage_name}</TableCell>
                          <TableCell className="text-right">{item.count}</TableCell>
                          <TableCell className="text-right">{formatMoney(item.amount)}</TableCell>
                        </TableRow>
                      ))}
                    </TableBody>
                  </Table>
                </div>
              )}
            </SectionCard>

            <SectionCard title="订单状态分布">
              {summary.orders.statuses.length === 0 ? (
                <p className="text-sm text-muted-foreground">暂无订单数据</p>
              ) : (
                <div className="rounded-lg border">
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>状态</TableHead>
                        <TableHead className="text-right">数量</TableHead>
                        <TableHead className="text-right">金额</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {summary.orders.statuses.map((item) => (
                        <TableRow key={item.status}>
                          <TableCell>{item.status_label}</TableCell>
                          <TableCell className="text-right">{item.count}</TableCell>
                          <TableCell className="text-right">{formatMoney(item.amount)}</TableCell>
                        </TableRow>
                      ))}
                    </TableBody>
                  </Table>
                </div>
              )}
            </SectionCard>

            <SectionCard title="案件类型分布">
              {summary.cases.by_type.length === 0 ? (
                <p className="text-sm text-muted-foreground">暂无案件数据</p>
              ) : (
                <div className="rounded-lg border">
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>案件类型</TableHead>
                        <TableHead className="text-right">数量</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {summary.cases.by_type.map((item) => (
                        <TableRow key={item.case_type}>
                          <TableCell>{item.case_type_label}</TableCell>
                          <TableCell className="text-right">{item.count}</TableCell>
                        </TableRow>
                      ))}
                    </TableBody>
                  </Table>
                </div>
              )}
            </SectionCard>

            <SectionCard title="案件状态分布">
              {summary.cases.by_status.length === 0 ? (
                <p className="text-sm text-muted-foreground">暂无案件数据</p>
              ) : (
                <div className="rounded-lg border">
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>案件状态</TableHead>
                        <TableHead className="text-right">数量</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {summary.cases.by_status.map((item) => (
                        <TableRow key={item.status}>
                          <TableCell>{item.status_label}</TableCell>
                          <TableCell className="text-right">{item.count}</TableCell>
                        </TableRow>
                      ))}
                    </TableBody>
                  </Table>
                </div>
              )}
            </SectionCard>
          </div>

          <SectionCard
            title="员工业绩"
            description="按订单负责人统计，数据范围受当前账号权限限制"
          >
            {summary.performance.by_owner.length === 0 ? (
              <p className="text-sm text-muted-foreground">暂无业绩数据</p>
            ) : (
              <div className="rounded-lg border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>员工</TableHead>
                      <TableHead>部门</TableHead>
                      <TableHead className="text-right">合同数</TableHead>
                      <TableHead className="text-right">合同金额</TableHead>
                      <TableHead className="text-right">订单数</TableHead>
                      <TableHead className="text-right">订单金额</TableHead>
                      <TableHead className="text-right">已收金额</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {summary.performance.by_owner.map((item) => (
                      <TableRow key={item.owner_user_id}>
                        <TableCell className="font-medium">{item.owner_name}</TableCell>
                        <TableCell>{item.department_name ?? "-"}</TableCell>
                        <TableCell className="text-right">{item.contracts_count}</TableCell>
                        <TableCell className="text-right">
                          {formatMoney(item.contract_amount)}
                        </TableCell>
                        <TableCell className="text-right">{item.orders_count}</TableCell>
                        <TableCell className="text-right">
                          {formatMoney(item.order_amount)}
                        </TableCell>
                        <TableCell className="text-right">
                          {formatMoney(item.received_amount)}
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            )}
          </SectionCard>

          <SectionCard
            title="部门业绩"
            description="按订单与合同所属部门统计，数据范围受当前账号权限限制"
          >
            {summary.performance.by_department.length === 0 ? (
              <p className="text-sm text-muted-foreground">暂无部门业绩数据</p>
            ) : (
              <div className="rounded-lg border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>部门</TableHead>
                      <TableHead className="text-right">合同数</TableHead>
                      <TableHead className="text-right">合同金额</TableHead>
                      <TableHead className="text-right">订单数</TableHead>
                      <TableHead className="text-right">订单金额</TableHead>
                      <TableHead className="text-right">已收金额</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {summary.performance.by_department.map((item) => (
                      <TableRow key={item.department_id}>
                        <TableCell className="font-medium">{item.department_name}</TableCell>
                        <TableCell className="text-right">{item.contracts_count}</TableCell>
                        <TableCell className="text-right">
                          {formatMoney(item.contract_amount)}
                        </TableCell>
                        <TableCell className="text-right">{item.orders_count}</TableCell>
                        <TableCell className="text-right">
                          {formatMoney(item.order_amount)}
                        </TableCell>
                        <TableCell className="text-right">
                          {formatMoney(item.received_amount)}
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            )}
          </SectionCard>
        </>
      )}
    </div>
  )
}
