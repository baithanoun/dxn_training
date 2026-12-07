package com.dxn.training.ui.screens

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.dxn.training.data.remote.ChatConversationResponse
import com.dxn.training.ui.components.AvatarPlaceholder
import com.dxn.training.ui.components.DxCard
import com.dxn.training.ui.components.ScreenHeader
import com.dxn.training.ui.text.g
import com.dxn.training.ui.theme.*
import com.dxn.training.ui.viewmodel.ChatViewModel

@Composable
fun ChatListScreen(
    viewModel: ChatViewModel,
    onOpen: (String) -> Unit
) {
    val conversations by viewModel.conversations.collectAsState()
    val isLoading by viewModel.isLoading.collectAsState()
    val error by viewModel.error.collectAsState()

    LaunchedEffect(Unit) { viewModel.loadConversations() }

    Column(modifier = Modifier.fillMaxSize().background(BrandIvory)) {
        ScreenHeader(title = "المحادثات")
        when {
            isLoading -> CircularProgressIndicator(color = BrandPlum, modifier = Modifier.padding(16.dp).align(Alignment.CenterHorizontally))
            conversations.isEmpty() -> Text(
                text = error ?: g(
                    "لا توجد محادثات بعد. تظهر هنا محادثتك مع قائد فريقك أو مع أعضاء فريقك.",
                    "لا توجد محادثات بعد. تظهر هنا محادثتكِ مع قائد فريقكِ أو مع عضوات فريقكِ."
                ),
                style = MaterialTheme.typography.bodyMedium,
                color = TextMuted,
                modifier = Modifier.padding(horizontal = 16.dp, vertical = 12.dp)
            )
            else -> LazyColumn(contentPadding = PaddingValues(bottom = 80.dp)) {
                items(conversations, key = { it.userId }) { c ->
                    ConversationRow(c, onClick = { onOpen(c.userId) })
                }
            }
        }
    }
}

@Composable
private fun ConversationRow(c: ChatConversationResponse, onClick: () -> Unit) {
    DxCard(modifier = Modifier.padding(horizontal = 16.dp, vertical = 6.dp).clickable(onClick = onClick)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            AvatarPlaceholder(name = c.name, size = 44)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(
                    text = if (c.isLeader) "${c.name} · القائد" else c.name,
                    style = MaterialTheme.typography.bodyLarge,
                    color = BrandPlum700,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
                Text(
                    text = c.lastMessage?.let { (if (it.mine) "أنت: " else "") + it.body } ?: "ابدأ المحادثة",
                    style = MaterialTheme.typography.bodyMedium,
                    color = TextMuted,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
            }
            if (c.unreadCount > 0) {
                Spacer(Modifier.width(8.dp))
                Box(
                    modifier = Modifier
                        .size(26.dp)
                        .clip(CircleShape)
                        .background(BrandPlum)
                        .semantics { contentDescription = "${c.unreadCount} رسائل غير مقروءة" },
                    contentAlignment = Alignment.Center
                ) {
                    Text(
                        text = if (c.unreadCount > 99) "99+" else c.unreadCount.toString(),
                        color = Surface,
                        style = MaterialTheme.typography.labelSmall
                    )
                }
            }
        }
    }
}
