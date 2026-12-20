package com.dxn.training.ui.viewmodel

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.dxn.training.data.remote.ReviewAnswerRequest
import com.dxn.training.data.remote.ReviewAnswerResponse
import com.dxn.training.data.remote.ReviewItemResponse
import com.dxn.training.data.repository.ReviewRepository
import com.dxn.training.notify.Reminders
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.launch
import retrofit2.HttpException

/** One review sitting. The server grades; this only tracks where the user is. */
data class ReviewSession(
    val items: List<ReviewItemResponse>,
    val index: Int = 0,
    val result: ReviewAnswerResponse? = null,
    val correctCount: Int = 0
) {
    val current: ReviewItemResponse? get() = items.getOrNull(index)
    val finished: Boolean get() = current == null

    fun answered(r: ReviewAnswerResponse): ReviewSession =
        if (result != null || finished) this else copy(result = r, correctCount = correctCount + if (r.correct) 1 else 0)

    fun next(): ReviewSession = if (result == null) this else copy(index = index + 1, result = null)

    /** The question was unpublished or deleted while the session was open. */
    fun withoutCurrent(): ReviewSession = copy(items = items.filterIndexed { i, _ -> i != index }, result = null)
}

class ReviewViewModel(private val repository: ReviewRepository = ReviewRepository()) : ViewModel() {
    private val _dueCount = MutableStateFlow(0)
    val dueCount: StateFlow<Int> = _dueCount
    private val _session = MutableStateFlow<ReviewSession?>(null)
    val session: StateFlow<ReviewSession?> = _session
    private val _error = MutableStateFlow<String?>(null)
    val error: StateFlow<String?> = _error
    private val _busy = MutableStateFlow(false)
    val busy: StateFlow<Boolean> = _busy

    /** A failure hides the card but keeps the count the evening reminder uses. */
    fun refreshDue() {
        viewModelScope.launch {
            repository.loadDue()
                .onSuccess { showDue(it.dueCount) }
                .onFailure { _dueCount.value = 0 }
        }
    }

    /** On logout: the next user must not see or be reminded of this user's questions. */
    fun clear() {
        _session.value = null
        showDue(0)
    }

    fun start() {
        _session.value = null
        run {
            repository.loadDue()
                .onSuccess { _session.value = ReviewSession(it.items.orEmpty()) }
                .onFailure { _error.value = "تعذّر تحميل الأسئلة. تحقق من الاتصال ثم أعد المحاولة." }
        }
    }

    fun submit(optionId: String?, orderedOptionIds: List<String>?) {
        val item = _session.value?.takeIf { it.result == null }?.current ?: return
        run {
            repository.answer(ReviewAnswerRequest(item.roundId, optionId, orderedOptionIds))
                .onSuccess {
                    _session.value = _session.value?.answered(it)
                    Reminders.markActiveToday()
                }
                .onFailure {
                    if (it is HttpException && it.code() == 404) _session.value = _session.value?.withoutCurrent()
                    else _error.value = "تعذّر الإرسال. أعد المحاولة."
                }
        }
    }

    fun next() {
        _session.value = _session.value?.next()
    }

    private fun showDue(count: Int) {
        _dueCount.value = count
        Reminders.setDueReviews(count)
    }

    /** One request at a time, so a double tap cannot send an answer twice. */
    private fun run(block: suspend () -> Unit) {
        if (_busy.value) return
        _busy.value = true
        _error.value = null
        viewModelScope.launch {
            try {
                block()
            } finally {
                _busy.value = false
            }
        }
    }
}
