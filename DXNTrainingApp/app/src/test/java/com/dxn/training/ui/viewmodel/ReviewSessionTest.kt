package com.dxn.training.ui.viewmodel

import com.dxn.training.data.remote.ReviewAnswerResponse
import com.dxn.training.data.remote.ReviewItemResponse
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class ReviewSessionTest {
    private fun item(id: String) = ReviewItemResponse(id, "quiz", "مهارة", "سؤال $id", emptyList())
    private val right = ReviewAnswerResponse(true, listOf("1"))
    private val wrong = ReviewAnswerResponse(false, listOf("1"))
    private val session = ReviewSession(listOf(item("a"), item("b")))

    @Test
    fun countsOnlyRightAnswers() {
        assertEquals(1, session.answered(right).correctCount)
        assertEquals(0, session.answered(wrong).correctCount)
    }

    @Test
    fun aSecondAnswerToTheSameQuestionIsIgnored() {
        val once = session.answered(wrong)
        assertEquals(once, once.answered(right))
    }

    @Test
    fun nextNeedsAnAnswerAndFinishesAfterTheLast() {
        assertEquals(session, session.next())
        val second = session.answered(right).next()
        assertEquals("b", second.current?.roundId)
        assertNull(second.result)
        assertFalse(second.finished)
        val end = second.answered(right).next()
        assertTrue(end.finished)
        assertEquals(2, end.correctCount)
    }

    @Test
    fun emptySessionIsFinished() = assertTrue(ReviewSession(emptyList()).finished)

    @Test
    fun aQuestionRemovedOnTheServerIsDropped() {
        val rest = session.withoutCurrent()
        assertEquals(listOf("b"), rest.items.map { it.roundId })
        assertTrue(rest.withoutCurrent().finished)
    }
}
