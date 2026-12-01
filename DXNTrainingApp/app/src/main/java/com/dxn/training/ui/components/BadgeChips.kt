package com.dxn.training.ui.components

import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.Spacer
import androidx.compose.ui.Alignment
import androidx.compose.material3.Icon
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.material.icons.rounded.EmojiEvents
import androidx.compose.material.icons.rounded.LocalFireDepartment
import androidx.compose.material.icons.rounded.WorkspacePremium
import androidx.compose.material.icons.Icons
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import com.dxn.training.ui.text.g
import com.dxn.training.ui.theme.BrandPlum50
import com.dxn.training.ui.theme.BrandPlum700
import com.dxn.training.ui.theme.TextMuted
import com.dxn.training.ui.theme.XpContainer
import com.dxn.training.ui.theme.XpText

internal data class BadgePresentation(
    val icon: ImageVector,
    val maleLabel: String,
    val femaleLabel: String
)

/** Single source of truth for the three server-computed badge ids (D5 option أ). */
internal fun badgePresentation(id: String): BadgePresentation? = when (id) {
    "first_section" -> BadgePresentation(Icons.Rounded.WorkspacePremium, "أول قسم", "أول قسم")
    "streak_7" -> BadgePresentation(Icons.Rounded.LocalFireDepartment, "سلسلة ٧ أيام", "سلسلة ٧ أيام")
    "all_complete" -> BadgePresentation(Icons.Rounded.EmojiEvents, "إكمال كامل", "إكمال كامل")
    else -> null
}

@Composable
fun BadgeChips(badgeIds: List<String>, modifier: Modifier = Modifier) {
    val badges = badgeIds.mapNotNull { id -> badgePresentation(id)?.let { id to it } }
    if (badges.isEmpty()) {
        Text(
            text = g("لا توجد أوسمة بعد", "لا توجد أوسمة بعد"),
            style = MaterialTheme.typography.bodyMedium,
            color = TextMuted,
            modifier = modifier
        )
        return
    }

    Row(modifier = modifier, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        badges.forEach { (id, badge) ->
            val isCompletion = id == "all_complete"
            Surface(
                shape = RoundedCornerShape(12.dp),
                color = if (isCompletion) XpContainer else BrandPlum50
            ) {
                val tint = if (isCompletion) XpText else BrandPlum700
                Row(
                    modifier = Modifier.padding(horizontal = 10.dp, vertical = 6.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Icon(badge.icon, contentDescription = null, tint = tint, modifier = Modifier.size(16.dp))
                    Spacer(Modifier.width(4.dp))
                    Text(
                        text = g(badge.maleLabel, badge.femaleLabel),
                        style = MaterialTheme.typography.labelMedium,
                        color = tint
                    )
                }
            }
        }
    }
}
