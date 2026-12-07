package com.dxn.training.ui.screens

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.mutableStateOf
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.unit.dp
import com.dxn.training.data.model.TeamConversation
import com.dxn.training.data.model.TeamMessage
import com.dxn.training.ui.components.ScreenHeader
import com.dxn.training.ui.theme.BrandIvory
import com.dxn.training.ui.theme.BrandPlum
import com.dxn.training.ui.theme.BrandPlum100
import com.dxn.training.ui.theme.BrandPlum50
import com.dxn.training.ui.theme.Error
import com.dxn.training.ui.theme.ErrorContainer
import com.dxn.training.ui.theme.Surface
import com.dxn.training.ui.theme.TextMuted
import com.dxn.training.ui.theme.TextPrimary
import com.dxn.training.ui.text.g
import com.dxn.training.ui.viewmodel.TeamChatViewModel

@Composable
fun TeamChatScreen(
    conversationId: String,
    viewModel: TeamChatViewModel,
    currentUserId: String,
    onBack: () -> Unit
) {
    val messages by viewModel.messages.collectAsState()
    val isLoading by viewModel.isLoading.collectAsState()
    val error by viewModel.error.collectAsState()

    var messageText by remember { mutableStateOf("") }

    Column(modifier = Modifier.fillMaxSize().background(BrandIvory)) {
        ScreenHeader(
            title = g("الدردشة", "Team Chat"),
            onClose = onBack
        )

        // قائمة الرسائل.
        LazyColumn(
            modifier = Modifier
                .weight(1f)
                .padding(horizontal = 12.dp, vertical = 8.dp),
            verticalArrangement = Arrangement.spacedBy(6.dp),
            reverseLayout = true
        ) {
            items(items = messages, key = { it.id }) { message ->
                val isMine = message.senderId == currentUserId
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = if (isMine) Arrangement.End else Arrangement.Start
                ) {
                    Column(
                        modifier = Modifier
                            .fillMaxWidth(0.75f)
                            .padding(horizontal = 4.dp)
                    ) {
                        Text(
                            text = message.body,
                            style = MaterialTheme.typography.bodyMedium,
                            color = if (isMine) TextPrimary else TextMuted,
                            modifier = Modifier
                                .padding(vertical = 8.dp, horizontal = 12.dp)
                                .background(
                                    if (isMine) BrandPlum50 else Surface,
                                    RoundedCornerShape(12.dp)
                                )
                                .border(1.dp, BrandPlum100, RoundedCornerShape(12.dp))
                        )
                        Spacer(modifier = Modifier.height(2.dp))
                        Text(
                            text = message.createdAt.substringBefore("T"),
                            style = MaterialTheme.typography.bodySmall,
                            color = TextMuted,
                            modifier = Modifier.padding(horizontal = 4.dp)
                        )
                    }
                }
            }
        }

        if (isLoading) {
            CircularProgressIndicator(
                color = BrandPlum,
                modifier = Modifier.align(Alignment.CenterHorizontally).padding(vertical = 8.dp)
            )
        }

        error?.let { err ->
            Text(
                text = err,
                style = MaterialTheme.typography.bodySmall,
                color = Error,
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp, vertical = 6.dp)
                    .background(ErrorContainer, RoundedCornerShape(8.dp))
            )
        }

        // حقل الإدخال والإرسال في الأسفل.
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 12.dp, vertical = 10.dp)
                .background(Surface)
        ) {
            var text by remember { mutableStateOf(messageText) }
            OutlinedTextField(
                value = text,
                onValueChange = { text = it; messageText = text },
                label = { Text(text = g("اكتب رسالة…", "Type a message…")) },
                singleLine = true,
                keyboardOptions = KeyboardOptions(imeAction = ImeAction.Send),
                modifier = Modifier
                    .weight(1f)
                    .padding(end = 8.dp)
                    .background(Surface, RoundedCornerShape(20.dp))
            )
            Button(
                onClick = {
                    if (messageText.isNotBlank()) {
                        viewModel.sendMessage(messageText)
                        messageText = ""
                        text = ""
                    }
                },
                modifier = Modifier.padding(start = 4.dp),
                colors = ButtonDefaults.buttonColors(containerColor = BrandPlum)
            ) {
                Text(text = g("إرسال", "Send"))
            }
        }
    }
}

/**
 * شاشة عرض محادثة موجودة (تُستدعى من تفاصيل العضو لبدء دردشة معه).
 */
@Composable
fun StartTeamChatScreen(
    participant: TeamConversation,
    viewModel: TeamChatViewModel,
    currentUserId: String,
    onBack: () -> Unit
) {
    TeamChatScreen(
        conversationId = participant.id,
        viewModel = viewModel,
        currentUserId = currentUserId,
        onBack = onBack
    )
}
