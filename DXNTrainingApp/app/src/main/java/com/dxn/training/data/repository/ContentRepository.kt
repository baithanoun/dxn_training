package com.dxn.training.data.repository

import com.dxn.training.notify.Reminders
import android.util.Log
import com.dxn.training.data.local.ContentCache
import com.dxn.training.data.local.SessionStore
import com.dxn.training.data.model.*
import com.dxn.training.data.remote.ApiClient
import com.dxn.training.data.remote.ApiService
import com.dxn.training.data.remote.AnswerDto
import com.dxn.training.data.remote.LevelCompletionRequest
import com.dxn.training.data.remote.LevelCompletionResponse
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.*
import kotlinx.coroutines.withContext
import org.json.JSONObject

private const val TAG = "ContentRepository"

sealed class CompletionResult {
    data class Ok(val response: LevelCompletionResponse) : CompletionResult()
    data class Locked(val message: String) : CompletionResult()
    object Offline : CompletionResult()
    data class Failed(val message: String) : CompletionResult()
}

/** Next level within the same skill after [levelId] (by orderIndex); null at the skill end. */
fun findNextLevel(sections: List<Section>, levelId: String): Level? {
    val skill = sections.flatMap { it.skills }.find { s -> s.levels.any { it.id == levelId } } ?: return null
    val current = skill.levels.find { it.id == levelId } ?: return null
    return skill.levels.filter { it.orderIndex > current.orderIndex }.minByOrNull { it.orderIndex }
}

