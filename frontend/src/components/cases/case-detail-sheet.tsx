"use client"

import * as React from "react"
import Link from "next/link"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import {
  CalendarClockIcon,
  DownloadIcon,
  PaperclipIcon,
  PlusIcon,
  Trash2Icon,
  UploadIcon,
} from "lucide-react"
import { toast } from "sonner"

import { CaseDeadlineDialog } from "@/components/cases/case-deadline-dialog"
import { CaseEventDialog } from "@/components/cases/case-event-dialog"
import { CasePartyDialog } from "@/components/cases/case-party-dialog"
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
import { useAuth } from "@/hooks/use-auth"
import { ApiError } from "@/lib/api"
import {
  CASE_STATUS_OPTIONS,
  caseTypeFieldLabels,
  formatDate,
  formatDateTime,
} from "@/lib/constants"
import {
  deleteIpCaseAttachment,
  deleteIpCaseParty,
  downloadIpCaseAttachment,
  fetchIpCase,
  updateIpCaseStatus,
  uploadIpCaseAttachment,
} from "@/services/ip-cases"
import type { IpCase, IpCaseAttachment, IpCaseParty } from "@/types/api"

interface StatusAction {
  status: string
  label: string
  confirmTitle: string
  confirmText: string
  destructive?: boolean
}

const STATUS_ACTIONS: Record<string, StatusAction[]> = {
  draft: [
    {
      status: "preparing",
      label: "开始准备",
      confirmTitle: "确认开始准备该案件？",
      confirmText: "开始准备",
    },
    {
      status: "withdrawn",
      label: "撤回案件",
      confirmTitle: "确认撤回该案件？",
      confirmText: "确认撤回",
      destructive: true,
    },
  ],
  preparing: [
    {
      status: "submitted",
      label: "提交申请",
      confirmTitle: "确认已提交申请？",
      confirmText: "确认提交",
    },
    {
      status: "withdrawn",
      label: "撤回案件",
      confirmTitle: "确认撤回该案件？",
      confirmText: "确认撤回",
      destructive: true,
    },
  ],
  submitted: [
    {
      status: "in_review",
      label: "进入审查",
      confirmTitle: "确认案件进入审查阶段？",
      confirmText: "进入审查",
    },
    {
      status: "rejected",
      label: "标记驳回",
      confirmTitle: "确认该案件已被驳回？",
      confirmText: "确认驳回",
      destructive: true,
    },
    {
      status: "withdrawn",
      label: "撤回案件",
      confirmTitle: "确认撤回该案件？",
      confirmText: "确认撤回",
      destructive: true,
    },
  ],
  in_review: [
    {
      status: "completed",
      label: "完成案件",
      confirmTitle: "确认完成该案件？",
      confirmText: "确认完成",
    },
    {
      status: "rejected",
      label: "标记驳回",
      confirmTitle: "确认该案件已被驳回？",
      confirmText: "确认驳回",
      destructive: true,
    },
    {
      status: "withdrawn",
      label: "撤回案件",
      confirmTitle: "确认撤回该案件？",
      confirmText: "确认撤回",
      destructive: true,
    },
  ],
}

