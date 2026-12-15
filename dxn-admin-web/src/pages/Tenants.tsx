import { useCallback, useEffect, useState } from "react"
import { Building2, Check, Copy, Upload, X } from "lucide-react"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Badge } from "@/components/ui/badge"
import { cn } from "@/lib/utils"
import { api, ApiError } from "@/lib/api"
import type { Tenant } from "@/lib/types"

const fieldCls =
  "flex w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"

type FieldErrors = Record<string, string[]>

function FieldError({ errors, name }: { errors: FieldErrors; name: string }) {
  const message = errors[name]?.[0]
  return message ? <p className="text-xs text-semantic-error">{message}</p> : null
}

function bannerMessage(e: unknown): string {
  if (e instanceof ApiError) return e.message
  return "تعذر الاتصال بالخادم"
}

export default function Tenants() {
  const [tenants, setTenants] = useState<Tenant[] | null>(null)
  const [banner, setBanner] = useState<string | null>(null)
  const [success, setSuccess] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const [copiedId, setCopiedId] = useState<string | null>(null)

  const [name, setName] = useState("")
  const [code, setCode] = useState("")
  const [logoUrl, setLogoUrl] = useState("")
  const [logoUploading, setLogoUploading] = useState(false)
  const [createErrors, setCreateErrors] = useState<FieldErrors>({})

  const [adminTenantId, setAdminTenantId] = useState("")
  const [adminName, setAdminName] = useState("")
  const [adminEmail, setAdminEmail] = useState("")
  const [adminPhone, setAdminPhone] = useState("")
  const [adminPassword, setAdminPassword] = useState("")
  const [adminErrors, setAdminErrors] = useState<FieldErrors>({})

  const load = useCallback(async () => {
    try {
      setTenants(await api<Tenant[]>("/api/super/tenants"))
      setBanner(null)
    } catch (e) {
      setBanner(bannerMessage(e))
    }
  }, [])

  useEffect(() => {
    void load()
  }, [load])

  useEffect(() => {
    if (adminTenantId === "" && tenants && tenants.length > 0) {
      setAdminTenantId(tenants[0].id)
    }
  }, [tenants, adminTenantId])

  const uploadLogo = async (file: File | null) => {
    if (!file) return
    setLogoUploading(true)
    setBanner(null)
    try {
      const form = new FormData()
      form.append("file", file)
      const { url } = await api<{ url: string }>("/api/super/media", { body: form })
      setLogoUrl(url)
    } catch (e) {
      setBanner(e instanceof ApiError ? e.message : "تعذّر رفع صورة الشعار")
    } finally {
      setLogoUploading(false)
    }
  }

  const createTenant = async () => {
    setBusy(true)
    setCreateErrors({})
    setSuccess(null)
    try {
      await api<Tenant>("/api/super/tenants", {
        json: {
          name: name.trim(),
          ...(code.trim() ? { code: code.trim() } : {}),
          ...(logoUrl.trim() ? { logo_url: logoUrl.trim() } : {}),
        },
      })
      setName("")
      setCode("")
      setLogoUrl("")
      setSuccess("تم إنشاء الجهة بنجاح")
      await load()
    } catch (e) {
      if (e instanceof ApiError) setCreateErrors(e.errors)
      setBanner(bannerMessage(e))
    } finally {
      setBusy(false)
    }
  }

  const toggleStatus = async (tenant: Tenant) => {
    const next = tenant.status === "active" ? "suspended" : "active"
    if (!window.confirm(`${next === "suspended" ? "إيقاف" : "تفعيل"} جهة «${tenant.name}»؟`)) return
    setBusy(true)
    setSuccess(null)
    try {
      await api<Tenant>(`/api/super/tenants/${tenant.id}`, { method: "PATCH", json: { status: next } })
      setSuccess(next === "suspended" ? "تم إيقاف الجهة وإلغاء توكنات مستخدميها" : "تم تفعيل الجهة")
      await load()
    } catch (e) {
      setBanner(bannerMessage(e))
    } finally {
      setBusy(false)
    }
  }

  const createAdmin = async () => {
    setBusy(true)
    setAdminErrors({})
    setSuccess(null)
    try {
      await api(`/api/super/tenants/${adminTenantId}/admins`, {
        json: {
          fullName: adminName.trim(),
          ...(adminEmail.trim() ? { email: adminEmail.trim() } : {}),
          ...(adminPhone.trim() ? { phone: adminPhone.trim() } : {}),
          password: adminPassword,
        },
      })
      setAdminName("")
      setAdminEmail("")
      setAdminPhone("")
      setAdminPassword("")
      setSuccess("تم إنشاء مدير الجهة بنجاح")
      await load()
    } catch (e) {
      if (e instanceof ApiError) setAdminErrors(e.errors)
      setBanner(bannerMessage(e))
    } finally {
      setBusy(false)
    }
  }

  const copyJoinLink = async (tenant: Tenant) => {
    try {
      await navigator.clipboard.writeText(`${window.location.origin}/t/${tenant.code}`)
      setCopiedId(tenant.id)
      window.setTimeout(() => setCopiedId((current) => (current === tenant.id ? null : current)), 2000)
    } catch {
      setBanner("تعذّر نسخ الرابط تلقائياً — انسخه يدوياً")
    }
  }

  return (
    <div className="p-4 sm:p-8 space-y-6">
      <header>
        <h1 className="text-2xl font-bold text-brand-plum-500 flex items-center gap-2">
          <Building2 size={24} /> الجهات
        </h1>
        <p className="text-muted-foreground">إضافة الجهات المستقلة ومديريها — كل جهة لها مديرها ومحتواها ومستخدموها</p>
      </header>

      {banner && (
        <div className="flex items-center justify-between rounded-lg border border-semantic-error-border bg-semantic-error-bg px-4 py-2 text-sm text-semantic-error">
          <span>{banner}</span>
          <button onClick={() => setBanner(null)} aria-label="إغلاق">✕</button>
        </div>
      )}
      {success && (
        <div className="flex items-center justify-between rounded-lg border border-green-300 bg-green-50 px-4 py-2 text-sm text-green-800">
          <span>{success}</span>
          <button onClick={() => setSuccess(null)} aria-label="إغلاق">✕</button>
        </div>
      )}

      <Card className="border-0 shadow-sm">
        <CardHeader>
          <CardTitle>جهة جديدة</CardTitle>
          <CardDescription>اسم الجهة وكودها الذي سيسجل به مستخدموها (الكود اختياري وسيُولَّد تلقائياً إن تركته فارغاً)</CardDescription>
        </CardHeader>
        <CardContent>
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4 items-start">
            <div className="space-y-1">
              <label htmlFor="tenant-name" className="text-sm font-medium">اسم الجهة</label>
              <Input id="tenant-name" value={name} onChange={(e) => setName(e.target.value)} placeholder="مثال: دار التجويد" />
              <FieldError errors={createErrors} name="name" />
            </div>
            <div className="space-y-1">
              <label htmlFor="tenant-code" className="text-sm font-medium">كود الجهة (اختياري)</label>
              <Input id="tenant-code" dir="ltr" value={code} onChange={(e) => setCode(e.target.value)} placeholder="tajweed" />
              <FieldError errors={createErrors} name="code" />
            </div>
            <div className="md:pt-6">
              <Button onClick={() => void createTenant()} disabled={busy || !name.trim()}>
                إنشاء الجهة
              </Button>
            </div>
          </div>
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4 items-start mt-4">
            <div className="space-y-1 md:col-span-2">
              <label htmlFor="tenant-logo" className="text-sm font-medium">شعار الجهة (اختياري)</label>
              <div className="flex items-center gap-2">
                <Input
                  id="tenant-logo"
                  dir="ltr"
                  type="url"
                  value={logoUrl}
                  onChange={(e) => setLogoUrl(e.target.value)}
                  placeholder="https://example.org/logo.png"
                />
                <label
                  htmlFor="tenant-logo-file"
                  className="inline-flex h-10 shrink-0 cursor-pointer items-center gap-2 rounded-md border border-input bg-background px-3 text-sm font-medium hover:bg-accent"
                >
                  <Upload size={16} />
                  {logoUploading ? "جارٍ الرفع…" : "رفع صورة"}
                </label>
                <input
                  id="tenant-logo-file"
                  type="file"
                  accept="image/png,image/jpeg,image/webp,image/gif"
                  className="hidden"
                  disabled={logoUploading}
                  onChange={(e) => void uploadLogo(e.target.files?.[0] ?? null)}
                />
                {logoUrl && (
                  <button
                    type="button"
                    onClick={() => setLogoUrl("")}
                    aria-label="إزالة الشعار"
                    className="shrink-0 rounded-md p-2 text-semantic-error hover:bg-semantic-error-bg"
                  >
                    <X size={16} />
                  </button>
                )}
              </div>
              <FieldError errors={createErrors} name="logo_url" />
              <p className="text-xs text-muted-foreground">
                يظهر الشعار مكان شعار حكاية تميّز في شاشة دخول مدير الجهة، وتُستمد ألوان الهوية منه تلقائياً عند الإنشاء.
              </p>
            </div>
            {logoUrl && (
              <img
                src={logoUrl}
                alt="معاينة شعار الجهة"
                className="h-16 w-16 rounded-full border border-input bg-white object-cover"
              />
            )}
          </div>
        </CardContent>
      </Card>

      <Card className="border-0 shadow-sm">
        <CardHeader>
          <CardTitle>الجهات المسجلة</CardTitle>
          <CardDescription>{tenants ? `${tenants.length} جهة` : "جارٍ التحميل..."}</CardDescription>
        </CardHeader>
        <CardContent>
          {tenants === null ? (
            <p className="text-muted-foreground py-8 text-center">جارٍ التحميل...</p>
          ) : tenants.length === 0 ? (
            <p className="text-muted-foreground py-8 text-center">لا توجد جهات بعد</p>
          ) : (
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>الاسم</TableHead>
                  <TableHead>الكود</TableHead>
                  <TableHead>رابط الانضمام</TableHead>
                  <TableHead>الحالة</TableHead>
                  <TableHead>المستخدمون</TableHead>
                  <TableHead>إجراءات</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {tenants.map((tenant) => (
                  <TableRow key={tenant.id}>
                    <TableCell>
                      <span className="flex items-center gap-2 font-medium">
                        {tenant.logoUrl && (
                          <img
                            src={tenant.logoUrl}
                            alt=""
                            className="h-8 w-8 shrink-0 rounded-full border border-input bg-white object-cover"
                          />
                        )}
                        {tenant.name}
                        {tenant.isDefault && <Badge variant="secondary">الافتراضية</Badge>}
                        {(tenant.brandPrimaryColor || tenant.brandSecondaryColor) && (
                          <span className="flex items-center gap-1" title="ألوان الهوية المشتقة من الشعار">
                            {tenant.brandPrimaryColor && (
                              <span className="h-3 w-3 rounded-full border border-input" style={{ backgroundColor: tenant.brandPrimaryColor }} />
                            )}
                            {tenant.brandSecondaryColor && (
                              <span className="h-3 w-3 rounded-full border border-input" style={{ backgroundColor: tenant.brandSecondaryColor }} />
                            )}
                          </span>
                        )}
                      </span>
                    </TableCell>
                    <TableCell>
                      <code dir="ltr" className="text-sm">{tenant.code}</code>
                    </TableCell>
                    <TableCell>
                      <span className="flex items-center gap-1">
                        <code dir="ltr" className="text-xs text-muted-foreground truncate max-w-56">
                          {`${window.location.origin}/t/${tenant.code}`}
                        </code>
                        <Button variant="ghost" size="icon" className="h-7 w-7 shrink-0" onClick={() => void copyJoinLink(tenant)} aria-label={`نسخ رابط انضمام ${tenant.name}`}>
                          {copiedId === tenant.id ? <Check size={14} /> : <Copy size={14} />}
                        </Button>
                      </span>
                    </TableCell>
                    <TableCell>
                      <Badge variant={tenant.status === "active" ? "default" : "warning"}>
                        {tenant.status === "active" ? "نشطة" : "موقوفة"}
                      </Badge>
                    </TableCell>
                    <TableCell>{tenant.usersCount}</TableCell>
                    <TableCell>
                      {!tenant.isDefault && (
                        <Button
                          variant="outline"
                          size="sm"
                          disabled={busy}
                          onClick={() => void toggleStatus(tenant)}
                          className={tenant.status === "active" ? "text-semantic-error" : undefined}
                        >
                          {tenant.status === "active" ? "إيقاف" : "تفعيل"}
                        </Button>
                      )}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>

      <Card className="border-0 shadow-sm">
        <CardHeader>
          <CardTitle>إنشاء مدير لجهة</CardTitle>
          <CardDescription>مدير الجهة يدير محتوى جهته ومستخدميها فقط من لوحة الإدارة</CardDescription>
        </CardHeader>
        <CardContent>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div className="space-y-1">
              <label htmlFor="admin-tenant" className="text-sm font-medium">الجهة</label>
              <select
                id="admin-tenant"
                className={cn(fieldCls, "h-10")}
                value={adminTenantId}
                onChange={(e) => setAdminTenantId(e.target.value)}
              >
                {(tenants ?? []).map((tenant) => (
                  <option key={tenant.id} value={tenant.id}>{tenant.name}</option>
                ))}
              </select>
              <FieldError errors={adminErrors} name="tenant_id" />
            </div>
            <div className="space-y-1">
              <label htmlFor="admin-name" className="text-sm font-medium">اسم المدير</label>
              <Input id="admin-name" value={adminName} onChange={(e) => setAdminName(e.target.value)} />
              <FieldError errors={adminErrors} name="fullName" />
            </div>
            <div className="space-y-1">
              <label htmlFor="admin-email" className="text-sm font-medium">البريد الإلكتروني</label>
              <Input id="admin-email" type="email" dir="ltr" value={adminEmail} onChange={(e) => setAdminEmail(e.target.value)} />
              <FieldError errors={adminErrors} name="email" />
            </div>
            <div className="space-y-1">
              <label htmlFor="admin-phone" className="text-sm font-medium">الهاتف (بديل عن البريد)</label>
              <Input id="admin-phone" dir="ltr" value={adminPhone} onChange={(e) => setAdminPhone(e.target.value)} />
              <FieldError errors={adminErrors} name="phone" />
            </div>
            <div className="space-y-1">
              <label htmlFor="admin-password" className="text-sm font-medium">كلمة المرور</label>
              <Input id="admin-password" type="password" dir="ltr" value={adminPassword} onChange={(e) => setAdminPassword(e.target.value)} />
              <FieldError errors={adminErrors} name="password" />
            </div>
          </div>
          <div className="mt-4">
            <Button
              onClick={() => void createAdmin()}
              disabled={busy || !adminTenantId || !adminName.trim() || !adminPassword}
            >
              إنشاء المدير
            </Button>
          </div>
        </CardContent>
      </Card>
    </div>
  )
}
