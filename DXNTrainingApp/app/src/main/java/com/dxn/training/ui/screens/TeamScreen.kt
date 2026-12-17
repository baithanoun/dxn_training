package com.dxn.training.ui.screens

import android.content.Intent
import android.net.Uri
import android.widget.MediaController
import android.widget.Toast
import android.widget.VideoView
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.window.Dialog
import androidx.navigation.NavHostController
import com.dxn.training.data.model.MemberStatus
import com.dxn.training.data.model.TeamMeeting
import com.dxn.training.data.model.TeamMember
import com.dxn.training.ui.navigation.Screen
import com.dxn.training.ui.components.DxButton
import com.dxn.training.ui.components.DxCard
import com.dxn.training.ui.components.DxProgressBar
import com.dxn.training.ui.components.ScreenHeader
import com.dxn.training.ui.theme.*
import com.dxn.training.ui.text.g
import com.dxn.training.ui.viewmodel.TeamMeetingViewModel
import com.dxn.training.ui.viewmodel.TeamViewModel
import androidx.compose.material.icons.Icons
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File
import java.text.SimpleDateFormat
import java.time.Instant
import java.time.LocalDate
import java.time.LocalDateTime
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.ZoneOffset
import java.util.Date
import java.util.Locale

@Composable
fun TeamScreen(
    viewModel: TeamViewModel,
    meetingsViewModel: TeamMeetingViewModel,
    isLeader: Boolean,
    onMemberClick: (String) -> Unit,
    navController: NavHostController
) {
    val members by viewModel.members.collectAsState()
    val isLoading by viewModel.isLoading.collectAsState()
    val error by viewModel.error.collectAsState()
    var filter by remember { mutableStateOf(MemberStatus.ACTIVE) }

    LaunchedEffect(Unit) { if (isLeader) viewModel.load() }

    Box(modifier = Modifier.fillMaxSize().background(BrandIvory)) {
        Column(
            modifier = Modifier
                .fillMaxSize()
                .verticalScroll(rememberScrollState())
        ) {
            ScreenHeader(title = "فريقي")

            if (isLeader) {
            // Summary — الأرقام من استجابة السيرفر.
            val average = if (members.isEmpty()) 0 else members.sumOf { it.progressPercent } / members.size
            DxCard(modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) {
                Text(
                    text = "ملخص الفريق",
                    style = MaterialTheme.typography.bodyLarge,
                    color = BrandPlum700
                )
                Spacer(modifier = Modifier.height(8.dp))
                Text(
                    text = "الأعضاء: ${members.size}  |  متوسط الإكمال: $average%",
                    style = MaterialTheme.typography.bodyMedium,
                    color = TextMuted
                )
                Spacer(modifier = Modifier.height(8.dp))
                DxProgressBar(progress = average / 100f)
            }

            // Filters
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 16.dp, vertical = 8.dp)
            ) {
                FilterChip(
                    label = "نشط",
                    selected = filter == MemberStatus.ACTIVE,
                    onClick = { filter = MemberStatus.ACTIVE },
                    modifier = Modifier.weight(1f)
                )
                Spacer(modifier = Modifier.width(8.dp))
                FilterChip(
                    label = "متوقف >3 أيام",
                    selected = filter == MemberStatus.INACTIVE,
                    onClick = { filter = MemberStatus.INACTIVE },
                    modifier = Modifier.weight(1f)
                )
                Spacer(modifier = Modifier.width(8.dp))
                FilterChip(
                    label = "مكتمل",
                    selected = filter == MemberStatus.COMPLETED,
                    onClick = { filter = MemberStatus.COMPLETED },
                    modifier = Modifier.weight(1f)
                )
            }

            val filtered = members.filter { it.status == filter }
            when {
                isLoading -> {
                    CircularProgressIndicator(
                        color = BrandPlum,
                        modifier = Modifier.padding(16.dp)
                    )
                }
                error != null || filtered.isEmpty() -> {
                    Text(
                        text = when {
                            error != null -> "تعذر تحميل الأعضاء"
                            members.isEmpty() -> "لا يوجد أعضاء بعد"
                            else -> "لا يوجد أعضاء في هذا التصنيف"
                        },
                        style = MaterialTheme.typography.bodyMedium,
                        color = TextMuted,
                        modifier = Modifier.padding(horizontal = 16.dp, vertical = 12.dp)
                    )
                }
                else -> filtered.forEach { member ->
                    MemberRow(member = member, onClick = { onMemberClick(member.id) })
                }
            }

            Spacer(modifier = Modifier.height(12.dp))
            DxButton(
                text = g("شجّع فريقك", "شجّعي فريقك"),
                onClick = { },
                containerColor = Xp,
                modifier = Modifier.padding(horizontal = 16.dp)
            )
            }

            MeetingsSection(viewModel = meetingsViewModel, isLeader = isLeader)

            Spacer(modifier = Modifier.height(100.dp))
        }

        // زر بدء محادثة جديدة (للقائد فقط)
        if (isLeader) {
            FloatingActionButton(
                onClick = { navController.navigate(Screen.NewTeamChat.route) },
                containerColor = BrandPlum,
                modifier = Modifier.align(Alignment.BottomEnd).padding(16.dp)
            ) {
                Text(text = "✉", style = MaterialTheme.typography.bodyLarge)
            }
        }
    }
}

