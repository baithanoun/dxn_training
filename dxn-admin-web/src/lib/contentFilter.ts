import type { Level, Section } from "@/lib/types"

export type ContentFilter = "all" | "draft" | "published" | "empty"

export const isEmptyLevel = (l: Level) => (l.type === "lesson" ? l.cardsCount : l.roundsCount) === 0

/**
 * Keeps the levels that match, with the skill and section above them. A section or skill whose own
 * title matches the search keeps everything under it.
 */
export function filterTree(tree: Section[], filter: ContentFilter, query: string): Section[] {
  const q = query.trim().toLowerCase()
  const hit = (title: string) => title.toLowerCase().includes(q)
  const inFilter = (l: Level) => filter === "all" || (filter === "empty" ? isEmptyLevel(l) : l.status === filter)

  return tree.flatMap((section) => {
    const sectionHit = hit(section.title)
    const skills = (section.skills ?? []).flatMap((skill) => {
      const skillHit = sectionHit || hit(skill.title)
      const levels = (skill.levels ?? []).filter((l) => inFilter(l) && (skillHit || hit(l.title)))
      return levels.length > 0 || (filter === "all" && skillHit) ? [{ ...skill, levels }] : []
    })
    return skills.length > 0 || (filter === "all" && sectionHit) ? [{ ...section, skills }] : []
  })
}
