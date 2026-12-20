package com.dxn.training.data.repository

import com.dxn.training.data.remote.ApiClient
import com.dxn.training.data.remote.ApiService
import com.dxn.training.data.remote.ReviewAnswerRequest
import com.dxn.training.data.remote.ReviewAnswerResponse
import com.dxn.training.data.remote.ReviewDueResponse
import kotlinx.coroutines.CancellationException
import retrofit2.HttpException
import retrofit2.Response

class ReviewRepository(private val api: ApiService = ApiClient.api) {
    suspend fun loadDue(): Result<ReviewDueResponse> = call { api.getDueReviews() }

    suspend fun answer(request: ReviewAnswerRequest): Result<ReviewAnswerResponse> = call { api.answerReview(request) }

    private inline fun <T> call(block: () -> Response<T>): Result<T> = try {
        val response = block()
        val body = response.body()
        if (response.isSuccessful && body != null) Result.success(body) else Result.failure(HttpException(response))
    } catch (e: CancellationException) {
        throw e
    } catch (e: Exception) {
        Result.failure(e)
    }
}
