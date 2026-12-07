package com.dxn.training.ui.viewmodel

import com.dxn.training.data.remote.ChatMessageResponse
import org.junit.Assert.assertEquals
import org.junit.Test

class MergeMessagesTest {
    private fun msg(id: String, body: String = id, readAt: String? = null) =
        ChatMessageResponse(id = id, senderId = "1", body = body, readAt = readAt)

    @Test
    fun dedupesByIdAndSortsNumerically() {
        val merged = mergeMessages(listOf(msg("9"), msg("10")), listOf(msg("10"), msg("2"), msg("11")))
        assertEquals(listOf("2", "9", "10", "11"), merged.map { it.id })
    }

    @Test
    fun incomingCopyReplacesStaleOne() {
        val merged = mergeMessages(listOf(msg("1")), listOf(msg("1", readAt = "2026-12-07T10:00:00+00:00")))
        assertEquals("2026-12-07T10:00:00+00:00", merged.single().readAt)
    }
}
