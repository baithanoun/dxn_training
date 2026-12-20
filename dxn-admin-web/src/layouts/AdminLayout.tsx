import { useEffect, useState } from "react"
import { Link, Navigate, useLocation, Outlet } from "react-router-dom"
import {
  LayoutDashboard,
  BookOpen,
  Users,
  UsersRound,
  BarChart3,
  Settings,
  LogOut,
  Menu,
  X,
  HelpCircle,
  Building2,
  History,
} from "lucide-react"
import { cn } from "@/lib/utils"
import { Button } from "@/components/ui/button"
import { BrandMark } from "@/components/BrandMark"
import { Toaster } from "@/components/Toaster"
import { useAuth } from "@/lib/auth"

const navItems = [
  { path: "/", label: "نظرة عامة", icon: LayoutDashboard },
  { path: "/content", label: "المحتوى التدريبي", icon: BookOpen },
  { path: "/users", label: "المستخدمون", icon: Users },
  { path: "/teams", label: "الفرق", icon: UsersRound },
  { path: "/analytics", label: "التحليلات", icon: BarChart3 },
  { path: "/audit", label: "سجل العمليات", icon: History },
  { path: "/settings", label: "الإعدادات", icon: Settings },
  { path: "/guide", label: "الدليل العملي", icon: HelpCircle },
]

export default function AdminLayout() {
  const location = useLocation()
  const { user, logout } = useAuth()
  const [open, setOpen] = useState(false)

  useEffect(() => {
    if (!open) return
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") setOpen(false)
    }
    window.addEventListener("keydown", onKey)
    return () => window.removeEventListener("keydown", onKey)
  }, [open])

  const isSuperAdmin = user?.role === "SUPER_ADMIN"
  const visibleNavItems = isSuperAdmin
    ? [
        { path: "/tenants", label: "الجهات", icon: Building2 },
        { path: "/users", label: "المستخدمون", icon: Users },
      ]
    : navItems

  // Super admins manage tenants only; tenant admins never see that page.
  if (user && isSuperAdmin && location.pathname !== "/tenants" && location.pathname !== "/users") {
    return <Navigate to="/tenants" replace />
  }
  if (user && !isSuperAdmin && location.pathname === "/tenants") {
    return <Navigate to="/" replace />
  }

  return (
    <div dir="rtl" className="min-h-screen bg-brand-ivory flex">
      {/* Phone/tablet top bar */}
      <header className="lg:hidden fixed top-0 inset-x-0 z-30 h-14 bg-white border-b border-gray-200 flex items-center justify-between px-4">
        <BrandMark size="sm" tone="light" />
        <Button
          variant="ghost"
          size="icon"
          aria-label="فتح القائمة"
          aria-expanded={open}
          aria-controls="admin-sidebar"
          onClick={() => setOpen(true)}
        >
          <Menu size={22} />
        </Button>
      </header>

      {open && (
        <div className="lg:hidden fixed inset-0 z-40 bg-black/40" aria-hidden="true" onClick={() => setOpen(false)} />
      )}

      {/* Sidebar */}
      <aside
        id="admin-sidebar"
        className={cn(
          "w-64 bg-white border-l border-gray-200 fixed inset-y-0 right-0 z-50 flex flex-col shadow-sm transition-transform",
          open ? "translate-x-0" : "translate-x-full lg:translate-x-0",
        )}
      >
        <div className="p-6 border-b border-gray-100 flex items-start justify-between">
          <div className="space-y-2">
            <BrandMark size="sm" tone="light" />
            <p className="text-xs text-muted-foreground">لوحة الإدارة</p>
          </div>
          <Button variant="ghost" size="icon" className="lg:hidden" aria-label="إغلاق القائمة" onClick={() => setOpen(false)}>
            <X size={20} />
          </Button>
        </div>

        <div className="px-4 py-4 border-b border-gray-100">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-full bg-brand-rose-600/20 text-brand-rose-600 flex items-center justify-center font-bold">{user?.fullName?.charAt(0) ?? ""}</div>
            <div>
              <p className="text-sm font-semibold">{user?.fullName}</p>
              <p className="text-xs text-muted-foreground">
                {isSuperAdmin ? "مدير المنصة" : `مدير الجهة: ${user?.tenantName ?? "—"}`}
              </p>
            </div>
          </div>
        </div>

        <nav className="flex-1 overflow-y-auto p-3 space-y-1">
          {visibleNavItems.map((item) => {
            const isActive = location.pathname === item.path
            const Icon = item.icon
            return (
              <Link
                key={item.path}
                to={item.path}
                onClick={() => setOpen(false)}
                className={cn(
                  "flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-medium transition-colors",
                  isActive
                    ? "bg-brand-plum-500/10 text-brand-plum-500 border-l-4 border-brand-plum-500"
                    : "text-gray-600 hover:bg-gray-50 hover:text-gray-900"
                )}
              >
                <Icon size={18} />
                {item.label}
              </Link>
            )
          })}
        </nav>

        <div className="p-4 border-t border-gray-100">
          <Button variant="ghost" onClick={logout} className="w-full justify-start gap-3 text-semantic-error hover:text-semantic-error hover:bg-semantic-error/10">
            <LogOut size={18} />
            تسجيل الخروج
          </Button>
        </div>
      </aside>

      {/* Main content */}
      <main className="flex-1 min-w-0 lg:mr-64 min-h-screen pt-14 lg:pt-0">
        <Outlet />
        <Toaster />
      </main>
    </div>
  )
}
