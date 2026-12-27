"use client"

import * as React from "react"

import { useTabState } from "@/hooks/use-tab-state"
import Link from "next/link"
import { useParams } from "next/navigation"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { ArrowLeftIcon, PlusIcon } from "lucide-react"
import { toast } from "sonner"

import { CaseDetailSheet } from "@/components/cases/case-detail-sheet"
import { CaseFormSheet } from "@/components/cases/case-form-sheet"
import { ContactFormSheet } from "@/components/customers/contact-form-sheet"
import { CustomerFormSheet } from "@/components/customers/customer-form-sheet"
import { ContractDetailSheet } from "@/components/contracts/contract-detail-sheet"
import { ContractFormSheet } from "@/components/contracts/contract-form-sheet"
import { FollowUpFormSheet } from "@/components/follow-ups/follow-up-form-sheet"
import { OpportunityFormSheet } from "@/components/opportunities/opportunity-form-sheet"
import { OrderDetailSheet } from "@/components/orders/order-detail-sheet"
import { OrderFormSheet } from "@/components/orders/order-form-sheet"
import { ConfirmDialog } from "@/components/shared/confirm-dialog"
import { DataTable, type DataTableColumn } from "@/components/shared/data-table"
import { EmptyState } from "@/components/shared/empty-state"
import { ImportExportActions } from "@/components/shared/import-export-actions"
import { LoadingState } from "@/components/shared/loading-state"
import { StatusBadge } from "@/components/shared/status-badge"
import { Button } from "@/components/ui/button"
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs"
import { useAuth } from "@/hooks/use-auth"
import { ApiError } from "@/lib/api"
import {
  CASE_STATUS_OPTIONS,
  CONTRACT_STATUS_OPTIONS,
  CUSTOMER_STATUS_OPTIONS,
  OPPORTUNITY_STATUS_OPTIONS,
  ORDER_STATUS_OPTIONS,
  formatDate,
  formatDateTime,
  formatMoney,
  tagTone,
} from "@/lib/constants"
import { deleteContact } from "@/services/contacts"
import { fetchContracts } from "@/services/contracts"
import { fetchCustomer, updateCustomerStatus } from "@/services/customers"
import { fetchFollowUps } from "@/services/follow-ups"
import { fetchIpCases } from "@/services/ip-cases"
import { fetchOpportunities } from "@/services/opportunities"
import { fetchOptions } from "@/services/options"
import { fetchOrders } from "@/services/orders"
import type { Contact } from "@/types/api"

