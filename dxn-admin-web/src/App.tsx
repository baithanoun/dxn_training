import { lazy, Suspense } from "react"
import { BrowserRouter, Routes, Route } from "react-router-dom"
import AdminLayout from "@/layouts/AdminLayout"
import Login from "@/pages/Login"
import { AuthProvider, RequireAuth } from "@/lib/auth"

const Overview = lazy(() => import("@/pages/Overview"))
const Content = lazy(() => import("@/pages/Content"))
const ScenarioBuilder = lazy(() => import("@/pages/ScenarioBuilder"))
const Users = lazy(() => import("@/pages/Users"))
const Teams = lazy(() => import("@/pages/Teams"))
const Analytics = lazy(() => import("@/pages/Analytics"))
const Tenants = lazy(() => import("@/pages/Tenants"))
const Audit = lazy(() => import("@/pages/Audit"))
const Settings = lazy(() => import("@/pages/Settings"))
const Guide = lazy(() => import("@/pages/Guide"))

function PageFallback() {
  return (
    <div dir="rtl" className="p-8 text-center text-muted-foreground">
      جارٍ التحميل...
    </div>
  )
}

function App() {
  return (
    <BrowserRouter basename="/admin">
      <AuthProvider>
        <Suspense fallback={<PageFallback />}>
          <Routes>
            <Route path="/login" element={<Login />} />
            <Route element={<RequireAuth />}>
              <Route path="/" element={<AdminLayout />}>
                <Route index element={<Overview />} />
                <Route path="content" element={<Content />} />
                <Route path="scenario" element={<ScenarioBuilder />} />
                <Route path="users" element={<Users />} />
                <Route path="teams" element={<Teams />} />
                <Route path="analytics" element={<Analytics />} />
                <Route path="tenants" element={<Tenants />} />
                <Route path="audit" element={<Audit />} />
                <Route path="settings" element={<Settings />} />
                <Route path="guide" element={<Guide />} />
              </Route>
            </Route>
          </Routes>
        </Suspense>
      </AuthProvider>
    </BrowserRouter>
  )
}

export default App
