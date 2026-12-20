package com.dxn.training.notify

import android.Manifest
import android.app.AlarmManager
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import com.dxn.training.MainActivity
import com.dxn.training.data.model.TeamMeeting
import com.dxn.training.ui.text.questionsLabel
import java.time.LocalDate
import java.time.LocalTime
import java.time.OffsetDateTime
import java.time.ZoneId

/**
 * Local reminders scheduled on the device (no push server needed):
 * a meeting reminder 15 minutes before each upcoming team meeting, and a daily
 * evening nudge when the user has not completed a level today.
 * shortcut: alarms are re-armed whenever the app opens or meetings load, so a reboot
 * loses them until then; switch to FCM/WorkManager if reminders must survive reboots.
 */
object Reminders {
    private const val CHANNEL = "reminders"
    private const val PREFS = "reminders"
    private const val KEY_LAST_ACTIVE = "last_active_day"
    private const val KEY_DUE_REVIEWS = "due_reviews"
    private const val DAILY_HOUR = 19
    private const val DAILY_CODE = 1

    private lateinit var appContext: Context

    fun init(context: Context) {
        appContext = context.applicationContext
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val channel = NotificationChannel(CHANNEL, "التذكيرات", NotificationManager.IMPORTANCE_DEFAULT)
            channel.description = "تذكير الاجتماعات والتعلّم اليومي"
            appContext.getSystemService(NotificationManager::class.java).createNotificationChannel(channel)
        }
        scheduleDaily()
    }

    /** Called after a level is completed: today's evening nudge is no longer needed. */
    fun markActiveToday() {
        if (!::appContext.isInitialized) return
        appContext.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit()
            .putString(KEY_LAST_ACTIVE, LocalDate.now().toString()).apply()
    }

    /**
     * shortcut: the count seen when the app last loaded it; questions falling due later are not
     * counted until the next open.
     */
    fun setDueReviews(count: Int) {
        if (!::appContext.isInitialized) return
        appContext.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit().putInt(KEY_DUE_REVIEWS, count).apply()
    }

    internal fun dueReviews(context: Context): Int =
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE).getInt(KEY_DUE_REVIEWS, 0)

    fun scheduleMeetings(meetings: List<TeamMeeting>) {
        if (!::appContext.isInitialized) return
        val now = System.currentTimeMillis()
        meetings.forEach { m ->
            val start = runCatching { OffsetDateTime.parse(m.scheduledAt).toInstant().toEpochMilli() }.getOrNull() ?: return@forEach
            val at = start - 15 * 60_000
            if (at <= now) return@forEach
            schedule(m.id.hashCode(), at, "اجتماع بعد 15 دقيقة", m.title)
        }
    }

    private fun scheduleDaily() {
        var next = LocalDate.now().atTime(LocalTime.of(DAILY_HOUR, 0)).atZone(ZoneId.systemDefault())
        if (!next.toInstant().isAfter(java.time.Instant.now())) next = next.plusDays(1)
        schedule(DAILY_CODE, next.toInstant().toEpochMilli(), "", "", daily = true)
    }

    private fun schedule(code: Int, atMillis: Long, title: String, text: String, daily: Boolean = false) {
        val intent = Intent(appContext, ReminderReceiver::class.java)
            .putExtra("title", title).putExtra("text", text).putExtra("daily", daily)
        val pending = PendingIntent.getBroadcast(appContext, code, intent, PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
        // Inexact window: needs no exact-alarm permission; a few minutes' slack is fine for reminders.
        appContext.getSystemService(AlarmManager::class.java)
            .setWindow(AlarmManager.RTC_WAKEUP, atMillis, 5 * 60_000, pending)
    }

    internal fun show(context: Context, code: Int, title: String, text: String) {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU &&
            ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED
        ) return
        val open = PendingIntent.getActivity(
            context, 0, Intent(context, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP),
            PendingIntent.FLAG_IMMUTABLE
        )
        val n = NotificationCompat.Builder(context, CHANNEL)
            .setSmallIcon(android.R.drawable.ic_popup_reminder)
            .setContentTitle(title)
            .setContentText(text)
            .setContentIntent(open)
            .setAutoCancel(true)
            .build()
        NotificationManagerCompat.from(context).notify(code, n)
    }

    internal fun activeToday(context: Context): Boolean =
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE).getString(KEY_LAST_ACTIVE, null) == LocalDate.now().toString()
}

class ReminderReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.getBooleanExtra("daily", false)) {
            if (!Reminders.activeToday(context)) {
                val due = Reminders.dueReviews(context)
                if (due > 0) {
                    Reminders.show(context, 1, "لديك ${questionsLabel(due)} للمراجعة", "دقائق قليلة تثبّت ما تعلمته.")
                } else {
                    Reminders.show(context, 1, "لا تكسر سلسلتك 🔥", "مستوى واحد اليوم يكفي للحفاظ على تقدّمك.")
                }
            }
            Reminders.init(context) // re-arm tomorrow's reminder
            return
        }
        Reminders.show(
            context,
            (intent.getStringExtra("text") ?: "").hashCode(),
            intent.getStringExtra("title") ?: "تذكير",
            intent.getStringExtra("text") ?: ""
        )
    }
}
