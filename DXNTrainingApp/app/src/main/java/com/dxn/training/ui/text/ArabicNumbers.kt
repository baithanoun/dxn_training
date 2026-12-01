package com.dxn.training.ui.text

/** "0 أيام", "يوم واحد", "يومان", "3 أيام" … "10 أيام", "11 يوماً" — Arabic count agreement for days. */
fun daysLabel(count: Int): String = when {
    count == 1 -> "يوم واحد"
    count == 2 -> "يومان"
    count in 3..10 -> "$count أيام"
    count % 100 in 3..10 -> "$count أيام"
    else -> if (count == 0) "0 أيام" else "$count يوماً"
}