@Composable
private fun FilterChip(label: String, selected: Boolean, onClick: () -> Unit, modifier: Modifier = Modifier) {
    Button(
        onClick = onClick,
        modifier = modifier.height(40.dp),
        shape = RoundedCornerShape(12.dp),
        colors = ButtonDefaults.buttonColors(
            containerColor = if (selected) BrandPlum else Surface,
            contentColor = if (selected) Surface else TextMuted
        )
    ) {
        Text(label, style = MaterialTheme.typography.bodyMedium)
    }
}

@Composable
private fun MemberRow(member: TeamMember, onClick: () -> Unit) {
    Card(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 16.dp, vertical = 6.dp)
            .clickable(onClick = onClick),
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
                Text(text = member.name.firstOrNull()?.toString().orEmpty(), color = TextMuted)
            }
            Spacer(modifier = Modifier.width(12.dp))
            Column(modifier = Modifier.weight(1f)) {
                Text(
                    text = member.name,
                    style = MaterialTheme.typography.bodyLarge,
                    color = TextPrimary
                )
                Text(
                    text = "إنجاز ${member.progressPercent}%  |  آخر نشاط قبل ${member.lastActiveDays} يوم",
                    style = MaterialTheme.typography.bodyMedium,
                    color = TextMuted
                )
            }
            val color = when (member.status) {
                MemberStatus.ACTIVE -> Leaf
                MemberStatus.INACTIVE -> Error
                MemberStatus.COMPLETED -> Xp
            }
            Box(
                modifier = Modifier
                    .size(12.dp)
                    .clip(CircleShape)
                    .background(color)
            )
        }
    }
}

// =====================  اجتماعات الفريق (Google Meet)  =====================

@Composable
private fun MeetingsSection(viewModel: TeamMeetingViewModel, isLeader: Boolean) {
    val context = LocalContext.current
    val meetings by viewModel.meetings.collectAsState()
    val isLoading by viewModel.isLoading.collectAsState()
    val isBusy by viewModel.isBusy.collectAsState()
    val error by viewModel.error.collectAsState()
    var showCreate by remember { mutableStateOf(false) }
    var recordingFor by remember { mutableStateOf<TeamMeeting?>(null) }
    var deleteFor by remember { mutableStateOf<TeamMeeting?>(null) }
    var playingUrl by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(Unit) { viewModel.load() }

    Column(modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 8.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(
                text = "اجتماعات الفريق",
                style = MaterialTheme.typography.bodyLarge,
                color = BrandPlum700,
                modifier = Modifier.weight(1f)
            )
            if (isLeader) {
                Button(onClick = { showCreate = true }, enabled = !isBusy) {
                    Text("اجتماع جديد")
                }
            }
        }
        if (error != null) {
            Text(text = error!!, color = Error, style = MaterialTheme.typography.bodyMedium, modifier = Modifier.padding(top = 8.dp))
        }
        when {
            isLoading -> CircularProgressIndicator(color = BrandPlum, modifier = Modifier.padding(16.dp))
            meetings.isEmpty() -> Text(
                text = if (isLeader) "لا توجد اجتماعات بعد. اضغط «اجتماع جديد» لإضافة اجتماع لفريقك." else "لا توجد اجتماعات مجدولة من قائد فريقك حتى الآن.",
                style = MaterialTheme.typography.bodyMedium,
                color = TextMuted,
                modifier = Modifier.padding(vertical = 12.dp)
            )
            else -> meetings.forEach { meeting ->
                MeetingCard(
                    meeting = meeting,
                    isLeader = isLeader,
                    onJoin = { openExternalUrl(context, meeting.meetUrl) },
                    onWatchRecording = {
                        val url = meeting.recordingUrl
                        if (url != null) {
                            if (isVideoFileUrl(url)) playingUrl = url else openExternalUrl(context, url)
                        }
                    },
                    onAddRecording = { recordingFor = meeting },
                    onDelete = { deleteFor = meeting }
                )
            }
        }
    }

    if (showCreate) {
        CreateMeetingDialog(viewModel = viewModel, onDismiss = { showCreate = false })
    }
    recordingFor?.let { meeting ->
        RecordingDialog(meeting = meeting, viewModel = viewModel, onDismiss = { recordingFor = null })
    }
    deleteFor?.let { meeting ->
        AlertDialog(
            onDismissRequest = { deleteFor = null },
            title = { Text("حذف الاجتماع؟") },
            text = { Text("سيتم حذف اجتماع «${meeting.title}» نهائياً من فريقك.") },
            confirmButton = {
                TextButton(onClick = { viewModel.delete(meeting.id); deleteFor = null }) {
                    Text("حذف", color = Error)
                }
            },
            dismissButton = {
                TextButton(onClick = { deleteFor = null }) { Text("إلغاء") }
            }
        )
    }
    playingUrl?.let { url ->
        RecordingVideoDialog(url = url, onDismiss = { playingUrl = null })
    }
}

