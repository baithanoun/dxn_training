package com.dxn.training.ui.viewmodel

import com.dxn.training.notify.Reminders
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.dxn.training.data.model.TeamMeeting
import com.dxn.training.data.repository.TeamMeetingRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import java.io.File

class TeamMeetingViewModel(
    private val repository: TeamMeetingRepository = TeamMeetingRepository()
) : ViewModel() {
    private val _meetings = MutableStateFlow<List<TeamMeeting>>(emptyList())
    val meetings: StateFlow<List<TeamMeeting>> = _meetings.asStateFlow()

    private val _isLoading = MutableStateFlow(false)
    val isLoading: StateFlow<Boolean> = _isLoading.asStateFlow()

    private val _isBusy = MutableStateFlow(false)
    val isBusy: StateFlow<Boolean> = _isBusy.asStateFlow()

    private val _error = MutableStateFlow<String?>(null)
    val error: StateFlow<String?> = _error.asStateFlow()

    fun load() {
        viewModelScope.launch {
            _isLoading.value = true
            _error.value = null
            repository.loadMeetings()
                .onSuccess {
                    _meetings.value = it
                    Reminders.scheduleMeetings(it)
                }
                .onFailure { _error.value = "تعذر تحميل الاجتماعات" }
            _isLoading.value = false
        }
    }

    fun create(title: String, scheduledAtIso: String, meetUrl: String) {
        mutate("تعذر إنشاء الاجتماع") {
            repository.createMeeting(title, scheduledAtIso, meetUrl)
        }
    }

    fun setRecordingLink(meetingId: String, recordingUrl: String) {
        mutate("تعذر حفظ رابط التسجيل") {
            repository.setRecordingLink(meetingId, recordingUrl)
        }
    }

    fun uploadRecording(meetingId: String, file: File) {
        mutate("تعذر رفع ملف التسجيل") {
            repository.uploadRecording(meetingId, file)
        }
    }

    fun delete(meetingId: String) {
        viewModelScope.launch {
            _isBusy.value = true
            _error.value = null
            repository.deleteMeeting(meetingId)
                .onSuccess { load() }
                .onFailure { _error.value = "تعذر حذف الاجتماع" }
            _isBusy.value = false
        }
    }

    private inline fun mutate(errorMessage: String, crossinline block: suspend () -> Result<TeamMeeting>) {
        viewModelScope.launch {
            _isBusy.value = true
            _error.value = null
            block()
                .onSuccess { load() }
                .onFailure { _error.value = errorMessage }
            _isBusy.value = false
        }
    }
}
