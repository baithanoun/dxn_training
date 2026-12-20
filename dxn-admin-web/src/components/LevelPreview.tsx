import { useState } from "react"
import { ChevronDown, ChevronUp } from "lucide-react"
import { PhoneFrame } from "@/components/PhoneFrame"
import type { Question } from "@/components/LevelQuestions"
import { cn } from "@/lib/utils"
import type { CardMediaRow, CardMediaType, CardRow, LevelType } from "@/lib/types"

const FILE_LABELS: Partial<Record<CardMediaType, string>> = { pdf: "ملف PDF", word: "مستند Word", youtube: "فيديو يوتيوب" }

function Media({ type, url }: CardMediaRow) {
  if (type === "image") return <img src={url} alt="" className="w-full rounded-lg" />
  if (type === "video") return <video src={url} controls preload="metadata" className="w-full rounded-lg bg-black" />
  if (type === "audio") return <audio src={url} controls preload="metadata" className="w-full" />
  return <div className="rounded-lg border bg-white p-3 text-center text-xs text-brand-muted">{FILE_LABELS[type]}</div>
}

function LessonCard({ card }: { card: CardRow }) {
  return (
    <div className="space-y-2 rounded-2xl bg-white p-3 shadow-sm">
      <h3 className="text-sm font-bold text-brand-plum-500">{card.title || "بلا عنوان"}</h3>
      {card.media.map((m, i) => (
        <Media key={`${m.url}-${i}`} {...m} />
      ))}
      <p className="whitespace-pre-wrap text-xs leading-relaxed text-brand-text">{card.body}</p>
      {card.tip && <p className="rounded-lg bg-brand-rose-100 p-2 text-[11px] text-brand-rose-700">💡 {card.tip}</p>}
    </div>
  )
}

const answerCls = "w-full rounded-xl border bg-white px-3 py-2 text-right text-xs"

function ChoiceQuestion({ question }: { question: Question }) {
  const [picked, setPicked] = useState<number | null>(null)
  const [checked, setChecked] = useState(false)
  const feedback = checked && question.options.find((o) => o.key === picked)?.feedback
  return (
    <>
      {question.options.map((o) => {
        const right = checked && o.kind === "correct"
        const wrong = checked && o.key === picked && o.kind === "wrong"
        return (
          <button
            key={o.key}
            type="button"
            disabled={checked}
            aria-pressed={picked === o.key}
            onClick={() => setPicked(o.key)}
            className={cn(answerCls, picked === o.key && "border-brand-plum-500 bg-brand-plum-50", right && "border-game-leaf-text text-game-leaf-text", wrong && "border-semantic-error text-semantic-error")}
          >
            {o.text || "خيار فارغ"}
            {right ? " ✔" : wrong ? " ✘" : ""}
          </button>
        )
      })}
      {feedback && <p className="rounded-lg bg-white p-2 text-[11px] text-brand-text">{feedback}</p>}
      <CheckButton disabled={picked === null || checked} onClick={() => setChecked(true)} />
    </>
  )
}

function OrderQuestion({ question }: { question: Question }) {
  // Options are stored in the right order, so the preview starts reversed.
  const [order, setOrder] = useState(() => question.options.map((o) => o.key).reverse())
  const [checked, setChecked] = useState(false)
  const right = order.every((key, i) => key === question.options[i]?.key)
  const swap = (i: number, d: number) =>
    setOrder((prev) => {
      const next = [...prev]
      ;[next[i], next[i + d]] = [next[i + d], next[i]]
      return next
    })
  return (
    <>
      {order.map((key, i) => (
        <div key={key} className={cn(answerCls, "flex items-center gap-1")}>
          <span className="flex-1">{question.options.find((o) => o.key === key)?.text || "خطوة فارغة"}</span>
          <button type="button" aria-label="أعلى" disabled={checked || i === 0} onClick={() => swap(i, -1)} className="p-1 disabled:opacity-20">
            <ChevronUp size={14} />
          </button>
          <button type="button" aria-label="أسفل" disabled={checked || i === order.length - 1} onClick={() => swap(i, 1)} className="p-1 disabled:opacity-20">
            <ChevronDown size={14} />
          </button>
        </div>
      ))}
      {checked && <p className={cn("text-xs font-bold", right ? "text-game-leaf-text" : "text-semantic-error")}>{right ? "ترتيب صحيح ✔" : "الترتيب غير صحيح ✘"}</p>}
      <CheckButton disabled={checked} onClick={() => setChecked(true)} />
    </>
  )
}

function CheckButton(props: { disabled: boolean; onClick: () => void }) {
  return (
    <button type="button" {...props} className="w-full rounded-xl bg-brand-plum-500 py-2 text-xs font-bold text-white disabled:opacity-40">
      تحقق
    </button>
  )
}

/** Shows the level as it is being edited, before saving. Nothing is sent to the server. */
export function LevelPreview({ type, title, cards, questions }: { type: LevelType; title: string; cards: CardRow[]; questions: Question[] }) {
  const [step, setStep] = useState(0)
  const count = type === "lesson" ? cards.length : questions.length
  // Deleting items while the preview is open must not leave it past the end.
  const i = Math.max(0, Math.min(step, count - 1))
  const question = questions[i]
  // Restart the question when its options are added, removed or reordered.
  const questionKey = question && `${question.key}:${question.options.map((o) => o.key).join()}`

  return (
    <div className="flex flex-col items-center gap-3">
      <PhoneFrame>
        <div className="flex items-center justify-between gap-2 bg-white px-4 py-2 text-xs font-bold text-brand-plum-500">
          <span className="truncate">{title}</span>
          {count > 0 && <span className="shrink-0">{i + 1} من {count}</span>}
        </div>
        <div className="flex-1 space-y-2 overflow-y-auto px-4 py-3">
          {count === 0 ? (
            <p className="py-10 text-center text-xs text-brand-muted">لا يوجد محتوى بعد</p>
          ) : type === "lesson" ? (
            <LessonCard card={cards[i]} />
          ) : (
            <>
              <p className="rounded-2xl bg-white p-3 text-sm font-bold text-brand-text shadow-sm">{question.prompt || "سؤال بلا نص"}</p>
              {type === "order_sequence" ? <OrderQuestion key={questionKey} question={question} /> : <ChoiceQuestion key={questionKey} question={question} />}
            </>
          )}
        </div>
        <div className="flex justify-between border-t border-brand-plum-50 bg-white px-4 py-2 text-xs font-bold text-brand-plum-500">
          <button type="button" disabled={i === 0} onClick={() => setStep(i - 1)} className="p-1 disabled:opacity-30">
            السابق
          </button>
          <button type="button" disabled={i >= count - 1} onClick={() => setStep(i + 1)} className="p-1 disabled:opacity-30">
            التالي
          </button>
        </div>
      </PhoneFrame>
      <p className="text-xs text-muted-foreground">معاينة تقريبية. الشكل النهائي في التطبيق.</p>
    </div>
  )
}
