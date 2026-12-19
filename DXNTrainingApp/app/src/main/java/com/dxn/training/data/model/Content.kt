package com.dxn.training.data.model

enum class SectionStatus {
    LOCKED, UNLOCKED, COMPLETED
}

data class Section(
    val id: String,
    val title: String,
    val orderIndex: Int,
    val bagId: Int? = null,           // الحقيبة المصدر (1..5)
    val description: String = "",
    val certificateTitle: String = "",
    val requiredSectionId: String? = null,
    val skills: List<Skill>
)

data class Skill(
    val id: String,
    val sectionId: String,
    val title: String,
    val orderIndex: Int,
    val levels: List<Level>
)

enum class LevelStatus {
    LOCKED, UNLOCKED, COMPLETED
}

data class Level(
    val id: String,
    val skillId: String,
    val title: String,
    val orderIndex: Int,
    val xpReward: Int,
    val passThreshold: Int,
    val type: String = "quiz",
    val cards: List<LessonCard>,
    val rounds: List<GameRound>
)

data class LessonCard(
    val id: String,
    val title: String,
    val body: String,
    val tip: String? = null,
    val mediaUrl: String? = null,
    val media: List<CardMedia> = emptyList()
)

/** One educational media attached to a lesson card: image, video, audio, pdf or word. */
data class CardMedia(
    val id: String = "",
    val type: String = "image",
    val url: String = "",
    val orderIndex: Int = 0
) {
    val isVideo: Boolean get() = type == "video"
    val isAudio: Boolean get() = type == "audio"
    val isPdf: Boolean get() = type == "pdf"
    val isWord: Boolean get() = type == "word"
    val isYoutube: Boolean get() = type == "youtube"

    /** YouTube video id from embed/watch/youtu.be/shorts/live URLs, or null. */
    fun youtubeVideoId(): String? {
        val candidate = when {
            url.contains("/embed/") -> url.substringAfter("/embed/")
            url.contains("/shorts/") -> url.substringAfter("/shorts/")
            url.contains("/live/") -> url.substringAfter("/live/")
            url.contains("youtu.be/") -> url.substringAfter("youtu.be/")
            url.contains("v=") -> url.substringAfter("v=")
            else -> null
        }?.substringBefore('?')?.substringBefore('&')?.substringBefore('/')
        return candidate?.takeIf { Regex("^[A-Za-z0-9_-]{6,20}$").matches(it) }
    }
}

/**
 * Media to render for this card, in order. Falls back to the legacy single
 * [LessonCard.mediaUrl] image when the server sent no media list (old cache
 * or old server). The elvis also guards Gson-restored objects whose `media`
 * field may be null despite the non-null type.
 */
@Suppress("UNNECESSARY_SAFE_CALL")
val LessonCard.displayMedia: List<CardMedia>
    get() = media?.takeIf { it.isNotEmpty() }
        ?: mediaUrl?.takeIf { it.isNotBlank() }?.let { listOf(CardMedia(type = mediaTypeForUrl(it), url = it)) }
        ?: emptyList()

/** Media kind inferred from a legacy single mediaUrl (extension or host). */
fun mediaTypeForUrl(url: String): String {
    val clean = url.substringBefore('?').lowercase()
    return when {
        clean.contains("youtu.be/") || clean.contains("youtube.com") -> "youtube"
        clean.endsWith(".mp4") || clean.endsWith(".mov") || clean.endsWith(".webm") ||
            clean.endsWith(".m4v") || clean.endsWith(".3gp") || clean.endsWith(".mkv") -> "video"
        clean.endsWith(".mp3") || clean.endsWith(".wav") || clean.endsWith(".ogg") ||
            clean.endsWith(".m4a") || clean.endsWith(".aac") || clean.endsWith(".flac") -> "audio"
        clean.endsWith(".pdf") -> "pdf"
        clean.endsWith(".doc") || clean.endsWith(".docx") -> "word"
        else -> "image"
    }
}

data class GameRound(
    val id: String,
    val prompt: String,
    val initialTrust: Int,
    val options: List<RoundOption>
)

data class RoundOption(
    val id: String,
    val text: String,
    val isCorrect: Boolean,
    val isNeutral: Boolean = false,
    val trustImpact: Int,
    val feedback: String,
    val xpBonus: Int = 0
)
