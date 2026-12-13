package com.dxn.training.data.repository

import com.dxn.training.data.remote.ApiClient
import com.dxn.training.data.remote.ApiService
import com.dxn.training.data.remote.ChatConversationResponse
import com.dxn.training.data.remote.ChatMessageResponse
import com.dxn.training.data.remote.SendMessageRequest
import com.dxn.training.data.remote.StartConversationRequest
import com.dxn.training.data.remote.TeamMessageResponse
import kotlinx.coroutines.CancellationException
import retrofit2.HttpException
import retrofit2.Response

/**
 * Chats tab on top of the team conversations API (/api/team/conversations).
 * Screens still address a thread by the partner's user id; this maps it to the conversation id.
 * Access rules are enforced by the server (403 outside the team, no admin access).
 */
class ChatRepository(
    private val api: ApiService = ApiClient.api
) {
    private val conversationIds = mutableMapOf<String, String>()

    suspend fun conversations(): Result<List<ChatConversationResponse>> = call { api.getTeamConversations() }
        .map { list ->
            list.filter { it.participantId.isNotBlank() }.map { c ->
                conversationIds[c.participantId] = c.id
                ChatConversationResponse(
                    userId = c.participantId,
                    name = c.participantName.orEmpty(),
                    isLeader = c.participantRole == "leader",
                    unreadCount = c.unreadCount,
                    lastMessage = c.lastMessage?.let { body ->
                        ChatMessageResponse(id = "last-${c.id}", senderId = "", body = body, sentAt = c.lastMessageAt)
                    }
                )
            }
        }

    // shortcut: first page only (latest 50 messages); `before` paging is ignored until the screen needs older history.
    suspend fun messages(userId: String, @Suppress("UNUSED_PARAMETER") before: String? = null): Result<List<ChatMessageResponse>> =
        conversationId(userId).mapCatching { id ->
            call { api.getTeamMessages(id) }.getOrThrow().data
                .map { it.toChat(userId) }
                .reversed() // the API returns newest first; the thread shows oldest first
        }

    suspend fun send(userId: String, body: String): Result<ChatMessageResponse> =
        conversationId(userId).mapCatching { id ->
            call { api.sendTeamMessage(id, SendMessageRequest(body)) }.getOrThrow().toChat(userId)
        }

    suspend fun markRead(userId: String): Result<Unit> = conversationId(userId).mapCatching { id ->
        val response = api.markTeamConversationRead(id)
        if (!response.isSuccessful) throw HttpException(response)
    }

    private suspend fun conversationId(userId: String): Result<String> {
        conversationIds[userId]?.let { return Result.success(it) }
        return call { api.startTeamConversation(StartConversationRequest(userId)) }
            .map { it.id.also { id -> conversationIds[userId] = id } }
    }

    private fun TeamMessageResponse.toChat(partnerId: String) = ChatMessageResponse(
        id = id,
        senderId = senderId,
        body = body,
        sentAt = createdAt,
        readAt = readAt,
        mine = senderId != partnerId
    )

    private suspend fun <T> call(block: suspend () -> Response<T>): Result<T> = try {
        val response = block()
        val body = response.body()
        if (response.isSuccessful && body != null) Result.success(body) else Result.failure(HttpException(response))
    } catch (e: CancellationException) {
        throw e
    } catch (e: Exception) {
        Result.failure(e)
    }
}
