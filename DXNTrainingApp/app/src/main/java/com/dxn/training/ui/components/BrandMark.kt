package com.dxn.training.ui.components

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.compositionLocalOf
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalLayoutDirection
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.LayoutDirection
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import coil.compose.AsyncImage
import com.dxn.training.R
import com.dxn.training.data.remote.AppConfigResponse
import com.dxn.training.ui.theme.*

/** Current tenant branding config, provided by the navigation host once loaded. */
val LocalAppConfig = compositionLocalOf<AppConfigResponse?> { null }

enum class BrandMarkSize { Small, Large }

@Composable
fun BrandMark(
    size: BrandMarkSize = BrandMarkSize.Small,
    onDark: Boolean = false,
    modifier: Modifier = Modifier
) {
    val large = size == BrandMarkSize.Large
    val nameColor = if (onDark) Surface else BrandPlum
    val dxnColor = if (onDark) BrandRose300 else BrandRose600

    val config = LocalAppConfig.current
    val teamName = config?.teamName?.takeIf { it.isNotBlank() } ?: "حكاية تميّز"
    val isDefaultTenant = config?.teamCode == null || config.teamCode == "dxn"
    val logoSize = if (large) 128.dp else 40.dp

    val logo: @Composable () -> Unit = {
        when {
            !config?.logoUrl.isNullOrBlank() -> AsyncImage(
                model = config!!.logoUrl,
                contentDescription = "شعار $teamName",
                contentScale = ContentScale.Crop,
                modifier = Modifier
                    .size(logoSize)
                    .clip(CircleShape)
            )
            isDefaultTenant -> Image(
                painter = painterResource(R.drawable.brand_logo),
                contentDescription = "شعار $teamName",
                modifier = Modifier.size(logoSize)
            )
            else -> Box(
                modifier = Modifier
                    .size(logoSize)
                    .clip(CircleShape)
                    .background(BrandPlum),
                contentAlignment = Alignment.Center
            ) {
                Text(
                    text = teamName.firstOrNull()?.toString().orEmpty(),
                    color = Surface,
                    fontWeight = FontWeight.Bold,
                    fontSize = if (large) 56.sp else 20.sp
                )
            }
        }
    }

    CompositionLocalProvider(LocalLayoutDirection provides LayoutDirection.Rtl) {
        if (large) {
            Column(
                modifier = modifier,
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                logo()
                Spacer(modifier = Modifier.height(12.dp))
                Text(
                    text = teamName,
                    style = MaterialTheme.typography.headlineMedium,
                    fontWeight = FontWeight.Bold,
                    color = nameColor
                )
                if (isDefaultTenant) {
                    CompositionLocalProvider(LocalLayoutDirection provides LayoutDirection.Ltr) {
                        Text(
                            text = "DXN",
                            style = MaterialTheme.typography.labelLarge,
                            letterSpacing = 2.sp,
                            color = dxnColor
                        )
                    }
                }
            }
        } else {
            Row(
                modifier = modifier,
                verticalAlignment = Alignment.CenterVertically
            ) {
                logo()
                Spacer(modifier = Modifier.width(8.dp))
                Column(horizontalAlignment = Alignment.Start) {
                    Text(
                        text = teamName,
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.Bold,
                        color = nameColor
                    )
                    if (isDefaultTenant) {
                        CompositionLocalProvider(LocalLayoutDirection provides LayoutDirection.Ltr) {
                            Text(
                                text = "DXN",
                                style = MaterialTheme.typography.labelSmall,
                                letterSpacing = 2.sp,
                                color = dxnColor
                            )
                        }
                    }
                }
            }
        }
    }
}
