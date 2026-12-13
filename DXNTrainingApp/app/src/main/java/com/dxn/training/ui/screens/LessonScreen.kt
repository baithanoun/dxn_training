package com.dxn.training.ui.screens

import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.pdf.PdfRenderer
import android.media.MediaPlayer
import android.net.Uri
import android.os.ParcelFileDescriptor
import android.widget.MediaController
import android.widget.Toast
import android.widget.VideoView
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Description
import androidx.compose.material.icons.automirrored.filled.OpenInNew
import androidx.compose.material.icons.filled.Pause
import androidx.compose.material.icons.filled.PlayArrow
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import androidx.core.content.FileProvider
import coil.compose.AsyncImage
import com.dxn.training.data.model.CardMedia
import com.dxn.training.data.model.displayMedia
import com.dxn.training.data.remote.EventSender
import com.dxn.training.data.repository.ContentRepository
import com.dxn.training.ui.components.*
import com.dxn.training.ui.theme.*
import com.dxn.training.ui.text.g
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File
import java.net.URL

@Composable
fun LessonScreen(
    levelId: String,
    onStartQuiz: () -> Unit,
    onFinishLesson: () -> Unit,
    onBack: () -> Unit,
    contentRepository: ContentRepository = ContentRepository.getInstance(),
    streak: Int = 0
) {
    val level = remember(levelId) { contentRepository.getLevel(levelId) }
    val cards = level?.cards ?: emptyList()
    var currentIndex by remember { mutableIntStateOf(0) }

    LaunchedEffect(levelId) { EventSender.send("level_started", levelId = levelId) }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(BrandIvory)
    ) {
        ScreenHeader(
            title = level?.title ?: "درس",
            onClose = onBack,
            streak = streak
        )

        if (level == null) {
            Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                Text("المستوى غير موجود", color = Error, style = MaterialTheme.typography.bodyLarge)
            }
            return
        }

        if (cards.isEmpty()) {
            Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                Text("لا توجد بطاقات لهذا المستوى", color = TextMuted)
            }
            return
        }

        Text(
            text = "بطاقة ${currentIndex + 1} من ${cards.size}",
            style = MaterialTheme.typography.bodyMedium,
            color = TextMuted,
            modifier = Modifier.padding(horizontal = 16.dp)
        )

        Spacer(modifier = Modifier.height(8.dp))

        DxProgressBar(
            progress = (currentIndex + 1) / cards.size.toFloat(),
            modifier = Modifier.padding(horizontal = 16.dp)
        )

        Spacer(modifier = Modifier.height(16.dp))

        val card = cards[currentIndex]
        DxCard(modifier = Modifier.padding(horizontal = 16.dp)) {
            Column(modifier = Modifier.verticalScroll(rememberScrollState())) {
            // كل وسائط البطاقة بالترتيب: صور وفيديوهات وصوتيات وPDF ومستندات. الخلفية العاجية تظهر
            // أثناء التحميل وعند فشل الصورة؛ لا يُعرض أي تنبيه خطأ.
            card.displayMedia.forEachIndexed { index, item ->
                if (index > 0) Spacer(modifier = Modifier.height(12.dp))
                if (item.isVideo) {
                    CardVideoPlayer(url = item.url)
                } else if (item.isAudio) {
                    CardAudioPlayer(url = item.url)
                } else if (item.isPdf) {
                    CardPdfMedia(url = item.url)
                } else if (item.isYoutube) {
                    CardYouTubePlayer(item = item)
                } else if (item.isWord) {
                    CardDocumentMedia(
                        url = item.url,
                        mime = if (item.url.substringBefore('?').endsWith(".docx", ignoreCase = true)) {
                            "application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                        } else {
                            "application/msword"
                        },
                        label = "Word"
                    )
                } else {
                    Box(
                        modifier = Modifier
                            .fillMaxWidth()
                            .aspectRatio(16f / 9f)
                            .clip(MaterialTheme.shapes.large)
                            .background(BrandIvory)
                    ) {
                        AsyncImage(
                            model = item.url,
                            contentDescription = card.title,
                            contentScale = ContentScale.Crop,
                            modifier = Modifier.fillMaxSize()
                        )
                    }
                }
            }
            if (card.displayMedia.isNotEmpty()) Spacer(modifier = Modifier.height(16.dp))
            Text(
                text = card.title,
                style = MaterialTheme.typography.headlineMedium,
                color = BrandPlum700
            )
            Spacer(modifier = Modifier.height(8.dp))
            Text(
                text = card.body,
                style = MaterialTheme.typography.bodyLarge,
                color = TextPrimary
            )
            card.tip?.let {
                Spacer(modifier = Modifier.height(12.dp))
                Text(
                    text = "نصيحة: $it",
                    style = MaterialTheme.typography.bodyMedium,
                    color = TextMuted
                )
            }
            }
        }

        Spacer(modifier = Modifier.weight(1f))

        DxButton(
            text = if (currentIndex < cards.size - 1) {
                "التالي"
            } else if (level.type == "lesson") {
                "إنهاء الدرس"
            } else {
                g("ابدأ الاختبار", "ابدئي الاختبار")
            },
            onClick = {
                if (currentIndex < cards.size - 1) {
                    currentIndex++
                } else if (level.type == "lesson") {
                    // درس بلا إجابات: يُرسل طلب إكمال بقائمة إجابات فارغة.
                    onFinishLesson()
                } else {
                    onStartQuiz()
                }
            },
            modifier = Modifier.padding(horizontal = 16.dp, vertical = 24.dp)
        )
    }
}

