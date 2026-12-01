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
}
