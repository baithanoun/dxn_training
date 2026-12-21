package com.dxn.training.ui.navigation

import android.net.ConnectivityManager
import android.net.Network
import android.net.NetworkCapabilities
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.navigation.NavHostController
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.navArgument
import com.dxn.training.BuildConfig
import com.dxn.training.data.local.ContentCache
import com.dxn.training.data.local.PendingCompletions
import com.dxn.training.data.local.ProgressCache
import com.dxn.training.data.local.SessionStore
import com.dxn.training.data.model.Level
import com.dxn.training.data.remote.ApiClient
import com.dxn.training.data.remote.ApiService
import com.dxn.training.data.remote.AnswerDto
import com.dxn.training.data.remote.AppConfigResponse
import com.dxn.training.data.remote.EventSender
import com.dxn.training.data.repository.AppConfigRepository
import com.dxn.training.data.repository.ContentRepository
import com.dxn.training.data.repository.TeamChatRepository
import com.dxn.training.data.repository.UserRepository
import com.dxn.training.ui.components.LocalAppConfig
import com.dxn.training.ui.components.UpdatePrompt
import com.dxn.training.ui.screens.*
import com.dxn.training.ui.text.LocalGender
import com.dxn.training.ui.text.toGender
import com.dxn.training.ui.theme.BrandPlum
import com.dxn.training.ui.viewmodel.*
import java.io.File
import kotlinx.coroutines.flow.first

private const val PLAY_STORE_URL = "https://play.google.com/store/apps/details?id=${BuildConfig.APPLICATION_ID}"

/** Clears a deep-linked invite id only when an existing session ends, not while logged out. */
internal fun shouldClearPendingLeaderDxnId(previousUserId: String?, currentUserId: String?): Boolean =
    previousUserId != null && currentUserId == null

/** The screen that plays a level's own type. */
private fun exerciseRoute(level: Level): String = when (level.type) {
    "chat_battle" -> Screen.ChatBattle.createRoute(level.id)
    "match_pairs" -> Screen.MatchPairs.createRoute(level.id)
    "order_sequence" -> Screen.OrderSequence.createRoute(level.id)
    "lesson" -> Screen.Lesson.createRoute(level.id)
    else -> Screen.Quiz.createRoute(level.id)
}

/** Opening a level shows its cards first; exercises made in the admin panel have none and start directly. */
internal fun openLevelRoute(level: Level): String =
    if (level.cards.isNotEmpty()) Screen.Lesson.createRoute(level.id) else exerciseRoute(level)

/**
 * After a level submits, continue to the next level in its skill (lesson ->
 * exercises in order); only the skill's last level lands on the result screen.
 */
private fun NavHostController.navigateAfterLevel(
    contentRepository: ContentRepository,
    levelId: String,
    currentRoute: String
) {
    val next = contentRepository.nextLevel(levelId)
    val destination = if (next == null) {
        Screen.Completion.createRoute(levelId)
    } else {
        exerciseRoute(next)
    }
    navigate(destination) { popUpTo(currentRoute) { inclusive = true } }
}

class AuthViewModelFactory(
    private val api: ApiService,
    private val sessionStore: SessionStore,
    private val appConfigRepository: AppConfigRepository? = null,
    private val contentRepository: ContentRepository? = null
) : ViewModelProvider.Factory {
    @Suppress("UNCHECKED_CAST")
    override fun <T : ViewModel> create(modelClass: Class<T>): T {
        if (modelClass.isAssignableFrom(AuthViewModel::class.java)) {
            return AuthViewModel(
                api = api,
                sessionStore = sessionStore,
                appConfigRepository = appConfigRepository,
                contentRepository = contentRepository
            ) as T
        }
        throw IllegalArgumentException("Unknown ViewModel class")
    }
}

class HomeViewModelFactory(
    private val contentRepository: ContentRepository,
    private val userRepository: UserRepository,
    private val sessionStore: SessionStore
) : ViewModelProvider.Factory {
    @Suppress("UNCHECKED_CAST")
    override fun <T : ViewModel> create(modelClass: Class<T>): T {
        if (modelClass.isAssignableFrom(HomeViewModel::class.java)) {
            return HomeViewModel(
                contentRepository = contentRepository,
                userRepository = userRepository,
                sessionStore = sessionStore
            ) as T
        }
        throw IllegalArgumentException("Unknown ViewModel class")
    }
}

