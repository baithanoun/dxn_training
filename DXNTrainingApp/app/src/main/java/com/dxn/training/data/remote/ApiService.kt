package com.dxn.training.data.remote

import com.dxn.training.data.model.MemberStatus
import com.dxn.training.data.model.TeamMember
import com.dxn.training.data.model.UserProgress
import com.dxn.training.data.model.SectionProgress
import com.dxn.training.data.model.TeamSection
import com.dxn.training.data.model.TeamMeeting
import okhttp3.MultipartBody
import retrofit2.Response
import retrofit2.http.*

// ===================  الطلبات والاستجابات  ===================

data class AnswerDto(
    val roundId: String,
    val optionId: String? = null,
    val orderedOptionIds: List<String>? = null
)

data class LevelCompletionRequest(
    val answers: List<AnswerDto>,
    /** Lets the server recognise a resend and answer it without counting it twice. */
    val attemptId: String? = null
)

data class LevelCompletionResponse(
    val success: Boolean,
    val score: Int = 0,
    val passed: Boolean = false,
    val xpAwarded: Int = 0,
    val totalXp: Int = 0,
    val currentStreak: Int = 0,
    val certificateIssued: Boolean = false,
    val certificateTitle: String? = null,
    val certificateId: String? = null
)

data class LoginRequest(
    val login: String,
    val password: String
)

data class DeleteAccountRequest(
    val password: String
)

data class RegisterRequest(
    val fullName: String,
    val email: String? = null,
    val phone: String? = null,
    val password: String,
    val dxnId: String? = null,
    val gender: String,
    val leaderDxnId: String? = null,
    val joinCode: String? = null,
    val acceptTerms: Boolean = false
)

data class AuthResponse(
    val token: String,
    val user: UserProfileResponse
)

// ===================  الفريق والأحداث  ===================

data class ChatMessageResponse(
    val id: String,
    val senderId: String,
    val body: String,
    val sentAt: String? = null,
    val readAt: String? = null,
    val mine: Boolean = false
)

data class ChatConversationResponse(
    val userId: String,
    val name: String,
    val isLeader: Boolean = false,
    val unreadCount: Int = 0,
    val lastMessage: ChatMessageResponse? = null
)

data class LeaderTeamMemberResponse(
    val id: String,
    val name: String,
    val progressPercent: Int = 0,
    val lastActiveDays: Int = 0,
    val status: String = "INACTIVE",
    val badges: List<String> = emptyList(),
    val sections: List<LeaderTeamSectionResponse> = emptyList()
) {
    fun toDomain(): TeamMember = TeamMember(
        id = id,
        name = name,
        progressPercent = progressPercent,
        lastActiveDays = lastActiveDays,
        status = try {
            MemberStatus.valueOf(status.uppercase())
        } catch (e: IllegalArgumentException) {
            MemberStatus.INACTIVE
        },
        badges = badges,
        sections = sections.map { it.toDomain() }
    )
}

data class LeaderTeamSectionResponse(
    val title: String = "",
    val completedLevels: Int = 0,
    val totalLevels: Int = 0,
    val certificate: Boolean = false
) {
    fun toDomain(): TeamSection = TeamSection(
        title = title,
        completedLevels = completedLevels,
        totalLevels = totalLevels,
        certificate = certificate
    )
}

data class TeamMeetingResponse(
    val id: String,
    val title: String,
    val scheduledAt: String,
    val meetUrl: String,
    val recordingUrl: String? = null,
    val status: String = "upcoming"
) {
    fun toDomain(): TeamMeeting = TeamMeeting(
        id = id,
        title = title,
        scheduledAt = scheduledAt,
        meetUrl = meetUrl,
        recordingUrl = recordingUrl,
        status = status
    )
}

data class CreateTeamMeetingRequest(
    val title: String,
    val scheduledAt: String,
    val meetUrl: String
)

data class UpdateTeamMeetingRequest(
    val title: String? = null,
    val scheduledAt: String? = null,
    val meetUrl: String? = null,
    val recordingUrl: String? = null
)