export default function CustomerDetailPage() {
  const params = useParams<{ id: string }>()
  const customerId = Number(params.id)
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [activeTab, setActiveTab] = useTabState("activeTab", "basic")

  const [editOpen, setEditOpen] = React.useState(false)
  const [contactOpen, setContactOpen] = React.useState(false)
  const [editingContact, setEditingContact] = React.useState<Contact | null>(null)
  const [deletingContact, setDeletingContact] = React.useState<Contact | null>(null)
  const [followUpOpen, setFollowUpOpen] = React.useState(false)
  const [opportunityOpen, setOpportunityOpen] = React.useState(false)
  const [contractOpen, setContractOpen] = React.useState(false)
  const [detailContractId, setDetailContractId] = React.useState<number | null>(null)
  const [contractDetailOpen, setContractDetailOpen] = React.useState(false)
  const [orderOpen, setOrderOpen] = React.useState(false)
  const [orderContractId, setOrderContractId] = React.useState<number | undefined>(undefined)
  const [detailOrderId, setDetailOrderId] = React.useState<number | null>(null)
  const [orderDetailOpen, setOrderDetailOpen] = React.useState(false)
  const [caseOpen, setCaseOpen] = React.useState(false)
  const [detailCaseId, setDetailCaseId] = React.useState<number | null>(null)
  const [caseDetailOpen, setCaseDetailOpen] = React.useState(false)
  const [statusOpen, setStatusOpen] = React.useState(false)

  const customerQuery = useQuery({
    queryKey: ["customer", customerId],
    queryFn: () => fetchCustomer(customerId),
    enabled: Number.isFinite(customerId),
  })

  const optionsQuery = useQuery({
    queryKey: ["options"],
    queryFn: fetchOptions,
  })

  const followUpsQuery = useQuery({
    queryKey: ["follow-ups", { customer_id: customerId }],
    queryFn: () => fetchFollowUps({ customer_id: customerId, per_page: 50 }),
    enabled: Number.isFinite(customerId) && can("follow-ups.view"),
  })

  const opportunitiesQuery = useQuery({
    queryKey: ["opportunities", { customer_id: customerId }],
    queryFn: () => fetchOpportunities({ customer_id: customerId, per_page: 50 }),
    enabled: Number.isFinite(customerId) && can("opportunities.view"),
  })

  const contractsQuery = useQuery({
    queryKey: ["contracts", { customer_id: customerId }],
    queryFn: () => fetchContracts({ customer_id: customerId, per_page: 50 }),
    enabled: Number.isFinite(customerId) && can("contracts.view"),
  })

  const ordersQuery = useQuery({
    queryKey: ["orders", { customer_id: customerId }],
    queryFn: () => fetchOrders({ customer_id: customerId, per_page: 50 }),
    enabled: Number.isFinite(customerId) && can("orders.view"),
  })

  const casesQuery = useQuery({
    queryKey: ["ip-cases", { customer_id: customerId }],
    queryFn: () => fetchIpCases({ customer_id: customerId, per_page: 50 }),
    enabled: Number.isFinite(customerId) && can("ip-cases.view"),
  })

  const statusMutation = useMutation({
    mutationFn: (status: "active" | "inactive") => updateCustomerStatus(customerId, status),
    onSuccess: () => {
      toast.success("客户状态已更新")
      void queryClient.invalidateQueries({ queryKey: ["customer", customerId] })
      void queryClient.invalidateQueries({ queryKey: ["customers"] })
      setStatusOpen(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "操作失败，请稍后重试")
    },
  })

  const deleteContactMutation = useMutation({
    mutationFn: (contactId: number) => deleteContact(contactId),
    onSuccess: () => {
      toast.success("联系人已删除")
      void queryClient.invalidateQueries({ queryKey: ["customer", customerId] })
      void queryClient.invalidateQueries({ queryKey: ["contacts"] })
      setDeletingContact(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "删除失败，请稍后重试")
    },
  })

  const customer = customerQuery.data
  const contacts = customer?.contacts ?? []
  const followUps = followUpsQuery.data?.items ?? []
  const opportunities = opportunitiesQuery.data?.items ?? []
  const contracts = contractsQuery.data?.items ?? []
  const orders = ordersQuery.data?.items ?? []
  const cases = casesQuery.data?.items ?? []
  const levelOptions = optionsQuery.data?.dictionaries.customer_level ?? []
  const sourceOptions = optionsQuery.data?.dictionaries.customer_source ?? []
  const levelLabel =
    levelOptions.find((item) => item.value === customer?.level)?.label ?? customer?.level ?? "-"
  const sourceLabel =
    sourceOptions.find((item) => item.value === customer?.source)?.label ?? customer?.source ?? "-"

  const contactColumns = React.useMemo<DataTableColumn<Contact>[]>(
    () => [
      {
        accessorKey: "name",
        header: "姓名",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex items-center gap-2">
            <span className="font-medium">{row.original.name}</span>
            {row.original.is_primary && <StatusBadge label="主要联系人" tone="primary" />}
          </div>
        ),
      },
      {
        accessorKey: "position",
        header: "职务",
        enableSorting: false,
        cell: ({ row }) => row.original.position ?? "-",
      },
      {
        accessorKey: "phone",
        header: "手机",
        enableSorting: false,
        cell: ({ row }) => row.original.phone ?? "-",
      },
      {
        accessorKey: "email",
        header: "邮箱",
        enableSorting: false,
        cell: ({ row }) => row.original.email ?? "-",
      },
      {
        accessorKey: "wechat",
        header: "微信",
        enableSorting: false,
        cell: ({ row }) => row.original.wechat ?? "-",
      },
      {
        id: "actions",
        header: "操作",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex items-center gap-1">
            {can("contacts.update") && (
              <Button
                type="button"
                variant="ghost"
                size="sm"
                onClick={() => {
                  setEditingContact(row.original)
                  setContactOpen(true)
                }}
              >
                编辑
              </Button>
            )}
            {can("contacts.delete") && (
              <Button
                type="button"
                variant="ghost"
                size="sm"
                className="text-destructive"
                onClick={() => setDeletingContact(row.original)}
              >
                删除
              </Button>
            )}
          </div>
        ),
      },
    ],
    [can]
  )

  if (customerQuery.isLoading) {
    return <LoadingState text="正在加载客户详情" />
  }

  if (customerQuery.isError || !customer) {
    return (
      <EmptyState
        title="客户加载失败"
        description={
          customerQuery.error instanceof Error ? customerQuery.error.message : "客户不存在或无权访问"
        }
        action={
          <div className="flex gap-2">
            <Button type="button" variant="outline" size="sm" onClick={() => void customerQuery.refetch()}>
              重试
            </Button>
            <Button type="button" variant="outline" size="sm" asChild>
              <Link href="/customers">返回客户列表</Link>
            </Button>
          </div>
        }
      />
    )
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex flex-col gap-2">
          <Link
            href="/customers"
            className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
          >
            <ArrowLeftIcon className="size-4" />
            返回客户列表
          </Link>
          <div className="flex flex-wrap items-center gap-2">
            <h1 className="font-heading text-lg font-semibold">{customer.name}</h1>
            <StatusBadge status={customer.status} options={CUSTOMER_STATUS_OPTIONS} />
            <StatusBadge
              label={levelLabel}
              tone={customer.level === "vip" ? "danger" : customer.level === "important" ? "warning" : "neutral"}
            />
          </div>
          <p className="text-sm text-muted-foreground">
            {customer.customer_no} · {customer.customer_type_label} · 负责人 {customer.owner?.name ?? "-"} ·
            创建于 {formatDate(customer.created_at)}
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {can("customers.update") && (
            <Button type="button" variant="outline" onClick={() => setEditOpen(true)}>
              编辑
            </Button>
          )}
          {can("follow-ups.create") && (
            <Button type="button" onClick={() => setFollowUpOpen(true)}>
              <PlusIcon data-icon="inline-start" />
              新增跟进
            </Button>
          )}
          {can("customers.status") && (
            <Button
              type="button"
              variant="outline"
              className={customer.status === "active" ? "text-destructive" : undefined}
              onClick={() => setStatusOpen(true)}
            >
              {customer.status === "active" ? "停用客户" : "启用客户"}
            </Button>
          )}
        </div>
      </div>

      <Tabs value={activeTab} onValueChange={setActiveTab} className="gap-4">
        <TabsList>
          <TabsTrigger value="basic">基本信息</TabsTrigger>
          <TabsTrigger value="contacts">联系人（{contacts.length}）</TabsTrigger>
          <TabsTrigger value="followups">跟进记录（{followUps.length}）</TabsTrigger>
          <TabsTrigger value="opportunities">商机（{opportunities.length}）</TabsTrigger>
          <TabsTrigger value="contracts">合同（{contracts.length}）</TabsTrigger>
          <TabsTrigger value="orders">订单（{orders.length}）</TabsTrigger>
          <TabsTrigger value="cases">案件</TabsTrigger>
        </TabsList>

        <TabsContent value="basic">
          <div className="flex flex-col gap-4 rounded-xl border bg-card p-4">
            <div className="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
              <InfoItem label="客户编号" value={customer.customer_no} />
              <InfoItem label="客户类型" value={customer.customer_type_label} />
              <InfoItem label="所属行业" value={customer.industry} />
              <InfoItem label="客户来源" value={sourceLabel} />
              <InfoItem label="客户等级" value={levelLabel} />
              <InfoItem label="负责人" value={customer.owner?.name} />
              <InfoItem label="所属部门" value={customer.department?.name} />
              <InfoItem label="联系电话" value={customer.phone} />
              <InfoItem label="邮箱" value={customer.email} />
              <InfoItem label="统一社会信用代码" value={customer.credit_code} />
              <InfoItem
                label="所在地区"
                value={[customer.province, customer.city, customer.district]
                  .filter(Boolean)
                  .join(" / ")}
              />
              <InfoItem label="联系地址" value={customer.address} />
              <InfoItem label="创建时间" value={formatDateTime(customer.created_at)} />
              <InfoItem label="最近跟进" value={formatDateTime(customer.last_follow_up_at)} />
            </div>

            <div className="flex flex-col gap-1 text-sm">
              <span className="text-xs text-muted-foreground">客户标签</span>
              <div className="flex flex-wrap gap-1">
                {(customer.tags ?? []).length > 0 ? (
                  customer.tags?.map((tag) => (
                    <StatusBadge key={tag.id} label={tag.name} tone={tagTone(tag.color)} />
                  ))
                ) : (
                  <span className="text-muted-foreground">暂无标签</span>
                )}
              </div>
            </div>

            <div className="flex flex-col gap-1 text-sm">
              <span className="text-xs text-muted-foreground">备注</span>
              <span className="whitespace-pre-wrap">{customer.remark || "-"}</span>
            </div>

            {(customer.owner_histories ?? []).length > 0 && (
              <div className="flex flex-col gap-2 border-t pt-4 text-sm">
                <span className="text-xs text-muted-foreground">负责人变更历史</span>
                <div className="flex flex-col gap-2">
                  {customer.owner_histories?.map((history) => (
                    <div key={history.id} className="rounded-lg border p-3">
                      <div className="flex flex-wrap items-center gap-2">
                        <span>
                          {history.before?.owner_name ?? "未分配"} →{" "}
                          {history.after?.owner_name ?? "未分配"}
                        </span>
                        <span className="ml-auto text-xs text-muted-foreground">
                          {formatDateTime(history.created_at)}
                        </span>
                      </div>
                      <div className="mt-1 text-xs text-muted-foreground">
                        操作人：{history.operator?.name ?? "-"}
                      </div>
                    </div>
                  ))}
                </div>
              </div>
            )}
          </div>
        </TabsContent>

        <TabsContent value="contacts">
          <div className="flex flex-col gap-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <p className="text-sm text-muted-foreground">共 {contacts.length} 位联系人</p>
              <div className="flex items-center gap-2">
                <ImportExportActions
                  module="contacts"
                  query={{ customer_id: customer?.id }}
                  canExport={can("contacts.export")}
                  canImport={can("contacts.import")}
                  label="联系人"
                />
                {can("contacts.create") && (
                  <Button
                    type="button"
                    size="sm"
                    onClick={() => {
                      setEditingContact(null)
                      setContactOpen(true)
                    }}
                  >
                    <PlusIcon data-icon="inline-start" />
                    新增联系人
                  </Button>
                )}
              </div>
            </div>
            <DataTable
              columns={contactColumns}
              data={contacts}
              getRowId={(row) => String(row.id)}
              emptyTitle="暂无联系人"
              emptyDescription="点击「新增联系人」维护客户联系人信息"
            />
          </div>
        </TabsContent>

        <TabsContent value="followups">
          {!can("follow-ups.view") ? (
            <EmptyState title="无查看跟进记录权限" />
          ) : (
            <div className="flex flex-col gap-3">
              <div className="flex items-center justify-between">
                <p className="text-sm text-muted-foreground">共 {followUps.length} 条跟进记录</p>
                {can("follow-ups.create") && (
                  <Button type="button" size="sm" onClick={() => setFollowUpOpen(true)}>
                    <PlusIcon data-icon="inline-start" />
                    新增跟进
                  </Button>
                )}
              </div>
              {followUpsQuery.isLoading ? (
                <LoadingState />
              ) : followUpsQuery.isError ? (
                <EmptyState
                  title="跟进记录加载失败"
                  description={followUpsQuery.error instanceof Error ? followUpsQuery.error.message : undefined}
                  action={
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => void followUpsQuery.refetch()}
                    >
                      重试
                    </Button>
                  }
                />
              ) : followUps.length === 0 ? (
                <EmptyState title="暂无跟进记录" description="点击「新增跟进」记录与客户的沟通情况" />
              ) : (
                <div className="flex flex-col gap-3">
                  {followUps.map((item) => (
                    <div key={item.id} className="rounded-xl border bg-card p-4 text-sm">
                      <div className="flex flex-wrap items-center gap-2">
                        <StatusBadge label={item.type_label} tone="info" />
                        <span className="text-muted-foreground">{item.user?.name ?? "-"}</span>
                        {item.contact && (
                          <span className="text-muted-foreground">联系人：{item.contact.name}</span>
                        )}
                        <span className="ml-auto text-xs text-muted-foreground">
                          {formatDateTime(item.created_at)}
                        </span>
                      </div>
                      <div className="mt-2 whitespace-pre-wrap">{item.content}</div>
                      {item.result && (
                        <div className="mt-1 text-xs text-muted-foreground">结果：{item.result}</div>
                      )}
                      {item.next_follow_at && (
                        <div className="mt-1 text-xs text-muted-foreground">
                          下次跟进：{formatDateTime(item.next_follow_at)}
                        </div>
                      )}
                    </div>
                  ))}
                </div>
              )}
            </div>
          )}
        </TabsContent>

        <TabsContent value="opportunities">
          {!can("opportunities.view") ? (
            <EmptyState title="无查看商机权限" />
          ) : (
            <div className="flex flex-col gap-3">
              <div className="flex items-center justify-between">
                <p className="text-sm text-muted-foreground">共 {opportunities.length} 个商机</p>
                {can("opportunities.create") && (
                  <Button type="button" size="sm" onClick={() => setOpportunityOpen(true)}>
                    <PlusIcon data-icon="inline-start" />
                    新增商机
                  </Button>
                )}
              </div>
              {opportunitiesQuery.isLoading ? (
                <LoadingState />
              ) : opportunitiesQuery.isError ? (
                <EmptyState
                  title="商机加载失败"
                  description={
                    opportunitiesQuery.error instanceof Error
                      ? opportunitiesQuery.error.message
                      : undefined
                  }
                  action={
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => void opportunitiesQuery.refetch()}
                    >
                      重试
                    </Button>
                  }
                />
              ) : opportunities.length === 0 ? (
                <EmptyState title="暂无商机" description="点击「新增商机」为该客户创建销售商机" />
              ) : (
                <div className="flex flex-col gap-3">
                  {opportunities.map((item) => (
                    <div key={item.id} className="rounded-xl border bg-card p-4 text-sm">
                      <div className="flex flex-wrap items-center gap-2">
                        <Link
                          href={`/opportunities/${item.id}`}
                          className="font-medium text-primary underline-offset-2 hover:underline"
                        >
                          {item.name}
                        </Link>
                        <StatusBadge status={item.status} options={OPPORTUNITY_STATUS_OPTIONS} />
                        <StatusBadge
                          label={item.stage_name ?? item.stage}
                          tone={
                            item.stage_config?.is_won
                              ? "success"
                              : item.stage_config?.is_lost
                                ? "danger"
                                : "primary"
                          }
                        />
                        <span className="ml-auto text-xs text-muted-foreground">
                          {item.opportunity_no}
                        </span>
                      </div>
                      <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                        <span>预计金额：{formatMoney(item.amount)}</span>
                        <span>概率：{item.probability}%</span>
                        <span>负责人：{item.owner?.name ?? "-"}</span>
                        <span>预计成交：{formatDate(item.expected_close_date)}</span>
                        {typeof item.quotes_count === "number" && (
                          <span>报价单：{item.quotes_count} 份</span>
                        )}
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </div>
          )}
        </TabsContent>
        <TabsContent value="contracts">
          {!can("contracts.view") ? (
            <EmptyState title="无查看合同权限" />
          ) : (
            <div className="flex flex-col gap-3">
              <div className="flex items-center justify-between">
                <p className="text-sm text-muted-foreground">共 {contracts.length} 份合同</p>
                {can("contracts.create") && (
                  <Button type="button" size="sm" onClick={() => setContractOpen(true)}>
                    <PlusIcon data-icon="inline-start" />
                    新增合同
                  </Button>
                )}
              </div>
              {contractsQuery.isLoading ? (
                <LoadingState />
              ) : contractsQuery.isError ? (
                <EmptyState
                  title="合同加载失败"
                  description={
                    contractsQuery.error instanceof Error
                      ? contractsQuery.error.message
                      : undefined
                  }
                  action={
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => void contractsQuery.refetch()}
                    >
                      重试
                    </Button>
                  }
                />
              ) : contracts.length === 0 ? (
                <EmptyState title="暂无合同" description="点击「新增合同」为该客户创建服务合同" />
              ) : (
                <div className="flex flex-col gap-3">
                  {contracts.map((item) => (
                    <button
                      key={item.id}
                      type="button"
                      className="rounded-xl border bg-card p-4 text-left text-sm transition-colors hover:bg-muted/40"
                      onClick={() => {
                        setDetailContractId(item.id)
                        setContractDetailOpen(true)
                      }}
                    >
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="font-medium">{item.name}</span>
                        <StatusBadge status={item.status} options={CONTRACT_STATUS_OPTIONS} />
                        <span className="ml-auto text-xs text-muted-foreground">
                          {item.contract_no}
                        </span>
                      </div>
                      <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                        <span>合同金额：{formatMoney(item.total_amount)}</span>
                        <span>签约日期：{formatDate(item.sign_date)}</span>
                        <span>负责人：{item.owner?.name ?? "-"}</span>
                        {item.quote && <span>关联报价：{item.quote.quote_no}</span>}
                      </div>
                    </button>
                  ))}
                </div>
              )}
            </div>
          )}
        </TabsContent>
        <TabsContent value="orders">
          {!can("orders.view") ? (
            <EmptyState title="无查看订单权限" />
          ) : (
            <div className="flex flex-col gap-3">
              <div className="flex items-center justify-between">
                <p className="text-sm text-muted-foreground">共 {orders.length} 个订单</p>
                {can("orders.create") && (
                  <Button type="button" size="sm" onClick={() => setOrderOpen(true)}>
                    <PlusIcon data-icon="inline-start" />
                    新增订单
                  </Button>
                )}
              </div>
              {ordersQuery.isLoading ? (
                <LoadingState />
              ) : ordersQuery.isError ? (
                <EmptyState
                  title="订单加载失败"
                  description={
                    ordersQuery.error instanceof Error
                      ? ordersQuery.error.message
                      : undefined
                  }
                  action={
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => void ordersQuery.refetch()}
                    >
                      重试
                    </Button>
                  }
                />
              ) : orders.length === 0 ? (
                <EmptyState title="暂无订单" description="点击「新增订单」为该客户创建订单" />
              ) : (
                <div className="flex flex-col gap-3">
                  {orders.map((item) => (
                    <button
                      key={item.id}
                      type="button"
                      className="rounded-xl border bg-card p-4 text-left text-sm transition-colors hover:bg-muted/40"
                      onClick={() => {
                        setDetailOrderId(item.id)
                        setOrderDetailOpen(true)
                      }}
                    >
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="font-medium">{item.order_no}</span>
                        <StatusBadge status={item.status} options={ORDER_STATUS_OPTIONS} />
                        <span className="ml-auto text-xs text-muted-foreground">
                          {formatDate(item.order_date)}
                        </span>
                      </div>
                      <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                        <span>订单金额：{formatMoney(item.total_amount)}</span>
                        <span>已收金额：{formatMoney(item.received_amount)}</span>
                        <span>负责人：{item.owner?.name ?? "-"}</span>
                        <span>
                          来源：{item.contract ? `${item.contract.contract_no}` : "手动创建"}
                        </span>
                      </div>
                    </button>
                  ))}
                </div>
              )}
            </div>
          )}
        </TabsContent>
        <TabsContent value="cases">
          {!can("ip-cases.view") ? (
            <EmptyState title="无查看案件权限" />
          ) : (
            <div className="flex flex-col gap-3">
              <div className="flex items-center justify-between">
                <p className="text-sm text-muted-foreground">共 {cases.length} 个案件</p>
                {can("ip-cases.create") && (
                  <Button type="button" size="sm" onClick={() => setCaseOpen(true)}>
                    <PlusIcon data-icon="inline-start" />
                    新增案件
                  </Button>
                )}
              </div>
              {casesQuery.isLoading ? (
                <LoadingState />
              ) : casesQuery.isError ? (
                <EmptyState
                  title="案件加载失败"
                  description={
                    casesQuery.error instanceof Error
                      ? casesQuery.error.message
                      : undefined
                  }
                  action={
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => void casesQuery.refetch()}
                    >
                      重试
                    </Button>
                  }
                />
              ) : cases.length === 0 ? (
                <EmptyState title="暂无案件" description="点击「新增案件」为该客户创建案件" />
              ) : (
                <div className="flex flex-col gap-3">
                  {cases.map((item) => (
                    <button
                      key={item.id}
                      type="button"
                      className="rounded-xl border bg-card p-4 text-left text-sm transition-colors hover:bg-muted/40"
                      onClick={() => {
                        setDetailCaseId(item.id)
                        setCaseDetailOpen(true)
                      }}
                    >
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="font-medium">{item.case_no}</span>
                        <span>{item.case_name}</span>
                        <StatusBadge status={item.status} options={CASE_STATUS_OPTIONS} />
                        <StatusBadge label={item.case_type_label} tone="info" />
                        <span className="ml-auto text-xs text-muted-foreground">
                          {item.next_deadline_at
                            ? `下一期限：${formatDate(item.next_deadline_at)}`
                            : "暂无期限"}
                        </span>
                      </div>
                      <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                        <span>申请主体：{item.applicant_name || "-"}</span>
                        <span>申请号：{item.application_no || "-"}</span>
                        <span>经办人：{item.handler?.name ?? "-"}</span>
                        <span>创建时间：{formatDateTime(item.created_at)}</span>
                      </div>
                    </button>
                  ))}
                </div>
              )}
            </div>
          )}
        </TabsContent>
      </Tabs>

      <CustomerFormSheet open={editOpen} onOpenChange={setEditOpen} customer={customer} />

      <ContactFormSheet
        open={contactOpen}
        onOpenChange={setContactOpen}
        customerId={customer.id}
        contact={editingContact}
      />

      <FollowUpFormSheet
        open={followUpOpen}
        onOpenChange={setFollowUpOpen}
        customerId={customer.id}
        customerLabel={customer.name}
        contacts={contacts}
      />

      <OpportunityFormSheet
        open={opportunityOpen}
        onOpenChange={setOpportunityOpen}
        customerId={customer.id}
        customerLabel={customer.name}
      />

      <ContractFormSheet
        open={contractOpen}
        onOpenChange={setContractOpen}
        customerId={customer.id}
        customerLabel={customer.name}
      />

      <ContractDetailSheet
        open={contractDetailOpen}
        onOpenChange={setContractDetailOpen}
        contractId={detailContractId}
        onGenerateOrder={(contract) => {
          setContractDetailOpen(false)
          setOrderContractId(contract.id)
          setOrderOpen(true)
        }}
      />

      <OrderFormSheet
        open={orderOpen}
        onOpenChange={(open) => {
          setOrderOpen(open)
          if (!open) setOrderContractId(undefined)
        }}
        order={null}
        customerId={orderContractId ? undefined : customer.id}
        customerLabel={orderContractId ? undefined : customer.name}
        contractId={orderContractId}
      />

      <OrderDetailSheet
        open={orderDetailOpen}
        onOpenChange={setOrderDetailOpen}
        orderId={detailOrderId}
      />

      <CaseFormSheet
        open={caseOpen}
        onOpenChange={setCaseOpen}
        customerId={customer.id}
        customerLabel={customer.name}
      />

      <CaseDetailSheet
        open={caseDetailOpen}
        onOpenChange={setCaseDetailOpen}
        caseId={detailCaseId}
      />

      <ConfirmDialog
        open={statusOpen}
        onOpenChange={setStatusOpen}
        title={customer.status === "active" ? "确认停用该客户？" : "确认启用该客户？"}
        description={
          customer.status === "active"
            ? `停用后「${customer.name}」将标记为停用状态，历史合同、订单与案件数据会保留。`
            : `启用后「${customer.name}」将恢复正常合作状态。`
        }
        variant={customer.status === "active" ? "destructive" : "default"}
        confirmText={customer.status === "active" ? "停用" : "启用"}
        loading={statusMutation.isPending}
        onConfirm={() => statusMutation.mutate(customer.status === "active" ? "inactive" : "active")}
      />

      <ConfirmDialog
        open={Boolean(deletingContact)}
        onOpenChange={(open) => {
          if (!open) setDeletingContact(null)
        }}
        title="确认删除该联系人？"
        description={
          deletingContact
            ? `删除后「${deletingContact.name}」的联系人信息将无法恢复。`
            : undefined
        }
        variant="destructive"
        confirmText="删除"
        loading={deleteContactMutation.isPending}
        onConfirm={() => {
          if (deletingContact) deleteContactMutation.mutate(deletingContact.id)
        }}
      />
    </div>
  )
}

function InfoItem({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div className="flex flex-col gap-1">
      <span className="text-xs text-muted-foreground">{label}</span>
      <span className="break-words">{value || "-"}</span>
    </div>
  )
}
