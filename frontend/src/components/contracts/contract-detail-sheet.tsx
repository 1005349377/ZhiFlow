"use client"

import * as React from "react"
import Link from "next/link"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { DownloadIcon, PaperclipIcon, Trash2Icon, UploadIcon } from "lucide-react"
import { toast } from "sonner"

import { ConfirmDialog } from "@/components/shared/confirm-dialog"
import { EmptyState } from "@/components/shared/empty-state"
import { LoadingState } from "@/components/shared/loading-state"
import { StatusBadge } from "@/components/shared/status-badge"
import { Button } from "@/components/ui/button"
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from "@/components/ui/sheet"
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
import { CONTRACT_STATUS_OPTIONS, formatDate, formatDateTime, formatMoney } from "@/lib/constants"
import {
  deleteContractAttachment,
  downloadContractAttachment,
  fetchContract,
  updateContractStatus,
  uploadContractAttachment,
} from "@/services/contracts"
import type { Contract, ContractAttachment, ContractStatus } from "@/types/api"

interface StatusAction {
  status: ContractStatus
  label: string
  confirmTitle: string
  confirmText: string
  destructive?: boolean
}

const STATUS_ACTIONS: Record<string, StatusAction[]> = {
  draft: [
    {
      status: "pending",
      label: "提交待签署",
      confirmTitle: "确认提交合同待签署？",
      confirmText: "提交待签署",
    },
  ],
  pending: [
    {
      status: "signed",
      label: "标记已签署",
      confirmTitle: "确认合同已签署？",
      confirmText: "确认已签署",
    },
    {
      status: "expired",
      label: "标记已到期",
      confirmTitle: "确认将该合同标记为已到期？",
      confirmText: "标记已到期",
    },
  ],
  signed: [
    {
      status: "terminated",
      label: "终止合同",
      confirmTitle: "确认终止该合同？",
      confirmText: "确认终止",
      destructive: true,
    },
    {
      status: "expired",
      label: "标记已到期",
      confirmTitle: "确认将该合同标记为已到期？",
      confirmText: "标记已到期",
    },
  ],
}

