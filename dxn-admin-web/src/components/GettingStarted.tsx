import { useEffect, useState } from "react"
import { Link } from "react-router-dom"
import { CheckCircle2, Circle } from "lucide-react"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Button } from "@/components/ui/button"
import { api } from "@/lib/api"
import { useAuth } from "@/lib/auth"
import { toast } from "@/components/Toaster"
import type { AdminUser, Paginated, Section } from "@/lib/types"

/**
 * "Start here" checklist for a tenant admin: shown on the overview until every step is done,
 * so a new organisation knows the order (content → publish → invite) without help.
 */
export function GettingStarted() {
  const { user } = useAuth()
  const [tree, setTree] = useState<Section[] | null>(null)
  const [trainees, setTrainees] = useState<number | null>(null)

  useEffect(() => {
    api<Section[]>("/api/admin/content/tree").then(setTree).catch(() => setTree(null))
    api<Paginated<AdminUser>>("/api/admin/users?role=trainee&perPage=1")
      .then((r) => setTrainees(r.meta.total))
      .catch(() => setTrainees(null))
  }, [])

  if (!tree || trainees === null) return null

  const levels = tree.flatMap((s) => (s.skills ?? []).flatMap((k) => (k.levels ?? []).map((l) => ({ l, k, s }))))
  const hasContent = levels.some(({ l }) => ((l.type === "lesson" ? l.cardsCount : l.roundsCount) ?? 0) > 0)
  const hasPublished = levels.some(({ l, k, s }) => l.status === "published" && k.status === "published" && s.status === "published")
  const steps = [
    { done: tree.length > 0, title: "أضف أول قسم (حقيبة)", hint: "القسم يجمع مهارات ومستويات تحت عنوان واحد.", to: "/content" },
    { done: hasContent, title: "أضف مستوى ومحتواه", hint: "درس ببطاقات، أو اختبار بأسئلة.", to: "/content" },
    { done: hasPublished, title: "انشر المستوى", hint: "اضغط «نشر» أعلى القسم لنشره مع كل ما فيه محتوى، أو أعلى مستوى واحد لنشره وحده.", to: "/content" },
    { done: trainees > 0, title: "ادعُ متدربيك", hint: "شارك رابط الدعوة؛ يكتبون كود الجهة عند التسجيل.", to: null },
  ]
  if (steps.every((s) => s.done)) return null

  const inviteLink = user?.tenantCode ? `${window.location.origin}/t/${user.tenantCode}` : null
  const copyInvite = async () => {
    if (!inviteLink) return
    try {
      await navigator.clipboard.writeText(inviteLink)
      toast("✔ تم نسخ رابط الدعوة")
    } catch {
      toast(inviteLink)
    }
  }

  return (
    <Card className="border-brand-plum-500/30 shadow-sm">
      <CardHeader className="pb-2">
        <CardTitle className="text-lg">ابدأ هنا</CardTitle>
        <CardDescription>
          {steps.filter((s) => s.done).length} من {steps.length} خطوات مكتملة
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        {steps.map((s, i) => (
          <div key={i} className="flex items-start gap-3">
            {s.done ? (
              <CheckCircle2 size={20} className="mt-0.5 shrink-0 text-game-leaf-text" aria-label="مكتملة" />
            ) : (
              <Circle size={20} className="mt-0.5 shrink-0 text-muted-foreground" aria-label="غير مكتملة" />
            )}
            <div className="flex-1">
              <p className={s.done ? "text-sm text-muted-foreground line-through" : "text-sm font-medium"}>{s.title}</p>
              {!s.done && <p className="text-xs text-muted-foreground">{s.hint}</p>}
            </div>
            {!s.done &&
              (s.to ? (
                <Link to={s.to} className="text-sm text-brand-plum-500 shrink-0">
                  ابدأ ←
                </Link>
              ) : (
                inviteLink && (
                  <Button size="sm" variant="outline" className="shrink-0" onClick={() => void copyInvite()}>
                    نسخ رابط الدعوة
                  </Button>
                )
              ))}
          </div>
        ))}
      </CardContent>
    </Card>
  )
}
