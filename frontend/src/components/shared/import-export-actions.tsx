"use client"

import * as React from "react"
import { useQueryClient } from "@tanstack/react-query"
import { DownloadIcon, FileDownIcon, Loader2Icon, UploadIcon } from "lucide-react"
import { toast } from "sonner"

import { Button } from "@/components/ui/button"
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { ApiError } from "@/lib/api"
import {
  downloadImportTemplate,
  downloadListExport,
  importListFile,
  type TransferQueryValue,
} from "@/services/transfer"

export interface ImportExportActionsProps {
  /** 后端模块标识，如 customers / contracts / payments */
  module: string
  /** 导出时携带的当前列表筛选/排序参数 */
  query?: Record<string, TransferQueryValue>
  /** 是否显示导出按钮 */
  canExport?: boolean
  /** 是否显示导入按钮（仅支持导入的模块开启） */
  canImport?: boolean
  /** 导入弹窗中的模块名称，如 客户 */
  label?: string
}

/**
 * 列表导入导出操作组：导出当前筛选结果、下载 CSV 模板、上传导入并展示行级错误
 */
export function ImportExportActions({
  module,
  query = {},
  canExport = false,
  canImport = false,
  label,
}: ImportExportActionsProps) {
  const queryClient = useQueryClient()
  const displayLabel = label ?? module
  const [exporting, setExporting] = React.useState(false)
  const [templateLoading, setTemplateLoading] = React.useState(false)
  const [importOpen, setImportOpen] = React.useState(false)
  const [file, setFile] = React.useState<File | null>(null)
  const [importing, setImporting] = React.useState(false)
  const [importErrors, setImportErrors] = React.useState<Record<string, string[]> | null>(null)
  const fileInputRef = React.useRef<HTMLInputElement>(null)

  const handleExport = async () => {
    setExporting(true)
    try {
      await downloadListExport(module, query)
      toast.success("导出成功，请查看浏览器下载")
    } catch (error) {
      toast.error(error instanceof ApiError ? error.message : "导出失败，请稍后重试")
    } finally {
      setExporting(false)
    }
  }

  const handleTemplate = async () => {
    setTemplateLoading(true)
    try {
      await downloadImportTemplate(module)
    } catch (error) {
      toast.error(error instanceof ApiError ? error.message : "模板下载失败，请稍后重试")
    } finally {
      setTemplateLoading(false)
    }
  }

  const resetImportState = () => {
    setFile(null)
    setImportErrors(null)
    if (fileInputRef.current) {
      fileInputRef.current.value = ""
    }
  }

  const handleOpenChange = (open: boolean) => {
    if (importing) return
    setImportOpen(open)
    if (!open) resetImportState()
  }

  const handleImport = async () => {
    if (!file) {
      toast.error("请先选择 CSV 文件")
      return
    }
    setImporting(true)
    setImportErrors(null)
    try {
      const result = await importListFile(module, file)
      toast.success(`成功导入 ${result.imported_count} 条记录`)
      void queryClient.invalidateQueries()
      setImportOpen(false)
      resetImportState()
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.errors && Object.keys(error.errors).length > 0) {
          setImportErrors(error.errors)
        }
        toast.error(error.message)
      } else {
        toast.error("导入失败，请稍后重试")
      }
    } finally {
      setImporting(false)
    }
  }

  if (!canExport && !canImport) return null

  return (
    <>
      {canExport && (
        <Button type="button" variant="outline" onClick={handleExport} disabled={exporting}>
          {exporting ? (
            <Loader2Icon className="animate-spin" data-icon="inline-start" />
          ) : (
            <DownloadIcon data-icon="inline-start" />
          )}
          导出
        </Button>
      )}
      {canImport && (
        <Button type="button" variant="outline" onClick={() => setImportOpen(true)}>
          <UploadIcon data-icon="inline-start" />
          导入
        </Button>
      )}

      {canImport && (
        <Dialog open={importOpen} onOpenChange={handleOpenChange}>
          <DialogContent className="sm:max-w-lg">
            <DialogHeader>
              <DialogTitle>导入{displayLabel}</DialogTitle>
              <DialogDescription>
                请使用模板填写数据后上传，仅支持 UTF-8 编码 CSV，单次最多 1000 行。全部行校验通过后才会写入，任意一行有误则不会导入任何数据。
              </DialogDescription>
            </DialogHeader>

            <div className="flex flex-col gap-3">
              <div className="flex items-center justify-between gap-3 rounded-lg border p-3">
                <div className="flex flex-col gap-0.5">
                  <span className="text-sm font-medium">第一步：下载导入模板</span>
                  <span className="text-xs text-muted-foreground">模板包含标准表头，请勿修改列名</span>
                </div>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={handleTemplate}
                  disabled={templateLoading}
                >
                  {templateLoading ? (
                    <Loader2Icon className="animate-spin" data-icon="inline-start" />
                  ) : (
                    <FileDownIcon data-icon="inline-start" />
                  )}
                  下载模板
                </Button>
              </div>

              <div className="flex flex-col gap-1.5">
                <Label htmlFor={`import-file-${module}`}>第二步：选择填写好的 CSV 文件</Label>
                <Input
                  ref={fileInputRef}
                  id={`import-file-${module}`}
                  type="file"
                  accept=".csv,text/csv"
                  onChange={(event) => {
                    setFile(event.target.files?.[0] ?? null)
                    setImportErrors(null)
                  }}
                  disabled={importing}
                />
                {file && (
                  <span className="text-xs text-muted-foreground">
                    已选择：{file.name}（{(file.size / 1024).toFixed(1)} KB）
                  </span>
                )}
              </div>

              {importErrors && (
                <div className="max-h-52 overflow-y-auto rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-xs">
                  <p className="mb-2 font-medium text-destructive">导入校验未通过，请修正以下问题后重试：</p>
                  <div className="flex flex-col gap-2">
                    {Object.entries(importErrors).map(([row, messages]) => (
                      <div key={row}>
                        <span className="font-medium">{row}：</span>
                        <span className="text-muted-foreground">{messages.join("；")}</span>
                      </div>
                    ))}
                  </div>
                </div>
              )}
            </div>

            <DialogFooter>
              <Button
                type="button"
                variant="outline"
                onClick={() => handleOpenChange(false)}
                disabled={importing}
              >
                取消
              </Button>
              <Button type="button" onClick={handleImport} disabled={!file || importing}>
                {importing ? (
                  <Loader2Icon className="animate-spin" data-icon="inline-start" />
                ) : (
                  <UploadIcon data-icon="inline-start" />
                )}
                开始导入
              </Button>
            </DialogFooter>
          </DialogContent>
        </Dialog>
      )}
    </>
  )
}
