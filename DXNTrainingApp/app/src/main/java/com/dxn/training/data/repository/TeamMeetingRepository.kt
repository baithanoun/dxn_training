package com.dxn.training.data.repository

import com.dxn.training.data.model.TeamMeeting
import com.dxn.training.data.remote.ApiClient
import com.dxn.training.data.remote.ApiService
import com.dxn.training.data.remote.CreateTeamMeetingRequest
import com.dxn.training.data.remote.UpdateTeamMeetingRequest
import kotlinx.coroutines.CancellationException
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.asRequestBody
import retrofit2.HttpException
import java.io.File

class TeamMeetingRepository(
    private val api: ApiService = ApiClient.api
) {
    suspend fun loadMeetings(): Result<List<TeamMeeting>> = guard {
        val response = api.getTeamMeetings()
        if (response.isSuccessful) {
            Result.success(response.body().orEmpty().map { it.toDomain() })
        } else {
            Result.failure(HttpException(response))
        }
    }

    suspend fun createMeeting(title: String, scheduledAtIso: String, meetUrl: String): Result<TeamMeeting> = guard {
        val response = api.createTeamMeeting(CreateTeamMeetingRequest(title, scheduledAtIso, meetUrl))
        if (response.isSuccessful) {
            Result.success(response.body()!!.toDomain())
        } else {
            Result.failure(HttpException(response))
        }
    }

    suspend fun setRecordingLink(meetingId: String, recordingUrl: String): Result<TeamMeeting> = guard {
        val response = api.updateTeamMeeting(meetingId, UpdateTeamMeetingRequest(recordingUrl = recordingUrl))
        if (response.isSuccessful) {
            Result.success(response.body()!!.toDomain())
        } else {
            Result.failure(HttpException(response))
        }
    }

    suspend fun deleteMeeting(meetingId: String): Result<Unit> = guard {
        val response = api.deleteTeamMeeting(meetingId)
        if (response.isSuccessful) {
            Result.success(Unit)
        } else {
            Result.failure(HttpException(response))
        }
    }

    suspend fun uploadRecording(meetingId: String, file: File): Result<TeamMeeting> = guard {
        val part = MultipartBody.Part.createFormData(
            "file",
            file.name,
            file.asRequestBody("video/*".toMediaTypeOrNull())
        )
        val response = api.uploadMeetingRecording(meetingId, part)
        if (response.isSuccessful) {
            Result.success(response.body()!!.toDomain())
        } else {
            Result.failure(HttpException(response))
        }
    }

    private inline fun <T> guard(block: () -> Result<T>): Result<T> {
        return try {
            block()
        } catch (e: CancellationException) {
            throw e
        } catch (e: Exception) {
            Result.failure(e)
        }
    }
}
