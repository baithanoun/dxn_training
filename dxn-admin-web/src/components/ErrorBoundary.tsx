import { Component, type ErrorInfo, type ReactNode } from "react"
import { Button } from "@/components/ui/button"

interface Props {
  children: ReactNode
}

interface State {
  hasError: boolean
}

export class ErrorBoundary extends Component<Props, State> {
  state: State = { hasError: false }

  static getDerivedStateFromError(): State {
    return { hasError: true }
  }

  componentDidCatch(error: Error, info: ErrorInfo) {
    console.error("Admin UI error", error, info.componentStack)
  }

  render() {
    if (this.state.hasError) {
      return (
        <div dir="rtl" className="min-h-screen flex items-center justify-center bg-brand-ivory p-6">
          <div className="max-w-md space-y-4 text-center">
            <h1 className="text-xl font-bold">حدث خطأ غير متوقع</h1>
            <p className="text-sm text-muted-foreground">
              أعد تحميل الصفحة للمحاولة مرة أخرى. إذا تكرر الخطأ فأبلغ مسؤول النظام.
            </p>
            <Button onClick={() => window.location.reload()}>إعادة التحميل</Button>
          </div>
        </div>
      )
    }

    return this.props.children
  }
}
