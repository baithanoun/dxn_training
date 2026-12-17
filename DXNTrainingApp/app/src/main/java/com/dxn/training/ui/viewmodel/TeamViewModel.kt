package com.dxn.training.ui.viewmodel

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.dxn.training.data.model.TeamMember
import com.dxn.training.data.model.UserProgress
import com.dxn.training.data.repository.TeamRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

class TeamViewModel(
    private val teamRepository: TeamRepository = TeamRepository()
) : ViewModel() {
    private val _members = MutableStateFlow<List<TeamMember>>(emptyList())
    val members: StateFlow<List<TeamMember>> = _members.asStateFlow()

    private val _isLoading = MutableStateFlow(false)
    val isLoading: StateFlow<Boolean> = _isLoading.asStateFlow()

    private val _error = MutableStateFlow<String?>(null)
    val error: StateFlow<String?> = _error.asStateFlow()

    private val _grades = MutableStateFlow<Map<String, UserProgress>>(emptyMap())
    val grades: StateFlow<Map<String, UserProgress>> = _grades.asStateFlow()

    fun load() {
        viewModelScope.launch {
            _isLoading.value = true
            _error.value = null
            try {
                val result = teamRepository.load()
                result.onSuccess { _members.value = it }
                result.onFailure {
                    _members.value = emptyList()
                    _error.value = "تعذر تحميل الفريق"
                }
            } finally {
                _isLoading.value = false
            }
        }
    }

    /** Result line shown under the member's edit buttons. */
    private val _notice = MutableStateFlow<String?>(null)
    val notice: StateFlow<String?> = _notice.asStateFlow()

    fun clearNotice() { _notice.value = null }

    fun editMember(id: String, fullName: String, email: String, phone: String) {
        val fields = buildMap {
            if (fullName.isNotBlank()) put("fullName", fullName.trim())
            if (email.isNotBlank()) put("email", email.trim())
            if (phone.isNotBlank()) put("phone", phone.trim())
        }
        if (fields.isEmpty()) return
        viewModelScope.launch {
            val error = teamRepository.updateMember(id, fields)
            _notice.value = error ?: "✔ تم حفظ بيانات العضو"
            if (error == null) load()
        }
    }

    fun setMemberPassword(id: String, password: String) {
        if (password.length < 8) { _notice.value = "كلمة المرور 8 أحرف على الأقل"; return }
        viewModelScope.launch {
            val error = teamRepository.setMemberPassword(id, password)
            _notice.value = error ?: "✔ تم تعيين كلمة المرور. سيُطلب من العضو تغييرها عند الدخول."
        }
    }

    fun loadGrades(memberId: String) {
        viewModelScope.launch {
            _grades.value = emptyMap()
            teamRepository.loadGrades(memberId)
                .onSuccess { _grades.value = it }
                .onFailure { _grades.value = emptyMap() }
        }
    }
}
