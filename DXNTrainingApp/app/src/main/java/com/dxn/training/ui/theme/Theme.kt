package com.dxn.training.ui.theme

import androidx.compose.ui.unit.LayoutDirection
import androidx.compose.ui.platform.LocalLayoutDirection
import androidx.compose.runtime.CompositionLocalProvider
import android.app.Activity
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.SideEffect
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.toArgb
import androidx.compose.ui.platform.LocalView
import androidx.core.view.WindowCompat

private val LightColorScheme = lightColorScheme(
    primary = BrandPlum,
    onPrimary = Color.White,
    primaryContainer = BrandPlum50,
    onPrimaryContainer = BrandPlum,
    secondary = BrandRose600,
    onSecondary = Color.White,
    secondaryContainer = BrandRose50,
    onSecondaryContainer = BrandPlum,
    tertiary = Leaf,
    onTertiary = Color.White,
    tertiaryContainer = LeafContainer,
    onTertiaryContainer = LeafText,
    background = BrandIvory,
    onBackground = TextPrimary,
    surface = Surface,
    onSurface = TextPrimary,
    onSurfaceVariant = TextMuted,
    error = Error,
    onError = Color.White,
    errorContainer = ErrorContainer,
    outline = BrandPlum100
)

// Screens use fixed brand colors, so the app stays light even in system dark mode.
@Composable
fun DXNTrainingTheme(content: @Composable () -> Unit) {
    val colorScheme = LightColorScheme
    val view = LocalView.current
    if (!view.isInEditMode) {
        SideEffect {
            val window = (view.context as Activity).window
            window.statusBarColor = colorScheme.background.toArgb()
            WindowCompat.getInsetsController(window, view).isAppearanceLightStatusBars = true
        }
    }

    // Arabic-only app: keep RTL even when the device language is LTR (e.g. English).
    CompositionLocalProvider(LocalLayoutDirection provides LayoutDirection.Rtl) {
        MaterialTheme(
            colorScheme = colorScheme,
            typography = Typography,
            content = content
        )
    }
}
