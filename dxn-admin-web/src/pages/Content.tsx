import { useCallback, useEffect, useRef, useState } from "react"
import { createPortal } from "react-dom"
import { Link } from "react-router-dom"
import {
  ChevronDown,
  ChevronLeft,
  ChevronUp,
  Plus,
  Layers,
  BookOpen,
  FileQuestion,
  MessageSquareText,
  Shuffle,
  ListOrdered,
  Lock,
  Award,
  Unlock,
  Trash2,
  Copy,
  Download,
  GripVertical,
  Edit3,
  Eye,
  ImagePlus,
  Video,
  Music,
  FileText,
  Play,
  X,
} from "lucide-react"
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from "@/components/ui/card"
import { Button, buttonVariants } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Badge } from "@/components/ui/badge"
import { toast } from "@/components/Toaster"
import { cn } from "@/lib/utils"
import { api, ApiError } from "@/lib/api"
import { LevelQuestions, questionProblems, questionsFromRounds, roundsPayload, type Question } from "@/components/LevelQuestions"
import { AddFromFile, type ImportResult } from "@/components/AddFromFile"
import { LevelPreview } from "@/components/LevelPreview"
import { moveItem, useDragOrder } from "@/lib/useDragOrder"
import { filterTree, isEmptyLevel, type ContentFilter } from "@/lib/contentFilter"
import type { CardMediaType, CardRow, ContentStatus, Level, LevelDetail, LevelType, Section, Skill } from "@/lib/types"

const typeIcons: Record<LevelType, React.ElementType> = {
  lesson: BookOpen,
  quiz: FileQuestion,
  chat_battle: MessageSquareText,
  match_pairs: Shuffle,
  order_sequence: ListOrdered,
}

const typeLabels: Record<LevelType, string> = {
  lesson: "درس",
  quiz: "اختبار",
  chat_battle: "محاكي محادثة",
  match_pairs: "مطابقة",
  order_sequence: "ترتيب",
}

const typeHints: Record<LevelType, string> = {
  lesson: "بطاقات للقراءة: نص وصور وفيديو وملفات.",
  quiz: "أسئلة لكل منها إجابة صحيحة.",
  chat_battle: "مواقف مع عميل يختار فيها المتدرب أفضل رد.",
  match_pairs: "عنصر يختار له المتدرب ما يطابقه.",
  order_sequence: "خطوات يعيد المتدرب ترتيبها.",
}

const statusColors: Record<ContentStatus, "default" | "warning"> = {
  published: "default",
  draft: "warning",
}
const statusLabel = (s: ContentStatus) => (s === "published" ? "منشور" : "مسودة")

const bagColors: Record<number, string> = {
  1: "bg-brand-plum-500/10 text-brand-plum-500",
  2: "bg-game-leaf-text/10 text-game-leaf-text",
  3: "bg-brand-rose-600/10 text-brand-rose-600",
  4: "bg-brand-plum-500/10 text-brand-plum-500",
  5: "bg-semantic-warning/10 text-semantic-warning",
}

const fieldCls =
  "flex w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"

function errMessage(e: unknown) {
  if (e instanceof ApiError) {
    const first = Object.values(e.errors ?? {})[0]?.[0]
    return first && first !== e.message ? `${e.message} ${first}` : e.message
  }
  // Local checks (e.g. "before publishing") throw plain Errors with a user-facing message.
  if (e instanceof Error && e.message) return e.message
  return "تعذر الاتصال بالخادم"
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="space-y-2">
      <label className="text-sm font-medium">{label}</label>
      {children}
    </div>
  )
}

const move = <T,>(arr: T[], i: number, d: number) => {
  const a = [...arr]
  ;[a[i], a[i + d]] = [a[i + d], a[i]]
  return a
}

function Arrows({ i, n, onMove, disabled = false }: { i: number; n: number; onMove: (d: number) => void; disabled?: boolean }) {
  return (
    <span className="flex shrink-0">
      <button disabled={disabled || i === 0} onClick={(e) => { e.stopPropagation(); onMove(-1) }} className="p-0.5 disabled:opacity-20 hover:text-brand-plum-500" aria-label="أعلى">
        <ChevronUp size={14} />
      </button>
      <button disabled={disabled || i === n - 1} onClick={(e) => { e.stopPropagation(); onMove(1) }} className="p-0.5 disabled:opacity-20 hover:text-brand-plum-500" aria-label="أسفل">
        <ChevronDown size={14} />
      </button>
    </span>
  )
}

const FILTERS: [ContentFilter, string][] = [
  ["all", "الكل"],
  ["draft", "مسودة"],
  ["published", "منشور"],
  ["empty", "فارغة"],
]

/** The one publish control of sections, skills and levels: same place, same look, and it stays after a click. */
function PublishButton({ status, disabled, onPublish, onUnpublish }: { status: ContentStatus; disabled: boolean; onPublish: () => void; onUnpublish: () => void }) {
  return status === "published" ? (
    <Button variant="outline" size="sm" disabled={disabled} onClick={onUnpublish}>إلغاء النشر</Button>
  ) : (
    <Button size="sm" disabled={disabled} onClick={onPublish}>نشر</Button>
  )
}

type PublishResult = { publishedLevels: number; skipped: { levelId: string; title: string; reason: string }[] }

type Creating = { kind: "section" } | { kind: "skill"; sectionId: string } | { kind: "level"; skillId: string } | null

