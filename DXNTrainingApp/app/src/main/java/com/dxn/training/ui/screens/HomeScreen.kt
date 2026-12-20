package com.dxn.training.ui.screens

import androidx.compose.material.icons.rounded.Download
import androidx.compose.material.icons.rounded.DownloadDone
import androidx.compose.material.icons.rounded.Lock
import androidx.compose.material.icons.rounded.PlayArrow
import androidx.compose.material.icons.rounded.Check
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Lock
import androidx.compose.material.icons.filled.Notifications
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.viewmodel.compose.viewModel
import com.dxn.training.data.local.downloadable
import com.dxn.training.data.model.*
import com.dxn.training.ui.components.DxButton
import com.dxn.training.ui.components.DxCard
import com.dxn.training.ui.components.DxProgressBar
import com.dxn.training.ui.components.ScreenHeader
import com.dxn.training.ui.theme.*
import com.dxn.training.ui.text.daysLabel
import com.dxn.training.ui.text.g
import com.dxn.training.ui.text.questionsLabel
import com.dxn.training.ui.text.levelsLabel
import com.dxn.training.ui.viewmodel.DownloadState
import com.dxn.training.ui.viewmodel.DownloadViewModel
import com.dxn.training.ui.viewmodel.HomeViewModel
import com.dxn.training.ui.viewmodel.skillProgress

