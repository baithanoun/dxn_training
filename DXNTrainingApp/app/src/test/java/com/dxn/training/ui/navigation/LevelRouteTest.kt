package com.dxn.training.ui.navigation

import com.dxn.training.data.model.Level
import com.dxn.training.data.model.LessonCard
import org.junit.Assert.assertEquals
import org.junit.Test

class LevelRouteTest {
    private fun level(type: String, cards: List<LessonCard> = emptyList()) =
        Level("7", "k", "L", 0, 10, 70, type = type, cards = cards, rounds = emptyList())

    @Test
    fun exercisesWithoutCardsOpenDirectly() {
        assertEquals(
            listOf("quiz/7", "chat/7", "match/7", "order/7", "lesson/7"),
            listOf("quiz", "chat_battle", "match_pairs", "order_sequence", "lesson").map { openLevelRoute(level(it)) }
        )
    }

    @Test
    fun cardsAreShownBeforeTheExercise() {
        assertEquals("lesson/7", openLevelRoute(level("quiz", listOf(LessonCard("c", "t", "b")))))
    }
}
