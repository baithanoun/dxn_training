package com.dxn.training.ui.viewmodel

import com.dxn.training.data.remote.UserProfileResponse
import com.dxn.training.data.remote.ChangePasswordRequest
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.dxn.training.data.local.Session
import com.dxn.training.data.local.SessionStore
import com.dxn.training.data.remote.ApiClient
import com.dxn.training.data.remote.ApiService
import com.dxn.training.data.remote.AuthResponse
import com.dxn.training.data.remote.LoginRequest
import com.dxn.training.data.remote.RegisterRequest
import com.dxn.training.data.repository.AppConfigRepository
import com.dxn.training.data.repository.ContentRepository
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.SharingStarted
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.flow.stateIn
import kotlinx.coroutines.launch
import org.json.JSONObject
import retrofit2.Response

sealed class AuthUiState {
    object Idle : AuthUiState()
    object Loading : AuthUiState()
    /** [field] is the request key the server rejected (422), shown under that input. */
    /** [fields] holds every field error from the server so the form can mark them all at once. */
    data class Error(val message: String, val field: String? = null, val fields: Map<String, String> = emptyMap()) : AuthUiState()
    object LoggedIn : AuthUiState()
    /** Signed in with an admin-issued temporary password: a new password is required first. */
    data class MustChangePassword(val token: String, val user: UserProfileResponse, val error: String? = null) : AuthUiState()
}

class AuthViewModel(
    private val api: ApiService,
    private val sessionStore: SessionStore,
    private val appConfigRepository: AppConfigRepository? = null,
    private val contentRepository: ContentRepository? = null
) : ViewModel() {

    private val _state = MutableStateFlow<AuthUiState>(AuthUiState.Idle)
    val state: StateFlow<AuthUiState> = _state.asStateFlow()

    val session: StateFlow<Session?> = sessionStore.session.stateIn(
        scope = viewModelScope,
        started = SharingStarted.Eagerly,
        initialValue = null
    )

    init {
        viewModelScope.launch {
            sessionStore.session.collect { saved ->
                if (saved != null) {
                    _state.value = AuthUiState.LoggedIn
                } else if (_state.value !is AuthUiState.Idle && _state.value !is AuthUiState.Loading) {
                    _state.value = AuthUiState.Idle
                }
            }
        }
        viewModelScope.launch {
            ApiClient.logoutEvents.collect { _state.value = AuthUiState.Idle }
        }
    }

    fun login(login: String, password: String) {
        viewModelScope.launch {
            _state.value = AuthUiState.Loading
            try {
                handleAuth(api.login(LoginRequest(login.trim(), password)), "تعذر تسجيل الدخول")
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                _state.value = AuthUiState.Error("تعذر الاتصال بالخادم")
            }
        }
    }

    fun setNewPassword(newPassword: String, confirm: String) {
        val pending = _state.value as? AuthUiState.MustChangePassword ?: return
        when {
            newPassword.length < 8 -> { _state.value = pending.copy(error = "كلمة المرور 8 أحرف على الأقل"); return }
            newPassword != confirm -> { _state.value = pending.copy(error = "كلمتا المرور غير متطابقتين"); return }
        }
        viewModelScope.launch {
            try {
                val response = api.changePassword("Bearer ${pending.token}", ChangePasswordRequest(newPassword = newPassword))
                if (response.isSuccessful) {
                    sessionStore.save(pending.token, pending.user.id, pending.user.role, pending.user.gender)
                    syncTenantCode(pending.user.tenantCode)
                    _state.value = AuthUiState.LoggedIn
                } else {
                    val (_, message) = errorMessage(response.errorBody()?.string())
                    _state.value = pending.copy(error = message ?: "تعذر تغيير كلمة المرور")
                }
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                _state.value = pending.copy(error = "تعذر الاتصال بالخادم")
            }
        }
    }

    fun register(
        fullName: String,
        contact: String,
        password: String,
        dxnId: String,
        leaderDxnId: String,
        gender: String,
        acceptTerms: Boolean = false,
        joinCode: String = ""
    ) {
        viewModelScope.launch {
            _state.value = AuthUiState.Loading
            try {
                val value = contact.trim()
                val isEmail = value.contains("@")
                val response = api.register(
                    RegisterRequest(
                        fullName = fullName.trim(),
                        email = if (isEmail) value else null,
                        phone = if (isEmail) null else value,
                        password = password,
                        dxnId = dxnId.trim().takeIf { it.isNotEmpty() },
                        gender = gender,
                        leaderDxnId = leaderDxnId.trim().takeIf { it.isNotEmpty() },
                        acceptTerms = acceptTerms,
                        joinCode = joinCode.trim().lowercase().takeIf { it.isNotEmpty() }
                    )
                )
                handleAuth(response, "تعذر إنشاء الحساب")
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                _state.value = AuthUiState.Error("تعذر الاتصال بالخادم")
            }
        }
    }

    suspend fun currentUserId(): String? = sessionStore.session.first()?.userId

    fun logout() {
        viewModelScope.launch {
            try {
                api.logout()
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                // الإلغاء المحلي يبقى مضموناً حتى لو تعذّر الاتصال بالخادم.
            }
            sessionStore.clear()
            _state.value = AuthUiState.Idle
        }
    }

    private suspend fun handleAuth(response: Response<AuthResponse>, fallback: String) {
        if (response.isSuccessful) {
            val body = response.body()
            if (body != null && body.user.mustChangePassword) {
                // Keep the session out of storage until the new password is set.
                _state.value = AuthUiState.MustChangePassword(body.token, body.user)
            } else if (body != null) {
                sessionStore.save(body.token, body.user.id, body.user.role, body.user.gender)
                syncTenantCode(body.user.tenantCode)
                _state.value = AuthUiState.LoggedIn
            } else {
                _state.value = AuthUiState.Error("تعذر الاتصال بالخادم")
            }
        } else {
            val raw = response.errorBody()?.string()
            val (field, message) = errorMessage(raw)
            _state.value = AuthUiState.Error(message ?: fallback, field, fieldErrors(raw))
        }
    }

    /** Persist the signed-in user's tenant; the code survives logout on this device. */
    private suspend fun syncTenantCode(code: String?) {
        val repository = appConfigRepository ?: return
        if (repository.teamCode() != code) {
            repository.setTeamCode(code)
            contentRepository?.clearCache()
        }
    }

    private fun fieldErrors(raw: String?): Map<String, String> = try {
        val errors = JSONObject(raw ?: "").optJSONObject("errors")
        errors?.keys()?.asSequence()
            ?.mapNotNull { key -> errors.optJSONArray(key)?.optString(0)?.takeIf { it.isNotBlank() }?.let { key to it } }
            ?.toMap().orEmpty()
    } catch (e: Exception) {
        emptyMap()
    }

    private fun errorMessage(raw: String?): Pair<String?, String?> {
        if (raw.isNullOrBlank()) return null to null
        return try {
            val json = JSONObject(raw)
            val errors = json.optJSONObject("errors")
            val firstKey = errors?.keys()?.takeIf { it.hasNext() }?.next()
            val fieldMessage = firstKey?.let { key -> errors.optJSONArray(key)?.optString(0)?.takeIf { it.isNotBlank() } }
            if (fieldMessage != null) firstKey to fieldMessage
            else null to json.optString("message").takeIf { it.isNotBlank() }
        } catch (e: Exception) {
            null to null
        }
    }
}
