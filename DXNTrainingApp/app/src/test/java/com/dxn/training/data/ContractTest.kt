package com.dxn.training.data

import com.dxn.training.data.remote.AnswerDto
import com.dxn.training.data.remote.CreateTeamMeetingRequest
import com.dxn.training.data.remote.LevelCompletionRequest
import com.dxn.training.data.remote.ReviewAnswerRequest
import com.dxn.training.data.remote.ReviewAnswerResponse
import com.dxn.training.data.remote.ReviewDueResponse
import com.dxn.training.data.remote.SectionResponse
import com.dxn.training.data.remote.StartConversationRequest
import com.google.gson.Gson
import com.google.gson.JsonElement
import com.google.gson.JsonParser
import java.io.File
import org.junit.Assert.assertEquals
import org.junit.Test

/** The JSON files in /contracts are shared with the server's ContractTest.php. */
class ContractTest {
    private val gson = Gson()

    // Unit tests run in the module folder (DXNTrainingApp/app).
    private fun contract(name: String): JsonElement =
        JsonParser.parseString(File("../../contracts/$name.json").readText())

    @Test
    fun parsesTheSectionsTree() {
        val sections = gson.fromJson(contract("sections-tree"), Array<SectionResponse>::class.java).map { it.toDomain() }

        val levels = sections.single().skills.single().levels
        assertEquals(listOf("lesson", "quiz", "chat_battle", "match_pairs", "order_sequence"), levels.map { it.type })
        assertEquals("https://example.com/a.png", levels[0].cards.single().media.single().url)
        levels.drop(1).forEach { level ->
            val round = level.rounds.single()
            assertEquals("سؤال", round.prompt)
            assertEquals(listOf(true, false), round.options.map { it.isCorrect })
            assertEquals(listOf("أحسنت", ""), round.options.map { it.feedback })
        }
    }

    @Test
    fun parsesTheReviewResponses() {
        val due = gson.fromJson(contract("review-due"), ReviewDueResponse::class.java)
        assertEquals(1, due.dueCount)
        val item = due.items!!.single()
        assertEquals(listOf("1", "quiz", "مهارة", "سؤال"), listOf(item.roundId, item.levelType, item.skillTitle, item.prompt))
        assertEquals(listOf("أ", "ب"), item.options!!.map { it.text })

        assertEquals(
            ReviewAnswerResponse(true, listOf("1"), "أحسنت", "2026-12-24T00:00:00+00:00"),
            gson.fromJson(contract("review-answer"), ReviewAnswerResponse::class.java)
        )
    }

    @Test
    fun sendsTheRequestsTheServerAccepts() {
        assertEquals(contract("review-answer.request"), gson.toJsonTree(ReviewAnswerRequest("1", optionId = "1")))
        assertEquals(contract("review-answer-order.request"), gson.toJsonTree(ReviewAnswerRequest("1", orderedOptionIds = listOf("1", "2"))))
        assertEquals(
            contract("level-complete.request"),
            gson.toJsonTree(LevelCompletionRequest(listOf(AnswerDto(roundId = "1", optionId = "1")), "attempt-1"))
        )
        assertEquals(
            contract("level-complete-order.request"),
            gson.toJsonTree(LevelCompletionRequest(listOf(AnswerDto(roundId = "1", orderedOptionIds = listOf("1", "2"))), "attempt-1"))
        )
        assertEquals(
            contract("meeting-create.request"),
            gson.toJsonTree(CreateTeamMeetingRequest("لقاء الأسبوع", "2030-01-15T17:00:00Z", "https://meet.google.com/abc-defg-hij"))
        )
        assertEquals(contract("conversation-start.request"), gson.toJsonTree(StartConversationRequest("1")))
    }
}