@Composable
private fun MeetingCard(
    meeting: TeamMeeting,
    isLeader: Boolean,
    onJoin: () -> Unit,
    onWatchRecording: () -> Unit,
    onAddRecording: () -> Unit,
    onDelete: () -> Unit
) {
    Card(
        modifier = Modifier
            .fillMaxWidth()
            .padding(vertical = 6.dp),
        shape = RoundedCornerShape(12.dp),
        colors = CardDefaults.cardColors(containerColor = Surface)
    ) {
        Column(modifier = Modifier.padding(14.dp)) {
            Row(verticalAlignment = Alignment.Top) {
                Column(modifier = Modifier.weight(1f)) {
                    Text(meeting.title, style = MaterialTheme.typography.bodyLarge, color = TextPrimary)
                    Spacer(modifier = Modifier.height(4.dp))
                    Text(formatMeetingDate(meeting.scheduledAt), style = MaterialTheme.typography.bodyMedium, color = TextMuted)
                }
                MeetingStatusChip(status = meeting.status)
            }
            Spacer(modifier = Modifier.height(10.dp))
            Row {
                Button(onClick = onJoin, modifier = Modifier.weight(1f)) {
                    Text("انضم للاجتماع")
                }
                if (meeting.recordingUrl != null) {
                    Spacer(modifier = Modifier.width(8.dp))
                    OutlinedButton(onClick = onWatchRecording, modifier = Modifier.weight(1f)) {
                        Text("مشاهدة التسجيل")
                    }
                }
            }
            if (isLeader) {
                Spacer(modifier = Modifier.height(8.dp))
                Row {
                    OutlinedButton(onClick = onAddRecording, modifier = Modifier.weight(1f)) {
                        Text(if (meeting.recordingUrl != null) "تغيير التسجيل" else "إضافة التسجيل")
                    }
                    Spacer(modifier = Modifier.width(8.dp))
                    TextButton(onClick = onDelete) {
                        Text("حذف الاجتماع", color = Error)
                    }
                }
            }
        }
    }
}

