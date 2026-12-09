package com.dxn.training.data.model

/**
 * محادثة جماعية بين عضوَين في نفس الفريق (قائد–عضو، أو عضوان تحت قائد واحد).
 */
data class TeamConversation(
    val id: String,
    val participantId: String,
    val participantName: String?,
    val participantRole: String?,
    val lastMessage: String?,
    val lastMessageAt: String?,
    val unreadCount: Int = 0
)

/**
 * رسالة واحدة داخل محادثة الفريق.
 */
data class TeamMessage(
    val id: String,
    val senderId: String,
    val senderName: String?,
    val senderRole: String?,
    val body: String,
    val createdAt: String,
    val readAt: String? = null
)
