import { useCallback, useEffect, useState, type FormEvent } from "react"
import { toast } from "@/components/Toaster"
import {
  Globe,
  Shield,
  Trophy,
  Save,
  Plus,
  X,
} from "lucide-react"
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from "@/components/ui/card"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Badge } from "@/components/ui/badge"
import { api, ApiError } from "@/lib/api"
import { useAuth } from "@/lib/auth"
import type { AdminUser, AppSettings, Paginated } from "@/lib/types"

const DEFAULTS: AppSettings = {
  app_name: "حكاية تميّز",
  team_name: "حكاية تميّز",
  team_tagline: "لأن كل طموح يستحق أن يُروى!",
  team_bio:
    "في حكاية تميّز، نجمع بين ثقافة الحياة الصحية مع DXN وقوة العمل الجماعي الذكي عبر الإنترنت. نوفّر بيئة تدريبية داعمة ترافق كل متدرب ومتدربة من البداية حتى الاحتراف، لبناء مشروع خاص بمرونة تامة، ولتصبح كل حكاية قادمة حكاية تميّز.",
  team_welcome: "أهلاً بك في عائلتك الثانية.. رحلتك نحو التميّز تبدأ الآن!",
  app_download_url: null,
  app_version: "1.2.2",
  default_language: "ar",
  maintenance_mode: false,
  xp_lesson_default: 20,
  hearts_default: 3,
  heart_refill_hours: 4,
  streak_reminder_days: 2,
  xp_first_try_multiplier: 1.5,
  xp_replay_ratio: 0.25,
  session_minutes: 60,
  quiz_rate_limit_per_minute: 10,
  analytics_retention_days: 180,
  requires_member_id: true,
  unlock_mode: "sequential",
  review_enabled: true,
  review_session_size: 8,
  logo_url: null,
  brand_primary_color: null,
  brand_secondary_color: null,
}

const tabs = [
  { id: "general", label: "إعدادات عامة", icon: Globe },
  { id: "gamification", label: "قواعد التلعيب", icon: Trophy },
  { id: "security", label: "الأمان", icon: Shield },
] as const

type TabId = (typeof tabs)[number]["id"]

const fieldCls =
  "flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"

function errMessage(e: unknown) {
  if (e instanceof ApiError) {
    const first = Object.values(e.errors ?? {})[0]?.[0]
    return first && first !== e.message ? `${e.message}: ${first}` : e.message
  }
  return "تعذر الاتصال بالخادم"
}

function toNumber(value: string, fallback: number) {
  const n = Number(value)
  return Number.isFinite(n) ? n : fallback
}

