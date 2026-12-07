package com.dxn.training.ui.screens

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.unit.dp
import com.dxn.training.data.remote.ChatMessageResponse
import com.dxn.training.ui.components.ScreenHeader
import com.dxn.training.ui.components.dxTextFieldColors
import com.dxn.training.ui.theme.*
import com.dxn.training.ui.viewmodel.ChatViewModel

@Composable
fun ChatScreen(
    userId: String,
    viewModel: ChatViewModel,
    onBack: () -> Unit
) {
    val conversations by viewModel.conversations.collectAsState()
    val messages by viewModel.messages.collectAsState()
    val isSending by viewModel.isSending.collectAsState()
    val error by viewModel.error.collectAsState()
    var text by remember { mutableStateOf("") }
    val listState = rememberLazyListState()
    val name = conversations.firstOrNull { it.userId == userId }?.name ?: "المحادثة"

    DisposableEffect(userId) {
        viewModel.open(userId)
        onDispose { viewModel.close() }
    }
    LaunchedEffect(messages.size) {
        if (messages.isNotEmpty()) listState.animateScrollToItem(messages.lastIndex)
    }

    val send = { viewModel.send(userId, text) { text = "" } }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(BrandIvory)
            .imePadding()
    ) {
        ScreenHeader(title = name, onClose = onBack)

        LazyColumn(
            state = listState,
            modifier = Modifier.weight(1f).fillMaxWidth(),
            contentPadding = PaddingValues(horizontal = 12.dp, vertical = 8.dp),
            verticalArrangement = Arrangement.spacedBy(6.dp)
        ) {
            // shortcut: shows the latest 50 messages only; add "load older" with ?before= when threads get long.
            items(messages, key = { it.id }) { MessageBubble(it) }
        }

        error?.let {
            Text(it, color = Error, style = MaterialTheme.typography.bodyMedium, modifier = Modifier.padding(horizontal = 16.dp))
        }

        Row(
            modifier = Modifier
                .fillMaxWidth()
                .background(Surface)
                .navigationBarsPadding()
                .padding(horizontal = 12.dp, vertical = 8.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            OutlinedTextField(
                value = text,
                onValueChange = { if (it.length <= ChatViewModel.MAX_LENGTH) text = it },
                modifier = Modifier.weight(1f),
                placeholder = { Text("اكتب رسالة…") },
                shape = RoundedCornerShape(20.dp),
                colors = dxTextFieldColors(),
                maxLines = 4,
                keyboardOptions = KeyboardOptions(imeAction = ImeAction.Send, capitalization = KeyboardCapitalization.Sentences),
                keyboardActions = KeyboardActions(onSend = { send() })
            )
            Spacer(Modifier.width(8.dp))
            FilledIconButton(
                onClick = { send() },
                enabled = text.isNotBlank() && !isSending,
                modifier = Modifier.size(48.dp),
                colors = IconButtonDefaults.filledIconButtonColors(containerColor = BrandPlum, contentColor = Surface)
            ) {
                Icon(Icons.AutoMirrored.Rounded.Send, contentDescription = "إرسال")
            }
        }
    }
}

@Composable
private fun MessageBubble(m: ChatMessageResponse) {
    // Mirrors with layout direction: in Arabic (RTL) own messages sit on the left, the partner's on the right.
    Box(modifier = Modifier.fillMaxWidth(), contentAlignment = if (m.mine) Alignment.CenterEnd else Alignment.CenterStart) {
        Surface(
            color = if (m.mine) BrandPlum else Surface,
            contentColor = if (m.mine) Surface else TextPrimary,
            shape = RoundedCornerShape(16.dp),
            tonalElevation = if (m.mine) 0.dp else 1.dp,
            modifier = Modifier.widthIn(max = 300.dp)
        ) {
            Column(Modifier.padding(horizontal = 12.dp, vertical = 8.dp)) {
                Text(m.body, style = MaterialTheme.typography.bodyLarge)
                if (m.mine && m.readAt != null) {
                    Text("مقروءة", style = MaterialTheme.typography.labelSmall, color = Surface.copy(alpha = 0.75f))
                }
            }
        }
    }
}
