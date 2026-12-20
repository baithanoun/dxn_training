package com.dxn.training.data.local

import com.dxn.training.data.model.SectionProgress
import com.dxn.training.data.model.UserProgress
import com.google.gson.Gson
import java.io.File

/** The last progress the server sent, so levels that were open stay open without a connection. */
data class SavedProgress(
    val userId: String,
    val levels: Map<String, UserProgress>,
    val sections: Map<String, SectionProgress>
)

class ProgressCache(private val file: File) {
    private val gson = Gson()

    fun save(progress: SavedProgress) {
        runCatching { file.writeText(gson.toJson(progress)) }
    }

    fun load(userId: String): SavedProgress? =
        runCatching { gson.fromJson(file.readText(), SavedProgress::class.java) }.getOrNull()?.takeIf { it.userId == userId }

    fun clear() {
        file.delete()
    }
}
