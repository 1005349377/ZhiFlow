"use client"

import * as React from "react"
import { zodResolver } from "@hookform/resolvers/zod"
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { format } from "date-fns"
import { Loader2Icon, PlusIcon, Trash2Icon } from "lucide-react"
import { Controller, useFieldArray, useForm, useWatch } from "react-hook-form"
import { toast } from "sonner"
import { z } from "zod"

import { DatePicker } from "@/components/shared/date-picker"
import { Button } from "@/components/ui/button"
import { Field, FieldError, FieldLabel } from "@/components/ui/field"
import { Input } from "@/components/ui/input"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from "@/components/ui/sheet"
import { Textarea } from "@/components/ui/textarea"
import { ApiError } from "@/lib/api"
import { SERVICE_CATEGORY_OPTIONS, formatMoney } from "@/lib/constants"
import { fetchContract, fetchContracts } from "@/services/contracts"
import { fetchCustomers } from "@/services/customers"
import { fetchOptions } from "@/services/options"
import { createOrder, updateOrder } from "@/services/orders"
import type { Order } from "@/types/api"

const orderItemSchema = z.object({
  service_item_id: z.string(),
  item_name: z.string(),
  quantity: z.string(),
  unit_price: z.string(),
  service_category: z.string(),
  delivery_note: z.string(),
})

const orderSchema = z
  .object({
    contract_id: z.string(),
    customer_id: z.string(),
    order_date: z.string().min(1, "请选择订单日期"),
    owner_user_id: z.string(),
    remark: z.string(),
    items: z.array(orderItemSchema),
  })
  .superRefine((values, ctx) => {
    const useContract = values.contract_id !== "none"

    if (!useContract) {
      if (!values.customer_id || values.customer_id === "none") {
        ctx.addIssue({ code: "custom", path: ["customer_id"], message: "请选择客户" })
      }
      if (values.items.length === 0) {
        ctx.addIssue({ code: "custom", path: ["items"], message: "请至少添加一条订单明细" })
      }
      values.items.forEach((item, index) => {
        if (!item.item_name.trim()) {
          ctx.addIssue({
            code: "custom",
            path: ["items", index, "item_name"],
            message: "请输入项目名称",
          })
        }
        const quantity = Number(item.quantity)
        if (item.quantity.trim() === "" || Number.isNaN(quantity) || quantity <= 0) {
          ctx.addIssue({
            code: "custom",
            path: ["items", index, "quantity"],
            message: "数量必须大于 0",
          })
        }
        const unitPrice = Number(item.unit_price)
        if (item.unit_price.trim() === "" || Number.isNaN(unitPrice) || unitPrice < 0) {
          ctx.addIssue({
            code: "custom",
            path: ["items", index, "unit_price"],
            message: "单价不能小于 0",
          })
        }
      })
    }
  })

type OrderFormValues = z.infer<typeof orderSchema>

const EMPTY_ITEM = {
  service_item_id: "none",
  item_name: "",
  quantity: "1",
  unit_price: "0",
  service_category: "other",
  delivery_note: "",
}

export interface OrderFormSheetProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  order?: Order | null
  /** 预设客户（客户详情页新建订单使用） */
  customerId?: number
  customerLabel?: string
  /** 预设合同（由已签署合同生成订单使用） */
  contractId?: number
  onSaved?: (order: Order) => void
}