/** Inline video player (no auto-play) for a card's video media. */
@Composable
private fun CardVideoPlayer(url: String) {
    Box(
        modifier = Modifier
            .fillMaxWidth()
            .aspectRatio(16f / 9f)
            .clip(MaterialTheme.shapes.large)
            .background(BrandIvory)
    ) {
        key(url) {
            AndroidView(
                factory = { ctx ->
                    val videoView = VideoView(ctx)
                    videoView.setVideoPath(url)
                    videoView.setMediaController(MediaController(ctx).apply { setAnchorView(videoView) })
                    videoView
                },
                modifier = Modifier.fillMaxSize(),
                onRelease = { it.stopPlayback() }
            )
        }
    }
}

/** Downloads a remote media file into the app cache (idempotent by file name). */
private suspend fun downloadMediaFile(context: Context, url: String): File = withContext(Dispatchers.IO) {
    val dir = File(context.cacheDir, "cardmedia").apply { mkdirs() }
    val rawName = Uri.parse(url).lastPathSegment?.substringAfterLast('/')?.takeIf { it.isNotBlank() } ?: "media"
    val safeName = rawName.replace(Regex("[^A-Za-z0-9._-]"), "_")
    val file = File(dir, safeName)
    if (!(file.exists() && file.length() > 0)) {
        URL(url).openStream().use { input -> file.outputStream().use { output -> input.copyTo(output) } }
    }
    file
}

/** Opens a downloaded document with the system viewer (PDF/Word apps). */
private fun openMediaFile(context: Context, file: File, mime: String) {
    val uri = FileProvider.getUriForFile(context, "${context.packageName}.fileprovider", file)
    val intent = Intent(Intent.ACTION_VIEW).apply {
        setDataAndType(uri, mime)
        addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
    }
    try {
        context.startActivity(Intent.createChooser(intent, "فتح المستند"))
    } catch (e: Exception) {
        Toast.makeText(context, "لا يوجد تطبيق لفتح هذا الملف على الجهاز", Toast.LENGTH_LONG).show()
    }
}