@Composable
private fun MeetingStatusChip(status: String) {
    val (label, color) = when (status) {
        "live" -> "الآن" to Leaf
        "ended" -> "انتهى" to TextMuted
        else -> "قادم" to BrandPlum
    }
    Box(
        modifier = Modifier
            .clip(RoundedCornerShape(50))
            .background(color.copy(alpha = 0.15f))
            .padding(horizontal = 10.dp, vertical = 4.dp)
    ) {
        Text(label, style = MaterialTheme.typography.labelMedium, color = color)
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun CreateMeetingDialog(viewModel: TeamMeetingViewModel, onDismiss: () -> Unit) {
    var title by remember { mutableStateOf("") }
    var meetUrl by remember { mutableStateOf("") }
    var linkError by remember { mutableStateOf(false) }
    var selectedDateTime by remember { mutableStateOf<LocalDateTime?>(null) }
    var pendingDate by remember { mutableStateOf<LocalDate?>(null) }
    var showDatePicker by remember { mutableStateOf(false) }
    var showTimePicker by remember { mutableStateOf(false) }

    val datePickerState = rememberDatePickerState(initialSelectedDateMillis = System.currentTimeMillis())
    val timePickerState = rememberTimePickerState(initialHour = 12, initialMinute = 0, is24Hour = false)

    if (showDatePicker) {
        DatePickerDialog(
            onDismissRequest = { showDatePicker = false },
            confirmButton = {
                TextButton(onClick = {
                    val millis = datePickerState.selectedDateMillis
                    if (millis != null) {
                        pendingDate = Instant.ofEpochMilli(millis).atZone(ZoneOffset.UTC).toLocalDate()
                        showDatePicker = false
                        showTimePicker = true
                    }
                }) { Text("التالي") }
            },
            dismissButton = {
                TextButton(onClick = { showDatePicker = false }) { Text("إلغاء") }
            }
        ) {
            DatePicker(state = datePickerState)
        }
    }
    if (showTimePicker) {
        AlertDialog(
            onDismissRequest = { showTimePicker = false },
            title = { Text("اختيار الوقت") },
            text = { TimePicker(state = timePickerState) },
            confirmButton = {
                TextButton(onClick = {
                    val date = pendingDate
                    if (date != null) {
                        selectedDateTime = date.atTime(timePickerState.hour, timePickerState.minute)
                    }
                    showTimePicker = false
                }) { Text("تأكيد") }
            },
            dismissButton = {
                TextButton(onClick = { showTimePicker = false }) { Text("إلغاء") }
            }
        )
    }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("اجتماع فريق جديد") },
        text = {
            Column(modifier = Modifier.verticalScroll(rememberScrollState())) {
                OutlinedTextField(
                    value = title,
                    onValueChange = { title = it },
                    label = { Text("عنوان الاجتماع") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                Spacer(modifier = Modifier.height(12.dp))
                OutlinedTextField(
                    value = meetUrl,
                    onValueChange = { meetUrl = it; linkError = false },
                    label = { Text("رابط Google Meet") },
                    placeholder = { Text("https://meet.google.com/...") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                if (linkError) {
                    Text(
                        text = "الصق رابط Google Meet صحيح (يبدأ بـ meet.google.com).",
                        color = Error,
                        style = MaterialTheme.typography.bodySmall,
                        modifier = Modifier.padding(top = 4.dp)
                    )
                }
                Spacer(modifier = Modifier.height(12.dp))
                OutlinedButton(onClick = { showDatePicker = true }, modifier = Modifier.fillMaxWidth()) {
                    Text(
                        text = selectedDateTime?.let { formatMeetingDateTime(it) } ?: "اختيار تاريخ ووقت الاجتماع"
                    )
                }
            }
        },
        confirmButton = {
            Button(
                onClick = {
                    val link = meetUrl.trim()
                    val hostOk = listOf("https://meet.google.com/", "http://meet.google.com/").any { link.startsWith(it) }
                    if (!hostOk) {
                        linkError = true
                    } else {
                        val dateTime = selectedDateTime!!
                        viewModel.create(
                            title.trim(),
                            dateTime.atZone(ZoneId.systemDefault()).toInstant().toString(),
                            link
                        )
                        onDismiss()
                    }
                },
                enabled = title.isNotBlank() && selectedDateTime != null && meetUrl.isNotBlank()
            ) {
                Text("إنشاء الاجتماع")
            }
        },
        dismissButton = {
            TextButton(onClick = onDismiss) { Text("إلغاء") }
        }
    )
}

@Composable
private fun RecordingDialog(meeting: TeamMeeting, viewModel: TeamMeetingViewModel, onDismiss: () -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var link by remember(meeting.id) { mutableStateOf("") }
    var uploading by remember(meeting.id) { mutableStateOf(false) }

    val fileLauncher = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        if (uri != null) {
            scope.launch {
                uploading = true
                runCatching {
                    val mime = context.contentResolver.getType(uri) ?: ""
                    val ext = when {
                        mime.contains("quicktime") -> "mov"
                        mime.contains("webm") -> "webm"
                        mime.contains("matroska") -> "mkv"
                        else -> "mp4"
                    }
                    val file = File(context.cacheDir, "meeting-recording-${System.currentTimeMillis()}.$ext")
                    withContext(Dispatchers.IO) {
                        context.contentResolver.openInputStream(uri)?.use { input ->
                            file.outputStream().use { output -> input.copyTo(output) }
                        } ?: error("تعذر قراءة الملف")
                    }
                    file
                }.onSuccess { file ->
                    viewModel.uploadRecording(meeting.id, file)
                    onDismiss()
                }.onFailure {
                    Toast.makeText(context, "تعذر اختيار ملف التسجيل", Toast.LENGTH_LONG).show()
                }
                uploading = false
            }
        }
    }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("تسجيل الاجتماع") },
        text = {
            Column {
                Text("الصق رابط التسجيل (Google Drive):", style = MaterialTheme.typography.bodyMedium)
                Spacer(modifier = Modifier.height(8.dp))
                OutlinedTextField(
                    value = link,
                    onValueChange = { link = it },
                    placeholder = { Text("https://drive.google.com/...") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                Spacer(modifier = Modifier.height(16.dp))
                Text("أو ارفع ملف التسجيل من جهازك:", style = MaterialTheme.typography.bodyMedium)
                Spacer(modifier = Modifier.height(8.dp))
                OutlinedButton(
                    onClick = { fileLauncher.launch("video/*") },
                    enabled = !uploading,
                    modifier = Modifier.fillMaxWidth()
                ) {
                    Text(if (uploading) "جارٍ الرفع..." else "اختيار ملف فيديو من الجهاز")
                }
            }
        },
        confirmButton = {
            Button(
                onClick = {
                    viewModel.setRecordingLink(meeting.id, link.trim())
                    onDismiss()
                },
                enabled = link.isNotBlank() && !uploading
            ) {
                Text("حفظ الرابط")
            }
        },
        dismissButton = {
            TextButton(onClick = onDismiss, enabled = !uploading) { Text("إلغاء") }
        }
    )
}

@Composable
private fun RecordingVideoDialog(url: String, onDismiss: () -> Unit) {
    Dialog(onDismissRequest = onDismiss) {
        Surface(shape = RoundedCornerShape(16.dp), color = Surface) {
            Column {
                Row(
                    modifier = Modifier.fillMaxWidth().padding(8.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Text(
                        "تسجيل الاجتماع",
                        style = MaterialTheme.typography.titleMedium,
                        color = BrandPlum700,
                        modifier = Modifier.weight(1f)
                    )
                    TextButton(onClick = onDismiss) { Text("إغلاق") }
                }
                key(url) {
                    AndroidView(
                        factory = { ctx ->
                            val videoView = VideoView(ctx)
                            videoView.setVideoURI(Uri.parse(url))
                            videoView.setMediaController(MediaController(ctx).apply { setAnchorView(videoView) })
                            videoView
                        },
                        modifier = Modifier
                            .fillMaxWidth()
                            .aspectRatio(16f / 9f)
                            .background(BrandIvory),
                        onRelease = { it.stopPlayback() }
                    )
                }
                Spacer(modifier = Modifier.height(12.dp))
            }
        }
    }
}

private fun openExternalUrl(context: android.content.Context, url: String) {
    try {
        context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url)))
    } catch (e: Exception) {
        Toast.makeText(context, "تعذر فتح الرابط", Toast.LENGTH_LONG).show()
    }
}

private fun isVideoFileUrl(url: String): Boolean {
    val clean = url.substringBefore('?').lowercase()
    return listOf(".mp4", ".mov", ".webm", ".m4v", ".mkv", ".3gp").any { clean.endsWith(it) }
}

private fun formatMeetingDate(iso: String): String =
    runCatching {
        // Convert the server's UTC instant to device-local time before formatting.
        val dateTime = OffsetDateTime.parse(iso).atZoneSameInstant(ZoneId.systemDefault()).toLocalDateTime()
        formatMeetingDateTime(dateTime)
    }.getOrElse { iso }

private fun formatMeetingDateTime(dateTime: LocalDateTime): String =
    SimpleDateFormat("EEEE dd/MM/yyyy • hh:mm a", Locale.forLanguageTag("ar"))
        .format(Date.from(dateTime.atZone(ZoneId.systemDefault()).toInstant()))
