package com.dxn.training.data

import com.dxn.training.data.local.Delivery
import com.dxn.training.data.local.PendingCompletion
import com.dxn.training.data.local.PendingCompletions
import com.dxn.training.data.remote.AnswerDto
import java.io.File
import kotlinx.coroutines.runBlocking
import org.junit.Assert.assertEquals
import org.junit.Rule
import org.junit.Test
import org.junit.rules.TemporaryFolder

class PendingCompletionsTest {
    @get:Rule
    val folder = TemporaryFolder()
    private val file by lazy { File(folder.root, "pending.json") }
    private val queue get() = PendingCompletions(file) // a new object each time, as after a restart

    private fun attempt(id: String, user: String = "u") =
        PendingCompletion(id, user, "level-$id", listOf(AnswerDto("1", optionId = "2"), AnswerDto("3", orderedOptionIds = listOf("4", "5"))))

    private fun flush(answer: (String) -> Delivery): List<String> {
        val sent = mutableListOf<String>()
        runBlocking { queue.flush("u") { sent += it.attemptId; answer(it.attemptId) } }
        return sent
    }

    @Test
    fun survivesARestartAndSendsInOrderOnce() {
        listOf("a", "b", "a").forEach { queue.add(attempt(it)) }
        assertEquals(2, queue.count("u"))
        var first: PendingCompletion? = null
        runBlocking { queue.flush("u") { first = first ?: it; Delivery.DONE } }
        assertEquals(attempt("a"), first)
        assertEquals(0, queue.count("u"))
        assertEquals(emptyList<String>(), flush { Delivery.DONE })
    }

    @Test
    fun stopsAtTheFirstThatMustWait() {
        listOf("a", "b", "c").forEach { queue.add(attempt(it)) }
        assertEquals(listOf("a", "b"), flush { if (it == "b") Delivery.RETRY else Delivery.DONE })
        assertEquals(listOf("b", "c"), flush { Delivery.DONE })
    }

    @Test
    fun keepsOtherUsersAttempts() {
        queue.add(attempt("a", "someone-else"))
        queue.add(attempt("b"))
        assertEquals(listOf("b"), flush { Delivery.DONE })
        assertEquals(1, queue.count("someone-else"))
    }

    @Test
    fun anAttemptTheServerCannotProcessIsDroppedAfterFiveTries() {
        listOf("bad", "good").forEach { queue.add(attempt(it)) }
        val send: (String) -> Delivery = { if (it == "bad") Delivery.SERVER_ERROR else Delivery.DONE }
        repeat(4) { assertEquals(listOf("bad"), flush(send)) }
        assertEquals(listOf("bad", "good"), flush(send))
        assertEquals(0, queue.count("u"))
    }

    @Test
    fun aDamagedFileIsTreatedAsEmpty() {
        file.writeText("{not json")
        assertEquals(0, queue.count("u"))
        queue.add(attempt("a"))
        assertEquals(1, queue.count("u"))
    }
}
