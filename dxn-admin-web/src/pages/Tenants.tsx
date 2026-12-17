import { useCallback, useEffect, useState } from "react"
import { toast } from "@/components/Toaster"
import { Building2, Check, Copy, Pencil, Upload, X } from "lucide-react"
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

type TenantAdmin = { id: string; fullName: string; email: string | null; phone: string | null }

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

  // First manager, created together with the tenant in one card/process.
  const [mgrName, setMgrName] = useState("")
  const [mgrEmail, setMgrEmail] = useState("")
  const [mgrPhone, setMgrPhone] = useState("")
  const [mgrPassword, setMgrPassword] = useState("")

  // Edit modal (opens when a registered tenant row is clicked).
  const [editing, setEditing] = useState<Tenant | null>(null)
  const [editName, setEditName] = useState("")
  const [editCode, setEditCode] = useState("")
  const [editStatus, setEditStatus] = useState<"active" | "suspended">("active")
  const [editLogoUrl, setEditLogoUrl] = useState("")
  const [editPrimary, setEditPrimary] = useState("#69163D")
  const [editSecondary, setEditSecondary] = useState("#A6567A")
  const [editErrors, setEditErrors] = useState<FieldErrors>({})
  const [editBusy, setEditBusy] = useState(false)
  const [mgrAdmins, setMgrAdmins] = useState<TenantAdmin[]>([])
  const [editManagerId, setEditManagerId] = useState("")
  const [editManagerPassword, setEditManagerPassword] = useState("")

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

  const uploadLogoFile = async (file: File | null, apply: (url: string) => void) => {
    if (!file) return
    setLogoUploading(true)
    setBanner(null)
    try {
      const form = new FormData()
      form.append("file", file)
      const { url } = await api<{ url: string }>("/api/super/media", { body: form })
      apply(url)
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
          fullName: mgrName.trim(),
          ...(mgrEmail.trim() ? { email: mgrEmail.trim() } : {}),
          ...(mgrPhone.trim() ? { phone: mgrPhone.trim() } : {}),
          password: mgrPassword,
        },
      })
      setName("")
      setCode("")
      setLogoUrl("")
      setMgrName("")
      setMgrEmail("")
      setMgrPhone("")
      setMgrPassword("")
      setSuccess("تم إنشاء الجهة ومديرها بنجاح")
      toast("✔ " + ("تم إنشاء الجهة ومديرها بنجاح"))
      await load()
    } catch (e) {
      if (e instanceof ApiError) setCreateErrors(e.errors)
      setBanner(bannerMessage(e))
    } finally {
      setBusy(false)
    }
  }

  const openEdit = (tenant: Tenant) => {
    setEditing(tenant)
    setEditName(tenant.name)
    setEditCode(tenant.code)
    setEditStatus(tenant.status)
    setEditLogoUrl(tenant.logoUrl ?? "")
    setEditPrimary(tenant.brandPrimaryColor ?? "#69163D")
    setEditSecondary(tenant.brandSecondaryColor ?? "#A6567A")
    setEditErrors({})
    setMgrAdmins([])
    setEditManagerId("")
    setEditManagerPassword("")
    void api<TenantAdmin[]>(`/api/super/tenants/${tenant.id}/admins`)
      .then((list) => {
        const admins = Array.isArray(list) ? list : []
        setMgrAdmins(admins)
        if (admins.length > 0) setEditManagerId(admins[0].id)
      })
      .catch(() => {
        // Selector stays empty with its hint; tenant fields remain editable.
      })
  }

  const closeEdit = () => {
    setEditing(null)
    setEditErrors({})
    setEditManagerPassword("")
  }

  useEffect(() => {
    if (!editing) return
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") closeEdit()
    }
    window.addEventListener("keydown", onKey)
    return () => window.removeEventListener("keydown", onKey)
  }, [editing])

  const saveEdit = async () => {
    if (!editing) return
    setEditBusy(true)
    setEditErrors({})
    setSuccess(null)
    try {
      await api<Tenant>(`/api/super/tenants/${editing.id}`, {
        method: "PATCH",
        json: {
          name: editName.trim(),
          ...(editCode.trim() ? { code: editCode.trim() } : {}),
          status: editStatus,
          logo_url: editLogoUrl.trim() || null,
          brand_primary_color: editPrimary,
          brand_secondary_color: editSecondary,
          ...(editManagerPassword
            ? { manager_id: Number(editManagerId), manager_password: editManagerPassword }
            : {}),
        },
      })
      closeEdit()
      setSuccess("تم حفظ تعديلات الجهة بنجاح")
      toast("✔ " + ("تم حفظ تعديلات الجهة بنجاح"))
      await load()
    } catch (e) {
      if (e instanceof ApiError) setEditErrors(e.errors)
      setBanner(bannerMessage(e))
    } finally {
      setEditBusy(false)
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
      toast("✔ " + (next === "suspended" ? "تم إيقاف الجهة وإلغاء توكنات مستخدميها" : "تم تفعيل الجهة"))
      await load()
    } catch (e) {
      setBanner(bannerMessage(e))
      toast(bannerMessage(e), "error")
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
          <CardTitle>جهة جديدة ومديرها</CardTitle>
          <CardDescription>تُنشأ الجهة ومديرها معًا — مدير الجهة يدير محتوى جهته ومستخدميها فقط من لوحة الإدارة (الكود اختياري وسيُولَّد تلقائياً إن تركته فارغاً)</CardDescription>
        </CardHeader>
        <CardContent>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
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
                  onChange={(e) => void uploadLogoFile(e.target.files?.[0] ?? null, setLogoUrl)}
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

          <h3 className="mt-6 border-t border-input pt-4 text-base font-semibold">بيانات مدير الجهة</h3>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mt-3">
            <div className="space-y-1">
              <label htmlFor="mgr-name" className="text-sm font-medium">اسم المدير</label>
              <Input id="mgr-name" value={mgrName} onChange={(e) => setMgrName(e.target.value)} />
              <FieldError errors={createErrors} name="fullName" />
            </div>
            <div className="space-y-1">
              <label htmlFor="mgr-email" className="text-sm font-medium">البريد الإلكتروني</label>
              <Input id="mgr-email" type="email" dir="ltr" value={mgrEmail} onChange={(e) => setMgrEmail(e.target.value)} />
              <FieldError errors={createErrors} name="email" />
            </div>
            <div className="space-y-1">
              <label htmlFor="mgr-phone" className="text-sm font-medium">الهاتف (بديل عن البريد)</label>
              <Input id="mgr-phone" dir="ltr" value={mgrPhone} onChange={(e) => setMgrPhone(e.target.value)} />
              <FieldError errors={createErrors} name="phone" />
            </div>
            <div className="space-y-1">
              <label htmlFor="mgr-password" className="text-sm font-medium">كلمة المرور</label>
              <Input id="mgr-password" type="password" dir="ltr" value={mgrPassword} onChange={(e) => setMgrPassword(e.target.value)} />
              <FieldError errors={createErrors} name="password" />
            </div>
          </div>
          <div className="mt-4">
            <Button
              onClick={() => void createTenant()}
              disabled={busy || !name.trim() || !mgrName.trim() || !mgrPassword || (!mgrEmail.trim() && !mgrPhone.trim())}
            >
              إنشاء الجهة والمدير
            </Button>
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
                  <TableRow
                    key={tenant.id}
                    onClick={() => openEdit(tenant)}
                    className="cursor-pointer"
                    title="اضغط لتعديل الجهة"
                  >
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
                        <Pencil size={14} className="shrink-0 text-muted-foreground" aria-hidden="true" />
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
                        <Button variant="ghost" size="icon" className="h-7 w-7 shrink-0" onClick={(e) => { e.stopPropagation(); void copyJoinLink(tenant) }} aria-label={`نسخ رابط انضمام ${tenant.name}`}>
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
                          onClick={(e) => { e.stopPropagation(); void toggleStatus(tenant) }}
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

      {editing && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
          onClick={(e) => {
            if (e.target === e.currentTarget) closeEdit()
          }}
        >
          <div
            role="dialog"
            aria-modal="true"
            aria-label={`تعديل جهة ${editing.name}`}
            className="w-full max-w-2xl max-h-[90vh] overflow-y-auto rounded-2xl bg-white p-6 shadow-xl"
          >
            <div className="mb-4 flex items-center justify-between">
              <h2 className="text-xl font-bold text-brand-plum-500">تعديل الجهة</h2>
              <button type="button" onClick={closeEdit} aria-label="إغلاق" className="rounded-md p-2 text-muted-foreground hover:bg-accent">
                <X size={18} />
              </button>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div className="space-y-1">
                <label htmlFor="edit-tenant-name" className="text-sm font-medium">اسم الجهة</label>
                <Input id="edit-tenant-name" autoFocus value={editName} onChange={(e) => setEditName(e.target.value)} />
                <FieldError errors={editErrors} name="name" />
              </div>
              <div className="space-y-1">
                <label htmlFor="edit-tenant-code" className="text-sm font-medium">كود الجهة</label>
                <Input id="edit-tenant-code" dir="ltr" value={editCode} onChange={(e) => setEditCode(e.target.value)} />
                <FieldError errors={editErrors} name="code" />
              </div>
              <div className="space-y-1">
                <label htmlFor="edit-tenant-status" className="text-sm font-medium">الحالة</label>
                <select
                  id="edit-tenant-status"
                  className={cn(fieldCls, "h-10")}
                  value={editStatus}
                  disabled={editing.isDefault}
                  onChange={(e) => setEditStatus(e.target.value as "active" | "suspended")}
                >
                  <option value="active">نشطة</option>
                  <option value="suspended">موقوفة</option>
                </select>
                {editing.isDefault && (
                  <p className="text-xs text-muted-foreground">الجهة الافتراضية لا يمكن إيقافها</p>
                )}
                <FieldError errors={editErrors} name="status" />
              </div>
              <div className="space-y-1">
                <label className="text-sm font-medium">ألوان الهوية من الشعار</label>
                <div className="flex items-center gap-3">
                  <input
                    type="color"
                    aria-label="اللون الأساسي"
                    value={editPrimary}
                    onChange={(e) => setEditPrimary(e.target.value)}
                    className="h-10 w-14 cursor-pointer rounded-md border border-input bg-white"
                  />
                  <input
                    type="color"
                    aria-label="اللون الثانوي"
                    value={editSecondary}
                    onChange={(e) => setEditSecondary(e.target.value)}
                    className="h-10 w-14 cursor-pointer rounded-md border border-input bg-white"
                  />
                  <FieldError errors={editErrors} name="brand_primary_color" />
                </div>
              </div>
              <div className="space-y-1 md:col-span-2">
                <label htmlFor="edit-tenant-logo" className="text-sm font-medium">شعار الجهة</label>
                <div className="flex items-center gap-2">
                  <Input
                    id="edit-tenant-logo"
                    dir="ltr"
                    type="url"
                    value={editLogoUrl}
                    onChange={(e) => setEditLogoUrl(e.target.value)}
                    placeholder="https://example.org/logo.png"
                  />
                  <label
                    htmlFor="edit-tenant-logo-file"
                    className="inline-flex h-10 shrink-0 cursor-pointer items-center gap-2 rounded-md border border-input bg-background px-3 text-sm font-medium hover:bg-accent"
                  >
                    <Upload size={16} />
                    {logoUploading ? "جارٍ الرفع…" : "رفع صورة"}
                  </label>
                  <input
                    id="edit-tenant-logo-file"
                    type="file"
                    accept="image/png,image/jpeg,image/webp,image/gif"
                    className="hidden"
                    disabled={logoUploading}
                    onChange={(e) => void uploadLogoFile(e.target.files?.[0] ?? null, setEditLogoUrl)}
                  />
                  {editLogoUrl && (
                    <button
                      type="button"
                      onClick={() => setEditLogoUrl("")}
                      aria-label="إزالة الشعار"
                      className="shrink-0 rounded-md p-2 text-semantic-error hover:bg-semantic-error-bg"
                    >
                      <X size={16} />
                    </button>
                  )}
                  {editLogoUrl && (
                    <img
                      src={editLogoUrl}
                      alt="معاينة شعار الجهة"
                      className="h-12 w-12 shrink-0 rounded-full border border-input bg-white object-cover"
                    />
                  )}
                </div>
                <FieldError errors={editErrors} name="logo_url" />
                <p className="text-xs text-muted-foreground">
                  تظهر هذه الألوان في شاشة دخول مدير الجهة، وتُستمد تلقائياً من الشعار عند حفظه ما لم تعدّلها هنا.
                </p>
              </div>
              <div
                className="h-3 rounded-full md:col-span-2"
                style={{ background: `linear-gradient(90deg, ${editPrimary}, ${editSecondary})` }}
                aria-hidden="true"
              />
            </div>

            <div className="mt-6 space-y-3 border-t border-input pt-4">
              <h3 className="text-base font-semibold">مدير الجهة</h3>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div className="space-y-1">
                  <label htmlFor="edit-manager" className="text-sm font-medium">المدير</label>
                  <select
                    id="edit-manager"
                    className={cn(fieldCls, "h-10")}
                    value={editManagerId}
                    disabled={mgrAdmins.length === 0}
                    onChange={(e) => setEditManagerId(e.target.value)}
                  >
                    {mgrAdmins.length === 0 ? (
                      <option value="">لا يوجد مدير مسجل لهذه الجهة</option>
                    ) : (
                      mgrAdmins.map((admin) => (
                        <option key={admin.id} value={admin.id}>
                          {admin.fullName}
                          {admin.email ? ` — ${admin.email}` : admin.phone ? ` — ${admin.phone}` : ""}
                        </option>
                      ))
                    )}
                  </select>
                  <FieldError errors={editErrors} name="manager_id" />
                </div>
                <div className="space-y-1">
                  <label htmlFor="edit-manager-password" className="text-sm font-medium">كلمة المرور الجديدة</label>
                  <Input
                    id="edit-manager-password"
                    type="password"
                    dir="ltr"
                    value={editManagerPassword}
                    disabled={mgrAdmins.length === 0}
                    onChange={(e) => setEditManagerPassword(e.target.value)}
                    placeholder="اتركها فارغة للإبقاء على الحالية"
                  />
                  <FieldError errors={editErrors} name="manager_password" />
                </div>
              </div>
            </div>

            <div className="mt-6 flex items-center justify-end gap-2">
              <Button variant="outline" onClick={closeEdit} disabled={editBusy}>
                إلغاء
              </Button>
              <Button onClick={() => void saveEdit()} disabled={editBusy || !editName.trim()}>
                حفظ التعديلات
              </Button>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}
