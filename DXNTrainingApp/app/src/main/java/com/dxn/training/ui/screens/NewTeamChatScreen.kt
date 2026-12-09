package com.dxn.training.ui.screens

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.unit.dp
import androidx.navigation.NavHostController
import com.dxn.training.data.model.MemberStatus
import com.dxn.training.data.model.TeamMember
import com.dxn.training.ui.components.ScreenHeader
import com.dxn.training.ui.navigation.Screen
import com.dxn.training.ui.theme.*
import com.dxn.training.ui.text.g
import com.dxn.training.ui.viewmodel.TeamChatViewModel
import com.dxn.training.ui.viewmodel.TeamViewModel
import androidx.compose.material.icons.Icons

@Composable
fun NewTeamChatScreen(
    viewModel: TeamChatViewModel,
    teamViewModel: TeamViewModel,
    currentUserId: String,
    currentUserRole: String,
    onBack: () -> Unit,
    navController: NavHostController
) {
    val members by teamViewModel.members.collectAsState()
    val isLoading by viewModel.isLoading.collectAsState()
    val errorState by viewModel.error.collectAsState()
    val newConversationIdState by viewModel.newConversationId.collectAsState()

    val error = errorState
    val newConversationId = newConversationIdState

    // navigate to the newly created chat when a conversation is started
    LaunchedEffect(newConversationId) {
        if (newConversationId != null) {
            val id = newConversationId
            navController.navigate(Screen.TeamChat.createRoute(id))
        }
    }

    // Eligible users: everyone except self
    val eligible = members.filter { it.id != currentUserId }

    Column(modifier = Modifier.fillMaxSize().background(BrandIvory)) {
        ScreenHeader(
            title = g("محادثة جديدة", "New Conversation"),
            onClose = onBack
        )

        if (isLoading) {
            CircularProgressIndicator(
                color = BrandPlum,
                modifier = Modifier.align(Alignment.CenterHorizontally).padding(vertical = 16.dp)
            )
        } else if (error != null) {
            Text(
                text = error,
                style = MaterialTheme.typography.bodyMedium,
                color = Error,
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp, vertical = 8.dp)
                    .background(ErrorContainer, RoundedCornerShape(8.dp))
            )
        } else {
            Text(
                text = g("اختر شخصًا لبدء الدردشة معه", "Choose someone to start a chat"),
                style = MaterialTheme.typography.bodyMedium,
                color = TextMuted,
                modifier = Modifier.padding(horizontal = 16.dp, vertical = 12.dp)
            )

            LazyColumn(
                modifier = Modifier.fillMaxSize().padding(horizontal = 16.dp, vertical = 8.dp),
                verticalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                items(items = eligible, key = { it.id }) { member ->
                    val canConverse = currentUserRole.equals("LEADER", ignoreCase = true)
                        || currentUserRole.equals("ADMIN", ignoreCase = true)
                        || member.status != MemberStatus.INACTIVE

                    Card(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clickable(onClick = {})
                            .padding(vertical = 2.dp),
                        shape = RoundedCornerShape(12.dp),
                        colors = CardDefaults.cardColors(containerColor = Surface)
                    ) {
                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(16.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Box(
                                modifier = Modifier
                                    .size(40.dp)
                                    .clip(CircleShape)
                                    .background(Disabled),
                                contentAlignment = Alignment.Center
                            ) {
                                Text(
                                    text = member.name.firstOrNull()?.toString().orEmpty(),
                                    color = TextMuted
                                )
                            }
                            Spacer(modifier = Modifier.width(12.dp))
                            Column(modifier = Modifier.weight(1f)) {
                                Text(
                                    text = member.name,
                                    style = MaterialTheme.typography.bodyLarge,
                                    color = TextPrimary
                                )
                                Text(
                                    text = when {
                                        currentUserRole.equals("LEADER", ignoreCase = true) -> "قائد الفريق"
                                        member.status == MemberStatus.COMPLETED -> "مكتمل"
                                        member.status == MemberStatus.ACTIVE -> "نشط"
                                        else -> "متوقف"
                                    },
                                    style = MaterialTheme.typography.bodyMedium,
                                    color = TextMuted
                                )
                            }
                            if (canConverse) {
                                Button(
                                    onClick = {
                                        viewModel.startConversationWith(member.id)
                                    },
                                    colors = ButtonDefaults.buttonColors(containerColor = BrandPlum)
                                ) {
                                    Text(text = g("ابدأ محادثة", "Start Chat"))
                                }
                            } else {
                                Text(
                                    text = g("لا يمكن المراسلة", "Cannot message"),
                                    style = MaterialTheme.typography.bodySmall,
                                    color = TextMuted
                                )
                            }
                        }
                    }
                }
            }

            if (eligible.isEmpty()) {
                Text(
                    text = g("لا يوجد أعضاء للمراسلة", "No members to message"),
                    style = MaterialTheme.typography.bodyMedium,
                    color = TextMuted,
                    modifier = Modifier.align(Alignment.CenterHorizontally).padding(top = 32.dp)
                )
            }
        }
    }
}
