package com.dxn.training.data.local

import com.dxn.training.data.model.CardMedia
import com.dxn.training.data.model.Section
import com.dxn.training.data.model.Skill
import com.dxn.training.data.model.displayMedia
import java.io.File
import java.net.URL
import java.security.MessageDigest

/** Lesson media on the device: [saved] files were downloaded on purpose, [cache] holds documents opened once. */
class MediaFiles(private val saved: File, private val cache: File) {

    private fun name(url: String): String {
        val hash = MessageDigest.getInstance("SHA-256").digest(url.toByteArray()).take(12).joinToString("") { "%02x".format(it) }
        val extension = url.substringBefore('?').substringAfterLast('/').substringAfterLast('.', "").filter { it.isLetterOrDigit() }.take(5)
        return if (extension.isEmpty()) hash else "$hash.$extension"
    }

    private fun File.ready() = takeIf { it.exists() && it.length() > 0 }

    private fun local(url: String): File? = File(saved, name(url)).ready() ?: File(cache, name(url)).ready()

    /** What a player should open: the file on the device when there is one, else the address. */
    fun source(url: String): String = local(url)?.absolutePath ?: url

    fun isSaved(media: CardMedia): Boolean = File(saved, name(media.url)).ready() != null

    /** Fetches a document for viewing. */
    fun open(url: String): File = local(url) ?: fetch(url, cache)

    fun save(url: String): File = File(saved, name(url)).ready() ?: fetch(url, saved)

    fun delete(media: List<CardMedia>) = media.forEach { File(saved, name(it.url)).delete() }

    /** Drops downloads that no lesson uses any more. */
    fun keepOnly(sections: List<Section>) {
        val used = sections.flatMap { it.skills }.flatMap { it.downloadable(true) }.map { name(it.url) }.toSet()
        saved.listFiles()?.filter { it.name !in used }?.forEach { it.delete() }
    }

    private fun fetch(url: String, dir: File): File {
        dir.mkdirs()
        // Written aside first: a broken connection must not leave half a file that looks complete.
        val part = File.createTempFile("part", null, dir)
        try {
            val connection = URL(url).openConnection().apply {
                connectTimeout = 15_000
                readTimeout = 30_000
            }
            connection.getInputStream().use { input -> part.outputStream().use { input.copyTo(it) } }
            val target = File(dir, name(url))
            target.delete()
            check(part.length() > 0 && part.renameTo(target)) { "Unable to save $url" }
            return target
        } finally {
            part.delete()
        }
    }
}

/** Media of a skill that can be kept on the device. YouTube plays only online. */
fun Skill.downloadable(withVideo: Boolean): List<CardMedia> =
    levels.flatMap { it.cards }.flatMap { it.displayMedia }
        .filter { !it.isYoutube && it.url.isNotBlank() && (withVideo || !it.isVideo) }
        .distinctBy { it.url }