export default function Content() {
  const [tree, setTree] = useState<Section[] | null>(null)
  const [loadErr, setLoadErr] = useState<string | null>(null)
  const [err, setErr] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const [selectedSection, setSelectedSection] = useState<string | null>(null)
  const [selectedSkill, setSelectedSkill] = useState<string | null>(null)
  const [selectedLevel, setSelectedLevel] = useState<string | null>(null)
  const [expanded, setExpanded] = useState<Record<string, boolean>>({})
  const [creating, setCreating] = useState<Creating>(null)
  const [editing, setEditing] = useState(false)
  const [filter, setFilter] = useState<ContentFilter>("all")
  const [query, setQuery] = useState("")
  const [publishResult, setPublishResult] = useState<PublishResult | null>(null)
  // Where an open level puts its publish and delete buttons, so they sit where a section's do.
  const [levelActions, setLevelActions] = useState<HTMLDivElement | null>(null)

  const load = useCallback(async () => {
    try {
      const t = await api<Section[]>("/api/admin/content/tree")
      setTree(t)
      setLoadErr(null)
    } catch (e) {
      setLoadErr(errMessage(e))
    }
  }, [])

  useEffect(() => {
    void load()
  }, [load])

  // Runs a mutation, shows API errors in the banner, then refetches the tree (store/update responses lack counts).
  const run = async (fn: () => Promise<unknown>, done = "✔ تم الحفظ") => {
    setErr(null)
    setBusy(true)
    try {
      await fn()
      await load()
      toast(done)
      return true
    } catch (e) {
      setErr(errMessage(e))
      toast(errMessage(e), "error")
      return false
    } finally {
      setBusy(false)
    }
  }

  const sections = tree ?? []
  // Only the tree is filtered: the open item is looked up in `sections`, so a search never closes the editor.
  const filtering = filter !== "all" || query.trim() !== ""
  const shown = filtering ? filterTree(sections, filter, query) : sections
  const activeSection = sections.find((s) => s.id === selectedSection)
  const activeSkill = activeSection?.skills?.find((s) => s.id === selectedSkill)
  const sectionTitle = (id: string | null) => sections.find((s) => s.id === id)?.title

  const reorder = (type: "sections" | "skills" | "levels", ids: string[], parentId?: string) =>
    run(() => api("/api/admin/reorder", { json: { type, parentId, ids } }))

  const remove = async (path: string, what: string, after: () => void) => {
    if (!window.confirm(`حذف ${what}؟ لا يمكن التراجع عن هذا الإجراء.`)) return
    if (await run(() => api(path, { method: "DELETE" }))) after()
  }

  // Switching away from a level with unsaved edits would drop them silently.
  const levelDirty = useRef(false)
  const select = (sec: string | null, skill: string | null, level: string | null) => {
    if (levelDirty.current && level !== selectedLevel && !window.confirm("لديك تعديلات غير محفوظة في هذا المستوى. هل تريد تركها؟")) return
    levelDirty.current = false
    setSelectedSection(sec)
    setSelectedSkill(skill)
    setSelectedLevel(level)
    setCreating(null)
    setEditing(false)
    setPublishResult(null)
    setSkippedMedia([])
  }

  // The open section, or the open skill inside it.
  const activeItem = activeSkill ?? activeSection
  const drag = useDragOrder(busy || filtering)
  const [skippedMedia, setSkippedMedia] = useState<ImportResult["skippedMedia"]>([])

  const addFromFile = async (create: () => Promise<ImportResult>) => {
    let result: ImportResult | null = null
    const ok = await run(async () => {
      result = await create()
    })
    if (ok && result) {
      const { sectionId, skippedMedia } = result as ImportResult
      select(sectionId, null, null)
      setExpanded((p) => ({ ...p, [sectionId]: true }))
      setSkippedMedia(skippedMedia)
    }
    return ok
  }

  const exportSection = (section: Section) =>
    run(async () => {
      const url = URL.createObjectURL(new Blob([JSON.stringify(await api(`/api/admin/sections/${section.id}/export`), null, 2)], { type: "application/json" }))
      const link = document.createElement("a")
      link.href = url
      link.download = `${section.title}.json`
      link.click()
      URL.revokeObjectURL(url)
    }, "✔ تم تصدير الحقيبة")

  const activePath = activeSkill ? `/api/admin/skills/${activeSkill.id}` : `/api/admin/sections/${activeSection?.id}`
  const publishActive = () =>
    void run(async () => setPublishResult(await api<PublishResult>(`${activePath}/publish`, { method: "POST" })))
  const unpublishActive = () => {
    setPublishResult(null)
    void run(() => api(activePath, { method: "PUT", json: { title: activeItem!.title, status: "draft" } }))
  }

  const toggle = (id: string) => setExpanded((p) => ({ ...p, [id]: !p[id] }))

  const startCreate = (c: Creating) => {
    setCreating(c)
    setEditing(false)
    setSelectedLevel(null)
  }

  const counts = {
    skills: sections.reduce((a, s) => a + (s.skills?.length ?? 0), 0),
    levels: sections.reduce((a, s) => a + (s.skills ?? []).reduce((c, k) => c + (k.levels?.length ?? 0), 0), 0),
  }

  return (
    <div className="p-4 sm:p-8 space-y-6 lg:h-screen flex flex-col">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-brand-plum-500">المحتوى التدريبي</h1>
          <p className="text-muted-foreground">إدارة الأقسام المبنية على الحقائب التدريبية والشهادات</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <AddFromFile busy={busy} onAdd={addFromFile} />
          <Button className="gap-2" onClick={() => startCreate({ kind: "section" })}>
            <Plus size={16} />
            إضافة قسم
          </Button>
        </div>
      </header>

      {err && (
        <div className="flex items-center justify-between rounded-lg border border-semantic-error-border bg-semantic-error-bg px-4 py-2 text-sm text-semantic-error">
          <span>{err}</span>
          <button onClick={() => setErr(null)} aria-label="إغلاق">
            <X size={16} />
          </button>
        </div>
      )}

      {tree === null ? (
        <div className="flex-1 flex flex-col items-center justify-center gap-3 text-muted-foreground">
          {loadErr ? (
            <>
              <p className="text-semantic-error">{loadErr}</p>
              <Button variant="outline" onClick={() => void load()}>
                إعادة المحاولة
              </Button>
            </>
          ) : (
            <p>جارٍ التحميل...</p>
          )}
        </div>
      ) : (
        <div className="flex-1 grid grid-cols-1 lg:grid-cols-12 gap-6 min-h-0">
          {/* Tree */}
          <Card id="content-tree" className="lg:col-span-5 xl:col-span-4 border-0 shadow-sm flex flex-col scroll-mt-4">
            <CardHeader className="pb-3">
              <div className="flex items-center justify-between">
                <CardTitle className="text-lg">شجرة المحتوى</CardTitle>
                <Button variant="ghost" size="icon" className="h-8 w-8" onClick={() => startCreate({ kind: "section" })}>
                  <Plus size={16} />
                </Button>
              </div>
              <CardDescription>
                {sections.length} حقائب · {counts.skills} مهارات · {counts.levels} مستويات
              </CardDescription>
              <Input type="search" aria-label="بحث في المحتوى" placeholder="ابحث عن قسم أو مهارة أو مستوى" value={query} onChange={(e) => setQuery(e.target.value)} />
              <div className="flex flex-wrap gap-1" role="group" aria-label="تصفية المستويات">
                {FILTERS.map(([key, label]) => (
                  <button
                    key={key}
                    type="button"
                    aria-pressed={filter === key}
                    onClick={() => setFilter(key)}
                    className={cn("rounded-full border px-3 py-1 text-xs", filter === key ? "border-brand-plum-500 bg-brand-plum-500 text-white" : "text-gray-600 hover:bg-gray-50")}
                  >
                    {label}
                  </button>
                ))}
              </div>
            </CardHeader>
            <CardContent className="flex-1 overflow-y-auto">
              <div className="space-y-1">
                {filtering && shown.length === 0 && <p className="py-6 text-center text-sm text-muted-foreground">لا نتائج مطابقة</p>}
                {shown.map((section, si) => {
                  const isOpen = filtering || expanded[section.id]
                  const isLocked = !!section.requiredSectionId
                  const skills = section.skills ?? []
                  return (
                    <div key={section.id}>
                      <div
                        {...drag.handle("sections", si)}
                        {...drag.target("sections", si, (from, to) => void reorder("sections", moveItem(sections, from, to).map((s) => s.id)))}
                        className={cn(
                          "w-full flex items-center gap-2 px-3 py-2 rounded-lg text-sm font-semibold transition-colors cursor-pointer",
                          drag.isOver("sections", si) && "ring-2 ring-brand-plum-500",
                          selectedSection === section.id && !selectedSkill && !selectedLevel && !creating
                            ? "bg-brand-plum-500/10 text-brand-plum-500"
                            : "text-gray-700 hover:bg-gray-50"
                        )}
                        onClick={() => {
                          select(section.id, null, null)
                          toggle(section.id)
                        }}
                      >
                        {isOpen ? <ChevronDown size={16} /> : <ChevronLeft size={16} />}
                        <Layers size={16} />
                        <span className="line-clamp-2 break-words" title={section.title}>{section.title}</span>
                        <Badge variant={statusColors[section.status]} className="mr-auto shrink-0">
                          {statusLabel(section.status)}
                        </Badge>
                        <button
                          type="button"
                          title="تعديل الحقيبة"
                          aria-label={`تعديل الحقيبة: ${section.title}`}
                          className="shrink-0 p-0.5 text-muted-foreground hover:text-brand-plum-500"
                          onClick={(e) => {
                            e.stopPropagation()
                            select(section.id, null, null)
                            setExpanded((p) => ({ ...p, [section.id]: true }))
                            setEditing(true)
                          }}
                        >
                          <Edit3 size={14} />
                        </button>
                        <Arrows disabled={filtering} i={si} n={shown.length} onMove={(d) => reorder("sections", move(sections, si, d).map((s) => s.id))} />
                      </div>

                      <div className="mr-6 pr-2 flex items-center gap-1 text-xs text-muted-foreground mt-0.5">
                        {section.bagId && (
                          <span className={cn("px-2 py-0.5 rounded-full font-medium", bagColors[Number(section.bagId)] || "bg-gray-100 text-gray-600")}>
                            الحقيبة {section.bagId}
                          </span>
                        )}
                        {isLocked ? (
                          <span className="flex items-center gap-1 text-semantic-error">
                            <Lock size={12} />
                            يتطلب: {sectionTitle(section.requiredSectionId)}
                          </span>
                        ) : (
                          <span className="flex items-center gap-1 text-game-leaf-text">
                            <Unlock size={12} />
                            متاح من البداية
                          </span>
                        )}
                      </div>

                      {isOpen && (
                        <div className="mr-6 mt-1 space-y-1 border-r-2 border-gray-100 pr-2">
                          {skills.map((skill, ki) => {
                            const skillOpen = filtering || expanded[skill.id]
                            const levels = skill.levels ?? []
                            return (
                              <div key={skill.id}>
                                <div
                                  onClick={() => {
                                    select(section.id, skill.id, null)
                                    toggle(skill.id)
                                  }}
                                  {...drag.handle(`skills:${section.id}`, ki)}
                                  {...drag.target(`skills:${section.id}`, ki, (from, to) => void reorder("skills", moveItem(skills, from, to).map((s) => s.id), section.id))}
                                  className={cn(
                                    "w-full flex items-center gap-2 px-3 py-2 rounded-lg text-sm transition-colors cursor-pointer",
                                    drag.isOver(`skills:${section.id}`, ki) && "ring-2 ring-brand-plum-500",
                                    selectedSkill === skill.id && !selectedLevel && !creating
                                      ? "bg-brand-rose-600/10 text-brand-rose-600"
                                      : "text-gray-600 hover:bg-gray-50"
                                  )}
                                >
                                  {skillOpen ? <ChevronDown size={14} /> : <ChevronLeft size={14} />}
                                  {skill.title}
                                  <Badge variant={statusColors[skill.status]} className="mr-auto">
                                    {statusLabel(skill.status)}
                                  </Badge>
                                  <Arrows disabled={filtering} i={ki} n={skills.length} onMove={(d) => reorder("skills", move(skills, ki, d).map((s) => s.id), section.id)} />
                                </div>

                                {skillOpen && (
                                  <div className="mr-5 mt-1 space-y-1">
                                    {levels.map((level, li) => {
                                      const Icon = typeIcons[level.type]
                                      return (
                                        <div
                                          key={level.id}
                                          onClick={() => {
                                            select(section.id, skill.id, level.id)
                                          }}
                                          {...drag.handle(`levels:${skill.id}`, li)}
                                          {...drag.target(`levels:${skill.id}`, li, (from, to) => void reorder("levels", moveItem(levels, from, to).map((l) => l.id), skill.id))}
                                          className={cn(
                                            "w-full flex items-center gap-2 px-3 py-2 rounded-lg text-sm transition-colors cursor-pointer",
                                            drag.isOver(`levels:${skill.id}`, li) && "ring-2 ring-brand-plum-500",
                                            selectedLevel === level.id ? "bg-gray-100 text-brand-plum-500 font-medium" : "text-gray-500 hover:bg-gray-50"
                                          )}
                                        >
                                          <Icon size={14} />
                                          {level.title}
                                          {isEmptyLevel(level) && (
                                            <span className="text-xs text-semantic-warning" title="لا يوجد محتوى بعد">⚠ بلا محتوى</span>
                                          )}
                                          <span className="mr-auto text-xs text-muted-foreground">{level.xpReward} XP</span>
                                          <Badge variant={statusColors[level.status]} className="mr-auto shrink-0">
                                            {statusLabel(level.status)}
                                          </Badge>
                                          <Arrows disabled={filtering} i={li} n={levels.length} onMove={(d) => reorder("levels", move(levels, li, d).map((l) => l.id), skill.id)} />
                                        </div>
                                      )
                                    })}
                                    <button
                                      onClick={() => {
                                        select(section.id, skill.id, null)
                                        startCreate({ kind: "level", skillId: skill.id })
                                      }}
                                      className="w-full flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs text-brand-plum-500 hover:bg-gray-50"
                                    >
                                      <Plus size={12} /> إضافة مستوى
                                    </button>
                                  </div>
                                )}
                              </div>
                            )
                          })}
                          <button
                            onClick={() => {
                              select(section.id, null, null)
                              startCreate({ kind: "skill", sectionId: section.id })
                            }}
                            className="w-full flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs text-brand-plum-500 hover:bg-gray-50"
                          >
                            <Plus size={12} /> إضافة مهارة
                          </button>
                        </div>
                      )}
                    </div>
                  )
                })}
              </div>
            </CardContent>
          </Card>

          {/* Details */}
          <Card id="content-details" className="lg:col-span-7 xl:col-span-8 border-0 shadow-sm flex flex-col scroll-mt-4">
            {/* Phones: the tree is far above, so show where we are and a way back. */}
            {(activeSection || creating) && (
              <div className="lg:hidden flex items-center gap-2 px-4 pt-3 text-xs text-muted-foreground">
                <button
                  type="button"
                  className="shrink-0 rounded-md border px-2 py-1 text-brand-plum-500"
                  onClick={() => document.getElementById("content-tree")?.scrollIntoView({ behavior: "smooth" })}
                >
                  ↑ الشجرة
                </button>
                <span className="truncate">
                  {[activeSection?.title, activeSkill?.title, activeSkill?.levels?.find((l) => l.id === selectedLevel)?.title].filter(Boolean).join(" › ")}
                </span>
              </div>
            )}
            <CardHeader className="pb-3 border-b border-gray-100">
              <div className="flex items-start justify-between">
                <div>
                  <div className="flex items-center gap-2 mb-1">
                    <CardTitle className="text-xl">
                      {creating
                        ? { section: "قسم جديد", skill: "مهارة جديدة", level: "مستوى جديد" }[creating.kind]
                        : selectedLevel
                        ? "تفاصيل المستوى"
                        : activeSkill
                        ? activeSkill.title
                        : activeSection?.title}
                    </CardTitle>
                    {!creating && (activeSection || activeSkill) && (
                      <Badge variant={selectedLevel ? "default" : "secondary"}>
                        {selectedLevel ? "مستوى" : activeSkill ? "مهارة" : "قسم"}
                      </Badge>
                    )}
                  </div>
                  <CardDescription>
                    {creating
                      ? "أدخل البيانات ثم اضغط حفظ"
                      : selectedLevel
                      ? "تعديل البطاقات التعليمية والإعدادات"
                      : activeSkill
                      ? "عرض المستويات التابعة لهذه المهارة"
                      : activeSection
                      ? activeSection.description
                      : "اختر قسماً لعرض التفاصيل"}
                  </CardDescription>
                </div>
                {!creating && selectedLevel && <div ref={setLevelActions} className="flex flex-wrap justify-end gap-2" />}
                {!creating && !selectedLevel && activeItem && (
                  <div className="flex flex-wrap justify-end gap-2">
                    <PublishButton status={activeItem.status} disabled={busy} onPublish={publishActive} onUnpublish={unpublishActive} />
                    <Button variant="outline" size="sm" className="gap-2" onClick={() => setEditing((v) => !v)}>
                      <Edit3 size={16} />
                      تعديل
                    </Button>
                    {activeSkill ? (
                      <Button
                        variant="outline"
                        size="sm"
                        className="gap-2"
                        disabled={busy}
                        title="نسخة مسودة من المهارة بكل مستوياتها"
                        onClick={() => void run(async () => select(selectedSection, (await api<{ id: string }>(`/api/admin/skills/${activeSkill.id}/duplicate`, { method: "POST" })).id, null), "✔ تم نسخ المهارة")}
                      >
                        <Copy size={16} /> نسخ
                      </Button>
                    ) : (
                      <Button variant="outline" size="sm" className="gap-2" disabled={busy} title="ملف يمكن استيراده في جهة أخرى" onClick={() => void exportSection(activeSection!)}>
                        <Download size={16} /> تصدير
                      </Button>
                    )}
                    <Button
                      variant="outline"
                      size="sm"
                      disabled={busy}
                      className="gap-2 text-semantic-error"
                      onClick={() =>
                        activeSkill
                          ? void remove(`/api/admin/skills/${activeSkill.id}`, "المهارة", () => select(selectedSection, null, null))
                          : void remove(`/api/admin/sections/${activeSection!.id}`, "القسم", () => select(null, null, null))
                      }
                    >
                      <Trash2 size={16} />
                      حذف
                    </Button>
                  </div>
                )}
              </div>
            </CardHeader>

            <CardContent className="flex-1 p-6 overflow-y-auto">
              {skippedMedia.length > 0 && (
                <div role="alert" className="mb-4 space-y-1 rounded-lg bg-semantic-warning/10 px-4 py-3 text-sm text-semantic-warning">
                  <p>⚠ لم تُستورد هذه الوسائط لأنها ليست على هذا الخادم ولا من يوتيوب. ارفعها من جديد:</p>
                  <ul className="list-inside list-disc">
                    {skippedMedia.map((m, i) => (
                      <li key={i} className="break-all">{m.card}: <bdi dir="ltr">{m.url}</bdi></li>
                    ))}
                  </ul>
                </div>
              )}
              {publishResult && activeSection && (
                <div role="status" className="mb-4 space-y-2 rounded-lg bg-game-leaf-text/10 px-4 py-3 text-sm">
                  <p className="font-medium text-game-leaf-text">✔ تم النشر. <span>مستويات نُشرت الآن: {publishResult.publishedLevels}</span></p>
                  {publishResult.skipped.length > 0 && (
                    <div className="space-y-1">
                      <p>بقيت هذه المستويات مسودة. اضغط على المستوى لإكماله:</p>
                      {publishResult.skipped.map((l) => (
                        <button
                          key={l.levelId}
                          type="button"
                          className="block text-brand-plum-500 underline"
                          onClick={() => {
                            const skill = activeSection.skills?.find((k) => k.levels?.some((x) => x.id === l.levelId))
                            if (!skill) return
                            setExpanded((p) => ({ ...p, [activeSection.id]: true, [skill.id]: true }))
                            select(activeSection.id, skill.id, l.levelId)
                          }}
                        >
                          {l.title} — {l.reason}
                        </button>
                      ))}
                    </div>
                  )}
                </div>
              )}
              {creating?.kind === "section" || (editing && activeSection && !activeSkill) ? (
                <SectionForm
                  key={creating ? "new" : activeSection!.id}
                  initial={creating ? undefined : activeSection}
                  others={sections.filter((s) => s.id !== activeSection?.id)}
                  busy={busy}
                  onCancel={() => {
                    setCreating(null)
                    setEditing(false)
                  }}
                  onSave={async (data) => {
                    if (creating) {
                      const created = await (async () => {
                        let id: string | null = null
                        const ok = await run(async () => {
                          id = (await api<Section>("/api/admin/sections", { json: data })).id
                        })
                        return ok ? id : null
                      })()
                      if (created) select(created, null, null)
                    } else if (await run(() => api(`/api/admin/sections/${activeSection!.id}`, { method: "PUT", json: data }))) setEditing(false)
                  }}
                />
              ) : creating?.kind === "skill" || (editing && activeSkill && !selectedLevel) ? (
                <SkillForm
                  key={creating ? "new" : activeSkill!.id}
                  initial={creating ? undefined : activeSkill}
                  busy={busy}
                  onCancel={() => {
                    setCreating(null)
                    setEditing(false)
                  }}
                  onSave={async (data) => {
                    if (creating?.kind === "skill") {
                      if (await run(() => api("/api/admin/skills", { json: { ...data, sectionId: creating.sectionId } }))) {
                        setExpanded((p) => ({ ...p, [creating.sectionId]: true }))
                        setCreating(null)
                      }
                    } else if (await run(() => api(`/api/admin/skills/${activeSkill!.id}`, { method: "PUT", json: data }))) setEditing(false)
                  }}
                />
              ) : creating?.kind === "level" ? (
                <NewLevelForm
                  busy={busy}
                  onCancel={() => setCreating(null)}
                  onSave={async (data) => {
                    let id: string | null = null
                    const ok = await run(async () => {
                      id = (await api<{ id: string }>("/api/admin/levels", { json: { ...data, skillId: creating.skillId } })).id
                    })
                    if (ok && id) {
                      setExpanded((p) => ({ ...p, [creating.skillId]: true }))
                      select(selectedSection, selectedSkill, id)
                    }
                  }}
                />
              ) : sections.length === 0 ? (
                <div className="flex flex-col items-center justify-center h-full text-center py-20">
                  <Layers size={48} className="text-muted-foreground mb-4" />
                  <p className="text-lg font-medium text-brand-plum-500">لا توجد أقسام</p>
                  <p className="text-sm text-muted-foreground">أضف قسماً جديداً لبدء بناء المحتوى التدريبي.</p>
                </div>
              ) : selectedLevel ? (
                <LevelPanel
                  key={selectedLevel}
                  onDirtyChange={(d) => (levelDirty.current = d)}
                  onSaved={load}
                  onDuplicate={() =>
                    void run(async () => {
                      const copy = await api<{ id: string }>(`/api/admin/levels/${selectedLevel}/duplicate`, { method: "POST" })
                      levelDirty.current = false
                      select(selectedSection, selectedSkill, copy.id)
                    })
                  }
                  id={selectedLevel}
                  actionsSlot={levelActions}
                  run={run}
                  busy={busy}
                  onDeleted={() => select(selectedSection, selectedSkill, null)}
                  remove={remove}
                  onEditSection={
                    selectedSection
                      ? () => {
                          select(selectedSection, null, null)
                          setEditing(true)
                        }
                      : undefined
                  }
                />
              ) : activeSkill ? (
                <SkillView skill={activeSkill} busy={busy} onPublish={publishActive} onPick={(id) => select(selectedSection, selectedSkill, id)} onAddLevel={() => startCreate({ kind: "level", skillId: activeSkill.id })} />
              ) : activeSection ? (
                <SectionView section={activeSection} busy={busy} onPublish={publishActive} requiredTitle={sectionTitle(activeSection.requiredSectionId)} onEditSection={() => setEditing(true)} onAddSkill={() => startCreate({ kind: "skill", sectionId: activeSection.id })} onPick={(id) => {
                  select(activeSection.id, id, null)
                  setExpanded((p) => ({ ...p, [id]: true }))
                }} />
              ) : (
                <div className="flex flex-col items-center justify-center gap-3 py-16 text-center text-muted-foreground">
                  <Layers size={40} className="text-brand-plum-500/40" />
                  <p>اختر قسماً أو مهارة أو مستوى من الشجرة لعرض التفاصيل</p>
                  <Button variant="outline" className="gap-2" onClick={() => startCreate({ kind: "section" })}>
                    <Plus size={16} />
                    إضافة قسم
                  </Button>
                </div>
              )}
            </CardContent>
          </Card>
        </div>
      )}
    </div>
  )
}

