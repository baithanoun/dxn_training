import { cn } from "@/lib/utils"
import { useAuth } from "@/lib/auth"

export function BrandMark({
  size = "sm",
  tone = "light",
}: {
  size?: "sm" | "lg"
  tone?: "light" | "dark"
}) {
  const { user } = useAuth()
  const large = size === "lg"

  const nameColor = tone === "light" ? "text-brand-plum-500" : "text-white"
  const dxnColor = tone === "light" ? "text-brand-rose-600" : "text-brand-rose-300"

  // Before login there is no tenant yet: fall back to the default tenant's identity.
  const tenantName = user?.tenantName ?? "حكاية تميّز"
  const isDefaultTenant = user?.tenantIsDefault ?? true
  const showEmbeddedLogo = !user?.tenantLogoUrl && (user === null || isDefaultTenant)

  const logo = user?.tenantLogoUrl ? (
    <img
      src={user.tenantLogoUrl}
      alt={`شعار ${tenantName}`}
      className={large ? "h-32 w-32 shrink-0 rounded-full object-cover" : "h-10 w-10 shrink-0 rounded-full object-cover"}
    />
  ) : showEmbeddedLogo ? (
    <img
      src={`${import.meta.env.BASE_URL}brand/logo.png`}
      alt={`شعار ${tenantName}`}
      className={large ? "h-32 w-32 shrink-0" : "h-10 w-10 shrink-0"}
    />
  ) : (
    <span
      className={cn(
        "flex shrink-0 items-center justify-center rounded-full bg-brand-plum-500 font-bold text-white",
        large ? "h-32 w-32 text-5xl" : "h-10 w-10 text-lg",
      )}
      aria-hidden="true"
    >
      {tenantName.charAt(0)}
    </span>
  )

  const dxnWord = isDefaultTenant ? (
    <span dir="ltr" className={cn("font-semibold tracking-[0.3em] text-sm", large ? "" : "tracking-widest text-xs", dxnColor)}>
      DXN
    </span>
  ) : null

  if (large) {
    return (
      <div dir="rtl" className="flex flex-col items-center gap-3 text-center">
        {logo}
        <div className="flex flex-col items-center leading-tight">
          <span className={cn("font-bold text-3xl", nameColor)}>{tenantName}</span>
          {dxnWord}
        </div>
      </div>
    )
  }

  return (
    <div dir="rtl" className="flex items-center gap-3">
      {logo}
      <div className="flex min-w-0 flex-col leading-tight">
        <span className={cn("truncate font-bold text-lg", nameColor)}>{tenantName}</span>
        {dxnWord}
      </div>
    </div>
  )
}
