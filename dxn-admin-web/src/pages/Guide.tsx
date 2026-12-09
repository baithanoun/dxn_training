import { useEffect } from "react"

/**
 * دليل المستخدم العملي، يُقدَّم كملف HTML ثابت من Laravel تحت /guide/index.html.
 * هذا المكون يُعيد توجيه المتصفح إلى الرابط الثابت عند التحميل.
 */
export default function Guide() {
  useEffect(() => {
    window.location.href = "/guide/index.html"
  }, [])

  return null
}