export default function SettingsPage() {
  const { user } = useAuth()
  const isDefaultTenant = user?.tenantIsDefault ?? true
  const [activeTab, setActiveTab] = useState<TabId>("general")
  const [settings, setSettings] = useState<AppSettings>(DEFAULTS)
  const [loading, setLoading] = useState(true)
  const [loadErr, setLoadErr] = useState<string | null>(null)
  const [saving, setSaving] = useState(false)
  const [saveMsg, setSaveMsg] = useState<string | null>(null)
  const [saveErr, setSaveErr] = useState<string | null>(null)

  const [admins, setAdmins] = useState<AdminUser[]>([])
  const [adminsLoading, setAdminsLoading] = useState(true)
  const [adminsErr, setAdminsErr] = useState<string | null>(null)
  const [showAddAdmin, setShowAddAdmin] = useState(false)

  const loadSettings = useCallback(async () => {
    setLoading(true)
    try {
      const data = await api<AppSettings>("/api/admin/settings")
      setSettings({ ...DEFAULTS, ...data })
      setLoadErr(null)
    } catch (e) {
      setLoadErr(errMessage(e))
    } finally {
      setLoading(false)
    }
  }, [])

  const loadAdmins = useCallback(async () => {
    setAdminsLoading(true)
    try {
      const res = await api<Paginated<AdminUser>>("/api/admin/users?role=admin&perPage=100")
      setAdmins(res.data)
      setAdminsErr(null)
    } catch (e) {
      setAdminsErr(errMessage(e))
    } finally {
      setAdminsLoading(false)
    }
  }, [])

  useEffect(() => {
    void loadSettings()
  }, [loadSettings])

  useEffect(() => {
    void loadAdmins()
  }, [loadAdmins])

  const setField = <K extends keyof AppSettings>(key: K, value: AppSettings[K]) => {
    setSettings((prev) => ({ ...prev, [key]: value }))
    setSaveMsg(null)
    setSaveErr(null)
  }

  const saveSettings = async () => {
    setSaving(true)
    setSaveMsg(null)
    setSaveErr(null)
    try {
      // Global keys belong to the default tenant: non-default tenants never send them.
      const payload = Object.fromEntries(
        Object.entries(settings).filter(
          ([key]) => isDefaultTenant || (key !== "app_download_url" && key !== "app_version"),
        ),
      )
      const res = await api<{ message?: string }>("/api/admin/settings", {
        method: "PUT",
        json: payload,
      })
      setSaveMsg(res.message ?? "تم حفظ الإعدادات")
      toast("✔ " + (res.message ?? "تم حفظ الإعدادات"))
    } catch (e) {
      setSaveErr(errMessage(e))
      toast(errMessage(e), "error")
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="p-4 sm:p-8 space-y-6">
      <header>
        <h1 className="text-2xl font-bold text-brand-plum-500">الإعدادات</h1>
        <p className="text-muted-foreground">إعدادات التطبيق العامة والأمان والتلعيب</p>
      </header>

      {loadErr && (
        <div className="flex items-center justify-between rounded-lg border border-semantic-error-border bg-semantic-error-bg px-4 py-2 text-sm text-semantic-error">
          <span>{loadErr}</span>
          <Button variant="outline" size="sm" onClick={() => void loadSettings()}>
            إعادة المحاولة
          </Button>
        </div>
      )}

      <div className="flex gap-4 border-b border-gray-200 overflow-x-auto">
        {tabs.map((tab) => {
          const Icon = tab.icon
          return (
            <button
              key={tab.id}
              onClick={() => setActiveTab(tab.id)}
              className={`flex shrink-0 items-center gap-2 px-4 py-3 text-sm font-medium border-b-2 transition-colors ${
                activeTab === tab.id
                  ? "border-brand-plum-500 text-brand-plum-500"
                  : "border-transparent text-gray-500 hover:text-gray-700"
              }`}
            >
              <Icon size={18} />
              {tab.label}
            </button>
          )
        })}
      </div>

      {loading ? (
        <p className="text-center text-muted-foreground py-12">جارٍ تحميل الإعدادات...</p>
      ) : (
        <>
          {activeTab === "general" && (
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
              {isDefaultTenant && (
              <Card className="border-0 shadow-sm lg:col-span-2">
                <CardHeader>
                  <CardTitle className="text-lg">تحميل التطبيق</CardTitle>
                  <CardDescription>
                    الرابط والإصدار المعروضان في صفحة تسجيل الدخول. اترك الرابط فارغاً ليظهر «متاح قريباً».
                  </CardDescription>
                </CardHeader>
                <CardContent className="grid grid-cols-1 md:grid-cols-3 gap-4">
                  <div className="space-y-2 md:col-span-2">
                    <label className="text-sm font-medium">رابط التحميل (https)</label>
                    <Input
                      dir="ltr"
                      type="url"
                      placeholder="https://..."
                      value={settings.app_download_url ?? ""}
                      onChange={(e) => setField("app_download_url", e.target.value.trim() || null)}
                      maxLength={500}
                    />
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium">رقم الإصدار</label>
                    <Input
                      dir="ltr"
                      placeholder="1.0.0"
                      value={settings.app_version ?? ""}
                      onChange={(e) => setField("app_version", e.target.value.trim() || null)}
                      maxLength={20}
                    />
                  </div>
                </CardContent>
              </Card>
              )}
              <Card className="border-0 shadow-sm lg:col-span-2">
                <CardHeader>
                  <CardTitle className="text-lg">هوية الفريق</CardTitle>
                  <CardDescription>الاسم والشعار والنبذة المعروضة للمتدربين</CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div className="space-y-2">
                      <label className="text-sm font-medium">اسم الفريق</label>
                      <Input
                        value={settings.team_name ?? ""}
                        onChange={(e) => setField("team_name", e.target.value)}
                        maxLength={100}
                      />
                    </div>
                    <div className="space-y-2">
                      <label className="text-sm font-medium">الشعار النصي</label>
                      <Input
                        value={settings.team_tagline ?? ""}
                        onChange={(e) => setField("team_tagline", e.target.value)}
                        maxLength={150}
                      />
                    </div>
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium">رابط الشعار (https)</label>
                    <Input
                      dir="ltr"
                      type="url"
                      placeholder="https://example.org/logo.png"
                      value={settings.logo_url ?? ""}
                      onChange={(e) => setField("logo_url", e.target.value.trim() || null)}
                      maxLength={500}
                    />
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium">ألوان الهوية من الشعار</label>
                    <div className="flex flex-wrap items-center gap-3">
                      <input
                        type="color"
                        aria-label="اللون الأساسي"
                        value={settings.brand_primary_color ?? "#69163D"}
                        onChange={(e) => setField("brand_primary_color", e.target.value)}
                        className="h-10 w-14 cursor-pointer rounded-md border border-input bg-white"
                      />
                      <input
                        type="color"
                        aria-label="اللون الثانوي"
                        value={settings.brand_secondary_color ?? "#A6567A"}
                        onChange={(e) => setField("brand_secondary_color", e.target.value)}
                        className="h-10 w-14 cursor-pointer rounded-md border border-input bg-white"
                      />
                      {settings.logo_url && (
                        <img
                          src={settings.logo_url}
                          alt="معاينة الشعار"
                          className="h-12 w-12 rounded-full border border-input bg-white object-cover"
                        />
                      )}
                    </div>
                    <p className="text-xs text-muted-foreground">
                      تظهر هذه الألوان في شاشة دخول مدير الجهة، وتُستمد تلقائياً من الشعار عند حفظه ما لم تختر ألواناً بنفسك.
                    </p>
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium">رسالة الترحيب</label>
                    <Input
                      value={settings.team_welcome ?? ""}
                      onChange={(e) => setField("team_welcome", e.target.value)}
                      maxLength={200}
                    />
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium">نبذة الفريق</label>
                    <textarea
                      className={`${fieldCls} min-h-28 resize-y`}
                      value={settings.team_bio ?? ""}
                      onChange={(e) => setField("team_bio", e.target.value)}
                      maxLength={1000}
                    />
                    <p dir="ltr" className="text-left text-xs text-muted-foreground">
                      {(settings.team_bio ?? "").length}/1000
                    </p>
                  </div>
                  <div className="space-y-1 rounded-lg border bg-brand-ivory p-4">
                    <p className="text-xs font-medium text-muted-foreground">معاينة</p>
                    <p className="text-lg font-bold text-brand-plum-500">{settings.team_name}</p>
                    <p className="text-sm text-brand-rose-600">{settings.team_tagline}</p>
                    <p className="text-sm font-medium text-brand-text">{settings.team_welcome}</p>
                    <p className="whitespace-pre-wrap text-sm text-muted-foreground">{settings.team_bio}</p>
                  </div>
                </CardContent>
              </Card>

              <Card className="border-0 shadow-sm">
                <CardHeader>
                  <CardTitle className="text-lg">معلومات التطبيق</CardTitle>
                  <CardDescription>اسم التطبيق واللغة الافتراضية وحالة الصيانة</CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                  <div className="space-y-2">
                    <label className="text-sm font-medium">اسم التطبيق</label>
                    <Input
                      value={settings.app_name}
                      onChange={(e) => setField("app_name", e.target.value)}
                      maxLength={100}
                    />
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium">اللغة الافتراضية</label>
                    <select
                      className={fieldCls}
                      value={settings.default_language}
                      onChange={(e) => setField("default_language", e.target.value as "ar")}
                    >
                      <option value="ar">العربية</option>
                    </select>
                  </div>
                  <div className="flex items-center justify-between p-3 border rounded-lg">
                    <div>
                      <p className="text-sm font-medium">وضع الصيانة</p>
                      <p className="text-xs text-muted-foreground">إيقاف تطبيق الموبايل مؤقتاً مع إبقاء لوحة الإدارة تعمل</p>
                    </div>
                    <input
                      type="checkbox"
                      checked={settings.maintenance_mode}
                      onChange={(e) => setField("maintenance_mode", e.target.checked)}
                      className="w-5 h-5"
                    />
                  </div>
                  <div className="flex items-center justify-between p-3 border rounded-lg">
                    <div>
                      <p className="text-sm font-medium">يتطلب رقم عضوية</p>
                      <p className="text-xs text-muted-foreground">إلزام رقم العضوية عند تسجيل متدرب جديد في هذه الجهة</p>
                    </div>
                    <input
                      type="checkbox"
                      checked={settings.requires_member_id}
                      onChange={(e) => setField("requires_member_id", e.target.checked)}
                      className="w-5 h-5"
                      aria-label="يتطلب رقم عضوية"
                    />
                  </div>
                </CardContent>
              </Card>

              <Card className="border-0 shadow-sm">
                <CardHeader>
                  <CardTitle className="text-lg">إدارة المدراء</CardTitle>
                  <CardDescription>المدراء الحاليون وصلاحياتهم</CardDescription>
                </CardHeader>
                <CardContent className="space-y-3">
                  {adminsErr && (
                    <div className="flex items-center justify-between rounded-lg border border-semantic-error-border bg-semantic-error-bg px-3 py-2 text-sm text-semantic-error">
                      <span>{adminsErr}</span>
                      <Button variant="outline" size="sm" onClick={() => void loadAdmins()}>
                        إعادة المحاولة
                      </Button>
                    </div>
                  )}
                  {adminsLoading ? (
                    <p className="text-sm text-muted-foreground">جارٍ تحميل المدراء...</p>
                  ) : admins.length === 0 ? (
                    <p className="text-sm text-muted-foreground">لا يوجد مدراء.</p>
                  ) : (
                    admins.map((admin) => (
                      <div key={admin.id} className="flex items-center justify-between p-3 border rounded-lg">
                        <div className="flex items-center gap-3">
                          <div className="w-9 h-9 rounded-full bg-brand-plum-500 text-white flex items-center justify-center font-bold">
                            {admin.fullName[0]}
                          </div>
                          <div>
                            <p className="text-sm font-medium">{admin.fullName}</p>
                            <p className="text-xs text-muted-foreground">{admin.email ?? admin.phone ?? "—"}</p>
                          </div>
                        </div>
                        <Badge variant="secondary">مدير</Badge>
                      </div>
                    ))
                  )}

                  {showAddAdmin ? (
                    <AddAdminForm
                      onCancel={() => setShowAddAdmin(false)}
                      onCreated={() => {
                        setShowAddAdmin(false)
                        void loadAdmins()
                      }}
                    />
                  ) : (
                    <Button variant="outline" className="w-full gap-2" onClick={() => setShowAddAdmin(true)}>
                      <Plus size={16} />
                      إضافة مدير
                    </Button>
                  )}
                </CardContent>
              </Card>
            </div>
          )}

          {activeTab === "gamification" && (
            <Card className="border-0 shadow-sm max-w-2xl">
              <CardHeader>
                <CardTitle className="text-lg">قواعد التلعيب</CardTitle>
                <CardDescription>XP، القلوب، Streak، Leagues</CardDescription>
              </CardHeader>
              <CardContent className="space-y-4">
                <div className="grid grid-cols-2 gap-4">
                  <div className="space-y-2">
                    <label className="text-sm font-medium">XP افتراضي للدرس</label>
                    <Input
                      type="number"
                      min={0}
                      max={1000}
                      value={settings.xp_lesson_default}
                      onChange={(e) => setField("xp_lesson_default", toNumber(e.target.value, DEFAULTS.xp_lesson_default))}
                    />
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium">
                      عدد القلوب الافتراضي <span className="text-xs text-muted-foreground">(قريباً)</span>
                    </label>
                    <Input
                      type="number"
                      min={1}
                      max={10}
                      value={settings.hearts_default}
                      onChange={(e) => setField("hearts_default", toNumber(e.target.value, DEFAULTS.hearts_default))}
                    />
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium">
                      مدة تجديد القلب (ساعات) <span className="text-xs text-muted-foreground">(قريباً)</span>
                    </label>
                    <Input
                      type="number"
                      min={1}
                      max={48}
                      value={settings.heart_refill_hours}
                      onChange={(e) => setField("heart_refill_hours", toNumber(e.target.value, DEFAULTS.heart_refill_hours))}
                    />
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium">حد الـ Streak للتذكير (أيام)</label>
                    <Input
                      type="number"
                      min={1}
                      max={30}
                      value={settings.streak_reminder_days}
                      onChange={(e) => setField("streak_reminder_days", toNumber(e.target.value, DEFAULTS.streak_reminder_days))}
                    />
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium">مضاعف XP للمحاولة الأولى</label>
                    <Input
                      type="number"
                      min={1}
                      max={3}
                      step="0.1"
                      value={settings.xp_first_try_multiplier}
                      onChange={(e) => setField("xp_first_try_multiplier", toNumber(e.target.value, DEFAULTS.xp_first_try_multiplier))}
                    />
                  </div>
                  <div className="space-y-2">
                    <label className="text-sm font-medium">نسبة XP عند إعادة المحاولة</label>
                    <Input
                      type="number"
                      min={0}
                      max={1}
                      step="0.05"
                      value={settings.xp_replay_ratio}
                      onChange={(e) => setField("xp_replay_ratio", toNumber(e.target.value, DEFAULTS.xp_replay_ratio))}
                    />
                  </div>
                </div>

                <div className="space-y-2 rounded-lg border p-3">
                  <label htmlFor="unlock-mode" className="text-sm font-medium">ترتيب فتح المستويات</label>
                  <select
                    id="unlock-mode"
                    className={fieldCls}
                    value={settings.unlock_mode}
                    onChange={(e) => setField("unlock_mode", e.target.value as AppSettings["unlock_mode"])}
                  >
                    <option value="sequential">بالترتيب: كل مستوى يفتح بعد إكمال ما قبله</option>
                    <option value="free">حر: كل مستويات القسم مفتوحة</option>
                  </select>
                  <p className="text-xs text-muted-foreground">في الوضع الحر تصدر شهادة القسم بعد إكمال كل مستوياته. شرط «القسم السابق» يبقى سارياً في الحالتين.</p>
                </div>

                <div className="space-y-3 rounded-lg border p-3">
                  <div className="flex items-center justify-between gap-3">
                    <div>
                      <p className="text-sm font-medium">مراجعة الأسئلة الخاطئة</p>
                      <p className="text-xs text-muted-foreground">يعيد على المتدرب الأسئلة التي أخطأ فيها بعد يوم، ثم 3، ثم 7، ثم 14 يوماً.</p>
                    </div>
                    <input
                      type="checkbox"
                      checked={settings.review_enabled}
                      onChange={(e) => setField("review_enabled", e.target.checked)}
                      className="w-5 h-5 shrink-0"
                      aria-label="مراجعة الأسئلة الخاطئة"
                    />
                  </div>
                  <div className="space-y-2">
                    <label htmlFor="review-session-size" className="text-sm font-medium">عدد أسئلة الجلسة (من 3 إلى 20)</label>
                    <Input
                      id="review-session-size"
                      type="number"
                      min={3}
                      max={20}
                      disabled={!settings.review_enabled}
                      value={settings.review_session_size}
                      onChange={(e) => setField("review_session_size", toNumber(e.target.value, DEFAULTS.review_session_size))}
                    />
                  </div>
                </div>

                <div className="space-y-2">
                  <label className="text-sm font-medium">
                    إعدادات Leagues <span className="text-xs text-muted-foreground">(قريباً)</span>
                  </label>
                  <div className="p-3 border rounded-lg text-sm text-muted-foreground">
                    إعادة تعيين المجموعات أسبوعياً يوم الأحد 00:00 UTC · حجم المجموعة 30 متدرب
                  </div>
                </div>
              </CardContent>
            </Card>
          )}

          {activeTab === "security" && (
            <Card className="border-0 shadow-sm max-w-2xl">
              <CardHeader>
                <CardTitle className="text-lg">الأمان</CardTitle>
                <CardDescription>مدة الجلسة وحدود الطلبات</CardDescription>
              </CardHeader>
              <CardContent className="space-y-4">
                <div className="space-y-2">
                  <label className="text-sm font-medium">مدة الجلسة (دقيقة)</label>
                  <Input
                    type="number"
                    min={15}
                    max={1440}
                    value={settings.session_minutes}
                    onChange={(e) => setField("session_minutes", toNumber(e.target.value, DEFAULTS.session_minutes))}
                  />
                </div>

                <div className="space-y-2">
                  <label className="text-sm font-medium">Rate Limit — محاولات الاختبار في الدقيقة</label>
                  <Input
                    type="number"
                    min={1}
                    max={120}
                    value={settings.quiz_rate_limit_per_minute}
                    onChange={(e) =>
                      setField("quiz_rate_limit_per_minute", toNumber(e.target.value, DEFAULTS.quiz_rate_limit_per_minute))
                    }
                  />
                </div>
              </CardContent>
            </Card>
          )}
        </>
      )}

      <div className="flex items-center justify-end gap-3">
        {saveMsg && <p className="text-sm text-game-leaf-text">{saveMsg}</p>}
        {saveErr && <p className="text-sm text-semantic-error">{saveErr}</p>}
        <Button className="gap-2" onClick={() => void saveSettings()} disabled={saving || loading}>
          <Save size={16} />
          {saving ? "جارٍ الحفظ..." : "حفظ الإعدادات"}
        </Button>
      </div>
    </div>
  )
}

function AddAdminForm({
  onCancel,
  onCreated,
}: {
  onCancel: () => void
  onCreated: () => void
}) {
  const [f, setF] = useState({
    fullName: "",
    email: "",
    phone: "",
    password: "",
    dxnId: "",
  })
  const [err, setErr] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const set = (k: keyof typeof f) => (e: React.ChangeEvent<HTMLInputElement>) =>
    setF((p) => ({ ...p, [k]: e.target.value }))

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    setBusy(true)
    setErr(null)
    try {
      await api("/api/admin/users", {
        json: {
          fullName: f.fullName,
          email: f.email || null,
          phone: f.phone || null,
          password: f.password,
          dxnId: f.dxnId || null,
          role: "admin",
        },
      })
      onCreated()
    } catch (e) {
      setErr(errMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <form className="space-y-3 border rounded-lg p-3" onSubmit={(e) => void submit(e)}>
      <div className="flex items-center justify-between">
        <p className="text-sm font-medium">إضافة مدير جديد</p>
        <button type="button" onClick={onCancel} className="text-muted-foreground hover:text-foreground" aria-label="إغلاق">
          <X size={16} />
        </button>
      </div>
      {err && <p className="text-sm text-semantic-error">{err}</p>}
      <div className="space-y-2">
        <Input placeholder="الاسم الكامل" required value={f.fullName} onChange={set("fullName")} />
        <Input placeholder="البريد الإلكتروني" type="email" value={f.email} onChange={set("email")} />
        <Input placeholder="الهاتف" value={f.phone} onChange={set("phone")} />
        <Input placeholder="رقم العضوية DXN (اختياري)" value={f.dxnId} onChange={set("dxnId")} />
        <Input placeholder="كلمة المرور" type="password" required minLength={8} value={f.password} onChange={set("password")} />
      </div>
      <div className="flex justify-end gap-2">
        <Button type="button" variant="outline" onClick={onCancel} disabled={busy}>
          إلغاء
        </Button>
        <Button type="submit" disabled={busy}>
          {busy ? "جارٍ الإضافة..." : "إضافة مدير"}
        </Button>
      </div>
    </form>
  )
}