function FormButtons({ busy, onCancel, label = "حفظ" }: { busy: boolean; onCancel: () => void; label?: string }) {
  return (
    <div className="flex justify-end gap-2">
      <Button type="button" variant="outline" onClick={onCancel} disabled={busy}>
        إلغاء
      </Button>
      <Button type="submit" disabled={busy}>
        {label}
      </Button>
    </div>
  )
}

function SectionForm({
  initial,
  others,
  busy,
  onSave,
  onCancel,
}: {
  initial?: Section
  others: Section[]
  busy: boolean
  onSave: (d: object) => void
  onCancel: () => void
}) {
  const [f, setF] = useState({
    title: initial?.title ?? "",
    description: initial?.description ?? "",
    bagId: initial?.bagId ?? "",
    certificateTitle: initial?.certificateTitle ?? "",
    requiredSectionId: initial?.requiredSectionId ?? "",
  })
  const set = (k: keyof typeof f) => (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>) =>
    setF((p) => ({ ...p, [k]: e.target.value }))
  return (
    <form
      className="space-y-4"
      onSubmit={(e) => {
        e.preventDefault()
        onSave({
          title: f.title,
          description: f.description || null,
          bagId: f.bagId ? Number(f.bagId) : null,
          certificateTitle: f.certificateTitle || null,
          requiredSectionId: f.requiredSectionId || null,
        })
      }}
    >
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <Field label="عنوان القسم">
          <Input required value={f.title} onChange={set("title")} />
        </Field>
        <Field label="رقم الحقيبة">
          <Input type="number" min={1} max={99} value={f.bagId} onChange={set("bagId")} />
        </Field>
        <Field label="عنوان الشهادة">
          <Input value={f.certificateTitle} onChange={set("certificateTitle")} />
        </Field>
        <Field label="القسم المطلوب سابقاً">
          <select className={cn(fieldCls, "h-10")} value={f.requiredSectionId} onChange={set("requiredSectionId")}>
            <option value="">لا يوجد</option>
            {others.map((s) => (
              <option key={s.id} value={s.id}>
                {s.title}
              </option>
            ))}
          </select>
        </Field>
      </div>
      <Field label="الوصف">
        <textarea className={fieldCls} rows={3} value={f.description} onChange={set("description")} />
      </Field>
      <FormButtons busy={busy} onCancel={onCancel} />
    </form>
  )
}

