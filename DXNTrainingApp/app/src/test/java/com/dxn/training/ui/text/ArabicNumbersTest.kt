package com.dxn.training.ui.text

import org.junit.Assert.assertEquals
import org.junit.Test

class ArabicNumbersTest {
    @Test
    fun daysAgreeWithTheCount() {
        assertEquals("0 أيام", daysLabel(0))
        assertEquals("يوم واحد", daysLabel(1))
        assertEquals("يومان", daysLabel(2))
        assertEquals("3 أيام", daysLabel(3))
        assertEquals("10 أيام", daysLabel(10))
        assertEquals("11 يوماً", daysLabel(11))
        assertEquals("100 يوماً", daysLabel(100))
        assertEquals("103 أيام", daysLabel(103))
    }

    @Test
    fun levelsAgreeWithTheCount() {
        assertEquals(listOf("مستوى واحد", "مستويان", "3 مستويات", "11 مستوى"), listOf(1, 2, 3, 11).map(::levelsLabel))
    }

    @Test
    fun questionsAgreeWithTheCount() {
        assertEquals(
            listOf("سؤال واحد", "سؤالان", "3 أسئلة", "10 أسئلة", "11 سؤالاً", "103 أسئلة"),
            listOf(1, 2, 3, 10, 11, 103).map(::questionsLabel)
        )
    }
}
