import { useCallback, useEffect, useState } from "react"
import { Card, CardContent } from "@/components/ui/card"
import { Button } from "@/components/ui/button"
import { Badge } from "@/components/ui/badge"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table"
import { api, ApiError } from "@/lib/api"
import type { AdminUser, AuditEntry, Paginated } from "@/lib/types"

const THINGS: Record<string, string> = {
  users: "مستخدم", sections: "قسم", skills: "مهارة", levels: "مستوى", settings: "الإعدادات", media: "ملف", reorder: "ترتيب المحتوى",
}
const ACTIONS: Record<string, string> = {
  publish: "نشر", duplicate: "نسخ", cards: "حفظ بطاقات", rounds: "حفظ أسئلة", "reset-password": "إعادة تعيين كلمة مرور", import: "استيراد",
}
const VERBS: Record<string, string> = { POST: "إضافة", PUT: "تعديل", PATCH: "تعديل", DELETE: "حذف" }

/** "PUT api/admin/levels/{id}/rounds" → "حفظ أسئلة مستوى". Unknown routes fall back to the raw path. */
export function describeAction(entry: Pick<AuditEntry, "method" | "route" | "path">): string {
  const parts = (entry.route ?? entry.path).replace(/^api\/admin\//, "").split("/").filter((p) => !p.startsWith("{"))
  const thing = THINGS[parts[0]]
  if (!thing) return `${entry.method} ${entry.path}`
  if (parts[0] === "reorder") return "تغيير ترتيب المحتوى"
  return `${(parts[1] && ACTIONS[parts[1]]) || VERBS[entry.method] || entry.method} ${thing}`
}

export default function AuditPage() {
  const [page, setPage] = useState(1)
  const [actorId, setActorId] = useState("")
  const [data, setData] = useState<Paginated<AuditEntry> | null>(null)
  const [admins, setAdmins] = useState<AdminUser[]>([])
  const [error, setError] = useState<string | null>(null)

  const load = useCallback(async () => {
    setError(null)
    try {
      const params = new URLSearchParams({ page: String(page), perPage: "25" })
      if (actorId) params.set("actorId", actorId)
      setData(await api<Paginated<AuditEntry>>(`/api/admin/audit-logs?${params}`))
    } catch (e) {
      setError(e instanceof ApiError ? e.message : "تعذر الاتصال بالخادم")
    }
  }, [page, actorId])

  useEffect(() => {
    void load()
  }, [load])

  // The filter is optional: without the list the log itself still works.
  useEffect(() => {
    api<Paginated<AdminUser>>("/api/admin/users?role=admin&perPage=100")
      .then((res) => setAdmins(res.data))
      .catch(() => {})
  }, [])

  return (
    <div className="p-4 sm:p-8 space-y-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-brand-plum-500">سجل العمليات</h1>
          <p className="text-muted-foreground">من عدّل ماذا ومتى في لوحة الإدارة. يُحفظ لمدة سنة.</p>
        </div>
        <select
          aria-label="تصفية حسب المستخدم"
          className="h-10 rounded-md border border-input bg-background px-3 text-sm"
          value={actorId}
          onChange={(e) => {
            setActorId(e.target.value)
            setPage(1)
          }}
        >
          <option value="">كل المدراء</option>
          {admins.map((a) => (
            <option key={a.id} value={a.id}>{a.fullName}</option>
          ))}
        </select>
      </header>

      {error && (
        <div role="alert" className="flex items-center justify-between rounded-lg border border-semantic-error-border bg-semantic-error-bg px-4 py-2 text-sm text-semantic-error">
          <span>{error}</span>
          <Button variant="outline" size="sm" onClick={() => void load()}>إعادة المحاولة</Button>
        </div>
      )}

      <Card className="border-0 shadow-sm">
        <CardContent className="p-0 overflow-x-auto">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>الوقت</TableHead>
                <TableHead>المستخدم</TableHead>
                <TableHead>العملية</TableHead>
                <TableHead>النتيجة</TableHead>
                <TableHead>التفاصيل</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {data?.data.map((entry) => (
                <TableRow key={entry.id}>
                  <TableCell className="whitespace-nowrap">{entry.createdAt ? new Date(entry.createdAt).toLocaleString("ar-u-nu-latn") : "—"}</TableCell>
                  <TableCell>{entry.actorName ?? "—"}</TableCell>
                  <TableCell>
                    {describeAction(entry)}
                    {entry.targetId && <span className="text-xs text-muted-foreground"> (رقم {entry.targetId})</span>}
                  </TableCell>
                  <TableCell>
                    <Badge variant={entry.status < 400 ? "default" : "destructive"}>{entry.status < 400 ? "تمت" : "رُفضت"}</Badge>
                  </TableCell>
                  <TableCell>
                    {entry.payload && Object.keys(entry.payload).length > 0 ? (
                      <details>
                        <summary className="cursor-pointer text-brand-plum-500">عرض</summary>
                        <pre dir="auto" className="mt-2 max-h-60 max-w-md overflow-auto whitespace-pre-wrap rounded bg-gray-50 p-2 text-xs">{JSON.stringify(entry.payload, null, 2)}</pre>
                      </details>
                    ) : "—"}
                  </TableCell>
                </TableRow>
              ))}
              {(!data || data.data.length === 0) && (
                <TableRow>
                  <TableCell colSpan={5} className="py-10 text-center text-muted-foreground">{data ? "لا توجد عمليات" : error ? "تعذر تحميل السجل" : "جارٍ التحميل..."}</TableCell>
                </TableRow>
              )}
            </TableBody>
          </Table>
        </CardContent>
      </Card>

      {data && data.meta.lastPage > 1 && (
        <div className="flex items-center justify-center gap-3 text-sm">
          <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>السابق</Button>
          <span>صفحة {data.meta.page} من {data.meta.lastPage}</span>
          <Button variant="outline" size="sm" disabled={page >= data.meta.lastPage} onClick={() => setPage(page + 1)}>التالي</Button>
        </div>
      )}
    </div>
  )
}