data class AnalyticsEventRequest(
    val eventName: String,
    val levelId: String? = null,
    val payload: Map<String, Any?>? = null
)

data class AnalyticsEventsBatchRequest(
    val events: List<AnalyticsEventRequest>
)

data class AnalyticsEventsAcceptedResponse(
    val accepted: Int = 0
)

data class UserProfileResponse(
    val id: String,
    val fullName: String,
    val email: String? = null,
    val phone: String? = null,
    val dxnId: String? = null,
    val role: String,
    val gender: String? = null,
    val totalXp: Int = 0,
    val currentStreak: Int = 0,
    val hearts: Int = 3,
    val gems: Int = 0,
    val tenantCode: String? = null,
    val badges: List<String> = emptyList(),
    /** True after an admin issued a temporary password; the app asks for a new one before continuing. */
    val mustChangePassword: Boolean = false
)

data class ChangePasswordRequest(val currentPassword: String? = null, val newPassword: String)

// ===================  �?�?�?�?�?�? �?�?�� �?�?�?�?�?�?  ===================

data class TeamConversationResponse(
    val id: String,
    val participantId: String,
    val participantName: String?,
    val participantRole: String?,
    val lastMessage: String?,
    val lastMessageAt: String?,
    val unreadCount: Int = 0
)

data class TeamMessageResponse(
    val id: String,
    val senderId: String,
    val senderName: String?,
    val senderRole: String?,
    val body: String,
    val createdAt: String,
    val readAt: String? = null
)

data class TeamMessagesPageResponse(
    val data: List<TeamMessageResponse> = emptyList(),
    val meta: TeamMessagesMetaResponse = TeamMessagesMetaResponse()
)

data class TeamMessagesMetaResponse(
    val currentPage: Int = 1,
    val perPage: Int = 50,
    val total: Int = 0,
    val lastPage: Int = 1
)

data class StartConversationRequest(
    val participantId: String
)

data class SendMessageRequest(
    val body: String
)

// ===================  المراجعة  ===================

data class ReviewDueResponse(val dueCount: Int = 0, val items: List<ReviewItemResponse>? = null)

data class ReviewItemResponse(
    val roundId: String,
    val levelType: String,
    val skillTitle: String,
    val prompt: String,
    val options: List<ReviewOptionResponse>? = null
)

data class ReviewOptionResponse(val id: String, val text: String)

data class ReviewAnswerRequest(
    val roundId: String,
    val optionId: String? = null,
    val orderedOptionIds: List<String>? = null
)

data class ReviewAnswerResponse(
    val correct: Boolean,
    /** The right options, or the whole right order for order_sequence. */
    val correctOptionIds: List<String>? = null,
    val feedback: String? = null,
    /** Null once the question is mastered. */
    val nextReviewAt: String? = null
)

// ===================  API Interface  ===================

interface ApiService {

    // ===================  المصادقة  ===================

    @POST("api/auth/login")
    suspend fun login(@Body request: LoginRequest): Response<AuthResponse>

    @POST("api/auth/register")
    suspend fun register(@Body request: RegisterRequest): Response<AuthResponse>

    /** Explicit token: during a forced change the session is not stored yet. */
    @POST("api/auth/change-password")
    suspend fun changePassword(
        @Header("Authorization") bearer: String,
        @Body request: ChangePasswordRequest
    ): Response<okhttp3.ResponseBody>

    @POST("api/auth/logout")
    suspend fun logout(): Response<Unit>

    @HTTP(method = "DELETE", path = "api/account")
    suspend fun deleteAccount(@Body request: DeleteAccountRequest): Response<Unit>

    // ===================  إعدادات التطبيق العامة  ===================

    @GET("api/app/config")
    suspend fun getAppConfig(@Query("team") team: String? = null): Response<AppConfigResponse>

    // ===================  المحتوى  ===================

    /**
     * جلب شجرة المحتوى الكاملة (الأقسام والمهارات والمستويات).
     */
    @GET("api/sections/tree")
    suspend fun getSectionsTree(): Response<List<SectionResponse>>