function SkillForm({
  initial,
  busy,
  onSave,
  onCancel,
}: {
  initial?: Skill
  busy: boolean
  onSave: (d: object) => void
  onCancel: () => void
}) {
  const [title, setTitle] = useState(initial?.title ?? "")
  const [icon, setIcon] = useState(initial?.icon ?? "")
  return (
    <form
      className="space-y-4"
      onSubmit={(e) => {
        e.preventDefault()
        onSave({ title, icon: icon || null })
      }}
    >
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <Field label="عنوان المهارة">
          <Input required value={title} onChange={(e) => setTitle(e.target.value)} />
        </Field>
        <Field label="الأيقونة">
          <Input value={icon} onChange={(e) => setIcon(e.target.value)} />
        </Field>
      </div>
      <FormButtons busy={busy} onCancel={onCancel} />
    </form>
  )
}

const TYPES = Object.keys(typeLabels) as LevelType[]

function NewLevelForm({ busy, onSave, onCancel }: { busy: boolean; onSave: (d: object) => void; onCancel: () => void }) {
  const [title, setTitle] = useState("")
  const [type, setType] = useState<LevelType>("lesson")
  return (
    <form
      className="space-y-4"
      onSubmit={(e) => {
        e.preventDefault()
        onSave({ title, type })
      }}
    >
      <Field label="ما نوع المستوى؟">
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2" role="radiogroup">
          {TYPES.map((t) => {
            const Icon = typeIcons[t]
            return (
              <button
                key={t}
                type="button"
                role="radio"
                aria-checked={type === t}
                aria-label={`${typeLabels[t]}: ${typeHints[t]}`}
                onClick={() => setType(t)}
                className={cn(
                  "flex items-start gap-3 rounded-lg border p-3 text-right transition-colors",
                  type === t ? "border-brand-plum-500 bg-brand-plum-500/5" : "hover:border-gray-400",
                )}
              >
                <Icon size={20} className="mt-0.5 shrink-0 text-brand-plum-500" />
                <span>
                  <span className="block text-sm font-medium">{typeLabels[t]}</span>
                  <span className="block text-xs text-muted-foreground">{typeHints[t]}</span>
                </span>
              </button>
            )
          })}
        </div>
      </Field>
      <Field label="عنوان المستوى">
        <Input required value={title} onChange={(e) => setTitle(e.target.value)} placeholder="مثال: فوائد فطر الريشي" />
      </Field>
      <p className="text-xs text-muted-foreground">بعد الحفظ تضيف المحتوى في الشاشة التالية، ثم تنشره.</p>
      <FormButtons busy={busy} onCancel={onCancel} label="التالي: إضافة المحتوى" />
    </form>
  )
}