class ProfileViewModelFactory(
    private val userRepository: UserRepository,
    private val sessionStore: SessionStore
) : ViewModelProvider.Factory {
    @Suppress("UNCHECKED_CAST")
    override fun <T : ViewModel> create(modelClass: Class<T>): T {
        if (modelClass.isAssignableFrom(ProfileViewModel::class.java)) {
            return ProfileViewModel(
                userRepository = userRepository,
                sessionStore = sessionStore
            ) as T
        }
        throw IllegalArgumentException("Unknown ViewModel class")
    }
}

class CompletionViewModelFactory(
    private val contentRepository: ContentRepository
) : ViewModelProvider.Factory {
    @Suppress("UNCHECKED_CAST")
    override fun <T : ViewModel> create(modelClass: Class<T>): T {
        if (modelClass.isAssignableFrom(CompletionViewModel::class.java)) {
            return CompletionViewModel(contentRepository = contentRepository) as T
        }
        throw IllegalArgumentException("Unknown ViewModel class")
    }
}

@Composable
fun AppNavigation(
    navController: NavHostController,
    pendingLeaderDxnId: String? = null,
    onLeaderDxnIdConsumed: () -> Unit = {},
    pendingJoinCode: String? = null,
    onJoinCodeConsumed: () -> Unit = {}
) {
    val context = LocalContext.current
    val api = ApiClient.api
    val sessionStore = remember { ApiClient.getSessionStore() ?: SessionStore(context.applicationContext) }
    val userRepository = remember { UserRepository(api) }
    val contentCache = remember { ContentCache(context.applicationContext) }
    val contentRepository = remember { 
        val dir = context.applicationContext.filesDir
        ContentRepository.getInstance(
            api, sessionStore, userRepository, contentCache,
            PendingCompletions(File(dir, "pending-completions.json")),
            ProgressCache(File(dir, "progress-cache.json")),
            mediaFiles(context.applicationContext)
        )
    }
    val appConfigRepository = remember { AppConfigRepository(ApiClient.api, context.applicationContext) }
    var appConfig by remember { mutableStateOf<AppConfigResponse?>(null) }
    val completionViewModel: CompletionViewModel = viewModel(
        factory = CompletionViewModelFactory(contentRepository)
    )
    val authViewModel: AuthViewModel = viewModel(
        factory = AuthViewModelFactory(api, sessionStore, appConfigRepository, contentRepository)
    )
    val homeViewModel: HomeViewModel = viewModel(
        factory = HomeViewModelFactory(contentRepository, userRepository, sessionStore)
    )
    val teamViewModel: TeamViewModel = viewModel()
    val teamMeetingViewModel: TeamMeetingViewModel = viewModel()
    val chatViewModel: ChatViewModel = viewModel()
    val teamChatViewModel: TeamChatViewModel = viewModel()
    val reviewViewModel: ReviewViewModel = viewModel()
    val profileViewModel: ProfileViewModel = viewModel(
        factory = ProfileViewModelFactory(userRepository, sessionStore)
    )

    val session by sessionStore.session.collectAsState(initial = null)
    val profile by userRepository.user.collectAsState()
    var sessionChecked by remember { mutableStateOf(false) }
    var previousSessionUserId by remember { mutableStateOf(session?.userId) }
    // Reload branding whenever the signed-in user changes (tenant code synced at login).
    LaunchedEffect(session?.userId) {
        appConfig = appConfigRepository.load()
    }
    LaunchedEffect(session?.userId) {
        if (shouldClearPendingLeaderDxnId(previousSessionUserId, session?.userId)) {
            onLeaderDxnIdConsumed()
            reviewViewModel.clear()
        }
        previousSessionUserId = session?.userId
    }
    LaunchedEffect(Unit) {
        val currentSession = sessionStore.session.first()
        sessionChecked = true
        // حدث فتح التطبيق مرة واحدة عند بدء التطبيق بحالة تسجيل دخول صالحة.
        if (currentSession != null) {
            EventSender.send("app_opened")
        }
    }
    // Back online: send what waited and replace the saved content with fresh content.
    DisposableEffect(Unit) {
        val connectivity = context.getSystemService(ConnectivityManager::class.java)
        val callback = object : ConnectivityManager.NetworkCallback() {
            override fun onCapabilitiesChanged(network: Network, capabilities: NetworkCapabilities) {
                val needed = contentRepository.pendingCount.value > 0 || !contentRepository.loadedFromNetwork.value
                if (needed && !contentRepository.isLoading.value) homeViewModel.refresh()
            }
        }
        connectivity.registerDefaultNetworkCallback(callback)
        onDispose { connectivity.unregisterNetworkCallback(callback) }
    }
    LaunchedEffect(Unit) {
        ApiClient.logoutEvents.collect {
            navController.navigate(Screen.Login.route) {
                popUpTo(0) { inclusive = true }
            }
        }
    }

    if (!sessionChecked) {
        androidx.compose.foundation.layout.Box(
            modifier = Modifier.fillMaxSize(),
            contentAlignment = Alignment.Center
        ) {
            CircularProgressIndicator(color = BrandPlum)
        }
        return
    }

    // الملف الشخصي المحدث أولاً، ثم الجنس المحفوظ في الجلسة (الحسابات القديمة بلا جنس → المذكر).
    val profileGender = profile.gender.takeIf { profile.id == session?.userId }
    val currentGender = (profileGender ?: session?.gender).toGender()
    CompositionLocalProvider(LocalGender provides currentGender, LocalAppConfig provides appConfig) {
        UpdatePrompt(appConfig)
        NavHost(
            navController = navController,
            startDestination = if (session != null) Screen.Main.route else Screen.Splash.route
        ) {
            composable(Screen.Splash.route) {
                SplashScreen(
                    onNavigate = {
                        navController.navigate(Screen.Onboarding.createRoute(1)) {
                            popUpTo(Screen.Splash.route) { inclusive = true }
                        }
                    }
                )
            }

            composable(
                route = Screen.Onboarding.route,
                arguments = listOf(navArgument("page") { type = NavType.IntType })
            ) { backStackEntry ->
                val page = backStackEntry.arguments?.getInt("page") ?: 1
                val config = appConfig
                if (config == null) {
                    Box(
                        modifier = Modifier.fillMaxSize(),
                        contentAlignment = Alignment.Center
                    ) {
                        CircularProgressIndicator(color = BrandPlum)
                    }
                } else {
                    OnboardingScreen(
                        page = page,
                        config = config,
                        onNext = {
                            if (page < 3) {
                                navController.navigate(Screen.Onboarding.createRoute(page + 1))
                            } else {
                                navController.navigate(Screen.Login.route) {
                                    popUpTo(navController.graph.id) { inclusive = true }
                                }
                            }
                        },
                        onSignIn = {
                            navController.navigate(Screen.Login.route) {
                                popUpTo(navController.graph.id) { inclusive = true }
                            }
                        }
                    )
                }
            }

            composable(Screen.Login.route) {
                LoginScreen(
                    authViewModel = authViewModel,
                    onLogin = {
                        navController.navigate(Screen.Main.route) {
                            popUpTo(Screen.Login.route) { inclusive = true }
                        }
                    },
                    onRegister = { navController.navigate(Screen.Register.route) }
                )
            }

            composable(Screen.Register.route) {
                RegisterScreen(
                    authViewModel = authViewModel,
                    initialLeaderDxnId = pendingLeaderDxnId,
                    onLeaderDxnIdConsumed = onLeaderDxnIdConsumed,
                    pendingJoinCode = pendingJoinCode,
                    onJoinCodeConsumed = onJoinCodeConsumed,
                    appConfigRepository = appConfigRepository,
                    onRegister = {
                        navController.navigate(Screen.Main.route) {
                            popUpTo(Screen.Register.route) { inclusive = true }
                        }
                    },
                    onBack = { navController.popBackStack() }
                )
            }

            composable(
                route = Screen.TrainingSection.route,
                arguments = listOf(navArgument("sectionId") { type = NavType.StringType })
            ) { backStackEntry ->
                SectionScreen(
                    viewModel = homeViewModel,
                    sectionId = backStackEntry.arguments?.getString("sectionId") ?: return@composable,
                    onSkillClick = { skillId -> navController.navigate(Screen.TrainingSkill.createRoute(skillId)) },
                    onBack = { navController.popBackStack() }
                )
            }

            composable(
                route = Screen.TrainingSkill.route,
                arguments = listOf(navArgument("skillId") { type = NavType.StringType })
            ) { backStackEntry ->
                SkillScreen(
                    viewModel = homeViewModel,
                    skillId = backStackEntry.arguments?.getString("skillId") ?: return@composable,
                    onLevelClick = { levelId -> contentRepository.getLevel(levelId)?.let { navController.navigate(openLevelRoute(it)) } },
                    onBack = { navController.popBackStack() }
                )
            }

            composable(Screen.Review.route) {
                ReviewScreen(
                    viewModel = reviewViewModel,
                    onDone = {
                        homeViewModel.refresh() // the review may have extended the streak
                        navController.popBackStack()
                    }
                )
            }

            composable(Screen.Main.route) {
                val dueReviews by reviewViewModel.dueCount.collectAsState()
                // Runs again each time the user returns here from a level or a review.
                LaunchedEffect(session?.userId) { if (session != null) reviewViewModel.refreshDue() }
                MainScreen(
                    dueReviews = dueReviews,
                    onStartReview = { navController.navigate(Screen.Review.route) { launchSingleTop = true } },
                    homeViewModel = homeViewModel,
                    teamViewModel = teamViewModel,
                    profileViewModel = profileViewModel,
                    chatViewModel = chatViewModel,
                    meetingsViewModel = teamMeetingViewModel,
                    onChatOpen = { userId -> navController.navigate(Screen.ChatThread.createRoute(userId)) },
                    isLeader = session?.role.equals("LEADER", ignoreCase = true),
                    onLevelClick = { levelId ->
                        contentRepository.getLevel(levelId)?.let { navController.navigate(openLevelRoute(it)) }
                    },
                    onSectionClick = { sectionId -> navController.navigate(Screen.TrainingSection.createRoute(sectionId)) },
                    onMemberClick = { memberId ->
                        navController.navigate(Screen.TeamMember.createRoute(memberId))
                    },
                    onAdminClick = { navController.navigate(Screen.AdminOverview.route) },
                    onCertificateClick = { sectionId ->
                        navController.navigate(Screen.Certificate.createRoute(sectionId))
                    },
                    onLogout = {
                        authViewModel.logout()
                        navController.navigate(Screen.Login.route) {
                            popUpTo(0) { inclusive = true }
                        }
                    },
                    navController = navController
                )
            }

            composable(
                route = Screen.Lesson.route,
                arguments = listOf(navArgument("levelId") { type = NavType.StringType })
            ) { backStackEntry ->
                val levelId = backStackEntry.arguments?.getString("levelId") ?: return@composable
                LessonScreen(
                    levelId = levelId,
                    onStartQuiz = {
                        val level = contentRepository.getLevel(levelId)
                        when (level?.type) {
                            "chat_battle" -> navController.navigate(Screen.ChatBattle.createRoute(levelId))
                            "match_pairs" -> navController.navigate(Screen.MatchPairs.createRoute(levelId))
                            "order_sequence" -> navController.navigate(Screen.OrderSequence.createRoute(levelId))
                            else -> navController.navigate(Screen.Quiz.createRoute(levelId))
                        }
                    },
                    onFinishLesson = {
                        completionViewModel.submit(levelId, emptyList())
                        navController.navigateAfterLevel(contentRepository, levelId, Screen.Lesson.route)
                    },
                    onBack = { navController.popBackStack() },
                    contentRepository = contentRepository,
                    streak = profile.currentStreak
                )
            }

            composable(
                route = Screen.Quiz.route,
                arguments = listOf(navArgument("levelId") { type = NavType.StringType })
            ) { backStackEntry ->
                val levelId = backStackEntry.arguments?.getString("levelId") ?: return@composable
                QuizScreen(
                    levelId = levelId,
                    onComplete = { answers ->
                        completionViewModel.submit(levelId, answers)
                        navController.navigateAfterLevel(contentRepository, levelId, Screen.Quiz.route)
                    },
                    onBack = { navController.popBackStack() },
                    contentRepository = contentRepository,
                    streak = profile.currentStreak
                )
            }

            composable(
                route = Screen.ChatBattle.route,
                arguments = listOf(navArgument("levelId") { type = NavType.StringType })
            ) { backStackEntry ->
                val levelId = backStackEntry.arguments?.getString("levelId") ?: return@composable
                ChatBattleScreen(
                    levelId = levelId,
                    onComplete = { answers ->
                        completionViewModel.submit(levelId, answers)
                        navController.navigateAfterLevel(contentRepository, levelId, Screen.ChatBattle.route)
                    },
                    onBack = { navController.popBackStack() },
                    contentRepository = contentRepository
                )
            }

            composable(
                route = Screen.MatchPairs.route,
                arguments = listOf(navArgument("levelId") { type = NavType.StringType })
            ) { backStackEntry ->
                val levelId = backStackEntry.arguments?.getString("levelId") ?: return@composable
                MatchPairsScreen(
                    levelId = levelId,
                    onComplete = { answers ->
                        completionViewModel.submit(levelId, answers)
                        navController.navigateAfterLevel(contentRepository, levelId, Screen.MatchPairs.route)
                    },
                    onBack = { navController.popBackStack() },
                    contentRepository = contentRepository,
                    streak = profile.currentStreak
                )
            }

            composable(
                route = Screen.OrderSequence.route,
                arguments = listOf(navArgument("levelId") { type = NavType.StringType })
            ) { backStackEntry ->
                val levelId = backStackEntry.arguments?.getString("levelId") ?: return@composable
                OrderSequenceScreen(
                    levelId = levelId,
                    onComplete = { answers ->
                        completionViewModel.submit(levelId, answers)
                        navController.navigateAfterLevel(contentRepository, levelId, Screen.OrderSequence.route)
                    },
                    onBack = { navController.popBackStack() },
                    contentRepository = contentRepository,
                    streak = profile.currentStreak
                )
            }

            composable(
                route = Screen.Completion.route,
                arguments = listOf(navArgument("levelId") { type = NavType.StringType })
            ) { backStackEntry ->
                val levelId = backStackEntry.arguments?.getString("levelId") ?: return@composable
                CompletionScreen(
                    levelId = levelId,
                    completionViewModel = completionViewModel,
                    onNextLevel = {
                        navController.navigate(Screen.Main.route) {
                            popUpTo(Screen.Main.route) { inclusive = true }
                        }
                    },
                    // The lesson was removed from the back stack so Back returns home; reopen it to review.
                    onReview = {
                        val level = contentRepository.getLevel(levelId) ?: return@CompletionScreen
                        navController.navigate(openLevelRoute(level)) {
                            popUpTo(Screen.Completion.route) { inclusive = true }
                        }
                    },
                    onShowCertificate = { sectionId ->
                        navController.navigate(Screen.Certificate.createRoute(sectionId))
                    },
                    contentRepository = contentRepository,
                    appDownloadUrl = if (BuildConfig.SELF_UPDATE) appConfig?.appDownloadUrl else PLAY_STORE_URL,
                    userName = profile.fullName
                )
            }

            composable(
                route = Screen.Certificate.route,
                arguments = listOf(navArgument("sectionId") { type = NavType.StringType })
            ) { backStackEntry ->
                val sectionId = backStackEntry.arguments?.getString("sectionId") ?: return@composable
                CertificateScreen(
                    sectionId = sectionId,
                    profileViewModel = profileViewModel,
                    contentRepository = contentRepository,
                    onBack = { navController.popBackStack() }
                )
            }

            composable(
                route = Screen.TeamMember.route,
                arguments = listOf(navArgument("memberId") { type = NavType.StringType })
            ) { backStackEntry ->
                val memberId = backStackEntry.arguments?.getString("memberId") ?: return@composable
                MemberDetailsScreen(
                    memberId = memberId,
                    viewModel = teamViewModel,
                    teamChatViewModel = teamChatViewModel,
                    contentRepository = contentRepository,
                    onBack = { navController.popBackStack() },
                    navController = navController
                )
            }

            composable(
                route = Screen.TeamChat.route,
                arguments = listOf(navArgument("conversationId") { type = NavType.StringType })
            ) { backStackEntry ->
                val conversationId = backStackEntry.arguments?.getString("conversationId") ?: return@composable
                TeamChatScreen(
                    conversationId = conversationId,
                    viewModel = teamChatViewModel,
                    currentUserId = session?.userId ?: "",
                    onBack = { navController.popBackStack() }
                )
            }

            composable(Screen.NewTeamChat.route) {
                NewTeamChatScreen(
                    viewModel = teamChatViewModel,
                    teamViewModel = teamViewModel,
                    currentUserId = session?.userId ?: "",
                    currentUserRole = session?.role ?: "",
                    onBack = { navController.popBackStack() },
                    navController = navController
                )
            }

            composable(
                route = Screen.ChatThread.route,
                arguments = listOf(navArgument("userId") { type = NavType.StringType })
            ) { backStackEntry ->
                val userId = backStackEntry.arguments?.getString("userId") ?: return@composable
                ChatScreen(
                    userId = userId,
                    viewModel = chatViewModel,
                    onBack = { navController.popBackStack() }
                )
            }

            composable(Screen.AdminOverview.route) {
                AdminOverviewScreen(onBack = { navController.popBackStack() })
            }
        }
        }
}