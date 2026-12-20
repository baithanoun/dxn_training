import { ChevronDown, ChevronUp, Plus, Trash2 } from "lucide-react"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { cn } from "@/lib/utils"
import type { LevelType, Round } from "@/lib/types"

/**
 * Plain-language editor for the "rounds" of non-lesson levels, one simple form per type.
 * It produces the same rounds payload as the scenario builder (PUT /levels/{id}/rounds),
 * so the server and the app are unchanged.
 */

export type OptionKind = "correct" | "neutral" | "wrong"

export interface QOption {
  key: number
  /** Server id, kept so an existing option is updated instead of recreated. */
  id?: string
  text: string
  kind: OptionKind
  feedback: string
  /** Values loaded from the server, kept so an untouched option is saved as it was. */
  origKind?: OptionKind
  origTrust?: number
  xpBonus: number
}

export interface Question {
  key: number
  /** Server id, kept so an existing question is updated instead of recreated. */
  id?: string
  prompt: string
  options: QOption[]
}

let keySeq = 0
const nextKey = () => ++keySeq

const kindOf = (o: { isCorrect: boolean; isNeutral: boolean }): OptionKind =>
  o.isCorrect ? "correct" : o.isNeutral ? "neutral" : "wrong"

export function questionsFromRounds(rounds: Round[]): Question[] {
  return [...rounds]
    .sort((a, b) => a.orderIndex - b.orderIndex)
    .map((r) => ({
      key: nextKey(),
      id: r.id,
      prompt: r.prompt,
      options: [...r.options]
        .sort((a, b) => a.orderIndex - b.orderIndex)
        .map((o) => ({
          key: nextKey(),
          id: o.id,
          text: o.text,
          kind: kindOf(o),
          feedback: o.feedback ?? "",
          origKind: kindOf(o),
          origTrust: o.trustImpact,
          xpBonus: o.xpBonus ?? 0,
        })),
    }))
}

const DEFAULT_TRUST: Record<OptionKind, number> = { correct: 20, neutral: 0, wrong: -20 }

export function roundsPayload(questions: Question[], initialTrust: number) {
  return questions.map((q) => ({
    ...(q.id ? { id: q.id } : {}),
    title: null,
    prompt: q.prompt.trim(),
    initialTrust,
    options: q.options.map((o) => ({
      ...(o.id ? { id: o.id } : {}),
      text: o.text.trim(),
      isCorrect: o.kind === "correct",
      isNeutral: o.kind === "neutral",
      // Keep a custom trust value from the scenario builder unless the user changed the option's kind.
      trustImpact: o.origTrust !== undefined && o.origKind === o.kind ? o.origTrust : DEFAULT_TRUST[o.kind],
      feedback: o.feedback.trim() || null,
      xpBonus: o.xpBonus,
    })),
  }))
}

/** Problems that would block saving or publishing, in the user's words. Empty = ready. */
export function questionProblems(type: LevelType, questions: Question[]): string[] {
  const problems: string[] = []
  if (questions.length === 0) problems.push("أضف سؤالاً واحداً على الأقل")
  questions.forEach((q, i) => {
    const n = i + 1
    if (!q.prompt.trim()) problems.push(`السؤال ${n}: اكتب نص السؤال`)
    const filled = q.options.filter((o) => o.text.trim())
    if (filled.length < 2) problems.push(`السؤال ${n}: يحتاج خيارين على الأقل`)
    if (filled.length !== q.options.length) problems.push(`السؤال ${n}: يوجد خيار فارغ`)
    if (type !== "order_sequence" && !q.options.some((o) => o.kind === "correct"))
      problems.push(`السؤال ${n}: حدّد ${type === "chat_battle" ? "رداً جيداً واحداً" : "الإجابة الصحيحة"} على الأقل`)
  })
  return problems
}

const COPY: Record<Exclude<LevelType, "lesson">, { title: string; hint: string; prompt: string; promptPh: string; option: string; add: string; newQ: string }> = {
  quiz: {
    title: "الأسئلة",
    hint: "اكتب السؤال وإجاباته، ثم اضغط على الدائرة بجانب الإجابة الصحيحة.",
    prompt: "السؤال",
    promptPh: "مثال: ما فائدة فطر الريشي؟",
    option: "إجابة",
    add: "إضافة إجابة",
    newQ: "إضافة سؤال",
  },
  match_pairs: {
    title: "المطابقة",
    hint: "اكتب العنصر، ثم ما يطابقه (حدّده بالدائرة) وخيارات أخرى خاطئة.",
    prompt: "العنصر",
    promptPh: "مثال: الريشي",
    option: "خيار",
    add: "إضافة خيار",
    newQ: "إضافة عنصر",
  },
  order_sequence: {
    title: "خطوات الترتيب",
    hint: "اكتب الخطوات بترتيبها الصحيح، والتطبيق يخلطها للمتدرب ليعيد ترتيبها.",
    prompt: "المطلوب ترتيبه",
    promptPh: "مثال: رتّب خطوات التسجيل",
    option: "خطوة",
    add: "إضافة خطوة",
    newQ: "إضافة تمرين ترتيب",
  },
  chat_battle: {
    title: "المحادثة",
    hint: "اكتب ما يقوله العميل، ثم ردوداً محتملة وقيّم كل رد: جيد، مقبول، أو سيئ.",
    prompt: "ماذا يقول العميل؟",
    promptPh: "مثال: المنتجات غالية جداً!",
    option: "رد",
    add: "إضافة رد",
    newQ: "إضافة موقف",
  },
}

const fieldCls =
  "flex w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"