/** YouTube link: plays the embedded player in a WebView inside the card. */
@Composable
private fun CardYouTubePlayer(item: CardMedia) {
    val context = LocalContext.current
    val videoId = item.youtubeVideoId()

    Box(
        modifier = Modifier
            .fillMaxWidth()
            .aspectRatio(16f / 9f)
            .clip(MaterialTheme.shapes.large)
            .background(BrandIvory)
    ) {
        if (videoId != null) {
            key(videoId) {
                AndroidView(
                    factory = { ctx ->
                        WebView(ctx).apply {
                            settings.javaScriptEnabled = true
                            settings.domStorageEnabled = true
                            webViewClient = WebViewClient()
                            // YouTube rejects WebView embeds that don't identify the app (Error 153).
                            val origin = "https://${com.dxn.training.BuildConfig.APPLICATION_ID}"
                            loadUrl(
                                "https://www.youtube-nocookie.com/embed/$videoId?rel=0&origin=$origin",
                                mapOf("Referer" to origin)
                            )
                        }
                    },
                    modifier = Modifier.fillMaxSize(),
                    onRelease = { it.destroy() }
                )
            }
        } else {
            Box(
                modifier = Modifier
                    .fillMaxSize()
                    .clickable {
                        try {
                            context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(item.url)))
                        } catch (e: Exception) {
                            Toast.makeText(context, "تعذر فتح رابط الفيديو", Toast.LENGTH_LONG).show()
                        }
                    },
                contentAlignment = Alignment.Center
            ) {
                Text("فيديو يوتيوب — اضغط للفتح", color = BrandPlum700, style = MaterialTheme.typography.bodyMedium)
            }
        }
    }
}

/** Inline audio player for a card's audio media (play/pause + seek). */
@Composable
private fun CardAudioPlayer(url: String) {
    var isPlaying by remember(url) { mutableStateOf(false) }
    var isPrepared by remember(url) { mutableStateOf(false) }
    var durationMs by remember(url) { mutableLongStateOf(0L) }
    var positionMs by remember(url) { mutableLongStateOf(0L) }

    val player = remember(url) {
        MediaPlayer().apply {
            setDataSource(url)
            setOnPreparedListener { isPrepared = true; durationMs = it.duration.toLong() }
            setOnCompletionListener { isPlaying = false; positionMs = 0L }
            setOnErrorListener { _, _, _ -> isPrepared = false; isPlaying = false; true }
            prepareAsync()
        }
    }
    DisposableEffect(url) { onDispose { player.release() } }
    LaunchedEffect(isPlaying) {
        while (isPlaying) {
            positionMs = runCatching { player.currentPosition.toLong() }.getOrDefault(positionMs)
            delay(500)
        }
    }

    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(MaterialTheme.shapes.large)
            .background(BrandIvory)
            .padding(horizontal = 8.dp, vertical = 4.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        IconButton(
            onClick = {
                if (isPlaying) {
                    player.pause()
                    isPlaying = false
                } else {
                    if (positionMs >= durationMs && durationMs > 0) {
                        player.seekTo(0)
                        positionMs = 0L
                    }
                    player.start()
                    isPlaying = true
                }
            },
            enabled = isPrepared
        ) {
            Icon(
                imageVector = if (isPlaying) Icons.Filled.Pause else Icons.Filled.PlayArrow,
                contentDescription = if (isPlaying) "إيقاف مؤقت" else "تشغيل",
                tint = BrandPlum700
            )
        }
        Slider(
            value = positionMs.toFloat(),
            onValueChange = { value ->
                positionMs = value.toLong()
                runCatching { player.seekTo(value.toInt()) }
            },
            valueRange = 0f..durationMs.toFloat().coerceAtLeast(1f),
            enabled = isPrepared,
            modifier = Modifier.weight(1f)
        )
        Text(
            text = "${formatMediaTime(positionMs)} / ${formatMediaTime(durationMs)}",
            style = MaterialTheme.typography.bodySmall,
            color = TextMuted
        )
    }
}

private fun formatMediaTime(ms: Long): String {
    val totalSeconds = (ms / 1000).toInt()
    return "%d:%02d".format(totalSeconds / 60, totalSeconds % 60)
}

