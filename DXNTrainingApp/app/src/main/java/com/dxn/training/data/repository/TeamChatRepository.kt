package com.dxn.training.data.repository

import com.dxn.training.data.model.TeamConversation
import com.dxn.training.data.model.TeamMessage
import com.dxn.training.data.remote.ApiClient
import com.dxn.training.data.remote.ApiService
import com.dxn.training.data.remote.SendMessageRequest
import com.dxn.training.data.remote.StartConversationRequest
import kotlinx.coroutines.CancellationException
import retrofit2.HttpException

class TeamChatRepository(
    private val api: ApiService = ApiClient.api
) {
    /** جلب محادثات المستخدم الحالي في فريقه. */
    suspend fun loadConversations(): Result<List<TeamConversation>> {
        return try {
            val response = api.getTeamConversations()
            if (response.isSuccessful) {
                val list = response.body().orEmpty().map { c ->
                    TeamConversation(
                        id = c.id,
                        participantId = c.participantId,
                        participantName = c.participantName,
                        participantRole = c.participantRole,
                        lastMessage = c.lastMessage,
                        lastMessageAt = c.lastMessageAt,
                        unreadCount = c.unreadCount
                    )
                }
                Result.success(list)
            } else {
                Result.failure(HttpException(response))
            }
        } catch (e: CancellationException) {
            throw e
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    /** بدء محادثة (أو إرجاع موجودة) مع عضو في الفريق. */
    suspend fun startConversation(participantId: String): Result<TeamConversation> {
        return try {
            val response = api.startTeamConversation(StartConversationRequest(participantId))
            if (response.isSuccessful) {
                val c = response.body() ?: return Result.failure(HttpException(response))
                Result.success(
                    TeamConversation(
                        id = c.id,
                        participantId = c.participantId,
                        participantName = c.participantName,
                        participantRole = c.participantRole,
                        lastMessage = null,
                        lastMessageAt = null,
                        unreadCount = 0
                    )
                )
            } else {
                Result.failure(HttpException(response))
            }
        } catch (e: CancellationException) {
            throw e
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    /** جلب رسائل محادثة معينة (يُشترط مشاركة المستخدم). */
    suspend fun loadMessages(conversationId: String): Result<List<TeamMessage>> {
        return try {
            val response = api.getTeamMessages(conversationId)
            if (response.isSuccessful) {
                val page = response.body() ?: return Result.failure(HttpException(response))
                Result.success(page.data.map { m ->
                    TeamMessage(
                        id = m.id,
                        senderId = m.senderId,
                        senderName = m.senderName,
                        senderRole = m.senderRole,
                        body = m.body,
                        createdAt = m.createdAt,
                        readAt = m.readAt
                    )
                })
            } else {
                Result.failure(HttpException(response))
            }
        } catch (e: CancellationException) {
            throw e
        } catch (e: Exception) {
            Result.failure(e)
        }
    }

    /** إرسال رسالة داخل محادثة فريق. */
    suspend fun sendMessage(conversationId: String, body: String): Result<TeamMessage> {
        return try {
            val response = api.sendTeamMessage(conversationId, SendMessageRequest(body))
            if (response.isSuccessful) {
                val m = response.body() ?: return Result.failure(HttpException(response))
                Result.success(
                    TeamMessage(
                        id = m.id,
                        senderId = m.senderId,
                        senderName = m.senderName,
                        senderRole = m.senderRole,
                        body = m.body,
                        createdAt = m.createdAt,
                        readAt = m.readAt
                    )
                )
            } else {
                Result.failure(HttpException(response))
            }
        } catch (e: CancellationException) {
            throw e
        } catch (e: Exception) {
            Result.failure(e)
        }
    }
}