/** A published parent can still hide draft levels from trainees; say so and offer to publish them. */
function DraftLevelsNotice({ status, levels, busy, onPublish }: { status: ContentStatus; levels: Level[]; busy: boolean; onPublish: () => void }) {
  const drafts = levels.filter((l) => l.status === "draft").length
  if (status !== "published" || drafts === 0) return null
  return (
    <div role="alert" className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-semantic-warning/10 px-4 py-3 text-sm text-semantic-warning">
      <span>⚠ مستويات ما زالت مسودة ولا يراها المتدربون: {drafts}</span>
      <Button size="sm" disabled={busy} onClick={onPublish}>نشر المسودات</Button>
    </div>
  )
}

function SectionView({ section, busy, onPublish, requiredTitle, onPick, onEditSection, onAddSkill }: { section: Section; busy: boolean; onPublish: () => void; requiredTitle?: string; onPick: (id: string) => void; onEditSection?: () => void; onAddSkill: () => void }) {
  return (
    <div className="space-y-6">
      <DraftLevelsNotice status={section.status} levels={(section.skills ?? []).flatMap((k) => k.levels ?? [])} busy={busy} onPublish={onPublish} />
      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
        <Card className="border-0 shadow-sm">
          <CardContent className="p-4 space-y-1">
            <p className="text-sm text-muted-foreground">الحقيبة التدريبية</p>
            {section.bagId ? (
              <div className="flex items-center gap-2">
                <span className={cn("w-8 h-8 rounded-lg flex items-center justify-center text-sm font-bold", bagColors[Number(section.bagId)])}>
                  {section.bagId}
                </span>
                <span className="text-lg font-bold">الحقيبة {section.bagId}</span>
              </div>
            ) : (
              <span className="text-sm text-muted-foreground">غير محددة</span>
            )}
            {onEditSection && (
              <button type="button" onClick={onEditSection} className="mt-2 inline-flex items-center gap-1 text-xs text-brand-plum-500 hover:underline">
                <Edit3 size={12} /> تعديل الحقيبة
              </button>
            )}
          </CardContent>
        </Card>
        <Card className="border-0 shadow-sm">
          <CardContent className="p-4 space-y-1">
            <p className="text-sm text-muted-foreground">الشهادة</p>
            <div className="flex items-center gap-2 text-brand-rose-600">
              <Award size={20} />
              <span className="text-base font-bold truncate">{section.certificateTitle ?? "—"}</span>
            </div>
          </CardContent>
        </Card>
        <Card className="border-0 shadow-sm">
          <CardContent className="p-4 space-y-1">
            <p className="text-sm text-muted-foreground">الشرط السابق</p>
            {section.requiredSectionId ? (
              <div className="flex items-center gap-2 text-semantic-error">
                <Lock size={20} />
                <span className="text-sm font-medium truncate">يتطلب إكمال: {requiredTitle}</span>
              </div>
            ) : (
              <div className="flex items-center gap-2 text-game-leaf-text">
                <Unlock size={20} />
                <span className="text-sm font-medium">متاح من البداية</span>
              </div>
            )}
          </CardContent>
        </Card>
      </div>
      <div>
        {/* Add buttons live here too: on phones the tree (with its own add buttons) is far above. */}
        <div className="flex items-center justify-between gap-2 mb-3">
          <h3 className="font-semibold">المهارات والمستويات</h3>
          <Button size="sm" className="gap-1" onClick={onAddSkill}>
            <Plus size={14} /> إضافة مهارة
          </Button>
        </div>
        <div className="space-y-3">
          {(section.skills ?? []).map((skill) => (
            <div key={skill.id} onClick={() => onPick(skill.id)} className="flex items-center gap-4 p-4 border rounded-lg hover:border-brand-plum-500 cursor-pointer transition-colors">
              <div className="w-10 h-10 rounded-lg bg-brand-plum-500/10 text-brand-plum-500 flex items-center justify-center">
                <Layers size={20} />
              </div>
              <div className="flex-1">
                <p className="font-medium">{skill.title}</p>
                <p className="text-sm text-muted-foreground">{skill.levels?.length ?? 0} مستويات{skill.levels?.some((l) => l.status === "draft") && ` · منها ${skill.levels.filter((l) => l.status === "draft").length} مسودة`}</p>
              </div>
              <Badge variant={statusColors[skill.status]}>{statusLabel(skill.status)}</Badge>
              <ChevronLeft size={16} className="text-muted-foreground" />
            </div>
          ))}
        </div>
      </div>
    </div>
  )
}

function SkillView({ skill, busy, onPublish, onPick, onAddLevel }: { skill: Skill; busy: boolean; onPublish: () => void; onPick: (id: string) => void; onAddLevel: () => void }) {
  return (
    <div className="space-y-4">
      <DraftLevelsNotice status={skill.status} levels={skill.levels ?? []} busy={busy} onPublish={onPublish} />
      <div className="flex items-center justify-between gap-2">
        <h3 className="font-semibold">مستويات المهارة</h3>
        <Button size="sm" className="gap-1" onClick={onAddLevel}>
          <Plus size={14} /> إضافة مستوى
        </Button>
      </div>
      {(skill.levels ?? []).length === 0 && (
        <p className="text-sm text-muted-foreground">لا توجد مستويات بعد. اضغط «إضافة مستوى» للبدء.</p>
      )}
      {(skill.levels ?? []).map((level) => {
        const Icon = typeIcons[level.type]
        return (
          <div key={level.id} onClick={() => onPick(level.id)} className="flex items-center gap-4 p-4 border rounded-lg hover:border-brand-plum-500 cursor-pointer transition-colors">
            <div className="w-10 h-10 rounded-lg bg-brand-plum-500/10 text-brand-plum-500 flex items-center justify-center">
              <Icon size={20} />
            </div>
            <div className="flex-1">
              <p className="font-medium">{level.title}</p>
              <p className="text-sm text-muted-foreground">{typeLabels[level.type]}</p>
            </div>
            <Badge variant="secondary">{level.xpReward} XP</Badge>
            <Badge variant={statusColors[level.status]}>{statusLabel(level.status)}</Badge>
            <ChevronLeft size={16} className="text-muted-foreground" />
          </div>
        )
      })}
    </div>
  )
}

