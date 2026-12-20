import type { ReactNode } from "react"
import { BatteryFull, Signal, Wifi } from "lucide-react"

/** A phone outline with a status bar; children fill the screen. */
export function PhoneFrame({ children }: { children: ReactNode }) {
  return (
    <div dir="rtl" className="relative h-[540px] w-[270px] rounded-[2.75rem] border-[6px] border-black bg-black p-1.5 shadow-2xl">
      <div className="absolute inset-x-0 top-0 z-20 mx-auto h-6 w-28 rounded-b-2xl bg-black" />
      <div className="relative flex h-full w-full flex-col overflow-hidden rounded-[2.3rem] bg-brand-ivory text-right">
        <div aria-hidden="true" className="flex h-9 shrink-0 items-center justify-between bg-white px-6 pt-2 text-[10px] font-bold text-brand-text">
          <span>9:41</span>
          <div className="flex items-center gap-1">
            <Signal size={12} />
            <Wifi size={12} />
            <BatteryFull size={14} />
          </div>
        </div>
        {children}
      </div>
    </div>
  )
}
