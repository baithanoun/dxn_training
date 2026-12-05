package com.dxn.training.data.local

import com.dxn.training.data.model.GameRound
import com.dxn.training.data.model.LessonCard
import com.dxn.training.data.model.Level
import com.dxn.training.data.model.RoundOption
import com.dxn.training.data.model.Section
import com.dxn.training.data.model.Skill
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Rule
import org.junit.Test
import org.junit.rules.TemporaryFolder

class ContentCacheTest {
    @get:Rule
    val temp = TemporaryFolder()

    @Test
    fun round_trips_the_content_tree() {
        val cache = ContentCache(temp.newFile("content.json"))
        val sections = listOf(sampleSection())

        cache.save(sections)

        assertEquals(sections, cache.load())
    }

    @Test
    fun missing_file_returns_null() {
        val cache = ContentCache(temp.newFile("absent.json"))

        assertNull(cache.load())
    }

    @Test
    fun corrupt_file_returns_null_instead_of_crashing() {
        val file = temp.newFile("broken.json").apply { writeText("{not json") }
        val cache = ContentCache(file)

        assertNull(cache.load())
    }

    @Test
    fun clear_removes_the_cached_file() {
        val cache = ContentCache(temp.newFile("clear.json"))
        cache.save(listOf(sampleSection()))

        cache.clear()

        assertNull(cache.load())
    }

    private fun sampleSection(): Section = Section(
        id = "1",
        title = "القسم الأول",
        orderIndex = 0,
        skills = listOf(
            Skill(
                id = "10",
                sectionId = "1",
                title = "المهارة",
                orderIndex = 0,
                levels = listOf(
                    Level(
                        id = "100",
                        skillId = "10",
                        title = "المستوى",
                        orderIndex = 0,
                        xpReward = 20,
                        passThreshold = 60,
                        type = "chat_battle",
                        cards = listOf(LessonCard(id = "1000", title = "بطاقة", body = "نص")),
                        rounds = listOf(
                            GameRound(
                                id = "10000",
                                prompt = "سؤال",
                                initialTrust = 50,
                                options = listOf(
                                    RoundOption(
                                        id = "10001",
                                        text = "خيار",
                                        isCorrect = true,
                                        trustImpact = 5,
                                        feedback = "أحسنت",
                                    ),
                                ),
                            ),
                        ),
                    ),
                ),
            ),
        ),
    )
}
