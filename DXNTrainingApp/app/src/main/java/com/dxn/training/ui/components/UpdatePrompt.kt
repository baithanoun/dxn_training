package com.dxn.training.ui.components

import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.window.DialogProperties
import com.dxn.training.BuildConfig
import com.dxn.training.data.remote.AppConfigResponse

/** True when the server publishes a newer build than the one installed and says where to get it. */
fun isUpdateAvailable(installedVersionCode: Int, latestVersionCode: Int?, downloadUrl: String?): Boolean =
    latestVersionCode != null && latestVersionCode > installedVersionCode && !downloadUrl.isNullOrBlank()

/**
 * Mandatory update gate: when a newer APK is published this dialog cannot be
 * dismissed (no back/outside tap, no "later" button). Android does not allow
 * a sideloaded app to replace itself silently, so the download opens in the
 * browser and the system installer replaces the current version (same
 * signing key required), keeping the account and progress.
 */
@Composable
fun UpdatePrompt(config: AppConfigResponse?) {
    // Google Play updates its own build and forbids updates from anywhere else.
    if (!BuildConfig.SELF_UPDATE) return
    val url = config?.appDownloadUrl
    if (!isUpdateAvailable(BuildConfig.VERSION_CODE, config?.appVersionCode, url)) return

    val uriHandler = LocalUriHandler.current
    AlertDialog(
        onDismissRequest = {},
        properties = DialogProperties(dismissOnBackPress = false, dismissOnClickOutside = false),
        title = { Text("تحديث التطبيق مطلوب") },
        text = {
            Text(
                "الإصدار ${config?.appVersion ?: ""} متاح الآن. يجب تحديث التطبيق للمتابعة — " +
                    "حمّل التحديث ثم ثبّته، وسيحلّ محل النسخة الحالية مع الاحتفاظ بحسابك وتقدّمك."
            )
        },
        confirmButton = {
            TextButton(onClick = { uriHandler.openUri(url!!) }) { Text("تحديث الآن") }
        }
    )
}
