import { useEffect, useState } from "react"
import { cn } from "@/lib/utils"

/**
 * One always-visible feedback spot for save/delete results. Page banners sit at the top of a
 * panel and are out of view when the user is at the buttons, so results also go here.
 */
type Toast = { id: number; text: string; kind: "success" | "error" }

let listeners: ((t: Toast) => void)[] = []
let seq = 0

export function toast(text: string, kind: Toast["kind"] = "success") {
  const t = { id: ++seq, text, kind }
  listeners.forEach((l) => l(t))
}

export function Toaster() {
  const [items, setItems] = useState<Toast[]>([])

  useEffect(() => {
    const add = (t: Toast) => {
      setItems((xs) => [...xs.slice(-2), t])
      setTimeout(() => setItems((xs) => xs.filter((x) => x.id !== t.id)), t.kind === "error" ? 6000 : 3000)
    }
    listeners.push(add)
    return () => {
      listeners = listeners.filter((l) => l !== add)
    }
  }, [])

  return (
    <div aria-live="polite" className="fixed bottom-4 inset-x-0 z-50 flex flex-col items-center gap-2 px-4 pointer-events-none">
      {items.map((t) => (
        <div
          key={t.id}
          role={t.kind === "error" ? "alert" : "status"}
          className={cn(
            "pointer-events-auto max-w-md w-full rounded-lg px-4 py-3 text-sm shadow-lg",
            t.kind === "success" ? "bg-brand-plum-500 text-white" : "bg-semantic-error text-white",
          )}
        >
          {t.text}
        </div>
      ))}
    </div>
  )
}