/** PDF in the card: first-page thumbnail; tapping opens the in-app viewer with ALL pages. */
@Composable
private fun CardPdfMedia(url: String) {
    val context = LocalContext.current
    var showViewer by remember(url) { mutableStateOf(false) }

    val fileState by produceState<File?>(null, url) {
        value = runCatching { downloadMediaFile(context, url) }.getOrNull()
    }
    val pageCount by produceState(0, url, fileState) {
        value = fileState?.let { runCatching { pdfPageCount(it) }.getOrDefault(0) } ?: 0
    }
    val firstPage by produceState<Bitmap?>(null, url, fileState) {
        value = fileState?.let { runCatching { renderPdfPage(it, 0) }.getOrNull() }
    }

    Box(
        modifier = Modifier
            .fillMaxWidth()
            .clip(MaterialTheme.shapes.large)
            .background(BrandIvory)
            .clickable(enabled = fileState != null) { showViewer = true }
    ) {
        val bitmap = firstPage
        if (bitmap != null) {
            Image(
                bitmap = bitmap.asImageBitmap(),
                contentDescription = "PDF",
                contentScale = ContentScale.FillWidth,
                modifier = Modifier
                    .fillMaxWidth()
                    .aspectRatio(bitmap.width.toFloat() / bitmap.height.coerceAtLeast(1))
            )
        } else {
            Column(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(24.dp),
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                Icon(Icons.Filled.Description, contentDescription = null, tint = BrandPlum700, modifier = Modifier.size(40.dp))
                Spacer(modifier = Modifier.height(8.dp))
                Text(mediaDisplayName(url), style = MaterialTheme.typography.bodyMedium, color = TextPrimary)
            }
        }
        Text(
            text = if (pageCount > 0) "PDF • $pageCount صفحة — اضغط لعرض جميع الصفحات" else "PDF — اضغط للفتح",
            style = MaterialTheme.typography.labelMedium,
            color = MaterialTheme.colorScheme.onPrimary,
            modifier = Modifier
                .align(Alignment.BottomStart)
                .padding(8.dp)
                .clip(MaterialTheme.shapes.small)
                .background(BrandPlum700)
                .padding(horizontal = 8.dp, vertical = 4.dp)
        )
    }

    val downloadedFile = fileState
    if (showViewer && downloadedFile != null) {
        CardPdfViewer(
            file = downloadedFile,
            title = mediaDisplayName(url),
            pageCount = pageCount,
            onDismiss = { showViewer = false },
            onOpenExternal = { openMediaFile(context, downloadedFile, "application/pdf") }
        )
    }
}

/** Full-screen in-app PDF viewer: every page rendered lazily as it scrolls into view. */
@Composable
private fun CardPdfViewer(
    file: File,
    title: String,
    pageCount: Int,
    onDismiss: () -> Unit,
    onOpenExternal: () -> Unit
) {
    Dialog(onDismissRequest = onDismiss, properties = DialogProperties(usePlatformDefaultWidth = false)) {
        Surface(modifier = Modifier.fillMaxSize(), color = BrandIvory) {
            Column(modifier = Modifier.fillMaxSize()) {
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 8.dp, vertical = 4.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Text(
                        text = if (pageCount > 0) "$title • $pageCount صفحة" else title,
                        style = MaterialTheme.typography.titleMedium,
                        color = BrandPlum700,
                        modifier = Modifier.weight(1f)
                    )
                    IconButton(onClick = onOpenExternal) {
                        Icon(Icons.AutoMirrored.Filled.OpenInNew, contentDescription = "فتح بتطبيق خارجي", tint = BrandPlum700)
                    }
                    IconButton(onClick = onDismiss) {
                        Icon(Icons.Filled.Close, contentDescription = "إغلاق", tint = BrandPlum700)
                    }
                }
                if (pageCount <= 0) {
                    Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                        Text("تعذر قراءة صفحات هذا الملف", color = TextMuted)
                    }
                } else {
                    LazyColumn(
                        modifier = Modifier
                            .fillMaxSize()
                            .padding(horizontal = 16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp),
                        contentPadding = PaddingValues(bottom = 24.dp)
                    ) {
                        items(count = pageCount, key = { it }) { pageIndex ->
                            PdfPageImage(file = file, pageIndex = pageIndex)
                        }
                    }
                }
            }
        }
    }
}

