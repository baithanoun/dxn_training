package com.dxn.training.ui.screens

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.lifecycle.viewmodel.compose.viewModel
import com.dxn.training.data.model.LevelStatus
import com.dxn.training.ui.components.ScreenHeader
import com.dxn.training.ui.text.g
import com.dxn.training.ui.theme.*
import com.dxn.training.ui.viewmodel.DownloadViewModel
import com.dxn.training.ui.viewmodel.HomeViewModel

/** Second step of the training path: the skills of one section. */
@Composable
fun SectionScreen(
    viewModel: HomeViewModel,
    sectionId: String,
    onSkillClick: (String) -> Unit,
    onBack: () -> Unit,
    downloads: DownloadViewModel = viewModel()
) {
    val uiState by viewModel.uiState.collectAsState()
    val section = uiState.sections.find { it.id == sectionId }
    Column(modifier = Modifier.fillMaxSize().background(BrandIvory)) {
        ScreenHeader(title = section?.title ?: "القسم", onClose = onBack, streak = uiState.streak)
        Column(modifier = Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
            if (section == null) {
                Message("هذا القسم غير متاح الآن.")
                return@Column
            }
            if (section.description.isNotBlank()) {
                Text(
                    section.description,
                    style = MaterialTheme.typography.bodyMedium,
                    color = TextMuted,
                    modifier = Modifier.padding(horizontal = 16.dp, vertical = 4.dp)
                )
            }
            val skills = section.skills.filter { it.levels.isNotEmpty() }
            if (skills.isEmpty()) Message("لا توجد مستويات منشورة في هذا القسم بعد.")
            skills.forEach { skill ->
                SkillHeader(skill, uiState.progress, downloads, onClick = { onSkillClick(skill.id) })
            }
            Spacer(modifier = Modifier.height(24.dp))
        }
    }
}

/** Third step: the levels of one skill, opened in order. */
@Composable
fun SkillScreen(
    viewModel: HomeViewModel,
    skillId: String,
    onLevelClick: (String) -> Unit,
    onBack: () -> Unit
) {
    val uiState by viewModel.uiState.collectAsState()
    val skill = uiState.sections.flatMap { it.skills }.find { it.id == skillId }
    var lockedMessage by remember { mutableStateOf<String?>(null) }
    val finishVerb = g("أكمِل", "أكمِلي")
    lockedMessage?.let { message ->
        AlertDialog(
            onDismissRequest = { lockedMessage = null },
            confirmButton = { TextButton(onClick = { lockedMessage = null }) { Text("حسناً") } },
            title = { Text("المستوى مقفل") },
            text = { Text(message) }
        )
    }
    Column(modifier = Modifier.fillMaxSize().background(BrandIvory)) {
        ScreenHeader(title = skill?.title ?: "المهارة", onClose = onBack, streak = uiState.streak)
        Column(modifier = Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
            if (skill == null || skill.levels.isEmpty()) {
                Message("لا توجد مستويات منشورة في هذه المهارة بعد.")
                return@Column
            }
            skill.levels.forEach { level ->
                SkillNode(level = level, progress = uiState.progress, onLevelClick = onLevelClick, onLocked = {
                    // Levels open in order: name the first unfinished one before it.
                    val blocker = skill.levels.takeWhile { it.id != level.id }
                        .firstOrNull { uiState.progress[it.id]?.status != LevelStatus.COMPLETED }
                    lockedMessage = blocker?.let { "$finishVerb «${it.title}» أولاً ليُفتح هذا المستوى." } ?: "هذا المستوى مقفل حالياً."
                })
            }
            Spacer(modifier = Modifier.height(24.dp))
        }
    }
}

@Composable
private fun Message(text: String) {
    Text(text, style = MaterialTheme.typography.bodyMedium, color = TextMuted, modifier = Modifier.padding(16.dp))
}
