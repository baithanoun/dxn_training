package com.dxn.training.data

import com.dxn.training.data.local.MediaFiles
import com.dxn.training.data.local.downloadable
import com.dxn.training.data.model.CardMedia
import com.dxn.training.data.model.Level
import com.dxn.training.data.model.LessonCard
import com.dxn.training.data.model.Section
import com.dxn.training.data.model.Skill
import java.io.File
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Rule
import org.junit.Test
import org.junit.rules.TemporaryFolder

class MediaFilesTest {
    @get:Rule
    val folder = TemporaryFolder()
    private val saved by lazy { File(folder.root, "saved") }
    private val files by lazy { MediaFiles(saved, File(folder.root, "cache")) }

    private fun remote(dir: String, text: String): String =
        File(folder.newFolder(dir), "صورة.png").apply { writeText(text) }.toURI().toURL().toString()

    private fun skill(vararg media: CardMedia) =
        Skill("k", "s", "K", 0, listOf(Level("l", "k", "L", 0, 0, 0, cards = listOf(LessonCard("c", "t", "b", media = media.toList())), rounds = emptyList())))

    @Test
    fun filesWithTheSameNameAreKeptApart() {
        val (a, b) = remote("a", "first") to remote("b", "second")
        files.save(a)
        files.save(b)
        assertEquals("first", File(files.source(a)).readText())
        assertEquals("second", File(files.source(b)).readText())
    }

    @Test
    fun aFailedDownloadLeavesNothingBehind() {
        val missing = File(folder.root, "missing.png").toURI().toURL().toString()
        assertTrue(runCatching { files.save(missing) }.isFailure)
        assertEquals(missing, files.source(missing))
        assertEquals(0, saved.listFiles()!!.size)
    }

    @Test
    fun removedLessonsFreeTheirSpace() {
        val (keep, drop) = remote("a", "1") to remote("b", "2")
        files.save(keep)
        files.save(drop)
        files.keepOnly(listOf(Section("s", "S", 0, skills = listOf(skill(CardMedia(url = keep))))))
        assertTrue(files.isSaved(CardMedia(url = keep)))
        assertFalse(files.isSaved(CardMedia(url = drop)))
    }

    @Test
    fun youtubeIsNeverDownloadedAndVideoIsOptional() {
        val skill = skill(CardMedia(type = "image", url = "i"), CardMedia(type = "image", url = "i"), CardMedia(type = "video", url = "v"), CardMedia(type = "youtube", url = "y"))
        assertEquals(listOf("i"), skill.downloadable(false).map { it.url })
        assertEquals(listOf("i", "v"), skill.downloadable(true).map { it.url })
    }
}
