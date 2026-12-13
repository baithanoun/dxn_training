package com.dxn.training.data.remote

import com.dxn.training.data.model.CardMedia
import com.dxn.training.data.model.LessonCard
import com.dxn.training.data.model.displayMedia
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class LessonCardMediaUrlTest {

    @Test
    fun mediaUrlIsMappedFromResponseToDomain() {
        val response = LessonCardResponse(
            id = "c1",
            title = "درس",
            body = "نص الدرس",
            mediaUrl = "https://example.org/content-images/c1.jpg"
        )

        assertEquals("https://example.org/content-images/c1.jpg", response.toDomain().mediaUrl)
    }

    @Test
    fun mediaUrlDefaultsToNullWhenAbsent() {
        val response = LessonCardResponse(id = "c2", title = "درس", body = "نص الدرس")

        assertNull(response.mediaUrl)
        assertNull(response.toDomain().mediaUrl)
    }

    @Test
    fun mediaListIsMappedInOrderWithTypes() {
        val response = LessonCardResponse(
            id = "c3",
            title = "درس",
            body = "نص",
            media = listOf(
                CardMediaResponse(id = "2", type = "video", url = "https://x/v.mp4", orderIndex = 1),
                CardMediaResponse(id = "1", type = "image", url = "https://x/a.jpg", orderIndex = 0)
            )
        )

        val media = response.toDomain().displayMedia

        assertEquals(2, media.size)
        assertEquals("image", media[0].type)
        assertEquals("https://x/a.jpg", media[0].url)
        assertEquals("video", media[1].type)
        assertTrue(media[1].isVideo)
    }

    @Test
    fun displayMediaFallsBackToLegacyMediaUrl() {
        val card = LessonCard(id = "c4", title = "درس", body = "نص", mediaUrl = "https://x/old.jpg")

        val media = card.displayMedia

        assertEquals(1, media.size)
        assertEquals("image", media[0].type)
        assertEquals("https://x/old.jpg", media[0].url)
    }

    @Test
    fun displayMediaEmptyWhenNoMedia() {
        val card = LessonCard(id = "c5", title = "درس", body = "نص")

        assertTrue(card.displayMedia.isEmpty())
    }

    @Test
    fun audioPdfAndWordTypesAreFlagged() {
        val response = LessonCardResponse(
            id = "c6",
            title = "درس",
            body = "نص",
            media = listOf(
                CardMediaResponse(id = "1", type = "audio", url = "https://x/a.mp3", orderIndex = 0),
                CardMediaResponse(id = "2", type = "pdf", url = "https://x/a.pdf", orderIndex = 1),
                CardMediaResponse(id = "3", type = "word", url = "https://x/a.docx", orderIndex = 2)
            )
        )

        val media = response.toDomain().displayMedia

        assertTrue(media[0].isAudio)
        assertTrue(media[1].isPdf)
        assertTrue(media[2].isWord)
    }

    @Test
    fun youtubeEmbedAndWatchUrlsYieldVideoId() {
        val embed = CardMedia(type = "youtube", url = "https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ")
        val watch = CardMedia(type = "youtube", url = "https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=42s")
        val short = CardMedia(type = "youtube", url = "https://youtu.be/dQw4w9WgXcQ?si=x")

        assertTrue(embed.isYoutube)
        assertEquals("dQw4w9WgXcQ", embed.youtubeVideoId())
        assertEquals("dQw4w9WgXcQ", watch.youtubeVideoId())
        assertEquals("dQw4w9WgXcQ", short.youtubeVideoId())
        assertNull(CardMedia(type = "youtube", url = "https://vimeo.com/123").youtubeVideoId())
    }
}
