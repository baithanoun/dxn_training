import { useRef, useState } from "react"
import { FileUp, LayoutTemplate, X } from "lucide-react"
import { Button } from "@/components/ui/button"
import { api } from "@/lib/api"

interface Template {
  id: string
  title: string
  description: string
  levels: number
}

export interface ImportResult {
  sectionId: string
  title: string
  skippedMedia: { card: string; url: string }[]
}

/** Creates a whole section from an exported file or a ready-made template. */
export function AddFromFile({ busy, onAdd }: { busy: boolean; onAdd: (create: () => Promise<ImportResult>) => Promise<boolean> }) {
  const input = useRef<HTMLInputElement>(null)
  const [templates, setTemplates] = useState<Template[] | null>(null)
  const [loading, setLoading] = useState(false)

  const importFile = async (file: File) => {
    await onAdd(async () => {
      let json: object
      try {
        json = JSON.parse(await file.text())
      } catch {
        throw new Error("الملف ليس ملف حقيبة صالحاً.")
      }
      return api<ImportResult>("/api/admin/sections/import", { json })
    })
  }

  return (
    <>
      <input
        ref={input}
        type="file"
        accept="application/json,.json"
        className="hidden"
        aria-label="ملف الحقيبة"
        onChange={(e) => {
          const file = e.target.files?.[0]
          e.target.value = ""
          if (file) void importFile(file)
        }}
      />
      <Button variant="outline" className="gap-2" disabled={busy} onClick={() => input.current?.click()}>
        <FileUp size={16} /> استيراد
      </Button>
      <Button
        variant="outline"
        className="gap-2"
        disabled={busy || loading}
        aria-expanded={templates !== null}
        onClick={() => {
          setLoading(true)
          api<Template[]>("/api/admin/templates")
            .then(setTemplates)
            .catch(() => setTemplates([]))
            .finally(() => setLoading(false))
        }}
      >
        <LayoutTemplate size={16} /> من قالب
      </Button>
      {templates && (
        <div role="dialog" aria-label="القوالب الجاهزة" className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
          <div className="max-h-full w-full max-w-lg space-y-3 overflow-y-auto rounded-xl bg-white p-5 shadow-xl">
            <div className="flex items-center justify-between">
              <h2 className="text-lg font-bold text-brand-plum-500">القوالب الجاهزة</h2>
              <button type="button" aria-label="إغلاق" onClick={() => setTemplates(null)}>
                <X size={18} />
              </button>
            </div>
            <p className="text-sm text-muted-foreground">يُضاف القالب كقسم مسودة، فتعدّله ثم تنشره.</p>
            {templates.length === 0 && <p className="py-6 text-center text-sm text-muted-foreground">لا توجد قوالب متاحة الآن</p>}
            {templates.map((t) => (
              <div key={t.id} className="flex items-center justify-between gap-3 rounded-lg border p-3">
                <div>
                  <p className="font-medium">{t.title}</p>
                  <p className="text-xs text-muted-foreground">{t.levels} مستويات{t.description && ` · ${t.description}`}</p>
                </div>
                <Button
                  size="sm"
                  disabled={busy}
                  onClick={async () => {
                    if (await onAdd(() => api<ImportResult>(`/api/admin/templates/${t.id}/use`, { method: "POST" }))) setTemplates(null)
                  }}
                >
                  إضافة
                </Button>
              </div>
            ))}
          </div>
        </div>
      )}
    </>
  )
}
