package com.dxn.training.data.repository

import com.dxn.training.data.remote.ApiClient
import com.dxn.training.data.remote.ApiService
import com.dxn.training.data.remote.ChatConversationResponse
import com.dxn.training.data.remote.ChatMessageResponse
import com.dxn.training.data.remote.SendChatMessageRequest
import kotlinx.coroutines.CancellationException
import retrofit2.HttpException
import retrofit2.Response

/** محادثة القائد مع أعضاء فريقه؛ الصلاحية يفرضها السيرفر (403 لغير الطرفين). */
class ChatRepository(
    private val api: ApiService = ApiClient.api
) {
    suspend fun conversations(): Result<List<ChatConversationResponse>> = call { api.getChatConversations() }

    suspend fun messages(userId: String, before: String? = null): Result<List<ChatMessageResponse>> =
        call { api.getChatMessages(userId, before) }

    suspend fun send(userId: String, body: String): Result<ChatMessageResponse> =
        call { api.sendChatMessage(userId, SendChatMessageRequest(body)) }

    suspend fun markRead(userId: String): Result<Unit> = try {
        val response = api.markChatRead(userId)
        if (response.isSuccessful) Result.success(Unit) else Result.failure(HttpException(response))
    } catch (e: CancellationException) {
        throw e
    } catch (e: Exception) {
        Result.failure(e)
    }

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