export function emptyQuestion(type: LevelType): Question {
  const kinds: OptionKind[] = type === "order_sequence" ? ["wrong", "wrong", "wrong"] : type === "chat_battle" ? ["correct", "wrong"] : ["correct", "wrong"]
  return { key: nextKey(), prompt: "", options: kinds.map((kind) => ({ key: nextKey(), text: "", kind, feedback: "", xpBonus: 0 })) }
}

export function LevelQuestions({
  type,
  questions,
  onChange,
}: {
  type: Exclude<LevelType, "lesson">
  questions: Question[]
  onChange: (qs: Question[]) => void
}) {
  const c = COPY[type]
  const setQ = (i: number, patch: Partial<Question>) => onChange(questions.map((q, j) => (j === i ? { ...q, ...patch } : q)))
  const setO = (qi: number, oi: number, patch: Partial<QOption>) =>
    setQ(qi, { options: questions[qi].options.map((o, j) => (j === oi ? { ...o, ...patch } : o)) })
  const swap = <T,>(list: T[], i: number, d: number) => {
    const out = [...list]
    ;[out[i], out[i + d]] = [out[i + d], out[i]]
    return out
  }

  return (
    <div className="space-y-3">
      <div>
        <label className="text-sm font-medium">{c.title}</label>
        <p className="text-xs text-muted-foreground mt-1">{c.hint}</p>
      </div>

      {questions.map((q, qi) => (
        <div key={q.key} className="border rounded-lg p-3 space-y-3">
          <div className="flex items-center gap-2">
            <span className="text-xs font-semibold text-brand-plum-500">#{qi + 1}</span>
            <span className="text-sm font-medium flex-1">{c.prompt}</span>
            <button type="button" disabled={qi === 0} onClick={() => onChange(swap(questions, qi, -1))} className="p-1 disabled:opacity-20" aria-label="أعلى">
              <ChevronUp size={16} />
            </button>
            <button type="button" disabled={qi === questions.length - 1} onClick={() => onChange(swap(questions, qi, 1))} className="p-1 disabled:opacity-20" aria-label="أسفل">
              <ChevronDown size={16} />
            </button>
            <button type="button" onClick={() => onChange(questions.filter((_, j) => j !== qi))} className="p-1 text-semantic-error" aria-label="حذف">
              <Trash2 size={16} />
            </button>
          </div>
          <textarea className={fieldCls} rows={2} placeholder={c.promptPh} value={q.prompt} onChange={(e) => setQ(qi, { prompt: e.target.value })} />

          <div className="space-y-2">
            {q.options.map((o, oi) => (
              <div key={o.key} className="flex flex-wrap items-center gap-2">
                {type === "order_sequence" ? (
                  <span className="w-6 text-center text-sm font-semibold text-muted-foreground">{oi + 1}</span>
                ) : type === "chat_battle" ? null : (
                  <input
                    type="radio"
                    name={`correct-${q.key}`}
                    checked={o.kind === "correct"}
                    onChange={() => setQ(qi, { options: q.options.map((x, j) => ({ ...x, kind: j === oi ? "correct" : "wrong" })) })}
                    aria-label="الإجابة الصحيحة"
                    className="h-4 w-4 accent-[#7B2D5C]"
                  />
                )}
                <Input className="flex-1 min-w-[10rem]" placeholder={`${c.option} ${oi + 1}`} value={o.text} onChange={(e) => setO(qi, oi, { text: e.target.value })} />
                {type === "chat_battle" && (
                  <div className="flex rounded-md border overflow-hidden text-xs" role="radiogroup" aria-label="تقييم الرد">
                    {(
                      [
                        ["correct", "👍 جيد"],
                        ["neutral", "😐 مقبول"],
                        ["wrong", "👎 سيئ"],
                      ] as const
                    ).map(([k, label]) => (
                      <button
                        key={k}
                        type="button"
                        role="radio"
                        aria-checked={o.kind === k}
                        onClick={() => setO(qi, oi, { kind: k })}
                        className={cn("px-2 py-1.5", o.kind === k ? "bg-brand-plum-500 text-white" : "bg-background hover:bg-gray-50")}
                      >
                        {label}
                      </button>
                    ))}
                  </div>
                )}
                {type === "order_sequence" && (
                  <>
                    <button type="button" disabled={oi === 0} onClick={() => setQ(qi, { options: swap(q.options, oi, -1) })} className="p-1 disabled:opacity-20" aria-label="أعلى">
                      <ChevronUp size={16} />
                    </button>
                    <button type="button" disabled={oi === q.options.length - 1} onClick={() => setQ(qi, { options: swap(q.options, oi, 1) })} className="p-1 disabled:opacity-20" aria-label="أسفل">
                      <ChevronDown size={16} />
                    </button>
                  </>
                )}
                <button
                  type="button"
                  disabled={q.options.length <= 2}
                  onClick={() => setQ(qi, { options: q.options.filter((_, j) => j !== oi) })}
                  className="p-1 text-semantic-error disabled:opacity-20"
                  aria-label="حذف الخيار"
                >
                  <Trash2 size={14} />
                </button>
              </div>
            ))}
            {q.options.length < 8 && (
              <button
                type="button"
                onClick={() => setQ(qi, { options: [...q.options, { key: nextKey(), text: "", kind: type === "chat_battle" ? "neutral" : "wrong", feedback: "", xpBonus: 0 }] })}
                className="inline-flex items-center gap-1 text-xs text-brand-plum-500"
              >
                <Plus size={12} /> {c.add}
              </button>
            )}
          </div>
        </div>
      ))}

      <Button type="button" variant="outline" size="sm" className="gap-1" onClick={() => onChange([...questions, emptyQuestion(type)])}>
        <Plus size={14} /> {c.newQ}
      </Button>
    </div>
  )
}
