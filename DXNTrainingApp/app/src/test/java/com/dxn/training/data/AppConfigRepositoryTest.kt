package com.dxn.training.data

import com.dxn.training.extractJoinCodeFromSegments
import com.dxn.training.data.remote.AppConfigResponse
import com.dxn.training.data.remote.SectionResponse
import com.dxn.training.data.remote.UserProfileResponse
import com.dxn.training.data.repository.isForcedUpdate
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
    fun forced_update_only_when_server_is_newer() {
        org.junit.Assert.assertTrue(isForcedUpdate(installedVersionCode = 11, serverVersionCode = 12))
        org.junit.Assert.assertFalse(isForcedUpdate(installedVersionCode = 11, serverVersionCode = 11))
        org.junit.Assert.assertFalse(isForcedUpdate(installedVersionCode = 11, serverVersionCode = 10))
        org.junit.Assert.assertFalse(isForcedUpdate(installedVersionCode = 11, serverVersionCode = null))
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
