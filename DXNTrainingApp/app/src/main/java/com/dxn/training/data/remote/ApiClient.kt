package com.dxn.training.data.remote

import android.content.Context
import com.dxn.training.BuildConfig
import com.dxn.training.data.local.SessionStore
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.flow.MutableSharedFlow
import kotlinx.coroutines.flow.SharedFlow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.launch
import kotlinx.coroutines.runBlocking
import okhttp3.Interceptor
import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory

object ApiClient {
    @Volatile
    private var sessionStore: SessionStore? = null

    @Volatile
    private var cachedToken: String? = null

    @Volatile
    private var tokenLoaded = false

    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.IO)

    private val _logoutEvents = MutableSharedFlow<Unit>(extraBufferCapacity = 1)
    val logoutEvents: SharedFlow<Unit> = _logoutEvents

    fun init(context: Context) {
        if (sessionStore == null) {
            val store = SessionStore(context.applicationContext)
            sessionStore = store
            // Keep the token in memory so each request does not read DataStore from disk.
            scope.launch {
                store.session.collect { session ->
                    cachedToken = session?.token
                    tokenLoaded = true
                }
            }
        }
    }

    fun getSessionStore(): SessionStore? = sessionStore

    /** نقطة وصول واحدة للخدمة؛ تُنشأ مرة واحدة لأن OkHttp client مكلف. */
    val api: ApiService by lazy { create() }

    fun create(loggingEnabled: Boolean = BuildConfig.DEBUG): ApiService {
        val client = OkHttpClient.Builder().apply {
            if (loggingEnabled) {
                addInterceptor(
                    HttpLoggingInterceptor().apply {
                        level = HttpLoggingInterceptor.Level.BODY
                    }
                )
            }
            addInterceptor(Interceptor { chain ->
                val request = chain.request()
                val store = sessionStore
                val token = currentToken(store)
                val newRequest = request.newBuilder().apply {
                    addHeader("Accept", "application/json")
                    addHeader("X-Client", "android")
                    if (token != null) {
                        addHeader("Authorization", "Bearer $token")
                    }
                }.build()
                val response = chain.proceed(newRequest)
                // انتهت الجلسة: امسح التوكن وأبلغ الواجهة للعودة إلى الدخول.
                if (response.code == 401 && token != null) {
                    cachedToken = null
                    tokenLoaded = true
                    scope.launch { store?.clear() }
                    _logoutEvents.tryEmit(Unit)
                }
                response
            })
        }.build()

        return Retrofit.Builder()
            .baseUrl(BuildConfig.BASE_URL)
            .client(client)
            .addConverterFactory(GsonConverterFactory.create())
            .build()
            .create(ApiService::class.java)
    }

    /**
     * التوكن من الذاكرة بعد أول تحميل. أول طلب فقط يقرأ DataStore، وتتم تغطية
     * الحالة الابتدائية بـ runBlocking على خيط الشبكة لا على الخيط الرئيسي.
     */
    private fun currentToken(store: SessionStore?): String? {
        if (store == null) {
            return null
        }
        if (tokenLoaded) {
            return cachedToken
        }

        return runBlocking { store.session.first()?.token }.also {
            cachedToken = it
            tokenLoaded = true
        }
    }
}
