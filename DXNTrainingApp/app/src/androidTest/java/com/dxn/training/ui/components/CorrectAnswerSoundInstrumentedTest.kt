package com.dxn.training.ui.components

import android.content.Context
import androidx.test.core.app.ApplicationProvider
import androidx.test.ext.junit.runners.AndroidJUnit4
import org.junit.Assert.assertNotEquals
import org.junit.Test
import org.junit.runner.RunWith

@RunWith(AndroidJUnit4::class)
class CorrectAnswerSoundInstrumentedTest {
    @Test
    fun correctSoundAssetExistsAndPlayCompletes() {
        val context = ApplicationProvider.getApplicationContext<Context>()
        val soundResId = context.resources.getIdentifier("correct", "raw", context.packageName)
        assertNotEquals("res/raw/correct.ogg must be packaged", 0, soundResId)
        CorrectAnswerSound.play(context)
    }
}
