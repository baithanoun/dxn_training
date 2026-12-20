import { useState } from "react"
import type { DragEvent } from "react"

export function moveItem<T>(list: T[], from: number, to: number): T[] {
  const next = [...list]
  next.splice(to, 0, ...next.splice(from, 1))
  return next
}

/**
 * Native drag and drop between items of the same group (for example the levels of one skill).
 * It does not work by touch, so lists that use it keep their arrow buttons.
 */
export function useDragOrder(disabled = false) {
  const [dragged, setDragged] = useState<{ group: string; index: number } | null>(null)
  const [over, setOver] = useState<string | null>(null)
  const end = () => {
    setDragged(null)
    setOver(null)
  }
  return {
    isOver: (group: string, index: number) => over === `${group}:${index}`,
    /** Goes on the element the user grabs. */
    handle: (group: string, index: number) => ({
      draggable: !disabled,
      onDragStart: (e: DragEvent) => {
        e.stopPropagation()
        e.dataTransfer.effectAllowed = "move"
        e.dataTransfer.setData("text/plain", "") // Firefox starts no drag without data
        setDragged({ group, index })
      },
      onDragEnd: end,
    }),
    /** Goes on the element that accepts the drop. */
    target: (group: string, index: number, onDrop: (from: number, to: number) => void) => ({
      onDragOver: (e: DragEvent) => {
        if (dragged?.group !== group) return
        e.preventDefault()
        setOver(`${group}:${index}`)
      },
      onDrop: (e: DragEvent) => {
        if (dragged?.group !== group) return
        e.preventDefault()
        if (dragged.index !== index) onDrop(dragged.index, index)
        end()
      },
    }),
  }
}