export function OrderFormSheet({
  open,
  onOpenChange,
  order,
  customerId,
  customerLabel,
  contractId,
  onSaved,
}: OrderFormSheetProps) {
  const queryClient = useQueryClient()
  const isEdit = Boolean(order)
  const hasPresetContract = Boolean(contractId) && !order
  const fixedCustomer = Boolean(customerId) && !order

  const {
    register,
    control,
    handleSubmit,
    reset,
    setValue,
    formState: { errors },
  } = useForm<OrderFormValues>({
    resolver: zodResolver(orderSchema),
    defaultValues: {
      contract_id: hasPresetContract ? String(contractId) : "none",
      customer_id: fixedCustomer ? String(customerId) : "none",
      order_date: format(new Date(), "yyyy-MM-dd"),
      owner_user_id: "none",
      remark: "",
      items: [EMPTY_ITEM],
    },
  })

  const { fields, append, remove } = useFieldArray({ control, name: "items" })

  const selectedContractId = useWatch({ control, name: "contract_id" })
  const effectiveContractId = hasPresetContract ? String(contractId) : selectedContractId
  const useContract = effectiveContractId !== "none" && effectiveContractId !== ""

  const optionsQuery = useQuery({
    queryKey: ["options"],
    queryFn: fetchOptions,
    enabled: open,
  })

  const customersQuery = useQuery({
    queryKey: ["customers", { forOrder: true }],
    queryFn: () => fetchCustomers({ per_page: 100 }),
    enabled: open && !useContract && !fixedCustomer,
  })

  const signedContractsQuery = useQuery({
    queryKey: ["contracts", { forOrder: true }],
    queryFn: () => fetchContracts({ status: "signed", per_page: 100 }),
    enabled: open && !isEdit && !hasPresetContract,
  })

  const selectedContractQuery = useQuery({
    queryKey: ["contract", effectiveContractId],
    queryFn: () => fetchContract(Number(effectiveContractId)),
    enabled: open && useContract,
  })

  React.useEffect(() => {
    if (!open) return
    reset({
      contract_id: hasPresetContract ? String(contractId) : "none",
      customer_id: fixedCustomer
        ? String(customerId)
        : String(order?.customer_id ?? "none"),
      order_date: order?.order_date ?? format(new Date(), "yyyy-MM-dd"),
      owner_user_id: String(order?.owner_user_id ?? "none"),
      remark: order?.remark ?? "",
      items:
        order?.items && order.items.length > 0
          ? order.items.map((item) => ({
              service_item_id: String(item.service_item_id ?? "none"),
              item_name: item.item_name,
              quantity: String(Number(item.quantity)),
              unit_price: String(Number(item.unit_price)),
              service_category: item.service_category,
              delivery_note: item.delivery_note ?? "",
            }))
          : [EMPTY_ITEM],
    })
  }, [open, order, customerId, contractId, hasPresetContract, fixedCustomer, reset])

  const mutation = useMutation({
    mutationFn: (values: OrderFormValues) => {
      const base = {
        order_date: values.order_date,
        owner_user_id: values.owner_user_id === "none" ? null : Number(values.owner_user_id),
        remark: values.remark || null,
      }

      if (useContract) {
        return createOrder({
          ...base,
          contract_id: Number(effectiveContractId),
        })
      }

      const payload = {
        ...base,
        customer_id: Number(values.customer_id),
        items: values.items.map((item) => ({
          service_item_id:
            item.service_item_id === "none" ? null : Number(item.service_item_id),
          item_name: item.item_name,
          quantity: Number(item.quantity),
          unit_price: Number(item.unit_price),
          service_category: item.service_category,
          delivery_note: item.delivery_note || null,
        })),
      }

      return order ? updateOrder(order.id, payload) : createOrder(payload)
    },
    onSuccess: (saved) => {
      toast.success(isEdit ? "订单已更新" : "订单创建成功")
      void queryClient.invalidateQueries({ queryKey: ["orders"] })
      void queryClient.invalidateQueries({ queryKey: ["order", saved.id] })
      void queryClient.invalidateQueries({ queryKey: ["customer", saved.customer_id] })
      if (saved.contract_id) {
        void queryClient.invalidateQueries({ queryKey: ["contract", saved.contract_id] })
      }
      onSaved?.(saved)
      onOpenChange(false)
    },
    onError: (error) => {
      toast.error(error instanceof ApiError ? error.message : "保存失败，请稍后重试")
    },
  })

  const watchedItems = useWatch({ control, name: "items" }) ?? []
  const previewTotal = watchedItems.reduce((sum, item) => {
    const quantity = Number(item.quantity) || 0
    const unitPrice = Number(item.unit_price) || 0
    return sum + Math.max(quantity * unitPrice, 0)
  }, 0)

  const customers = customersQuery.data?.items ?? []
  const signedContracts = signedContractsQuery.data?.items ?? []
  const users = optionsQuery.data?.users ?? []
  const serviceItems = optionsQuery.data?.service_items ?? []
  const selectedContract = selectedContractQuery.data
  const fixedCustomerName =
    customerLabel ?? order?.customer?.name ?? "当前客户"

  const handleServiceItemChange = (index: number, value: string) => {
    setValue(`items.${index}.service_item_id`, value)
    if (value === "none") return
    const found = serviceItems.find((item) => String(item.id) === value)
    if (!found) return
    setValue(`items.${index}.item_name`, found.name)
    setValue(`items.${index}.unit_price`, String(Number(found.default_price)))
    setValue(`items.${index}.service_category`, found.category)
  }

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-3xl">
        <SheetHeader>
          <SheetTitle>{isEdit ? "编辑订单" : "新增订单"}</SheetTitle>
          <SheetDescription>
            {isEdit
              ? "仅待处理状态的手动订单可编辑，金额由后端重新计算"
              : "可由已签署合同生成订单，也可按权限手动创建订单"}
          </SheetDescription>
        </SheetHeader>

        <form
          className="flex flex-col gap-4 px-4 pb-4"
          onSubmit={handleSubmit((values) => mutation.mutate(values))}
          noValidate
        >
          {!isEdit && !hasPresetContract && (
            <Field>
              <FieldLabel htmlFor="order-contract">关联合同</FieldLabel>
              <Controller
                control={control}
                name="contract_id"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="order-contract" className="w-full">
                      <SelectValue placeholder="不关联合同（手动创建）" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">不关联合同（手动创建）</SelectItem>
                      {signedContracts.map((contract) => (
                        <SelectItem key={contract.id} value={String(contract.id)}>
                          {contract.contract_no} · {contract.name}（
                          {contract.customer?.name ?? "-"}）
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
              <p className="text-xs text-muted-foreground">
                选择已签署合同后，订单明细与金额将自动带出合同内容
              </p>
            </Field>
          )}

          {useContract ? (
            <div className="flex flex-col gap-2 rounded-lg border bg-muted/40 p-3 text-sm">
              {selectedContractQuery.isLoading ? (
                <span className="text-muted-foreground">正在加载合同明细...</span>
              ) : selectedContract ? (
                <>
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-medium">{selectedContract.contract_no}</span>
                    <span>{selectedContract.name}</span>
                    <span className="ml-auto font-semibold">
                      {formatMoney(selectedContract.total_amount)}
                    </span>
                  </div>
                  <span className="text-xs text-muted-foreground">
                    客户：{selectedContract.customer?.name ?? "-"} · 明细由合同自动带出，不支持修改
                  </span>
                  <div className="flex flex-col gap-1 border-t pt-2">
                    {(selectedContract.items ?? []).map((item) => (
                      <div key={item.id} className="flex justify-between text-xs">
                        <span>
                          {item.item_name} × {Number(item.quantity)}
                        </span>
                        <span>{formatMoney(item.amount)}</span>
                      </div>
                    ))}
                  </div>
                </>
              ) : (
                <span className="text-destructive">合同加载失败</span>
              )}
            </div>
          ) : (
            <>
              <Field data-invalid={Boolean(errors.customer_id)}>
                <FieldLabel htmlFor="order-customer">客户</FieldLabel>
                {fixedCustomer ? (
                  <Input id="order-customer" value={fixedCustomerName} disabled readOnly />
                ) : (
                  <Controller
                    control={control}
                    name="customer_id"
                    render={({ field }) => (
                      <Select value={field.value} onValueChange={field.onChange}>
                        <SelectTrigger id="order-customer" className="w-full">
                          <SelectValue placeholder="请选择客户" />
                        </SelectTrigger>
                        <SelectContent>
                          <SelectItem value="none">请选择客户</SelectItem>
                          {customers.map((customer) => (
                            <SelectItem key={customer.id} value={String(customer.id)}>
                              {customer.name}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    )}
                  />
                )}
                <FieldError errors={[errors.customer_id]} />
              </Field>

              <div className="flex flex-col gap-3">
                <div className="flex items-center justify-between">
                  <span className="text-sm font-medium">订单明细</span>
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => append(EMPTY_ITEM)}
                  >
                    <PlusIcon data-icon="inline-start" />
                    添加明细
                  </Button>
                </div>
                {errors.items?.message && (
                  <p className="text-sm text-destructive">{errors.items.message}</p>
                )}

                {fields.map((field, index) => {
                  const itemErrors = errors.items?.[index]
                  const item = watchedItems[index]
                  const quantity = Number(item?.quantity) || 0
                  const unitPrice = Number(item?.unit_price) || 0
                  const lineAmount = Math.max(quantity * unitPrice, 0)

                  return (
                    <div key={field.id} className="rounded-lg border p-3">
                      <div className="grid gap-3 sm:grid-cols-12">
                        <Field className="sm:col-span-3">
                          <FieldLabel htmlFor={`order-item-service-${index}`}>服务项目</FieldLabel>
                          <Controller
                            control={control}
                            name={`items.${index}.service_item_id`}
                            render={({ field: serviceField }) => (
                              <Select
                                value={serviceField.value}
                                onValueChange={(value) =>
                                  handleServiceItemChange(index, value)
                                }
                              >
                                <SelectTrigger
                                  id={`order-item-service-${index}`}
                                  className="w-full"
                                >
                                  <SelectValue placeholder="可选" />
                                </SelectTrigger>
                                <SelectContent>
                                  <SelectItem value="none">不关联服务项目</SelectItem>
                                  {serviceItems.map((serviceItem) => (
                                    <SelectItem
                                      key={serviceItem.id}
                                      value={String(serviceItem.id)}
                                    >
                                      {serviceItem.name}
                                    </SelectItem>
                                  ))}
                                </SelectContent>
                              </Select>
                            )}
                          />
                        </Field>

                        <Field
                          className="sm:col-span-4"
                          data-invalid={Boolean(itemErrors?.item_name)}
                        >
                          <FieldLabel htmlFor={`order-item-name-${index}`}>项目名称</FieldLabel>
                          <Input
                            id={`order-item-name-${index}`}
                            aria-invalid={Boolean(itemErrors?.item_name)}
                            {...register(`items.${index}.item_name`)}
                          />
                          <FieldError errors={[itemErrors?.item_name]} />
                        </Field>

                        <Field
                          className="sm:col-span-2"
                          data-invalid={Boolean(itemErrors?.quantity)}
                        >
                          <FieldLabel htmlFor={`order-item-qty-${index}`}>数量</FieldLabel>
                          <Input
                            id={`order-item-qty-${index}`}
                            type="number"
                            min={0.01}
                            step="0.01"
                            aria-invalid={Boolean(itemErrors?.quantity)}
                            {...register(`items.${index}.quantity`)}
                          />
                          <FieldError errors={[itemErrors?.quantity]} />
                        </Field>

                        <Field
                          className="sm:col-span-3"
                          data-invalid={Boolean(itemErrors?.unit_price)}
                        >
                          <FieldLabel htmlFor={`order-item-price-${index}`}>单价</FieldLabel>
                          <Input
                            id={`order-item-price-${index}`}
                            type="number"
                            min={0}
                            step="0.01"
                            aria-invalid={Boolean(itemErrors?.unit_price)}
                            {...register(`items.${index}.unit_price`)}
                          />
                          <FieldError errors={[itemErrors?.unit_price]} />
                        </Field>
                      </div>

                      <div className="mt-3 grid gap-3 sm:grid-cols-12">
                        <Field className="sm:col-span-4">
                          <FieldLabel htmlFor={`order-item-category-${index}`}>服务类别</FieldLabel>
                          <Controller
                            control={control}
                            name={`items.${index}.service_category`}
                            render={({ field: categoryField }) => (
                              <Select
                                value={categoryField.value}
                                onValueChange={categoryField.onChange}
                              >
                                <SelectTrigger
                                  id={`order-item-category-${index}`}
                                  className="w-full"
                                >
                                  <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                  {SERVICE_CATEGORY_OPTIONS.map((option) => (
                                    <SelectItem key={option.value} value={option.value}>
                                      {option.label}
                                    </SelectItem>
                                  ))}
                                </SelectContent>
                              </Select>
                            )}
                          />
                        </Field>

                        <Field className="sm:col-span-5">
                          <FieldLabel htmlFor={`order-item-note-${index}`}>交付说明</FieldLabel>
                          <Input
                            id={`order-item-note-${index}`}
                            placeholder="可选"
                            {...register(`items.${index}.delivery_note`)}
                          />
                        </Field>

                        <div className="flex items-center justify-between gap-2 sm:col-span-3">
                          <div className="flex flex-col">
                            <span className="text-xs text-muted-foreground">小计</span>
                            <span className="text-sm font-medium">
                              {formatMoney(lineAmount)}
                            </span>
                          </div>
                          {fields.length > 1 && (
                            <Button
                              type="button"
                              variant="ghost"
                              size="sm"
                              className="text-destructive"
                              onClick={() => remove(index)}
                            >
                              <Trash2Icon data-icon="inline-start" />
                            </Button>
                          )}
                        </div>
                      </div>
                    </div>
                  )
                })}
              </div>

              <div className="flex flex-col gap-1 rounded-lg border bg-muted/40 p-3 text-sm">
                <div className="flex justify-between font-semibold">
                  <span>预计订单总额</span>
                  <span>{formatMoney(previewTotal)}</span>
                </div>
                <span className="text-xs text-muted-foreground">
                  以上为前端预览，最终金额以后端计算结果为准。
                </span>
              </div>
            </>
          )}

          <div className="grid gap-4 sm:grid-cols-2">
            <Field data-invalid={Boolean(errors.order_date)}>
              <FieldLabel htmlFor="order-date">订单日期</FieldLabel>
              <Controller
                control={control}
                name="order_date"
                render={({ field }) => (
                  <DatePicker
                    id="order-date"
                    value={field.value || null}
                    onChange={(value) => field.onChange(value ?? "")}
                    placeholder="请选择订单日期"
                  />
                )}
              />
              <FieldError errors={[errors.order_date]} />
            </Field>

            <Field>
              <FieldLabel htmlFor="order-owner">负责人</FieldLabel>
              <Controller
                control={control}
                name="owner_user_id"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="order-owner" className="w-full">
                      <SelectValue placeholder="默认当前用户" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="none">默认当前用户</SelectItem>
                      {users.map((user) => (
                        <SelectItem key={user.id} value={String(user.id)}>
                          {user.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              />
            </Field>
          </div>

          <Field>
            <FieldLabel htmlFor="order-remark">备注</FieldLabel>
            <Textarea id="order-remark" rows={2} {...register("remark")} />
          </Field>

          <SheetFooter className="px-0">
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              取消
            </Button>
            <Button type="submit" disabled={mutation.isPending || (useContract && selectedContractQuery.isLoading)}>
              {mutation.isPending && (
                <Loader2Icon className="animate-spin" data-icon="inline-start" />
              )}
              保存
            </Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  )
}
