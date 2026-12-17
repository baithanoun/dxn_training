package com.dxn.training.data.repository

import com.dxn.training.data.model.TeamMember
import com.dxn.training.data.model.UserProgress
import com.dxn.training.data.remote.ApiClient
import com.dxn.training.data.remote.ApiService
import kotlinx.coroutines.CancellationException
import retrofit2.HttpException

class TeamRepository(
    private val api: ApiService = ApiClient.api
) {
    /** أعضاء الفريق من السيرفر فقط (القادة فقط؛ للمتدربين يعيد 403). */
    suspend fun load(): Result<List<TeamMember>> = try {
        val response = api.getLeaderTeam()
        if (response.isSuccessful) {
            Result.success(response.body().orEmpty().map { it.toDomain() })
        } else {
            Result.failure(HttpException(response))
        }
    } catch (e: CancellationException) {
        throw e
    } catch (e: Exception) {
        Result.failure(e)
    }

    /** درجات عضو الفريق من نقطة التقدم الحالية على السيرفر (القائد يملك صلاحيتها). */
    suspend fun loadGrades(memberId: String): Result<Map<String, UserProgress>> = try {
        val response = api.getUserProgress(memberId)
        if (response.isSuccessful) {
            val grades = response.body().orEmpty().mapValues { (levelId, progress) ->
                progress.toDomain(levelId, memberId)
            }
            Result.success(grades)
        } else {
            Result.failure(HttpException(response))
        }
    } catch (e: CancellationException) {
        throw e
    } catch (e: Exception) {
        Result.failure(e)
    }

    /** Returns null on success, otherwise the server's message for the leader. */
    suspend fun updateMember(id: String, fields: Map<String, String>): String? = call { api.updateMember(id, fields) }

    suspend fun setMemberPassword(id: String, password: String): String? = call { api.setMemberPassword(id, mapOf("password" to password)) }

    private suspend fun call(block: suspend () -> retrofit2.Response<okhttp3.ResponseBody>): String? = try {
        val response = block()
        if (response.isSuccessful) null else serverMessage(response.errorBody()?.string()) ?: "تعذر الحفظ"
    } catch (e: CancellationException) {
        throw e
    } catch (e: Exception) {
        "تعذر الاتصال بالخادم"
    }

    private fun serverMessage(raw: String?): String? = try {
        val json = org.json.JSONObject(raw ?: "")
        json.optJSONObject("errors")?.let { errors ->
            errors.keys().asSequence().firstNotNullOfOrNull { errors.optJSONArray(it)?.optString(0) }
        } ?: json.optString("message").takeIf { it.isNotBlank() }
    } catch (e: Exception) {
        null
    }
}