function formatFileSize(size: number): string {
  if (!Number.isFinite(size) || size <= 0) return "0 B"
  if (size < 1024) return `${size} B`
  if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`
  return `${(size / 1024 / 1024).toFixed(2)} MB`
}

export interface CaseDetailSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  caseId: number | null
  onEdit?: (ipCase: IpCase) => void
}

export function CaseDetailSheet({
  open,
  onOpenChange,
  caseId,
  onEdit,
}: CaseDetailSheetProps) {
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const fileInputRef = React.useRef<HTMLInputElement | null>(null)

  const [pendingAction, setPendingAction] = React.useState<StatusAction | null>(null)
  const [partyDialogOpen, setPartyDialogOpen] = React.useState(false)
  const [editingParty, setEditingParty] = React.useState<IpCaseParty | null>(null)
  const [deletingParty, setDeletingParty] = React.useState<IpCaseParty | null>(null)
  const [eventDialogOpen, setEventDialogOpen] = React.useState(false)
  const [deadlineDialogOpen, setDeadlineDialogOpen] = React.useState(false)
  const [deletingAttachment, setDeletingAttachment] =
    React.useState<IpCaseAttachment | null>(null)

  const caseQuery = useQuery({
    queryKey: ["ip-case", caseId],
    queryFn: () => fetchIpCase(Number(caseId)),
    enabled: open && Boolean(caseId),
  })

  const statusMutation = useMutation({
    mutationFn: ({ id, status }: { id: number; status: string }) =>
      updateIpCaseStatus(id, status),
    onSuccess: (saved) => {
      toast.success("案件状态已更新")
      void queryClient.invalidateQueries({ queryKey: ["ip-case", saved.id] })
      void queryClient.invalidateQueries({ queryKey: ["ip-cases"] })
      void queryClient.invalidateQueries({ queryKey: ["ip-case-deadlines"] })
      setPendingAction(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "操作失败，请稍后重试")
    },
  })

  const deletePartyMutation = useMutation({
    mutationFn: (party: IpCaseParty) => deleteIpCaseParty(Number(caseId), party.id),
    onSuccess: () => {
      toast.success("主体已删除")
      void queryClient.invalidateQueries({ queryKey: ["ip-case", caseId] })
      setDeletingParty(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "删除失败，请稍后重试")
    },
  })

  const uploadMutation = useMutation({
    mutationFn: ({ id, file }: { id: number; file: File }) => uploadIpCaseAttachment(id, file),
    onSuccess: () => {
      toast.success("附件上传成功")
      void queryClient.invalidateQueries({ queryKey: ["ip-case", caseId] })
      if (fileInputRef.current) fileInputRef.current.value = ""
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "上传失败，请稍后重试")
    },
  })

  const deleteAttachmentMutation = useMutation({
    mutationFn: (attachment: IpCaseAttachment) =>
      deleteIpCaseAttachment(Number(caseId), attachment.id),
    onSuccess: () => {
      toast.success("附件已删除")
      void queryClient.invalidateQueries({ queryKey: ["ip-case", caseId] })
      setDeletingAttachment(null)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "删除失败，请稍后重试")
    },
  })

  const ipCase = caseQuery.data
  const parties = ipCase?.parties ?? []
  const events = ipCase?.events ?? []
  const attachments = ipCase?.attachments ?? []
  const actions = ipCase ? STATUS_ACTIONS[ipCase.status] ?? [] : []
  const labels = caseTypeFieldLabels(ipCase?.case_type ?? "other")

  const handleDownload = async (attachment: IpCaseAttachment) => {
    if (!ipCase) return
    try {
      await downloadIpCaseAttachment(ipCase.id, attachment.id, attachment.file_name)
    } catch (error) {
      toast.error(error instanceof ApiError ? error.message : "下载失败，请稍后重试")
    }
  }

  return (
    <>
      <Sheet open={open} onOpenChange={onOpenChange}>
        <SheetContent className="w-full overflow-y-auto sm:max-w-3xl">
          <SheetHeader>
            <SheetTitle>{ipCase ? `案件 ${ipCase.case_no}` : "案件详情"}</SheetTitle>
            <SheetDescription>
              {ipCase
                ? `${ipCase.case_name} · 经办人 ${ipCase.handler?.name ?? "未指定"}`
                : "查看案件信息、主体、进度、期限与附件"}
            </SheetDescription>
          </SheetHeader>

          {caseQuery.isLoading ? (
            <div className="px-4">
              <LoadingState />
            </div>
          ) : caseQuery.isError || !ipCase ? (
            <EmptyState
              title="案件加载失败"
              description={
                caseQuery.error instanceof Error
                  ? caseQuery.error.message
                  : "案件不存在或无权访问"
              }
              action={
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => void caseQuery.refetch()}
                >
                  重试
                </Button>
              }
            />
          ) : (
            <div className="flex flex-col gap-5 px-4 pb-6">
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge label={ipCase.case_type_label} tone="info" />
                <StatusBadge status={ipCase.status} options={CASE_STATUS_OPTIONS} />
                {ipCase.next_deadline_at && (
                  <span className="flex items-center gap-1 text-sm text-muted-foreground">
                    <CalendarClockIcon className="size-4" />
                    下一期限：{formatDate(ipCase.next_deadline_at)}
                  </span>
                )}
                <span className="ml-auto text-xs text-muted-foreground">
                  创建于 {formatDateTime(ipCase.created_at)}
                </span>
              </div>

              <div className="grid gap-3 rounded-lg border p-3 text-sm sm:grid-cols-2">
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">客户</span>
                  {ipCase.customer ? (
                    <Link
                      href={`/customers/${ipCase.customer.id}`}
                      className="text-primary underline-offset-2 hover:underline"
                    >
                      {ipCase.customer.name}
                    </Link>
                  ) : (
                    <span>-</span>
                  )}
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">来源订单</span>
                  {ipCase.order ? (
                    <span>
                      {ipCase.order.order_no}
                      {ipCase.order_item ? ` · ${ipCase.order_item.item_name}` : ""}
                    </span>
                  ) : (
                    <span>手动创建</span>
                  )}
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">申请主体</span>
                  <span>{ipCase.applicant_name || "-"}</span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">{labels.applicationNo}</span>
                  <span>{ipCase.application_no || "-"}</span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">{labels.categoryOrClass}</span>
                  <span>{ipCase.category_or_class || "-"}</span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">{labels.jurisdiction}</span>
                  <span>{ipCase.jurisdiction || "-"}</span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">申请/登记日期</span>
                  <span>{formatDate(ipCase.filing_date)}</span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">经办人 / 负责人</span>
                  <span>
                    {ipCase.handler?.name ?? "-"} / {ipCase.owner?.name ?? "-"}
                  </span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">所属部门</span>
                  <span>{ipCase.department?.name ?? "-"}</span>
                </div>
                <div className="flex flex-col gap-1">
                  <span className="text-xs text-muted-foreground">下一期限</span>
                  <span>
                    {ipCase.next_deadline_at
                      ? formatDateTime(ipCase.next_deadline_at)
                      : "未设置"}
                  </span>
                </div>
              </div>

              <div className="flex flex-wrap gap-2">
                {can("ip-cases.update") && onEdit && (
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => onEdit(ipCase)}
                  >
                    编辑案件
                  </Button>
                )}
                {can("ip-cases.update") && (
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setDeadlineDialogOpen(true)}
                  >
                    <CalendarClockIcon data-icon="inline-start" />
                    调整期限
                  </Button>
                )}
                {can("ip-cases.status") &&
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

              {ipCase.remark && (
                <div className="flex flex-col gap-1 text-sm">
                  <span className="text-xs text-muted-foreground">备注</span>
                  <span className="whitespace-pre-wrap">{ipCase.remark}</span>
                </div>
              )}

              <div className="flex flex-col gap-3">
                <div className="flex items-center justify-between">
                  <span className="text-sm font-medium">案件主体（{parties.length}）</span>
                  {can("ip-cases.update") && (
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => {
                        setEditingParty(null)
                        setPartyDialogOpen(true)
                      }}
                    >
                      <PlusIcon data-icon="inline-start" />
                      添加主体
                    </Button>
                  )}
                </div>
                {parties.length === 0 ? (
                  <p className="rounded-lg border border-dashed p-4 text-center text-sm text-muted-foreground">
                    暂无案件主体，申请主体/权利人与客户独立登记
                  </p>
                ) : (
                  <div className="flex flex-col gap-2">
                    {parties.map((party) => (
                      <div key={party.id} className="rounded-lg border p-3 text-sm">
                        <div className="flex flex-wrap items-center gap-2">
                          <StatusBadge label={party.party_type_label} tone="neutral" />
                          <span className="font-medium">{party.name}</span>
                          {can("ip-cases.update") && (
                            <div className="ml-auto flex items-center gap-1">
                              <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => {
                                  setEditingParty(party)
                                  setPartyDialogOpen(true)
                                }}
                              >
                                编辑
                              </Button>
                              <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="text-destructive"
                                onClick={() => setDeletingParty(party)}
                              >
                                删除
                              </Button>
                            </div>
                          )}
                        </div>
                        <div className="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                          {party.identifier && <span>证件号：{party.identifier}</span>}
                          {party.contact_info && <span>联系方式：{party.contact_info}</span>}
                          {party.remark && <span>备注：{party.remark}</span>}
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </div>

              <div className="flex flex-col gap-3">
                <div className="flex items-center justify-between">
                  <span className="text-sm font-medium">进度事件（{events.length}）</span>
                  {can("ip-cases.events") && (
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => setEventDialogOpen(true)}
                    >
                      <PlusIcon data-icon="inline-start" />
                      登记进度
                    </Button>
                  )}
                </div>
                {events.length === 0 ? (
                  <p className="rounded-lg border border-dashed p-4 text-center text-sm text-muted-foreground">
                    暂无进度事件
                  </p>
                ) : (
                  <div className="flex flex-col gap-2">
                    {events.map((event) => (
                      <div key={event.id} className="rounded-lg border p-3 text-sm">
                        <div className="flex flex-wrap items-center gap-2">
                          <StatusBadge label={event.event_type_label} tone="info" />
                          <span className="font-medium">{event.title}</span>
                          <span className="ml-auto text-xs text-muted-foreground">
                            {formatDate(event.event_date)}
                          </span>
                        </div>
                        {event.content && (
                          <p className="mt-1 whitespace-pre-wrap text-xs text-muted-foreground">
                            {event.content}
                          </p>
                        )}
                        <div className="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                          <span>登记人：{event.operator?.name ?? "-"}</span>
                          {event.next_deadline_at && (
                            <span>下一期限：{formatDate(event.next_deadline_at)}</span>
                          )}
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </div>

              <div className="flex flex-col gap-3">
                <div className="flex items-center justify-between">
                  <span className="flex items-center gap-1.5 text-sm font-medium">
                    <PaperclipIcon className="size-4" />
                    案件附件（{attachments.length}）
                  </span>
                  {can("ip-cases.attachments") && (
                    <>
                      <input
                        ref={fileInputRef}
                        type="file"
                        className="hidden"
                        onChange={(event) => {
                          const file = event.target.files?.[0]
                          if (file) {
                            uploadMutation.mutate({ id: ipCase.id, file })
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
                    暂无附件，案件附件仅存储于私有磁盘，下载需登录鉴权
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
                        {can("ip-cases.attachments") && (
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
            </div>
          )}
        </SheetContent>
      </Sheet>

      {ipCase && (
        <>
          <CaseDeadlineDialog
            open={deadlineDialogOpen}
            onOpenChange={setDeadlineDialogOpen}
            ipCase={ipCase}
          />
          <CasePartyDialog
            open={partyDialogOpen}
            onOpenChange={setPartyDialogOpen}
            caseId={ipCase.id}
            party={editingParty}
          />
          <CaseEventDialog
            open={eventDialogOpen}
            onOpenChange={setEventDialogOpen}
            caseId={ipCase.id}
          />
        </>
      )}

      <ConfirmDialog
        open={Boolean(pendingAction)}
        onOpenChange={(next) => {
          if (!next) setPendingAction(null)
        }}
        title={pendingAction?.confirmTitle ?? "确认操作"}
        description={
          ipCase && pendingAction
            ? `案件「${ipCase.case_no}」当前状态为「${ipCase.status_label}」，确认变更为「${pendingAction.label}」？`
            : undefined
        }
        variant={pendingAction?.destructive ? "destructive" : "default"}
        confirmText={pendingAction?.confirmText ?? "确认"}
        loading={statusMutation.isPending}
        onConfirm={() => {
          if (ipCase && pendingAction) {
            statusMutation.mutate({ id: ipCase.id, status: pendingAction.status })
          }
        }}
      />

      <ConfirmDialog
        open={Boolean(deletingParty)}
        onOpenChange={(next) => {
          if (!next) setDeletingParty(null)
        }}
        title="确认删除该案件主体？"
        description={
          deletingParty ? `删除后主体「${deletingParty.name}」将无法恢复。` : undefined
        }
        variant="destructive"
        confirmText="删除"
        loading={deletePartyMutation.isPending}
        onConfirm={() => {
          if (deletingParty) deletePartyMutation.mutate(deletingParty)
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
        loading={deleteAttachmentMutation.isPending}
        onConfirm={() => {
          if (deletingAttachment) deleteAttachmentMutation.mutate(deletingAttachment)
        }}
      />
    </>
  )
}