@Composable
fun HomeScreen(
    viewModel: HomeViewModel,
    onLevelClick: (String) -> Unit,
    dueReviews: Int = 0,
    onStartReview: () -> Unit = {},
    downloads: DownloadViewModel = viewModel()
) {
    val uiState by viewModel.uiState.collectAsState()
    val pendingCount by viewModel.pendingCount.collectAsState()
    val snackbarHostState = remember { SnackbarHostState() }

    Scaffold(
        snackbarHost = { SnackbarHost(snackbarHostState) },
        modifier = Modifier.fillMaxSize()
    ) { padding ->
        Column(
            modifier = Modifier
                .fillMaxSize()
                .background(BrandIvory)
                .verticalScroll(rememberScrollState())
                .padding(padding)
        ) {
        ScreenHeader(title = "مرحباً ${uiState.userName}", streak = uiState.streak)

        // عرض رسالة الخطأ عند فشل الاتصال بالخادم
        uiState.error?.let { message ->
            LaunchedEffect(message) {
                snackbarHostState.showSnackbar(message)
                viewModel.clearError()
            }
        }

        // الشجرة المحلية للعرض فقط؛ التقدّم لا يُحسب محلياً.
        if ((uiState.offlineFallback || pendingCount > 0) && !uiState.isLoading) {
            Card(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp, vertical = 4.dp),
                colors = CardDefaults.cardColors(containerColor = XpContainer),
                border = androidx.compose.foundation.BorderStroke(1.dp, Warning)
            ) {
                Text(
                    text = if (pendingCount > 0) "بانتظار الإرسال: ${levelsLabel(pendingCount)}. تُرسل تلقائياً عند الاتصال."
                    else "وضع غير متصل. تُحفظ إجاباتك وتُرسل عند عودة الاتصال.",
                    color = WarningText,
                    style = MaterialTheme.typography.bodyMedium,
                    modifier = Modifier.padding(12.dp)
                )
            }
        }

        DailyProgressCard(uiState)

        if (dueReviews > 0 && !uiState.offlineFallback) {
            DxCard(modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) {
                Text("لديك ${questionsLabel(dueReviews)} للمراجعة", style = MaterialTheme.typography.titleMedium, color = BrandPlum700)
                Text("أسئلة أخطأت فيها سابقاً. " + g("راجعها", "راجعيها") + " لتثبت في ذاكرتك.", style = MaterialTheme.typography.bodyMedium, color = TextMuted)
                Spacer(modifier = Modifier.height(12.dp))
                DxButton(text = g("ابدأ المراجعة", "ابدئي المراجعة"), onClick = onStartReview)
            }
        }

        Text(
            text = "مسار التدريب",
            style = MaterialTheme.typography.headlineMedium,
            color = BrandPlum700,
            modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp)
        )

        if (uiState.isLoading && uiState.sections.isEmpty()) {
            Box(
                modifier = Modifier
                    .fillMaxWidth()
                    .height(200.dp),
                contentAlignment = Alignment.Center
            ) {
                CircularProgressIndicator(color = BrandPlum)
            }
        }
        if (!uiState.isLoading && uiState.sections.isEmpty()) {
            Text(
                text = "لا يوجد محتوى تدريبي منشور بعد. سيظهر هنا عندما تضيفه إدارة الجهة.",
                style = MaterialTheme.typography.bodyMedium,
                color = TextMuted,
                modifier = Modifier.padding(horizontal = 16.dp, vertical = 24.dp)
            )
        }

        var lockedSectionMessage by remember { mutableStateOf<String?>(null) }

        LaunchedEffect(lockedSectionMessage) {
            lockedSectionMessage?.let {
                snackbarHostState.showSnackbar(it)
                lockedSectionMessage = null
            }
        }

        uiState.sections.forEachIndexed { index, section ->
            val requiredTitle = uiState.sections
                .find { it.id == section.requiredSectionId }?.title ?: "القسم السابق"
            // No prerequisite but still locked means its status did not load, not that work is missing.
            val lockedSectionText = if (section.requiredSectionId == null) {
                "تعذّر تحميل حالة هذا القسم. تحقق من الاتصال ثم أعد فتح التطبيق."
            } else g(
                "يجب أن تُكمل $requiredTitle وتحصل على شهادته لفتح هذا القسم",
                "يجب أن تُكملي $requiredTitle وتحصلي على شهادته لفتح هذا القسم"
            )
            SectionCard(
                section = section,
                index = index,
                sectionProgress = uiState.sectionProgress[section.id],
                onContinue = { shouldOpen ->
                    if (!shouldOpen) {
                        lockedSectionMessage = lockedSectionText
                        return@SectionCard
                    }

                    val firstLevel = section.skills
                        .flatMap { it.levels }
                        .firstOrNull { l ->
                            uiState.progress[l.id]?.status != LevelStatus.LOCKED
                        }
                        ?: section.skills.firstOrNull()?.levels?.firstOrNull()
                    firstLevel?.let { onLevelClick(it.id) }
                }
            )

            val sectionStatus = uiState.sectionProgress[section.id]?.status ?: SectionStatus.LOCKED
            if (sectionStatus != SectionStatus.LOCKED) {
                if (section.skills.all { it.levels.isEmpty() }) {
                    Text(
                        text = "لا توجد مستويات منشورة في هذا القسم بعد.",
                        style = MaterialTheme.typography.bodyMedium,
                        color = TextMuted,
                        modifier = Modifier.padding(horizontal = 32.dp, vertical = 8.dp)
                    )
                }
                section.skills.forEach { skill ->
                    if (skill.levels.isNotEmpty()) SkillHeader(skill, uiState.progress, downloads)
                    skill.levels.forEach { level ->
                        SkillNode(
                            level = level,
                            progress = uiState.progress,
                            onLevelClick = onLevelClick
                        )
                    }
                }
            }
        }

        Spacer(modifier = Modifier.height(80.dp))
        }
    }
}

@Composable
private fun DailyProgressCard(uiState: HomeViewModel.HomeUiState) {
    DxCard(modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) {
        Text(
            text = "تقدمك في التدريب",
            style = MaterialTheme.typography.bodyLarge,
            color = BrandPlum700
        )
        Spacer(modifier = Modifier.height(12.dp))
        val fraction = if (uiState.totalLevels > 0) uiState.completedLevels.toFloat() / uiState.totalLevels else 0f
        DxProgressBar(progress = fraction, color = Leaf)
        Spacer(modifier = Modifier.height(12.dp))
        Text(
            text = "المستويات: ${uiState.completedLevels} من ${uiState.totalLevels}  ·  " +
                "السلسلة: ${daysLabel(uiState.streak)}  ·  ${uiState.totalXp} نقطة",
            style = MaterialTheme.typography.bodyMedium,
            color = TextMuted
        )
    }
}