/** Extension decides the media type (browsers report empty/zip types for some files). */
const EXT_MEDIA_TYPE: Record<string, CardMediaType> = {
  jpg: "image", jpeg: "image", png: "image", gif: "image", webp: "image", avif: "image",
  mp4: "video", mov: "video", webm: "video", m4v: "video", mkv: "video", "3gp": "video",
  mp3: "audio", wav: "audio", ogg: "audio", m4a: "audio", aac: "audio", flac: "audio", opus: "audio",
  pdf: "pdf",
  doc: "word", docx: "word",
}

function mediaTypeOf(file: File): CardMediaType | null {
  const ext = file.name.split(".").pop()?.toLowerCase() ?? ""
  if (EXT_MEDIA_TYPE[ext]) return EXT_MEDIA_TYPE[ext]
  if (file.type.startsWith("image/")) return "image"
  if (file.type.startsWith("video/")) return "video"
  if (file.type.startsWith("audio/")) return "audio"
  if (file.type === "application/pdf") return "pdf"
  if (file.type.includes("wordprocessingml") || file.type === "application/msword") return "word"
  return null
}

function mediaFileName(url: string): string {
  try {
    return decodeURIComponent(url.split("/").pop() ?? url)
  } catch {
    return url.split("/").pop() ?? url
  }
}

/** Extract a YouTube video id from watch/shorts/live/embed/youtu.be URLs. */
function extractYouTubeId(raw: string): string | null {
  let parsed: URL
  try {
    parsed = new URL(raw.trim())
  } catch {
    return null
  }
  const host = parsed.hostname.toLowerCase()
  const segments = parsed.pathname.split("/").filter(Boolean)
  let candidate: string | null = null
  if (host === "youtu.be") {
    candidate = segments[0] ?? null
  } else if (["youtube.com", "www.youtube.com", "m.youtube.com", "music.youtube.com", "www.youtube-nocookie.com", "youtube-nocookie.com"].includes(host)) {
    if (segments[0] === "watch") {
      candidate = parsed.searchParams.get("v")
    } else if (["embed", "shorts", "live", "v"].includes(segments[0] ?? "")) {
      candidate = segments[1] ?? null
    }
  }
  return candidate && /^[A-Za-z0-9_-]{6,20}$/.test(candidate) ? candidate : null
}

/** Small per-card row: paste a YouTube link and add it as a youtube media item. */
function YouTubeAddRow({ onAdd }: { onAdd: (url: string) => void }) {
  const [value, setValue] = useState("")
  const [invalid, setInvalid] = useState(false)
  const submit = () => {
    const id = extractYouTubeId(value)
    if (!id) {
      setInvalid(true)
      return
    }
    setInvalid(false)
    onAdd(`https://www.youtube-nocookie.com/embed/${id}`)
    setValue("")
  }
  return (
    <div className="space-y-1">
      <div className="flex items-center gap-2">
        <Play size={16} className="shrink-0 text-red-600" />
        <Input
          dir="ltr"
          placeholder="رابط يوتيوب — https://www.youtube.com/watch?v=…"
          value={value}
          onChange={(e) => setValue(e.target.value)}
          onKeyDown={(e) => {
            if (e.key === "Enter") {
              e.preventDefault()
              submit()
            }
          }}
          className="max-w-md text-left"
        />
        <Button type="button" variant="outline" size="sm" onClick={submit} disabled={!value.trim()}>
          إضافة فيديو يوتيوب
        </Button>
      </div>
      {invalid && <p className="text-xs text-semantic-error">رابط يوتيوب غير صالح — الصق رابط فيديو صحيح من يوتيوب.</p>}
    </div>
  )
}

let cardKey = 0

