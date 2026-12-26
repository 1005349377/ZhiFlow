"use client"

import * as React from "react"
import { useRouter } from "next/navigation"
import { zodResolver } from "@hookform/resolvers/zod"
import { Loader2Icon } from "lucide-react"
import { useForm } from "react-hook-form"
import { toast } from "sonner"
import { z } from "zod"

import { Button } from "@/components/ui/button"
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card"
import { Field, FieldError, FieldLabel } from "@/components/ui/field"
import { Input } from "@/components/ui/input"
import { ApiError, hasToken, setToken } from "@/lib/api"
import { login } from "@/services/auth"

const loginSchema = z.object({
  account: z.string().trim().min(1, "请输入邮箱或手机号"),
  password: z.string().min(1, "请输入密码"),
})

type LoginFormValues = z.infer<typeof loginSchema>

export default function LoginPage() {
  const router = useRouter()
  const [submitting, setSubmitting] = React.useState(false)

  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<LoginFormValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { account: "", password: "" },
  })

  React.useEffect(() => {
    if (hasToken()) {
      router.replace("/dashboard")
    }
  }, [router])

  const onSubmit = handleSubmit(async (values) => {
    setSubmitting(true)
    try {
      const payload = await login(values)
      if (payload.token) {
        setToken(payload.token)
      }
      toast.success("登录成功")
      router.replace("/dashboard")
    } catch (error) {
      const message = error instanceof ApiError ? error.message : "登录失败，请稍后重试"
      toast.error(message)
    } finally {
      setSubmitting(false)
    }
  })

  return (
    <div className="flex min-h-screen items-center justify-center bg-muted/30 p-4">
      <Card className="w-full max-w-sm">
        <CardHeader className="text-center">
          <div className="mx-auto mb-2 flex size-10 items-center justify-center rounded-xl bg-primary text-base font-semibold text-primary-foreground">
            知
          </div>
          <CardTitle className="text-lg">知枢 ZhiFlow</CardTitle>
          <CardDescription>知识产权行业客户关系与业务管理系统</CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={onSubmit} className="flex flex-col gap-4" noValidate>
            <Field data-invalid={Boolean(errors.account)}>
              <FieldLabel htmlFor="account">登录账号</FieldLabel>
              <Input
                id="account"
                autoComplete="username"
                placeholder="请输入邮箱或手机号"
                aria-invalid={Boolean(errors.account)}
                {...register("account")}
              />
              <FieldError errors={[errors.account]} />
            </Field>

            <Field data-invalid={Boolean(errors.password)}>
              <FieldLabel htmlFor="password">密码</FieldLabel>
              <Input
                id="password"
                type="password"
                autoComplete="current-password"
                placeholder="请输入密码"
                aria-invalid={Boolean(errors.password)}
                {...register("password")}
              />
              <FieldError errors={[errors.password]} />
            </Field>

            <Button type="submit" disabled={submitting} className="mt-2 w-full">
              {submitting && <Loader2Icon className="animate-spin" data-icon="inline-start" />}
              登录
            </Button>
          </form>
        </CardContent>
      </Card>
    </div>
  )
}