    /**
     * جلب تقدم المستخدم في المستويات.
     */
    @GET("api/users/{userId}/progress")
    suspend fun getUserProgress(
        @Path("userId") userId: String
    ): Response<Map<String, UserProgressResponse>>

    /**
     * جلب تقدم المستخدم في الأقسام والشهادات.
     */
    @GET("api/users/{userId}/sections-progress")
    suspend fun getSectionProgress(
        @Path("userId") userId: String
    ): Response<Map<String, SectionProgressResponse>>

    /**
     * تسجيل إكمال مستوى.
     */
    @POST("api/levels/{levelId}/complete")
    suspend fun completeLevel(
        @Path("levelId") levelId: String,
        @Body request: LevelCompletionRequest
    ): Response<LevelCompletionResponse>

    /**
     * جلب بيانات المستخدم.
     */
    @GET("api/users/{userId}/profile")
    suspend fun getUserProfile(
        @Path("userId") userId: String
    ): Response<UserProfileResponse>

    /**
     * أعضاء فريق القائد (للقادة فقط).
     */
    /** Leader edits a direct member: only the keys sent are changed. */
    @PUT("api/leader/members/{id}")
    suspend fun updateMember(@Path("id") id: String, @Body body: Map<String, String>): Response<okhttp3.ResponseBody>

    @POST("api/leader/members/{id}/password")
    suspend fun setMemberPassword(@Path("id") id: String, @Body body: Map<String, String>): Response<okhttp3.ResponseBody>

    @GET("api/review/due")
    suspend fun getDueReviews(): Response<ReviewDueResponse>

    @POST("api/review/answers")
    suspend fun answerReview(@Body request: ReviewAnswerRequest): Response<ReviewAnswerResponse>

    @GET("api/leader/team")
    suspend fun getLeaderTeam(): Response<List<LeaderTeamMemberResponse>>

    /**
     * إرسال دفعة أحداث من العميل. الأسماء المسموحة فقط هي التي تُرسَل.
     */
    @POST("api/events")
    suspend fun sendEvents(
        @Body request: AnalyticsEventsBatchRequest
    ): Response<AnalyticsEventsAcceptedResponse>

    // Team chat endpoints.
    @GET("api/team/conversations")
    suspend fun getTeamConversations(): Response<List<TeamConversationResponse>>

    @POST("api/team/conversations")
    suspend fun startTeamConversation(
        @Body request: StartConversationRequest
    ): Response<TeamConversationResponse>

    @GET("api/team/conversations/{conversationId}/messages")
    suspend fun getTeamMessages(
        @Path("conversationId") conversationId: String
    ): Response<TeamMessagesPageResponse>

    @POST("api/team/conversations/{conversationId}/read")
    suspend fun markTeamConversationRead(@Path("conversationId") conversationId: String): Response<Unit>

    @POST("api/team/conversations/{conversationId}/messages")
    suspend fun sendTeamMessage(
        @Path("conversationId") conversationId: String,
        @Body request: SendMessageRequest
    ): Response<TeamMessageResponse>

    // Team meetings (Google Meet) endpoints.
    @GET("api/team/meetings")
    suspend fun getTeamMeetings(): Response<List<TeamMeetingResponse>>

    @POST("api/team/meetings")
    suspend fun createTeamMeeting(
        @Body request: CreateTeamMeetingRequest
    ): Response<TeamMeetingResponse>

    @PUT("api/team/meetings/{id}")
    suspend fun updateTeamMeeting(
        @Path("id") id: String,
        @Body request: UpdateTeamMeetingRequest
    ): Response<TeamMeetingResponse>

    @DELETE("api/team/meetings/{id}")
    suspend fun deleteTeamMeeting(
        @Path("id") id: String
    ): Response<Unit>

    @Multipart
    @POST("api/team/meetings/{id}/recording")
    suspend fun uploadMeetingRecording(
        @Path("id") id: String,
        @Part file: MultipartBody.Part
    ): Response<TeamMeetingResponse>
}