class ContentRepository private constructor(
    private val api: ApiService,
    private val sessionStore: SessionStore?,
    private val userRepository: UserRepository,
    private val contentCache: ContentCache? = null
) {
    companion object {
        @Volatile
        private var instance: ContentRepository? = null

        fun getInstance(
            api: ApiService? = null,
            sessionStore: SessionStore? = ApiClient.getSessionStore(),
            userRepository: UserRepository? = null,
            contentCache: ContentCache? = null
        ): ContentRepository {
            return instance ?: synchronized(this) {
                instance ?: ContentRepository(
                    api = api ?: ApiClient.api,
                    sessionStore = sessionStore ?: ApiClient.getSessionStore(),
                    userRepository = userRepository ?: UserRepository(),
                    contentCache = contentCache
                ).also { instance = it }
            }
        }
    }

    // ===================  الحالة الداخلية  ===================

    // No demo fallback: MockData is DXN content and must never show for another tenant.
    private val _sections = MutableStateFlow(emptyList<Section>())
    val sections: StateFlow<List<Section>> = _sections.asStateFlow()

    // التقدّم وحالات الأقسام مصدرهما السيرفر فقط؛ لا حساب محلي للفتح أو الشهادات.
    private val _progress = MutableStateFlow(emptyMap<String, UserProgress>())
    val progress: StateFlow<Map<String, UserProgress>> = _progress.asStateFlow()

    private val _sectionProgress = MutableStateFlow(emptyMap<String, SectionProgress>())
    val sectionProgress: StateFlow<Map<String, SectionProgress>> = _sectionProgress.asStateFlow()

    private val _isLoading = MutableStateFlow(false)
    val isLoading: StateFlow<Boolean> = _isLoading.asStateFlow()

    private val _lastError = MutableStateFlow<String?>(null)
    val lastError: StateFlow<String?> = _lastError.asStateFlow()

    private val _loadedFromNetwork = MutableStateFlow(false)
    val loadedFromNetwork: StateFlow<Boolean> = _loadedFromNetwork.asStateFlow()

    private val _currentUserId = MutableStateFlow("")
    val currentUserId: StateFlow<String> = _currentUserId.asStateFlow()

    // ===================  قراءة المحتوى  ===================

    fun getSections(): List<Section> = _sections.value

    fun getLevel(levelId: String): Level? {
        return _sections.value.flatMap { it.skills }.flatMap { it.levels }.find { it.id == levelId }
    }

    fun findSectionForLevel(levelId: String): Section? {
        return _sections.value.find { it.skills.any { s -> s.levels.any { l -> l.id == levelId } } }
    }

    fun findSkillForLevel(levelId: String): Skill? {
        return findSectionForLevel(levelId)?.skills?.find { it.levels.any { l -> l.id == levelId } }
    }

    /** The level that follows [levelId] inside its skill (lesson -> exercises -> result). */
    fun nextLevel(levelId: String): Level? = findNextLevel(_sections.value, levelId)

    fun getProgress(levelId: String): UserProgress {
        return _progress.value[levelId]
            ?: UserProgress(_currentUserId.value, levelId, LevelStatus.LOCKED)
    }

    fun getSectionProgress(sectionId: String): SectionProgress {
        return _sectionProgress.value[sectionId]
            ?: SectionProgress(_currentUserId.value, sectionId, SectionStatus.LOCKED)
    }

    // ===================  تحميل البيانات من السيرفر  ===================

    /**
     * تحميل شجرة المحتوى وتقدّم المستخدم من السيرفر. عند فشل الشجرة تبقى البيانات
     * المحلية للعرض فقط، وتُعرض لافتة "وضع غير متصل" في الواجهة.
     * @return true إذا نجح تحميل الأقسام على الأقل.
     */
    suspend fun loadContent(userId: String): Boolean {
        _currentUserId.value = userId
        _isLoading.value = true
        _lastError.value = null
        _loadedFromNetwork.value = false

        var sectionsLoadedFromNetwork = false

        try {
            // 1) الأقسام
            val sectionsResponse = api.getSectionsTree()
            if (sectionsResponse.isSuccessful) {
                val body = sectionsResponse.body()
                if (body != null) {
                    // An empty tree is valid (a new tenant with no published content yet).
                    val sections = body.map { it.toDomain() }
                    _sections.value = sections
                    sectionsLoadedFromNetwork = true
                    withContext(Dispatchers.IO) { contentCache?.save(sections) }
                }
            } else {
                Log.w(TAG, "getSectionsTree failed with HTTP ${sectionsResponse.code()}")
                _lastError.value = loadCachedSections()
                    ?: "خطأ في الخادم (${sectionsResponse.code()}). حاول مرة أخرى."
            }

            // 2) تقدم المستويات — استبدال كامل بحالة السيرفر
            val progressResponse = api.getUserProgress(userId)
            if (progressResponse.isSuccessful) {
                val body = progressResponse.body()
                if (body != null) {
                    _progress.value = body.mapValues { (levelId, response) ->
                        response.toDomain(levelId, userId)
                    }
                }
            } else {
                logError("getUserProgress", progressResponse.code())
            }

            // 3) تقدم الأقسام والشهادات — استبدال كامل بحالة السيرفر
            val sectionProgressResponse = api.getSectionProgress(userId)
            if (sectionProgressResponse.isSuccessful) {
                val body = sectionProgressResponse.body()
                if (body != null) {
                    _sectionProgress.value = body.mapValues { (sectionId, response) ->
                        response.toDomain(sectionId, userId)
                    }
                }
            } else {
                logError("getSectionProgress", sectionProgressResponse.code())
            }
        } catch (e: CancellationException) {
            throw e
        } catch (e: Exception) {
            Log.e(TAG, "Network error while loading content", e)
            _lastError.value = loadCachedSections()
                ?: "تعذر الاتصال بالخادم. تحقق من الإنترنت وحاول مرة أخرى."
        } finally {
            _isLoading.value = false
        }

        _loadedFromNetwork.value = sectionsLoadedFromNetwork
        return sectionsLoadedFromNetwork
    }

    suspend fun refreshAll(userId: String): Boolean = loadContent(userId)

    /** Drops cached content (used when the tenant changes at login). */
    fun clearCache() {
        contentCache?.clear()
        _sections.value = emptyList()
        _progress.value = emptyMap()
        _sectionProgress.value = emptyMap()
    }

    // ===================  مزامنة السيرفر  ===================

    /**
     * إرسال إجابات المستوى إلى السيرفر. النتيجة والXP والشهادة كلها من الاستجابة؛
     * لا يُحدَّث أي تقدّم محلي قبل نجاح الطلب.
     */
    suspend fun submitLevelCompletion(
        levelId: String,
        answers: List<AnswerDto>
    ): CompletionResult {
        val userId = sessionStore?.session?.first()?.userId ?: return CompletionResult.Offline
        _currentUserId.value = userId
        return try {
            val response = api.completeLevel(levelId, LevelCompletionRequest(answers))
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success) {
                    userRepository.applyCompletionResult(body)
                    Reminders.markActiveToday()
                    refreshAll(userId)
                    CompletionResult.Ok(body)
                } else {
                    CompletionResult.Failed("تعذر حفظ النتيجة")
                }
            } else {
                val raw = response.errorBody()?.string()
                when (response.code()) {
                    409 -> CompletionResult.Locked(errorMessage(raw) ?: "المستوى مقفل")
                    422 -> CompletionResult.Failed(errorMessage(raw) ?: "بيانات غير صالحة")
                    else -> {
                        logError("completeLevel", response.code())
                        CompletionResult.Failed("خطأ في الخادم (${response.code()})")
                    }
                }
            }
        } catch (e: CancellationException) {
            throw e
        } catch (e: Exception) {
            Log.e(TAG, "Network error while completing level", e)
            CompletionResult.Offline
        }
    }

    // ===================  مساعدون  ===================

    /**
     * يعرض آخر محتوى ناجح محفوظ على القرص عند انقطاع الشبكة.
     * @return رسالة للمستخدم، أو null إن لم يوجد كاش فيُستخدم المحتوى التجريبي.
     */
    private suspend fun loadCachedSections(): String? {
        val cached = withContext(Dispatchers.IO) { contentCache?.load() } ?: return null
        _sections.value = cached

        return "تعذر الاتصال بالخادم. يُعرض آخر محتوى تم تحميله."
    }

    private fun logError(endpoint: String, code: Int) {
        Log.w(TAG, "$endpoint failed with HTTP $code")
        _lastError.value = "خطأ في الخادم ($code). يُعرض المحتوى المحلي."
    }

    private fun errorMessage(raw: String?): String? {
        if (raw.isNullOrBlank()) return null
        return try {
            JSONObject(raw).optString("message").takeIf { it.isNotBlank() } ?: raw
        } catch (e: Exception) {
            raw
        }
    }
}
