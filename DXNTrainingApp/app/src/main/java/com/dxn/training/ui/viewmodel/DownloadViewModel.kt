package com.dxn.training.ui.viewmodel

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.dxn.training.data.local.MediaFiles
import com.dxn.training.data.local.downloadable
import com.dxn.training.data.model.Skill
import java.io.File
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

sealed class DownloadState {
    data class Running(val done: Int, val total: Int) : DownloadState()
    data class Failed(val missing: Int) : DownloadState()
}

fun mediaFiles(context: android.content.Context) =
    MediaFiles(File(context.filesDir, "media"), File(context.cacheDir, "cardmedia"))

class DownloadViewModel(app: Application) : AndroidViewModel(app) {
    private val files = mediaFiles(app)
    private val _states = MutableStateFlow(emptyMap<String, DownloadState>())
    val states: StateFlow<Map<String, DownloadState>> = _states

    fun isDownloaded(skill: Skill): Boolean = skill.downloadable(false).ifEmpty { skill.downloadable(true) }.all(files::isSaved)

    fun download(skill: Skill, withVideo: Boolean) {
        if (_states.value[skill.id] is DownloadState.Running) return
        val media = skill.downloadable(withVideo)
        _states.update { it + (skill.id to DownloadState.Running(0, media.size)) }
        viewModelScope.launch {
            var missing = 0
            media.forEachIndexed { i, item ->
                withContext(Dispatchers.IO) { runCatching { files.save(item.url) } }.onFailure { missing++ }
                _states.update { it + (skill.id to DownloadState.Running(i + 1, media.size)) }
            }
            _states.update { if (missing == 0) it - skill.id else it + (skill.id to DownloadState.Failed(missing)) }
        }
    }

    fun delete(skill: Skill) {
        viewModelScope.launch {
            withContext(Dispatchers.IO) { files.delete(skill.downloadable(true)) }
            // A new map instance makes the screen ask again what is on the device.
            _states.update { it + (skill.id to DownloadState.Running(0, 0)) }
            _states.update { it - skill.id }
        }
    }
}