function LevelPanel({
  id,
  run: _run,
  busy,
  onDeleted,
  remove,
  onEditSection,
  onDirtyChange,
  onDuplicate,
  onSaved,
  actionsSlot,
}: {
  actionsSlot: HTMLElement | null
  onSaved?: () => Promise<void>
  onDirtyChange?: (dirty: boolean) => void
  onDuplicate?: () => void
  id: string
  run: (fn: () => Promise<unknown>) => Promise<boolean>
  busy: boolean
  onDeleted: () => void
  remove: (path: string, what: string, after: () => void) => Promise<void>
  onEditSection?: () => void
}) {
  const [detail, setDetail] = useState<LevelDetail | null>(null)
  const [loadErr, setLoadErr] = useState<string | null>(null)
  const [f, setF] = useState({ title: "", type: "lesson" as LevelType, passThreshold: 0, xpReward: 0, isFinalQuiz: false, status: "draft" as ContentStatus })
  const [cards, setCards] = useState<CardRow[]>([])
  const [uploadErr, setUploadErr] = useState<string | null>(null)
  const [questions, setQuestions] = useState<Question[]>([])
  const [showAdvanced, setShowAdvanced] = useState(false)
  const [showPreview, setShowPreview] = useState(false)
  const drag = useDragOrder()
  // Feedback next to the buttons: the old banners sat at the top of the panel, out of view.
  const [saving, setSaving] = useState(false)
  const [dirty, setDirty] = useState(false)
  const [notice, setNotice] = useState<string | null>(null)
  const justApplied = useRef(false)
  // P9: track which save sub-step succeeded so the user knows what was persisted.
  const [saveProgress, setSaveProgress] = useState<'idle' | 'settings' | 'cards' | 'done' | 'error'>('idle')
  const [saveError, setSaveError] = useState<string | null>(null)

  const apply = useCallback((d: LevelDetail) => {
    justApplied.current = true
    setDetail(d)
    setF({ title: d.title, type: d.type, passThreshold: d.passThreshold, xpReward: d.xpReward, isFinalQuiz: d.isFinalQuiz, status: d.status })
    setQuestions(questionsFromRounds(d.rounds ?? []))
    setCards(
      d.cards.map((c) => ({
        key: ++cardKey,
        title: c.title,
        body: c.body,
        tip: c.tip ?? "",
        // Prefer the multi-media list; fall back to the legacy single image.
        media:
          c.media && c.media.length > 0
            ? c.media.map((m) => ({ type: m.type, url: m.url }))
            : c.mediaUrl
            ? [{ type: "image" as CardMediaType, url: c.mediaUrl }]
            : [],
      })),
    )
  }, [])

  const fetchDetail = useCallback(async () => {
    try {
      apply(await api<LevelDetail>(`/api/admin/levels/${id}`))
      setLoadErr(null)
    } catch (e) {
      setLoadErr(errMessage(e))
    }
  }, [id, apply])

  useEffect(() => {
    void fetchDetail()
  }, [fetchDetail])

  // Any edit after the last load/save marks the form as changed.
  useEffect(() => {
    if (justApplied.current) {
      justApplied.current = false
      setDirty(false)
      return
    }
    setDirty(true)
    setNotice(null)
  }, [f, cards, questions])

  useEffect(() => {
    onDirtyChange?.(dirty)
    if (!dirty) return
    // Closing or reloading the tab with unsaved edits asks first.
    const warn = (e: BeforeUnloadEvent) => e.preventDefault()
    window.addEventListener("beforeunload", warn)
    return () => window.removeEventListener("beforeunload", warn)
  }, [dirty, onDirtyChange])

  useEffect(() => {
    if (!showPreview) return
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && setShowPreview(false)
    window.addEventListener("keydown", onKey)
    return () => window.removeEventListener("keydown", onKey)
  }, [showPreview])

  if (!detail)
    return loadErr ? (
      <div className="text-center py-20 space-y-3">
        <p className="text-semantic-error">{loadErr}</p>
        <Button variant="outline" onClick={() => void fetchDetail()}>
          إعادة المحاولة
        </Button>
      </div>
    ) : (
      <p className="text-center py-20 text-muted-foreground">جارٍ التحميل...</p>
    )

  const setCard = (i: number, patch: Partial<CardRow>) => setCards((cs) => cs.map((c, j) => (j === i ? { ...c, ...patch } : c)))

  const upload = async (i: number, files: FileList) => {
    setUploadErr(null)
    for (const file of Array.from(files)) {
      const type = mediaTypeOf(file)
      if (!type) {
        setUploadErr("نوع الملف غير مدعوم — ارفع صورة أو فيديو أو صوتاً أو PDF أو مستند Word")
        continue
      }
      const fd = new FormData()
      fd.append("file", file)
      fd.append("type", type)
      try {
        const { url } = await api<{ url: string }>("/api/admin/media", { body: fd })
        setCards((cs) => cs.map((c, j) => (j === i ? { ...c, media: [...c.media, { type, url }] } : c)))
      } catch (e) {
        setUploadErr(errMessage(e))
      }
    }
  }

  // Content-type editing only applies to the saved type: the server clears content when the type changes.
  const editsQuestions = f.type !== "lesson" && f.type === detail?.type
  const problems = f.type === "lesson" ? (cards.length === 0 ? ["أضف بطاقة تعليمية واحدة على الأقل"] : []) : editsQuestions ? questionProblems(f.type, questions) : []

  const save = async (status: ContentStatus) => {
    setSaveProgress('idle')
    const publishing = status === "published" && detail?.status !== "published"
    if (publishing && problems.length > 0) throw new Error("لا يمكن النشر بعد: " + problems[0])
    try {
      // 1) Settings. Publishing waits until the content is saved, since the server checks it.
      await api(`/api/admin/levels/${id}`, {
        method: "PUT",
        json: { ...f, status: publishing ? detail!.status : status, passThreshold: Number(f.passThreshold), xpReward: Number(f.xpReward) },
      })
      setSaveProgress('settings')
      // 2) Content.
      if (f.type === "lesson") {
        await api<LevelDetail>(`/api/admin/levels/${id}/cards`, {
          method: "PUT",
          json: {
            cards: cards.map((c) => ({
              title: c.title,
              body: c.body,
              tip: c.tip || null,
              // Legacy single-image field for older clients; media list is authoritative.
              mediaUrl: c.media.find((m) => m.type === "image")?.url ?? c.media[0]?.url ?? null,
              media: c.media.map((m, mi) => ({ type: m.type, url: m.url, order_index: mi })),
            })),
          },
        })
      } else if (editsQuestions && questions.length > 0) {
        if (problems.length > 0) throw new Error(problems[0])
        await api(`/api/admin/levels/${id}/rounds`, {
          method: "PUT",
          json: { rounds: roundsPayload(questions, detail?.rounds?.[0]?.initialTrust ?? 50) },
        })
      }
      setSaveProgress('cards')
      // 3) Publish.
      if (publishing) await api(`/api/admin/levels/${id}`, { method: "PUT", json: { status: "published" } })
      apply(await api<LevelDetail>(`/api/admin/levels/${id}`))
      setSaveProgress('done')
      await onSaved?.()
    } catch (e) {
      setSaveProgress('error')
      throw e
    }
  }

  const perform = async (action: () => Promise<void>, done: string) => {
    setSaveError(null)
    setNotice(null)
    setSaving(true)
    try {
      await action()
      setNotice(done)
      toast(done)
    } catch (e) {
      setSaveError(errMessage(e))
      toast("لم يتم الحفظ: " + errMessage(e), "error")
    } finally {
      setSaving(false)
    }
  }

  // Changes the status only, so unfinished edits neither block it nor get lost.
  const unpublish = async () => {
    await api(`/api/admin/levels/${id}`, { method: "PUT", json: { status: "draft" } })
    justApplied.current = !dirty
    setDetail({ ...detail, status: "draft" })
    setF((prev) => ({ ...prev, status: "draft" }))
    // Wait for the tree, so "done" never shows next to the old status.
    await onSaved?.()
  }


  return (
    <div className="space-y-6">
      {actionsSlot && createPortal(
        <>
          <PublishButton
            status={detail.status}
            disabled={busy || saving}
            onPublish={() => void perform(() => save("published"), "✔ تم نشر المستوى")}
            onUnpublish={() => void perform(unpublish, "✔ تم إلغاء نشر المستوى")}
          />
          <Button variant="outline" size="sm" className="gap-2 text-semantic-error" disabled={busy || saving} onClick={() => void remove(`/api/admin/levels/${id}`, "المستوى", onDeleted)}>
            <Trash2 size={16} /> حذف
          </Button>
        </>,
        actionsSlot,
      )}
      {/* P2: Step indicator for the create → content → publish flow */}
      <div className="flex items-center gap-2 text-xs text-muted-foreground">
        <span className="flex items-center gap-1">
          <span className={`w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold ${saveProgress !== 'idle' ? 'bg-brand-plum-500 text-white' : 'bg-gray-200 text-gray-500'}`}>1</span>
          <span>إنشاء</span>
        </span>
        <span className="text-gray-400">←</span>
        <span className="flex items-center gap-1">
          <span className={`w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold ${saveProgress === 'settings' || saveProgress === 'cards' || saveProgress === 'done' || saveProgress === 'error' ? 'bg-brand-plum-500 text-white' : 'bg-gray-200 text-gray-500'}`}>2</span>
          <span>محتوى</span>
        </span>
        <span className="text-gray-400">←</span>
        <span className="flex items-center gap-1">
          <span className={`w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold ${saveProgress === 'done' ? 'bg-brand-plum-500 text-white' : saveProgress === 'error' ? 'bg-red-500 text-white' : 'bg-gray-200 text-gray-500'}`}>3</span>
          <span>نشر</span>
        </span>
      </div>
      {onEditSection && (
        <div>
          <Button type="button" variant="outline" size="sm" className="gap-2" onClick={onEditSection}>
            <Edit3 size={14} /> تعديل الحقيبة (القسم)
          </Button>
        </div>
      )}
      {saveError && (
        <div className="flex items-center justify-between rounded-lg border border-semantic-error-border bg-semantic-error-bg px-4 py-2 text-sm text-semantic-error">
          <span>فشل الحفظ: {saveError}</span>
          <button onClick={() => setSaveError(null)} aria-label="إغلاق">
            <X size={16} />
          </button>
        </div>
      )}
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <Field label="عنوان المستوى">
          <Input value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} />
        </Field>
        <Field label="نوع المستوى">
          <select className={cn(fieldCls, "h-10")} value={f.type} onChange={(e) => setF({ ...f, type: e.target.value as LevelType })}>
            {TYPES.map((t) => (
              <option key={t} value={t}>
                {typeLabels[t]}
              </option>
            ))}
          </select>
        </Field>
      </div>
      {f.type !== detail.type && (
        <p className="text-sm text-semantic-warning">تغيير النوع يحذف المحتوى الحالي للمستوى بعد الحفظ.</p>
      )}

      <div className="rounded-lg border">
        <button type="button" onClick={() => setShowAdvanced((v) => !v)} className="w-full flex items-center justify-between px-3 py-2 text-sm text-muted-foreground">
          <span>إعدادات متقدمة (اختيارية)</span>
          {showAdvanced ? <ChevronUp size={16} /> : <ChevronDown size={16} />}
        </button>
        {showAdvanced && (
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 p-3 border-t">
            <Field label="حد الاجتياز (%)">
              <Input type="number" min={0} max={100} value={f.passThreshold} onChange={(e) => setF({ ...f, passThreshold: e.target.valueAsNumber })} />
            </Field>
            <Field label="مكافأة XP">
              <Input type="number" min={0} max={1000} value={f.xpReward} onChange={(e) => setF({ ...f, xpReward: e.target.valueAsNumber })} />
            </Field>
            {f.type === "quiz" && (
              <label className="flex items-center gap-2 text-sm font-medium">
                <input type="checkbox" checked={f.isFinalQuiz} onChange={(e) => setF({ ...f, isFinalQuiz: e.target.checked })} />
                اختبار نهائي (يمنح شهادة القسم)
              </label>
            )}
          </div>
        )}
      </div>

      {editsQuestions && f.type !== "lesson" && (
        <LevelQuestions type={f.type} questions={questions} onChange={setQuestions} />
      )}

      {f.type === 'lesson' && (
        <div className="space-y-2">
          <div className="flex items-center justify-between">
            <label className="text-sm font-medium">البطاقات التعليمية</label>
            <Button type="button" variant="outline" size="sm" className="gap-1" onClick={() => setCards((cs) => [...cs, { key: ++cardKey, title: "", body: "", tip: "", media: [] }])}>
              <Plus size={14} /> إضافة بطاقة
            </Button>
          </div>
          {uploadErr && <p className="text-sm text-semantic-error">{uploadErr}</p>}
          {cards.length === 0 && (
            <div className="p-4 border border-dashed border-gray-300 rounded-lg text-center text-muted-foreground">لا توجد بطاقات</div>
          )}
          {cards.map((c, i) => (
            <div
              key={c.key}
              {...drag.target("cards", i, (from, to) => setCards((cs) => moveItem(cs, from, to)))}
              className={cn("border rounded-lg p-3 space-y-2", drag.isOver("cards", i) && "ring-2 ring-brand-plum-500")}
            >
              <div className="flex items-center gap-2">
                {/* Only the grip drags: a draggable card would break selecting text in its fields. */}
                <span {...drag.handle("cards", i)} title="اسحب لتغيير الترتيب" className="cursor-grab text-muted-foreground">
                  <GripVertical size={16} />
                </span>
                <span className="text-xs text-muted-foreground">#{i + 1}</span>
                <Input placeholder="عنوان البطاقة" value={c.title} onChange={(e) => setCard(i, { title: e.target.value })} />
                <Arrows i={i} n={cards.length} onMove={(d) => setCards((cs) => move(cs, i, d))} />
                <button type="button" onClick={() => setCards((cs) => cs.filter((_, j) => j !== i))} className="text-semantic-error p-1" aria-label="حذف البطاقة">
                  <Trash2 size={16} />
                </button>
              </div>
              <textarea className={fieldCls} rows={3} placeholder="المحتوى" value={c.body} onChange={(e) => setCard(i, { body: e.target.value })} />
              <Input placeholder="نصيحة (اختياري)" value={c.tip} onChange={(e) => setCard(i, { tip: e.target.value })} />
              <div className="space-y-2">
                <label className="inline-flex items-center gap-1 text-sm text-brand-plum-500 cursor-pointer">
                  <ImagePlus size={16} /> رفع وسيلة تعليمية (صورة، فيديو، صوت، PDF، Word — يمكن اختيار أكثر من ملف)
                  <input
                    type="file"
                    multiple
                    accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.mp3,.wav,.ogg,.m4a,.aac,.flac,.opus"
                    className="hidden"
                    onChange={(e) => {
                      const files = e.target.files
                      e.target.value = ""
                      if (files && files.length > 0) void upload(i, files)
                    }}
                  />
                </label>
                <YouTubeAddRow
                  onAdd={(url) => {
                    setUploadErr(null)
                    setCard(i, { media: [...c.media, { type: "youtube" as CardMediaType, url }] })
                  }}
                />
                {c.media.length > 0 && (
                  <div className="flex flex-wrap items-start gap-2">
                    {c.media.map((m, mi) => (
                      <div key={`${m.url}-${mi}`} className="relative group">
                        {m.type === "video" ? (
                          <video src={m.url} controls preload="metadata" className="h-20 w-32 rounded object-cover bg-black" />
                        ) : m.type === "audio" ? (
                          <div className="flex h-20 w-56 items-center rounded bg-gray-50 px-2">
                            <audio src={m.url} controls preload="metadata" className="w-full" />
                          </div>
                        ) : m.type === "youtube" ? (
                          extractYouTubeId(m.url) ? (
                            <img
                              src={`https://img.youtube.com/vi/${extractYouTubeId(m.url)}/hqdefault.jpg`}
                              alt="يوتيوب"
                              className="h-20 w-32 rounded object-cover bg-black"
                            />
                          ) : (
                            <div className="flex h-20 w-32 flex-col items-center justify-center gap-1 rounded border bg-gray-50 text-center">
                              <Play size={20} className="text-red-600" />
                              <span className="text-[10px] text-gray-600">رابط يوتيوب</span>
                            </div>
                          )
                        ) : m.type === "pdf" || m.type === "word" ? (
                          <div className="flex h-20 w-32 flex-col items-center justify-center gap-1 rounded border bg-gray-50 p-2 text-center">
                            <FileText size={20} className={m.type === "pdf" ? "text-red-500" : "text-blue-600"} />
                            <span className="max-w-full truncate text-[10px] text-gray-600" title={mediaFileName(m.url)}>
                              {mediaFileName(m.url)}
                            </span>
                            <a href={m.url} target="_blank" rel="noreferrer" className="text-[11px] text-brand-plum-500 hover:underline">
                              فتح المعاينة
                            </a>
                          </div>
                        ) : (
                          <img src={m.url} alt="" className="h-20 w-32 rounded object-cover" />
                        )}
                        <span className="absolute bottom-1 right-1 flex items-center gap-1 rounded bg-black/60 px-1.5 py-0.5 text-[10px] text-white">
                          {m.type === "video" ? (
                            <Video size={10} />
                          ) : m.type === "audio" ? (
                            <Music size={10} />
                          ) : m.type === "youtube" ? (
                            <Play size={10} />
                          ) : m.type === "pdf" || m.type === "word" ? (
                            <FileText size={10} />
                          ) : (
                            <ImagePlus size={10} />
                          )}
                          {m.type === "video"
                            ? "فيديو"
                            : m.type === "audio"
                            ? "صوت"
                            : m.type === "youtube"
                            ? "يوتيوب"
                            : m.type === "pdf"
                            ? "PDF"
                            : m.type === "word"
                            ? "Word"
                            : "صورة"}
                        </span>
                        <button
                          type="button"
                          aria-label="إزالة الوسيلة"
                          onClick={() => setCard(i, { media: c.media.filter((_, j) => j !== mi) })}
                          className="absolute -top-2 -left-2 rounded-full bg-semantic-error text-white p-1"
                        >
                          <X size={12} />
                        </button>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </div>
          ))}
        </div>
      )}

      <div className={cn("rounded-lg px-3 py-2 text-sm", problems.length === 0 ? "bg-game-leaf-text/10 text-game-leaf-text" : "bg-semantic-warning/10 text-semantic-warning")}>
        {problems.length === 0
          ? detail.status === "published"
            ? "✔ المستوى منشور ويظهر للمتدربين."
            : "✔ المحتوى جاهز. اضغط «نشر» أعلى الصفحة ليظهر للمتدربين."
          : <>قبل النشر: {problems.slice(0, 3).join(" · ")}{problems.length > 3 ? " …" : ""}</>}
      </div>

      <div className="flex flex-wrap justify-between gap-2">
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" className="gap-2" aria-expanded={showPreview} onClick={() => setShowPreview((v) => !v)}>
            <Eye size={16} /> معاينة
          </Button>
          {onDuplicate && (
            <Button variant="outline" className="gap-2" disabled={busy || saving} title="إنشاء نسخة مسودة من هذا المستوى بمحتواه" onClick={onDuplicate}>
              <Copy size={16} /> نسخ المستوى
            </Button>
          )}
          {detail.type !== "lesson" && (
            <Link
              to={`/scenario?levelId=${encodeURIComponent(id)}`}
              className={buttonVariants({ variant: "ghost", size: "default", className: "gap-2 text-muted-foreground" })}
            >
              <MessageSquareText size={16} /> المحرر المتقدم
            </Link>
          )}
        </div>
        <div className="flex gap-2">
          <Button variant="outline" disabled={busy || saving || !dirty} title={dirty ? "التراجع عن التعديلات غير المحفوظة" : "لا توجد تعديلات"} onClick={() => {
            apply(detail)
            setSaveError(null)
            setNotice("تم التراجع عن التعديلات")
          }}>
            إلغاء
          </Button>
          <Button disabled={busy || saving} onClick={() => void perform(() => save(f.status), "✔ تم حفظ التغييرات")}>
            {saving ? "جارٍ الحفظ..." : "حفظ التغييرات"}
          </Button>
        </div>
      </div>
      <div aria-live="polite" className="min-h-5 text-sm text-left">
        {saveError ? (
          <span className="text-semantic-error">لم يتم الحفظ: {saveError}</span>
        ) : notice ? (
          <span className="text-game-leaf-text">{notice}</span>
        ) : dirty ? (
          <span className="text-muted-foreground">لديك تعديلات غير محفوظة</span>
        ) : null}
      </div>
      {/* Wide screens: beside the editor, so typing updates it live. Phones: full screen. In a portal to sit above the menu. */}
      {showPreview && createPortal(
        <div role="dialog" aria-label="معاينة المستوى" className="fixed inset-0 z-50 flex flex-col items-center gap-3 overflow-y-auto bg-white p-4 shadow-2xl lg:left-auto lg:w-[340px]">
          <Button variant="outline" size="sm" className="gap-1 self-end" onClick={() => setShowPreview(false)}>
            <X size={14} /> إغلاق المعاينة
          </Button>
          <LevelPreview type={f.type} title={f.title} cards={cards} questions={f.type === detail.type ? questions : []} />
        </div>,
        document.body,
      )}
    </div>
  )
}
