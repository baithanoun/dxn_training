package com.dxn.training.ui.viewmodel

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.dxn.training.data.model.TeamConversation
import com.dxn.training.data.model.TeamMessage
import com.dxn.training.data.repository.TeamChatRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

class TeamChatViewModel(
    private val teamChatRepository: TeamChatRepository = TeamChatRepository()
) : ViewModel() {
    private val _conversations = MutableStateFlow<List<TeamConversation>>(emptyList())
    val conversations: StateFlow<List<TeamConversation>> = _conversations.asStateFlow()

    private val _messages = MutableStateFlow<List<TeamMessage>>(emptyList())
    val messages: StateFlow<List<TeamMessage>> = _messages.asStateFlow()

    private val _isLoading = MutableStateFlow(false)
    val isLoading: StateFlow<Boolean> = _isLoading.asStateFlow()

    private val _error = MutableStateFlow<String?>(null)
    val error: StateFlow<String?> = _error.asStateFlow()

    private val _newConversationId = MutableStateFlow<String?>(null)
    val newConversationId: StateFlow<String?> = _newConversationId.asStateFlow()

    private var currentConversationId: String? = null

    fun loadConversations() {
        viewModelScope.launch {
            _isLoading.value = true
            _error.value = null
            try {
                val result = teamChatRepository.loadConversations()
                result.onSuccess { _conversations.value = it }
                result.onFailure { _error.value = "فشل في تحميل المحادثات" }
            } finally {
                _isLoading.value = false
            }
        }
    }

    fun selectConversation(conversationId: String) {
        currentConversationId = conversationId
        loadMessages()
    }

    private fun loadMessages() {
        val id = currentConversationId ?: return
        viewModelScope.launch {
            _isLoading.value = true
            _error.value = null
            try {
                val result = teamChatRepository.loadMessages(id)
                result.onSuccess { _messages.value = it }
                result.onFailure { _error.value = "فشل في تحميل الرسائل" }
            } finally {
                _isLoading.value = false
            }
        }
    }

    fun sendMessage(body: String) {
        val id = currentConversationId ?: return
        viewModelScope.launch {
            _error.value = null
            try {
                val result = teamChatRepository.sendMessage(id, body)
                result.onSuccess { message ->
                    _messages.value = _messages.value + listOf(message)
                }
                result.onFailure { _error.value = "فشل في إرسال الرسالة" }
            } catch (e: Exception) {
                _error.value = "فشل في إرسال الرسالة"
            }
        }
    }

    fun startConversationWith(participantId: String) {
        viewModelScope.launch {
            _isLoading.value = true
            _error.value = null
            try {
                val result = teamChatRepository.startConversation(participantId)
                result.onSuccess { conversation ->
                    currentConversationId = conversation.id
                    _newConversationId.value = conversation.id
                    _conversations.value = _conversations.value + listOf(conversation)
                    loadMessages()
                }
                result.onFailure { _error.value = "لا يمكن بدء المحادثة مع هذا العضو" }
            } finally {
                _isLoading.value = false
            }
        }
    }
}
