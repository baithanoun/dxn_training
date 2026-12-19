package com.dxn.training.data

import com.dxn.training.extractJoinCodeFromSegments
import com.dxn.training.data.remote.AppConfigResponse
import com.dxn.training.data.remote.SectionResponse
import com.dxn.training.data.remote.UserProfileResponse
import com.dxn.training.data.model.Level
import com.dxn.training.data.model.LessonCard
import com.dxn.training.data.model.displayMedia
import com.dxn.training.data.model.mediaTypeForUrl
import com.dxn.training.data.model.Section
import com.dxn.training.data.model.Skill
import com.dxn.training.data.repository.findNextLevel
import com.dxn.training.ui.components.isUpdateAvailable
import com.google.gson.Gson
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class AppConfigRepositoryTest {

    @Test
    fun user_json_with_null_dxnId_parses() {
        val json = """{"id":"7","fullName":"متدرب","email":null,"phone":"+9705","dxnId":null,"role":"TRAINEE","tenantCode":"tajweed"}"""

        val user = Gson().fromJson(json, UserProfileResponse::class.java)

        assertNull(user.dxnId)
        assertEquals("tajweed", user.tenantCode)
    }

    @Test
    fun app_config_json_without_new_fields_uses_defaults() {
        val oldJson = """{"appName":"حكاية تميّز","teamName":"حكاية تميّز","teamTagline":"t","teamBio":"b","teamWelcome":"w","maintenanceMode":false}"""

        val config = Gson().fromJson(oldJson, AppConfigResponse::class.java)

        assertTrue(config.requiresMemberId != false)
        assertNull(config.teamCode)
        assertNull(config.logoUrl)
    }

    @Test
    fun tree_with_null_texts_maps_to_domain_with_empty_strings() {
        val json = """{"id":"7","title":"قسم","orderIndex":1,"description":null,"certificateTitle":null,"skills":[{"id":"1","title":"مهارة","orderIndex":1,"levels":[{"id":"1","title":"مستوى","orderIndex":1,"xpReward":10,"passThreshold":80,"type":"chat_battle","cards":[{"id":"1","title":"بطاقة","body":"نص","tip":null}],"rounds":[{"id":"1","prompt":"سؤال","initialTrust":50,"options":[{"id":"1","text":"رد","isCorrect":true,"trustImpact":10,"feedback":null}]}]}]}]}"""

        val section = Gson().fromJson(json, SectionResponse::class.java).toDomain()

        assertEquals("", section.description)
        assertEquals("", section.certificateTitle)
        val option = section.skills.single().levels.single().rounds.single().options.single()
        assertEquals("", option.feedback)
    }

    @Test
    fun legacy_media_url_is_typed_by_extension() {
        fun card(mediaUrl: String?) = LessonCard(id = "1", title = "بطاقة", body = "نص", mediaUrl = mediaUrl)

        assertEquals("video", card("https://cdn.example.org/clip.mp4").displayMedia.single().type)
        assertEquals("youtube", card("https://youtu.be/abc123XYZ").displayMedia.single().type)
        assertEquals("audio", card("https://cdn.example.org/a.mp3").displayMedia.single().type)
        assertEquals("pdf", card("https://cdn.example.org/a.pdf?x=1").displayMedia.single().type)
        assertEquals("image", card("https://cdn.example.org/a.png").displayMedia.single().type)
        assertTrue(card(null).displayMedia.isEmpty())
        assertEquals("video", mediaTypeForUrl("https://cdn.example.org/a.MP4"))
    }

    @Test
    fun next_level_follows_skill_order_and_stops_at_skill_end() {
        fun level(id: String, skillId: String, order: Int, type: String) = Level(
            id = id, skillId = skillId, title = "مستوى $id", orderIndex = order,
            xpReward = 10, passThreshold = 80, type = type,
            cards = emptyList(), rounds = emptyList()
        )
        val lesson = level("14", "15", 1, "lesson")
        val order = level("15", "15", 2, "order_sequence")
        val quiz = level("16", "15", 3, "quiz")
        val other = level("20", "99", 1, "quiz")
        val sections = listOf(
            Section(
                id = "7", title = "قسم", orderIndex = 1,
                skills = listOf(
                    Skill(id = "15", sectionId = "7", title = "مهارة", orderIndex = 1, levels = listOf(quiz, lesson, order)),
                    Skill(id = "99", sectionId = "7", title = "أخرى", orderIndex = 2, levels = listOf(other))
                )
            )
        )

        assertEquals("15", findNextLevel(sections, "14")?.id)
        assertEquals("16", findNextLevel(sections, "15")?.id)
        assertNull(findNextLevel(sections, "16"))
        assertNull(findNextLevel(sections, "missing"))
    }

    @Test
    fun forced_update_only_when_server_is_newer_and_url_present() {
        org.junit.Assert.assertTrue(isUpdateAvailable(11, 12, "https://example.org/app.apk"))
        org.junit.Assert.assertFalse(isUpdateAvailable(11, 11, "https://example.org/app.apk"))
        org.junit.Assert.assertFalse(isUpdateAvailable(11, 10, "https://example.org/app.apk"))
        org.junit.Assert.assertFalse(isUpdateAvailable(11, null, "https://example.org/app.apk"))
        org.junit.Assert.assertFalse(isUpdateAvailable(11, 12, null))
        org.junit.Assert.assertFalse(isUpdateAvailable(11, 12, " "))
    }

    @Test
    fun extract_join_code_from_t_link() {
        assertEquals("tajweed", extractJoinCodeFromSegments(listOf("t", "tajweed")))
        assertNull(extractJoinCodeFromSegments(listOf("t")))
        assertNull(extractJoinCodeFromSegments(listOf("t", "a", "b")))
        assertNull(extractJoinCodeFromSegments(listOf("join", "LEADER-1")))
        assertNull(extractJoinCodeFromSegments(null))
    }
}
