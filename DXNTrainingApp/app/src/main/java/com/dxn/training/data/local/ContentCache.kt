package com.dxn.training.data.local

import android.content.Context
import android.util.Log
import com.dxn.training.data.model.Section
import com.google.gson.Gson
import com.google.gson.reflect.TypeToken
import java.io.File

/**
 * Keeps the last successfully downloaded content tree on disk so the app can show
 * real content offline instead of the bundled sample data.
 */
class ContentCache(private val file: File) {
    constructor(context: Context) : this(File(context.applicationContext.filesDir, "content-cache.json"))

    private val gson = Gson()
    private val type = object : TypeToken<List<Section>>() {}.type

    fun save(sections: List<Section>) {
        try {
            val dir = file.parentFile ?: File(".")
            val tmp = File(dir, "${file.name}.tmp")
            tmp.writeText(gson.toJson(sections, type))
            if (!tmp.renameTo(file)) {
                file.writeText(tmp.readText())
                tmp.delete()
            }
        } catch (e: Exception) {
            warn("Unable to persist the content cache", e)
        }
    }

    fun load(): List<Section>? {
        if (!file.exists()) {
            return null
        }

        return try {
            gson.fromJson<List<Section>>(file.readText(), type)
                ?.takeIf { it.isNotEmpty() }
        } catch (e: Exception) {
            warn("Unable to read the content cache", e)
            null
        }
    }

    fun clear() {
        file.delete()
    }

    // runCatching keeps plain JVM unit tests working, where android.util.Log is not available.
    private fun warn(message: String, error: Exception) {
        runCatching { Log.w(TAG, message, error) }
    }

    private companion object {
        private const val TAG = "ContentCache"
    }
}