@Composable
private fun SectionCard(
    section: Section,
    index: Int,
    sectionProgress: SectionProgress?,
    onContinue: (Boolean) -> Unit
) {
    val status = sectionProgress?.status ?: SectionStatus.LOCKED
    val isLocked = status == SectionStatus.LOCKED
    val isCompleted = status == SectionStatus.COMPLETED
    val isCertificateIssued = sectionProgress?.certificateIssued == true

    val (statusColor, statusText) = when (status) {
        SectionStatus.COMPLETED -> Leaf to "مكتمل"
        SectionStatus.UNLOCKED -> Xp to "متاح"
        SectionStatus.LOCKED -> Locked to "مقفل"
    }

    Card(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 8.dp)
            .clickable(enabled = true) { onContinue(!isLocked) },
        shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(containerColor = Surface),
        border = androidx.compose.foundation.BorderStroke(1.dp, if (isLocked) BrandPlum100 else statusColor.copy(alpha = 0.5f)),
        elevation = CardDefaults.cardElevation(defaultElevation = 1.dp)
    ) {
        Column(modifier = Modifier.padding(16.dp)) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.SpaceBetween
            ) {
                Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.weight(1f)) {
                    Box(
                        modifier = Modifier
                            .size(40.dp)
                            .clip(CircleShape)
                            .background(statusColor),
                        contentAlignment = Alignment.Center
                    ) {
                        if (isLocked) {
                            Icon(
                                imageVector = Icons.Default.Lock,
                                contentDescription = "مقفل",
                                tint = Surface,
                                modifier = Modifier.size(20.dp)
                            )
                        } else if (isCompleted) {
                            Icon(Icons.Rounded.Check, contentDescription = "مكتمل", tint = Surface, modifier = Modifier.size(22.dp))
                        } else {
                            Text("${index + 1}", color = Surface, style = MaterialTheme.typography.titleMedium)
                        }
                    }
                    Spacer(modifier = Modifier.width(12.dp))
                    Column {
                        Text(
                            text = section.title,
                            style = MaterialTheme.typography.titleMedium,
                            color = if (isLocked) Locked else TextPrimary,
                            fontWeight = FontWeight.Bold
                        )
                        section.bagId?.let {
                            Text(
                                text = "الحقيبة $it",
                                style = MaterialTheme.typography.bodySmall,
                                color = TextMuted
                            )
                        }
                    }
                }

                Surface(
                    shape = RoundedCornerShape(12.dp),
                    color = if (isCompleted) LeafContainer else statusColor.copy(alpha = 0.12f)
                ) {
                    Text(
                        text = statusText,
                        color = if (isCompleted) LeafText else statusColor,
                        style = MaterialTheme.typography.labelMedium,
                        modifier = Modifier.padding(horizontal = 10.dp, vertical = 4.dp)
                    )
                }
            }

            if (section.description.isNotBlank() && !isLocked) {
                Spacer(modifier = Modifier.height(8.dp))
                Text(
                    text = section.description,
                    style = MaterialTheme.typography.bodySmall,
                    color = TextMuted,
                    maxLines = 2,
                    overflow = androidx.compose.ui.text.style.TextOverflow.Ellipsis
                )
            }

            if (isCompleted && isCertificateIssued) {
                Spacer(modifier = Modifier.height(8.dp))
                Text(
                    text = section.certificateTitle,
                    style = MaterialTheme.typography.bodyMedium,
                    color = XpText,
                    fontWeight = FontWeight.SemiBold
                )
            }
        }
    }
}

@Composable
private fun SkillHeader(skill: Skill, progress: Map<String, UserProgress>, downloads: DownloadViewModel) {
    val (done, total) = skillProgress(skill, progress)
    Column(modifier = Modifier.padding(start = 32.dp, end = 16.dp, top = 12.dp, bottom = 4.dp)) {
        Row(modifier = Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
            Text(
                text = skill.title,
                style = MaterialTheme.typography.titleMedium,
                color = BrandPlum700,
                modifier = Modifier.weight(1f)
            )
            DownloadButton(skill, downloads)
            Text(text = "$done من $total", style = MaterialTheme.typography.bodyMedium, color = TextMuted)
        }
        Spacer(modifier = Modifier.height(6.dp))
        DxProgressBar(progress = done.toFloat() / total, modifier = Modifier.height(6.dp), color = Leaf)
    }
}

