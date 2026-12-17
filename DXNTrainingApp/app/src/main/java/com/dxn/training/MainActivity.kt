package com.dxn.training

import com.dxn.training.notify.Reminders
import android.os.Build
import android.content.pm.PackageManager
import android.Manifest
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.safeDrawing
import androidx.compose.foundation.layout.windowInsetsPadding
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.window.DialogProperties
import androidx.navigation.compose.rememberNavController
import com.dxn.training.data.remote.ApiClient
import com.dxn.training.data.remote.AppConfigResponse
import com.dxn.training.data.repository.AppConfigRepository
import com.dxn.training.data.repository.isForcedUpdate
import com.dxn.training.ui.navigation.AppNavigation
import com.dxn.training.ui.theme.BrandIvory
import com.dxn.training.ui.theme.DXNTrainingTheme

class MainActivity : ComponentActivity() {
    private var pendingLeaderDxnId by mutableStateOf<String?>(null)
    private var pendingJoinCode by mutableStateOf<String?>(null)

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        ApiClient.init(this)
        Reminders.init(this)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU &&
            checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED
        ) {
            requestPermissions(arrayOf(Manifest.permission.POST_NOTIFICATIONS), 0)
        }
        pendingLeaderDxnId = extractLeaderDxnId(intent)
        pendingJoinCode = extractJoinCode(intent)
        enableEdgeToEdge()
        setContent {
            DXNTrainingTheme {
                Surface(
                    modifier = Modifier.fillMaxSize(),
                    color = MaterialTheme.colorScheme.background
                ) {
                    val navController = rememberNavController()
                    Box(
                        modifier = Modifier
                            .fillMaxSize()
                            .background(BrandIvory)
                            .windowInsetsPadding(WindowInsets.safeDrawing)
                    ) {
                        AppNavigation(
                            navController = navController,
                            pendingLeaderDxnId = pendingLeaderDxnId,
                            onLeaderDxnIdConsumed = { pendingLeaderDxnId = null },
                            pendingJoinCode = pendingJoinCode,
                            onJoinCodeConsumed = { pendingJoinCode = null }
                        )

                        // Forced update: non-dismissible gate when the server
                        // publishes a newer build than the installed one.
                        var forcedUpdateConfig by remember { mutableStateOf<AppConfigResponse?>(null) }
                        LaunchedEffect(Unit) {
                            val config = AppConfigRepository(ApiClient.api, applicationContext).load()
                            if (isForcedUpdate(BuildConfig.VERSION_CODE, config.appVersionCode)) {
                                forcedUpdateConfig = config
                            }
                        }
                        forcedUpdateConfig?.let { config ->
                            AlertDialog(
                                onDismissRequest = {},
                                properties = DialogProperties(
                                    dismissOnBackPress = false,
                                    dismissOnClickOutside = false
                                ),
                                title = { Text("تحديث التطبيق مطلوب") },
                                text = {
                                    Text(
                                        "يتوفر إصدار أحدث من التطبيق" +
                                            (config.appVersion?.let { " ($it)" } ?: "") +
                                            "، ويجب تحديثه للمتابعة."
                                    )
                                },
                                confirmButton = {
                                    TextButton(
                                        enabled = !config.appDownloadUrl.isNullOrBlank(),
                                        onClick = {
                                            config.appDownloadUrl?.let { url ->
                                                startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url)))
                                            }
                                        }
                                    ) { Text("تحميل التحديث") }
                                }
                            )
                        }
                    }
                }
            }
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        extractLeaderDxnId(intent)?.let { pendingLeaderDxnId = it }
        extractJoinCode(intent)?.let { pendingJoinCode = it }
    }

    private fun extractJoinCode(intent: Intent?): String? {
        val data = intent?.data ?: return null
        if (intent.action != Intent.ACTION_VIEW) return null
        if (data.scheme != "https" || data.host != "dxn-train.dockhosting.cloud") return null
        return extractJoinCodeFromSegments(data.pathSegments)
    }

    private fun extractLeaderDxnId(intent: Intent?): String? {
        val data = intent?.data ?: return null
        if (intent.action != Intent.ACTION_VIEW) return null
        if (data.scheme != "https" || data.host != "dxn-train.dockhosting.cloud") return null
        val segments = data.pathSegments
        if (segments.size != 2 || segments[0] != "join") return null
        val dxnId = segments[1]
        return dxnId.takeIf { it.matches(Regex("^[A-Za-z0-9-]{1,32}$")) }
    }
}

/** Tenant code from a `/t/{code}` invite path, e.g. `["t", "tajweed"]` -> `"tajweed"`. */
fun extractJoinCodeFromSegments(segments: List<String>?): String? {
    if (segments == null || segments.size != 2 || segments[0] != "t") return null
    return segments[1].takeIf { it.matches(Regex("^[A-Za-z0-9-]{3,32}$")) }
}
