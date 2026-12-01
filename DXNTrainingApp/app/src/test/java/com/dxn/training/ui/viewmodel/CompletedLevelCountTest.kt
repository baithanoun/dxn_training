package com.dxn.training.ui.viewmodel

import com.dxn.training.data.model.Level
import com.dxn.training.data.model.LevelStatus
import com.dxn.training.data.model.Section
import com.dxn.training.data.model.Skill
import com.dxn.training.data.model.UserProgress
import org.junit.Assert.assertEquals
import org.junit.Test

class CompletedLevelCountTest {
    private fun level(id: String) = Level(id, "k", id, 0, 10, 70, cards = emptyList(), rounds = emptyList())

    @Test
    fun countsOnlyCompletedLoadedLevels() {
        val sections = listOf(Section("s", "S", 0, skills = listOf(Skill("k", "s", "K", 0, listOf(level("a"), level("b"), level("c"))))))
        val progress = mapOf(
            "a" to UserProgress("u", "a", LevelStatus.COMPLETED),
            "b" to UserProgress("u", "b", LevelStatus.UNLOCKED),
            "gone" to UserProgress("u", "gone", LevelStatus.COMPLETED)
        )
        assertEquals(1, completedLevelCount(sections, progress))
    }
}
