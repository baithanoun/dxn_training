package com.dxn.training.ui.screens

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.dxn.training.data.remote.ReviewAnswerResponse
import com.dxn.training.data.remote.ReviewItemResponse
import com.dxn.training.ui.components.*
import com.dxn.training.ui.text.g
import com.dxn.training.ui.theme.*
import com.dxn.training.ui.viewmodel.ReviewSession
import com.dxn.training.ui.viewmodel.ReviewViewModel

/** Questions the user missed before. Right answers come from the server after each answer. */
@Composable
fun ReviewScreen(viewModel: ReviewViewModel, onDone: () -> Unit) {
    val session by viewModel.session.collectAsState()
    val error by viewModel.error.collectAsState()
    val busy by viewModel.busy.collectAsState()

    LaunchedEffect(Unit) { viewModel.start() }

    Column(modifier = Modifier.fillMaxSize().background(BrandIvory)) {
        ScreenHeader(title = "المراجعة", onClose = onDone)
        val current = session
        val item = current?.current
        when {
            current == null -> Box(Modifier.fillMaxSize().padding(24.dp), contentAlignment = Alignment.Center) {
                if (error == null) {
                    CircularProgressIndicator(color = BrandPlum)
                } else {
                    Column(horizontalAlignment = Alignment.CenterHorizontally) {
                        Text(error.orEmpty(), style = MaterialTheme.typography.bodyLarge, color = Error, textAlign = TextAlign.Center)
                        Spacer(Modifier.height(16.dp))
                        DxButton(text = "إعادة المحاولة", onClick = viewModel::start, enabled = !busy)
                    }
                }
            }
            item == null -> Summary(current, onDone)
            else -> key(item.roundId) {
                Question(current, item, error, busy, onSubmit = viewModel::submit, onNext = viewModel::next)
            }
        }
    }
}

@Composable
private fun Summary(session: ReviewSession, onDone: () -> Unit) {
    Column(
        modifier = Modifier.fillMaxSize().padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.Center
    ) {
        Text(
            text = if (session.items.isEmpty()) "لا توجد أسئلة للمراجعة الآن"
            else "أجبت صحيحاً عن ${session.correctCount} من ${session.items.size}",
            style = MaterialTheme.typography.headlineMedium,
            color = BrandPlum700,
            textAlign = TextAlign.Center
        )
        if (session.correctCount < session.items.size) {
            Spacer(Modifier.height(8.dp))
            Text("الأسئلة التي أخطأت فيها ستعود غداً.", style = MaterialTheme.typography.bodyLarge, color = TextMuted, textAlign = TextAlign.Center)
        }
        Spacer(Modifier.height(24.dp))
        DxButton(text = "تم", onClick = onDone)
    }
}

@Composable
private fun ColumnScope.Question(
    session: ReviewSession,
    item: ReviewItemResponse,
    error: String?,
    busy: Boolean,
    onSubmit: (String?, List<String>?) -> Unit,
    onNext: () -> Unit
) {
    val isOrder = item.levelType == "order_sequence"
    var selected by remember { mutableStateOf<String?>(null) }
    var order by remember { mutableStateOf(item.options.orEmpty().map { it.id }) }
    val result = session.result
    val texts = item.options.orEmpty().associate { it.id to it.text }

    Column(
        modifier = Modifier.weight(1f).verticalScroll(rememberScrollState()).padding(horizontal = 16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Row(modifier = Modifier.fillMaxWidth()) {
            Text(item.skillTitle, style = MaterialTheme.typography.bodyMedium, color = TextMuted, modifier = Modifier.weight(1f))
            Text("${session.index + 1} من ${session.items.size}", style = MaterialTheme.typography.bodyMedium, color = TextMuted)
        }
        Text(item.prompt, style = MaterialTheme.typography.headlineMedium, color = BrandPlum700)

        if (isOrder) {
            order.forEachIndexed { i, id ->
                AnswerCard(texts[id].orEmpty(), color = if (result == null) TextPrimary else if (result.correct) LeafText else Error) {
                    if (result == null) {
                        val swap = { j: Int -> order = order.toMutableList().apply { add(j, removeAt(i)) } }
                        IconButton(onClick = { swap(i - 1) }, enabled = !busy && i > 0) { Text("↑", style = MaterialTheme.typography.titleLarge, color = BrandPlum700) }
                        IconButton(onClick = { swap(i + 1) }, enabled = !busy && i < order.lastIndex) { Text("↓", style = MaterialTheme.typography.titleLarge, color = BrandPlum700) }
                    }
                }
            }
        } else {
            item.options.orEmpty().forEach { option ->
                val right = result != null && option.id in result.correctOptionIds.orEmpty()
                val wrong = result?.correct == false && option.id == selected
                AnswerCard(
                    text = option.text + if (right) "  ✔" else if (wrong) "  ✘" else "",
                    color = if (right) LeafText else if (wrong) Error else TextPrimary,
                    border = if (right) Leaf else if (wrong) Error else if (option.id == selected) BrandPlum else null,
                    onClick = { selected = option.id }.takeIf { result == null && !busy }
                )
            }
        }

        if (result != null) Verdict(result, isOrder, texts)
        if (error != null) Text(error, style = MaterialTheme.typography.bodyLarge, color = Error)
        Spacer(Modifier.height(8.dp))
    }

    DxButton(
        text = when {
            result == null -> g("تحقق", "تحققي")
            session.index < session.items.lastIndex -> "التالي"
            else -> "إنهاء"
        },
        onClick = { if (result == null) onSubmit(selected.takeUnless { isOrder }, order.takeIf { isOrder }) else onNext() },
        enabled = !busy && (isOrder || selected != null),
        modifier = Modifier.padding(horizontal = 16.dp, vertical = 16.dp)
    )
}

@Composable
private fun Verdict(result: ReviewAnswerResponse, isOrder: Boolean, texts: Map<String, String>) {
    Text(
        text = if (result.correct) "إجابة صحيحة" else "إجابة غير صحيحة",
        style = MaterialTheme.typography.titleMedium,
        color = if (result.correct) LeafText else Error
    )
    if (isOrder && !result.correct) {
        Text(
            text = "الترتيب الصحيح:\n" + result.correctOptionIds.orEmpty().mapIndexed { i, id -> "${i + 1}. ${texts[id].orEmpty()}" }.joinToString("\n"),
            style = MaterialTheme.typography.bodyLarge,
            color = TextPrimary
        )
    }
    if (!result.feedback.isNullOrBlank()) Text(result.feedback, style = MaterialTheme.typography.bodyLarge, color = TextPrimary)
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun AnswerCard(
    text: String,
    color: androidx.compose.ui.graphics.Color,
    border: androidx.compose.ui.graphics.Color? = null,
    onClick: (() -> Unit)? = null,
    actions: @Composable RowScope.() -> Unit = {}
) {
    Card(
        onClick = onClick ?: {},
        enabled = onClick != null,
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(containerColor = Surface, disabledContainerColor = Surface),
        border = border?.let { BorderStroke(2.dp, it) }
    ) {
        Row(modifier = Modifier.fillMaxWidth().heightIn(min = 56.dp).padding(horizontal = 16.dp, vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) {
            Text(text, style = MaterialTheme.typography.bodyLarge, color = color, modifier = Modifier.weight(1f))
            actions()
        }
    }
}