/** One PDF page, rendered on demand; its bitmap is released when scrolled away. */
@Composable
private fun PdfPageImage(file: File, pageIndex: Int) {
    val bitmap by produceState<Bitmap?>(null, file, pageIndex) {
        value = runCatching { withContext(Dispatchers.IO) { renderPdfPage(file, pageIndex) } }.getOrNull()
    }

    Box(
        modifier = Modifier
            .fillMaxWidth()
            .clip(MaterialTheme.shapes.large)
            .background(Surface)
    ) {
        val page = bitmap
        if (page != null) {
            Image(
                bitmap = page.asImageBitmap(),
                contentDescription = "صفحة ${pageIndex + 1}",
                contentScale = ContentScale.FillWidth,
                modifier = Modifier
                    .fillMaxWidth()
                    .aspectRatio(page.width.toFloat() / page.height.coerceAtLeast(1))
            )
        } else {
            Box(
                modifier = Modifier
                    .fillMaxWidth()
                    .height(220.dp),
                contentAlignment = Alignment.Center
            ) {
                CircularProgressIndicator(color = BrandPlum)
            }
        }
        Text(
            text = "${pageIndex + 1}",
            style = MaterialTheme.typography.labelMedium,
            color = MaterialTheme.colorScheme.onPrimary,
            modifier = Modifier
                .align(Alignment.TopStart)
                .padding(8.dp)
                .clip(MaterialTheme.shapes.small)
                .background(BrandPlum700)
                .padding(horizontal = 8.dp, vertical = 2.dp)
        )
    }
}

private fun pdfPageCount(file: File): Int {
    val descriptor = ParcelFileDescriptor.open(file, ParcelFileDescriptor.MODE_READ_ONLY)
    return descriptor.use { pfd -> PdfRenderer(pfd).use { it.pageCount } }
}

/** Word document: no in-app renderer on Android, so show a card that opens the file. */
@Composable
private fun CardDocumentMedia(url: String, mime: String, label: String) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()

    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(MaterialTheme.shapes.large)
            .background(BrandIvory)
            .clickable {
                scope.launch {
                    runCatching {
                        val file = downloadMediaFile(context, url)
                        withContext(Dispatchers.Main) { openMediaFile(context, file, mime) }
                    }.onFailure {
                        withContext(Dispatchers.Main) {
                            Toast.makeText(context, "تعذر فتح المستند", Toast.LENGTH_LONG).show()
                        }
                    }
                }
            }
            .padding(16.dp),
        verticalAlignment = Alignment.CenterVertically
    ) {
        Icon(Icons.Filled.Description, contentDescription = null, tint = BrandPlum700, modifier = Modifier.size(36.dp))
        Spacer(modifier = Modifier.width(12.dp))
        Column(modifier = Modifier.weight(1f)) {
            Text(mediaDisplayName(url), style = MaterialTheme.typography.bodyMedium, color = TextPrimary)
            Text("$label — اضغط للفتح", style = MaterialTheme.typography.bodySmall, color = TextMuted)
        }
    }
}

private fun mediaDisplayName(url: String): String =
    Uri.parse(url).lastPathSegment?.let { Uri.decode(it) } ?: "ملف تعليمي"

private fun renderPdfPage(file: File, pageIndex: Int): Bitmap? {
    val descriptor = ParcelFileDescriptor.open(file, ParcelFileDescriptor.MODE_READ_ONLY)
    return descriptor.use { pfd ->
        PdfRenderer(pfd).use { renderer ->
            if (pageIndex < 0 || pageIndex >= renderer.pageCount) {
                null
            } else {
                renderer.openPage(pageIndex).use { page ->
                    val width = 1200
                    val height = (width.toFloat() * page.height / page.width).toInt().coerceAtLeast(1)
                    val bitmap = Bitmap.createBitmap(width, height, Bitmap.Config.ARGB_8888)
                    page.render(bitmap, null, null, PdfRenderer.Page.RENDER_MODE_FOR_DISPLAY)
                    bitmap
                }
            }
        }
    }
}