function formatFileSize(size: number): string {
  if (!Number.isFinite(size) || size <= 0) return "0 B"
  if (size < 1024) return `${size} B`
  if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`
  return `${(size / 1024 / 1024).toFixed(2)} MB`
}

export interface ContractDetailSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  contractId: number | null
  onEdit?: (contract: Contract) => void
  onGenerateOrder?: (contract: Contract) => void
}

export function ContractDetailSheet({
  open,
  onOpenChange,
  contractId,
  onEdit,
  onGenerateOrder,
}: ContractDetailSheetProps) {
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const fileInputRef = React.useRef<HTMLInputElement | null>(null)
  const [pendingAction, setPendingAction] = React.useState<StatusAction | null>(null)
  const [deletingAttachment, setDeletingAttachment] =
    React.useState<ContractAttachment | null>(null)

  const contractQuery = useQuery({
    queryKey: ["contract", contractId],
    queryFn: () => fetchContract(Number(contractId)),
    enabled: open && Boolean(contractId),
  })

  const statusMutation = useMutation({
    mutationFn: ({ id, status }: { id: number; status: ContractStatus }) =>
      updateContractStatus(id, status),
    onSuccess: (saved) => {
      toast.success("合同状态已更新")
      void queryClient.invalidateQueries({ queryKey: ["contracts"] })
      void queryClient.invalidateQueries({ queryKey: ["contract", saved.id] })
      void queryClient.invalidateQueries({ queryKey: ["customer", saved.customer_id] })
      setPendingAction(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "操作失败，请稍后重试")
    },
  })

  const uploadMutation = useMutation({
    mutationFn: ({ contractId: id, file }: { contractId: number; file: File }) =>
      uploadContractAttachment(id, file),
    onSuccess: () => {
      toast.success("附件上传成功")
      void queryClient.invalidateQueries({ queryKey: ["contract", contractId] })
      if (fileInputRef.current) fileInputRef.current.value = ""
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "上传失败，请稍后重试")
    },
  })

  const deleteMutation = useMutation({
    mutationFn: (attachment: ContractAttachment) =>
      deleteContractAttachment(Number(contractId), attachment.id),
    onSuccess: () => {
      toast.success("附件已删除")
      void queryClient.invalidateQueries({ queryKey: ["contract", contractId] })
      setDeletingAttachment(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "删除失败，请稍后重试")
    },
  })

  const contract = contractQuery.data
  const items = contract?.items ?? []
  const attachments = contract?.attachments ?? []
  const actions = contract ? STATUS_ACTIONS[contract.status] ?? [] : []

  const handleDownload = async (attachment: ContractAttachment) => {
    if (!contract) return
    try {
      await downloadContractAttachment(contract.id, attachment.id, attachment.file_name)
    } catch (error) {
      toast.error(error instanceof ApiError ? error.message : "下载失败，请稍后重试")
    }
  }

  return (
    <>
      <Sheet open={open} onOpenChange={onOpenChange}>
        <SheetContent className="w-full overflow-y-auto sm:max-w-3xl">
          <SheetHeader>
            <SheetTitle>
              {contract ? `合同 ${contract.contract_no}` : "合同详情"}
            </SheetTitle>
            <SheetDescription>
              {contract
                ? `${contract.name} · 负责人 ${contract.owner?.name ?? "-"}`
                : "查看合同明细、附件与状态流转"}
            </SheetDescription>
          </SheetHeader>

          {contractQuery.isLoading ? (
            <div className="px-4">
              <LoadingState />
            </div>
          ) : contractQuery.isError || !contract ? (
            <EmptyState
              title="合同加载失败"
              description={
                contractQuery.error instanceof Error
                  ? contractQuery.error.message
                  : "合同不存在或无权访问"
              }
              action={
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => void contractQuery.refetch()}
                >
                  重试
                </Button>
              }
            />
          ) : (
            <div className="flex flex-col gap-5 px-4 pb-6">
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge status={contract.status} options={CONTRACT_STATUS_OPTIONS} />
                <span className="text-sm text-muted-foreground">
                  合同金额：{formatMoney(contract.total_amount)}
                </span>
                <span className="ml-auto text-xs text-muted-foreground">
                  创建于 {formatDateTime(contract.created_at)}
                </span>
              </div>

              <div className="grid gap-3 rounded-lg border p-3 text-sm sm:grid-cols-2">
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">客户</span>
                  {contract.customer ? (
                    <Link
                      href={`/customers/${contract.customer.id}`}
                      className="text-primary underline-offset-2 hover:underline"
                    >
                      {contract.customer.name}
                    </Link>
                  ) : (
                    <span>-</span>
                  )}
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">关联报价单</span>
                  {contract.quote ? (
                    <span>{contract.quote.quote_no}</span>
                  ) : (
                    <span>-</span>
                  )}
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">签约日期</span>
                  <span>{formatDate(contract.sign_date)}</span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">服务期限</span>
                  <span>
                    {formatDate(contract.start_date)} ~ {formatDate(contract.end_date)}
                  </span>
                </div>
              </div>

              <div className="flex flex-wrap gap-2">
                {contract.status === "draft" && can("contracts.update") && onEdit && (
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => onEdit(contract)}
                  >
                    编辑合同
                  </Button>
                )}
                {contract.status === "signed" &&
                  can("orders.create") &&
                  onGenerateOrder && (
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => onGenerateOrder(contract)}
                    >
                      生成订单
                    </Button>
                  )}
                {can("contracts.status") &&
                  actions.map((action) => (
                    <Button
                      key={action.status}
                      type="button"
                      variant={action.destructive ? "destructive" : "outline"}
                      size="sm"
                      onClick={() => setPendingAction(action)}
                    >
                      {action.label}
                    </Button>
                  ))}
              </div>

              <div className="rounded-lg border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>项目名称</TableHead>
                      <TableHead className="text-right">数量</TableHead>
                      <TableHead className="text-right">单价</TableHead>
                      <TableHead className="text-right">金额</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {items.map((item) => (
                      <TableRow key={item.id}>
                        <TableCell>
                          <div className="flex flex-col">
                            <span className="font-medium">{item.item_name}</span>
                            {item.description && (
                              <span className="text-xs text-muted-foreground">
                                {item.description}
                              </span>
                            )}
                          </div>
                        </TableCell>
                        <TableCell className="text-right">{Number(item.quantity)}</TableCell>
                        <TableCell className="text-right">{formatMoney(item.unit_price)}</TableCell>
                        <TableCell className="text-right">{formatMoney(item.amount)}</TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>

              <div className="flex flex-col gap-1 rounded-lg border bg-muted/40 p-3 text-sm">
                <div className="flex justify-between font-semibold">
                  <span>合同总额</span>
                  <span>{formatMoney(contract.total_amount)}</span>
                </div>
              </div>

              <div className="flex flex-col gap-3">
                <div className="flex items-center justify-between">
                  <span className="flex items-center gap-1.5 text-sm font-medium">
                    <PaperclipIcon className="size-4" />
                    合同附件（{attachments.length}）
                  </span>
                  {can("contracts.attachments") && (
                    <>
                      <input
                        ref={fileInputRef}
                        type="file"
                        className="hidden"
                        onChange={(event) => {
                          const file = event.target.files?.[0]
                          if (file) {
                            uploadMutation.mutate({ contractId: contract.id, file })
                          }
                        }}
                      />
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={uploadMutation.isPending}
                        onClick={() => fileInputRef.current?.click()}
                      >
                        <UploadIcon data-icon="inline-start" />
                        {uploadMutation.isPending ? "上传中..." : "上传附件"}
                      </Button>
                    </>
                  )}
                </div>

                {attachments.length === 0 ? (
                  <p className="rounded-lg border border-dashed p-4 text-center text-sm text-muted-foreground">
                    暂无附件，合同附件仅存储于私有磁盘，下载需登录鉴权
                  </p>
                ) : (
                  <div className="flex flex-col gap-2">
                    {attachments.map((attachment) => (
                      <div
                        key={attachment.id}
                        className="flex flex-wrap items-center gap-2 rounded-lg border p-3 text-sm"
                      >
                        <div className="flex min-w-0 flex-1 flex-col">
                          <span className="truncate font-medium">{attachment.file_name}</span>
                          <span className="text-xs text-muted-foreground">
                            {formatFileSize(attachment.file_size)} ·{" "}
                            {attachment.uploader?.name ?? "-"} ·{" "}
                            {formatDateTime(attachment.created_at)}
                          </span>
                        </div>
                        <Button
                          type="button"
                          variant="outline"
                          size="sm"
                          onClick={() => void handleDownload(attachment)}
                        >
                          <DownloadIcon data-icon="inline-start" />
                          下载
                        </Button>
                        {can("contracts.attachments") && (
                          <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="text-destructive"
                            onClick={() => setDeletingAttachment(attachment)}
                          >
                            <Trash2Icon data-icon="inline-start" />
                            删除
                          </Button>
                        )}
                      </div>
                    ))}
                  </div>
                )}
              </div>

              {contract.remark && (
                <div className="flex flex-col gap-1 text-sm">
                  <span className="text-xs text-muted-foreground">备注</span>
                  <span className="whitespace-pre-wrap">{contract.remark}</span>
                </div>
              )}
            </div>
          )}
        </SheetContent>
      </Sheet>

      <ConfirmDialog
        open={Boolean(pendingAction)}
        onOpenChange={(next) => {
          if (!next) setPendingAction(null)
        }}
        title={pendingAction?.confirmTitle ?? "确认操作"}
        description={
          contract && pendingAction
            ? `合同「${contract.contract_no}」当前状态为「${contract.status_label}」，确认变更为「${pendingAction.label}」？`
            : undefined
        }
        variant={pendingAction?.destructive ? "destructive" : "default"}
        confirmText={pendingAction?.confirmText ?? "确认"}
        loading={statusMutation.isPending}
        onConfirm={() => {
          if (contract && pendingAction) {
            statusMutation.mutate({ id: contract.id, status: pendingAction.status })
          }
        }}
      />

      <ConfirmDialog
        open={Boolean(deletingAttachment)}
        onOpenChange={(next) => {
          if (!next) setDeletingAttachment(null)
        }}
        title="确认删除该附件？"
        description={
          deletingAttachment
            ? `删除后附件「${deletingAttachment.file_name}」将无法恢复。`
            : undefined
        }
        variant="destructive"
        confirmText="删除"
        loading={deleteMutation.isPending}
        onConfirm={() => {
          if (deletingAttachment) deleteMutation.mutate(deletingAttachment)
        }}
      />
    </>
  )
}
