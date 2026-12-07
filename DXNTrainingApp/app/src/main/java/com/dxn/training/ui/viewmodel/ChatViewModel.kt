package com.dxn.training.ui.viewmodel

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.dxn.training.data.remote.ChatConversationResponse
import com.dxn.training.data.remote.ChatMessageResponse
import com.dxn.training.data.repository.ChatRepository
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch

/** Merges a fetched page into the current thread: no duplicates, oldest first. */
internal fun mergeMessages(current: List<ChatMessageResponse>, incoming: List<ChatMessageResponse>): List<ChatMessageResponse> =
    (current + incoming).associateBy { it.id }.values.sortedBy { it.id.toLongOrNull() ?: Long.MAX_VALUE }

class ChatViewModel(
    private val repository: ChatRepository = ChatRepository()
) : ViewModel() {
    private val _conversations = MutableStateFlow<List<ChatConversationResponse>>(emptyList())
    val conversations: StateFlow<List<ChatConversationResponse>> = _conversations.asStateFlow()

    private val _messages = MutableStateFlow<List<ChatMessageResponse>>(emptyList())
    val messages: StateFlow<List<ChatMessageResponse>> = _messages.asStateFlow()

    private val _isLoading = MutableStateFlow(false)
    val isLoading: StateFlow<Boolean> = _isLoading.asStateFlow()

    private val _isSending = MutableStateFlow(false)
    val isSending: StateFlow<Boolean> = _isSending.asStateFlow()

    private val _error = MutableStateFlow<String?>(null)
    val error: StateFlow<String?> = _error.asStateFlow()

    private var openUserId: String? = null
    private var pollJob: Job? = null

    fun loadConversations() {
        viewModelScope.launch {
            _isLoading.value = _conversations.value.isEmpty()
            repository.conversations()
                .onSuccess { _conversations.value = it; _error.value = null }
                .onFailure { _error.value = "تعذر تحميل المحادثات" }
            _isLoading.value = false
        }
    }

    /** Opens a thread and refreshes it every few seconds while the screen is visible. */
    fun open(userId: String) {
        if (openUserId != userId) _messages.value = emptyList()
        openUserId = userId
        _error.value = null
        if (_conversations.value.isEmpty()) loadConversations() // header name when opened from member details
        pollJob?.cancel()
        pollJob = viewModelScope.launch {
            // shortcut: polling while the chat is open, no push; move to FCM if delay or battery becomes an issue.
            while (isActive) {
                refresh(userId)
                delay(POLL_MS)
            }
        }
    }

    fun close() {
        pollJob?.cancel()
        pollJob = null
        openUserId = null
        loadConversations()
    }

    private suspend fun refresh(userId: String) {
        repository.messages(userId)
            .onSuccess { page ->
                if (openUserId != userId) return
                val hadUnread = page.any { !it.mine && it.readAt == null }
                _messages.value = mergeMessages(_messages.value, page)
                if (hadUnread) repository.markRead(userId)
            }
            .onFailure { if (_messages.value.isEmpty()) _error.value = "تعذر تحميل الرسائل" }
    }

    fun send(userId: String, text: String, onSent: () -> Unit) {
        val body = text.trim()
        if (body.isEmpty() || body.length > MAX_LENGTH || _isSending.value) return
        viewModelScope.launch {
            _isSending.value = true
            repository.send(userId, body)
                .onSuccess {
                    _messages.value = mergeMessages(_messages.value, listOf(it))
                    _error.value = null
                    onSent()
                }
                .onFailure { _error.value = "تعذر إرسال الرسالة" }
            _isSending.value = false
        }
    }

    companion object {
        const val MAX_LENGTH = 2000
        private const val POLL_MS = 5_000L
    }
}
