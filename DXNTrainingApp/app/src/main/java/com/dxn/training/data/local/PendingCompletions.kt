package com.dxn.training.data.local

import com.dxn.training.data.remote.AnswerDto
import com.google.gson.Gson
import com.google.gson.reflect.TypeToken
import java.io.File
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock

/** Answers of a finished level that the server has not confirmed yet. */
data class PendingCompletion(
    val attemptId: String,
    val userId: String,
    val levelId: String,
    val answers: List<AnswerDto>,
    val serverErrors: Int = 0
)

enum class Delivery {
    /** The server gave its final word, good or bad. */
    DONE,
    /** Not reached, or temporarily unavailable: try again later. */
    RETRY,
    /** The server failed on this very request (HTTP 500). */
    SERVER_ERROR
}

/**
 * A queue on disk, sent oldest first because a level opens only after the one before it. Every
 * attempt is written before it is sent, so closing the app or losing the connection never loses it;
 * its id lets the server ignore a repeat.
 */
class PendingCompletions(private val file: File) {
    private val gson = Gson()
    private val type = object : TypeToken<List<PendingCompletion>>() {}.type
    private val mutex = Mutex()

    @Synchronized
    private fun read(): List<PendingCompletion> =
        if (!file.exists()) emptyList()
        else runCatching { gson.fromJson<List<PendingCompletion>>(file.readText(), type) }.getOrNull().orEmpty()

    @Synchronized
    private fun write(items: List<PendingCompletion>) {
        file.parentFile?.mkdirs()
        val tmp = File(file.parentFile, "${file.name}.tmp")
        tmp.writeText(gson.toJson(items, type))
        if (!tmp.renameTo(file)) {
            file.writeText(tmp.readText())
            tmp.delete()
        }
    }

    fun count(userId: String): Int = read().count { it.userId == userId }

    @Synchronized
    fun add(item: PendingCompletion) {
        val items = read()
        if (items.none { it.attemptId == item.attemptId }) write(items + item)
    }

    /** Sends this user's attempts in order and stops at the first one that has to wait. */
    suspend fun flush(userId: String, send: suspend (PendingCompletion) -> Delivery) = mutex.withLock {
        for (item in read().filter { it.userId == userId }) {
            val delivery = send(item)
            if (delivery == Delivery.RETRY) break
            val failed = item.copy(serverErrors = item.serverErrors + 1)
            // One request the server can never process must not block the ones behind it for ever.
            val keep = delivery == Delivery.SERVER_ERROR && failed.serverErrors < MAX_SERVER_ERRORS
            replace(item.attemptId, if (keep) failed else null)
            if (keep) break
        }
    }

    @Synchronized
    private fun replace(attemptId: String, with: PendingCompletion?) =
        write(read().mapNotNull { if (it.attemptId == attemptId) with else it })

    private companion object {
        const val MAX_SERVER_ERRORS = 5
    }
}