/** Keeps a skill's pictures, sound and documents on the device. Hidden when there is nothing to keep. */
@Composable
private fun DownloadButton(skill: Skill, downloads: DownloadViewModel) {
    if (remember(skill) { skill.downloadable(true) }.isEmpty()) return
    val states by downloads.states.collectAsState()
    val state = states[skill.id]
    val downloaded = remember(skill, states) { downloads.isDownloaded(skill) }
    var asking by remember { mutableStateOf(false) }

    if (state is DownloadState.Running) {
        Text("${state.done} / ${state.total}", style = MaterialTheme.typography.bodySmall, color = TextMuted, modifier = Modifier.padding(horizontal = 12.dp))
        return
    }
    IconButton(onClick = { asking = true }) {
        Icon(
            if (downloaded) Icons.Rounded.DownloadDone else Icons.Rounded.Download,
            contentDescription = (if (downloaded) "تم تنزيل" else "تنزيل") + " مهارة ${skill.title}",
            tint = if (state is DownloadState.Failed) Error else if (downloaded) Leaf else BrandPlum700
        )
    }
    if (!asking) return

    val hasVideo = remember(skill) { skill.downloadable(true).any { it.isVideo } }
    var withVideo by remember { mutableStateOf(false) }
    AlertDialog(
        onDismissRequest = { asking = false },
        title = { Text(if (downloaded) "المهارة على جهازك" else "تنزيل المهارة") },
        text = {
            Column {
                if (state is DownloadState.Failed) Text("تعذّر تنزيل بعض الملفات (${state.missing}). أعد المحاولة.", color = Error)
                Text("تبقى الصور والصوت والمستندات على الجهاز لتتعلّم دون إنترنت. فيديوهات يوتيوب تحتاج اتصالاً.")
                if (hasVideo) {
                    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.clickable { withVideo = !withVideo }) {
                        Checkbox(checked = withVideo, onCheckedChange = { withVideo = it })
                        Text("تنزيل الفيديو أيضاً (حجمه كبير)")
                    }
                }
            }
        },
        confirmButton = {
            if (!downloaded || hasVideo) TextButton(onClick = { asking = false; downloads.download(skill, withVideo) }) { Text("تنزيل") }
        },
        dismissButton = {
            if (downloaded) TextButton(onClick = { asking = false; downloads.delete(skill) }) { Text("حذف من الجهاز", color = Error) }
            else TextButton(onClick = { asking = false }) { Text("إلغاء") }
        }
    )
}

@Composable
private fun SkillNode(
    level: Level,
    progress: Map<String, UserProgress>,
    onLevelClick: (String) -> Unit
) {
    val userProgress = progress[level.id]
    val status = userProgress?.status ?: LevelStatus.LOCKED

    val (iconColor, textColor) = when (status) {
        LevelStatus.COMPLETED -> Leaf to TextPrimary
        LevelStatus.UNLOCKED -> Leaf to TextPrimary
        LevelStatus.LOCKED -> Locked to Locked
    }

    Card(
        modifier = Modifier
            .fillMaxWidth()
            .padding(start = 32.dp, end = 16.dp, top = 4.dp, bottom = 4.dp)
            .clickable(enabled = status != LevelStatus.LOCKED) {
                if (status == LevelStatus.UNLOCKED || status == LevelStatus.COMPLETED) {
                    onLevelClick(level.id)
                }
            },
        shape = RoundedCornerShape(12.dp),
        colors = CardDefaults.cardColors(containerColor = Surface),
        elevation = CardDefaults.cardElevation(defaultElevation = 1.dp)
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .heightIn(min = 56.dp)
                .padding(16.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.SpaceBetween
        ) {
            Box(
                modifier = Modifier
                    .size(40.dp)
                    .clip(CircleShape)
                    .background(iconColor),
                contentAlignment = Alignment.Center
            ) {
                val (icon, label) = when (status) {
                    LevelStatus.COMPLETED -> Icons.Rounded.Check to "مكتمل"
                    LevelStatus.UNLOCKED -> Icons.Rounded.PlayArrow to "متاح"
                    LevelStatus.LOCKED -> Icons.Rounded.Lock to "مقفل"
                }
                Icon(icon, contentDescription = label, tint = Surface, modifier = Modifier.size(22.dp))
            }
            Spacer(modifier = Modifier.width(12.dp))
            Text(
                text = level.title,
                style = MaterialTheme.typography.bodyLarge,
                color = textColor,
                modifier = Modifier.weight(1f)
            )
        }
    }
}
