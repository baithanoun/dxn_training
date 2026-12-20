package com.dxn.training.ui.screens

import com.dxn.training.ui.components.PasswordToggle
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.semantics.Role
import androidx.compose.foundation.selection.toggleable
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.selection.selectable
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import android.content.Intent
import android.net.Uri
import androidx.compose.ui.platform.LocalContext
import com.dxn.training.BuildConfig
import com.dxn.training.data.remote.AppConfigResponse
import com.dxn.training.data.repository.AppConfigRepository
import com.dxn.training.ui.components.DxButton
import com.dxn.training.ui.components.LocalAppConfig
import com.dxn.training.ui.components.dxTextFieldColors
import com.dxn.training.ui.theme.*
import com.dxn.training.ui.viewmodel.AuthUiState
import com.dxn.training.ui.viewmodel.AuthViewModel

@Composable
fun RegisterScreen(
    authViewModel: AuthViewModel,
    initialLeaderDxnId: String? = null,
    onLeaderDxnIdConsumed: () -> Unit = {},
    pendingJoinCode: String? = null,
    onJoinCodeConsumed: () -> Unit = {},
    appConfigRepository: AppConfigRepository? = null,
    onRegister: () -> Unit,
    onBack: () -> Unit
) {
    var name by remember { mutableStateOf("") }
    var contact by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var dxnId by remember { mutableStateOf("") }
    var leaderDxnId by remember { mutableStateOf("") }
    var joinCode by remember { mutableStateOf("") }
    var gender by remember { mutableStateOf<String?>(null) }
    var acceptTerms by remember { mutableStateOf(false) }
    // The tenant code is required: without it a sign-up would silently land in the default tenant.
    val showJoinCode = true
    var verifiedTeam by remember { mutableStateOf<AppConfigResponse?>(null) }
    var verifyingJoinCode by remember { mutableStateOf(false) }
    var joinCodeInvalid by remember { mutableStateOf(false) }
    val context = LocalContext.current
    val state by authViewModel.state.collectAsState()
    val appConfig = LocalAppConfig.current
    val requiresMemberId = verifiedTeam?.requiresMemberId != false

    LaunchedEffect(state) {
        if (state is AuthUiState.LoggedIn) onRegister()
    }

    LaunchedEffect(initialLeaderDxnId) {
        val prefill = initialLeaderDxnId?.trim().orEmpty()
        if (prefill.isNotEmpty()) {
            leaderDxnId = prefill
            // /join/<leader> links belong to the default tenant (DXN).
            if (joinCode.isBlank()) joinCode = "dxn"
            onLeaderDxnIdConsumed()
        }
    }

    LaunchedEffect(pendingJoinCode) {
        val preset = pendingJoinCode?.trim()?.lowercase()?.takeIf { it.isNotEmpty() }
        if (preset != null) {
            joinCode = preset
            onJoinCodeConsumed()
        }
    }

    LaunchedEffect(Unit) {
        if (joinCode.isBlank()) {
            val saved = appConfigRepository?.teamCode()
            if (!saved.isNullOrBlank()) {
                joinCode = saved
            }
        }
    }

    LaunchedEffect(joinCode) {
        verifiedTeam = null
        joinCodeInvalid = false
        val code = joinCode.trim().lowercase()
        if (code.isEmpty() || appConfigRepository == null) {
            verifyingJoinCode = false
            return@LaunchedEffect
        }
        verifyingJoinCode = true
        kotlinx.coroutines.delay(400)
        appConfigRepository.previewTeam(code)
            .onSuccess { verifiedTeam = it }
            .onFailure { if (it is IllegalArgumentException) joinCodeInvalid = true }
        verifyingJoinCode = false
    }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(Surface)
            .verticalScroll(rememberScrollState())
            .padding(horizontal = 24.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Spacer(modifier = Modifier.height(40.dp))
        Text(
            text = verifiedTeam?.let { "إنشاء حساب في ${it.teamName}" } ?: "إنشاء حساب",
            style = MaterialTheme.typography.headlineMedium,
            color = BrandPlum700
        )

        Spacer(modifier = Modifier.height(24.dp))

        val error = state as? AuthUiState.Error
        // Mark every invalid field at once, not only the first one the server listed.
        fun errorFor(vararg keys: String) = keys.firstNotNullOfOrNull { error?.fields?.get(it) }
            ?: error?.takeIf { it.field in keys }?.message
        AuthField(value = name, onValueChange = { name = it }, label = "الاسم الكامل", error = errorFor("fullName"))
        Spacer(modifier = Modifier.height(12.dp))
        AuthField(
            value = contact,
            onValueChange = { contact = it },
            label = "البريد/الهاتف",
            keyboardType = KeyboardType.Email,
            error = errorFor("email", "phone")
        )
        Spacer(modifier = Modifier.height(12.dp))
        AuthField(
            value = password,
            onValueChange = { password = it },
            label = "كلمة المرور",
            keyboardType = KeyboardType.Password,
            isPassword = true,
            error = errorFor("password")
        )
        Spacer(modifier = Modifier.height(12.dp))
        // Members of another organisation enter the code from their invite link (/t/<code>).
        if (showJoinCode) {
            AuthField(
                value = joinCode,
                onValueChange = { joinCode = it },
                label = "كود الجهة *",
                error = errorFor("joinCode") ?: if (joinCodeInvalid) "كود الجهة غير صحيح" else null
            )
            Text(
                text = "اطلب الكود من مدير جهتك، أو افتح رابط الدعوة ليُملأ تلقائياً. مثال: dxn",
                style = MaterialTheme.typography.bodySmall,
                color = TextMuted,
                modifier = Modifier.padding(top = 4.dp)
            )
            when {
                verifyingJoinCode -> Text(
                    text = "جارٍ التحقق من كود الجهة...",
                    style = MaterialTheme.typography.bodySmall,
                    color = TextMuted,
                    modifier = Modifier.padding(top = 4.dp)
                )
                verifiedTeam != null -> Text(
                    text = "الجهة: ${verifiedTeam!!.teamName}",
                    style = MaterialTheme.typography.bodyMedium,
                    color = BrandPlum700,
                    modifier = Modifier.padding(top = 4.dp)
                )
            }
            Spacer(modifier = Modifier.height(12.dp))
        }
        if (requiresMemberId) {
            AuthField(value = dxnId, onValueChange = { dxnId = it }, label = "رقم العضوية", error = errorFor("dxnId"))
            Spacer(modifier = Modifier.height(12.dp))
            AuthField(
                value = leaderDxnId,
                onValueChange = { leaderDxnId = it },
                label = "رقم عضوية القائد (اختياري)",
                imeAction = ImeAction.Done,
                error = errorFor("leaderDxnId")
            )
            Spacer(modifier = Modifier.height(12.dp))
        }
        Text(
            text = "الجنس *",
            style = MaterialTheme.typography.bodyMedium,
            color = TextMuted,
            modifier = Modifier.padding(bottom = 6.dp)
        )
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            GenderChoice(
                label = "ذكر",
                selected = gender == "male",
                onClick = { gender = "male" },
                modifier = Modifier.weight(1f)
            )
            GenderChoice(
                label = "أنثى",
                selected = gender == "female",
                onClick = { gender = "female" },
                modifier = Modifier.weight(1f)
            )
        }

        error?.let { e -> e.fields["gender"] ?: e.fields["acceptTerms"] ?: e.message.takeIf { e.field == null } }?.let { message ->
            Spacer(modifier = Modifier.height(12.dp))
            Text(
                text = message,
                color = Error,
                style = MaterialTheme.typography.bodyMedium,
                textAlign = TextAlign.Center
            )
        }

        Row(
            modifier = Modifier
                .fillMaxWidth()
                .toggleable(value = acceptTerms, role = Role.Checkbox, onValueChange = { acceptTerms = it }),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Checkbox(checked = acceptTerms, onCheckedChange = null)
            Column {
                Text(
                    text = "أوافق على سياسة الخصوصية والشروط",
                    style = MaterialTheme.typography.bodyMedium,
                    color = TextPrimary
                )
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    TextButton(onClick = {
                        context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(BuildConfig.BASE_URL + "privacy")))
                    }) { Text("سياسة الخصوصية", style = MaterialTheme.typography.bodySmall) }
                    TextButton(onClick = {
                        context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(BuildConfig.BASE_URL + "terms")))
                    }) { Text("الشروط", style = MaterialTheme.typography.bodySmall) }
                }
            }
        }

        Spacer(modifier = Modifier.height(12.dp))
        DxButton(
            text = if (state is AuthUiState.Loading) "جاري إنشاء الحساب..." else "إنشاء الحساب",
            onClick = {
                val selectedGender = gender ?: return@DxButton
                authViewModel.register(name, contact, password, dxnId, leaderDxnId, selectedGender, acceptTerms, joinCode)
            },
            enabled = gender != null && acceptTerms && state !is AuthUiState.Loading &&
                !verifyingJoinCode && joinCode.isNotBlank() && (verifiedTeam != null || appConfigRepository == null)
        )
        Spacer(modifier = Modifier.height(12.dp))
        TextButton(onClick = onBack) {
            Text(text = "رجوع", color = TextMuted)
        }
    }
}

@Composable
private fun AuthField(
    value: String,
    onValueChange: (String) -> Unit,
    label: String,
    keyboardType: KeyboardType = KeyboardType.Text,
    isPassword: Boolean = false,
    imeAction: ImeAction = ImeAction.Next,
    error: String? = null
) {
    var visible by remember { mutableStateOf(false) }
    Column {
        Text(
            text = label,
            style = MaterialTheme.typography.bodyMedium,
            color = TextMuted,
            modifier = Modifier.padding(bottom = 6.dp)
        )
        OutlinedTextField(
            value = value,
            onValueChange = onValueChange,
            modifier = Modifier.fillMaxWidth(),
            shape = RoundedCornerShape(12.dp),
            colors = dxTextFieldColors(),
            keyboardOptions = KeyboardOptions(
                keyboardType = keyboardType,
                imeAction = imeAction
            ),
            visualTransformation = if (isPassword && !visible) PasswordVisualTransformation() else VisualTransformation.None,
            trailingIcon = if (isPassword) {
                { PasswordToggle(visible) { visible = !visible } }
            } else null,
            isError = error != null,
            supportingText = error?.let { { Text(it, color = Error) } },
            singleLine = true
        )
    }
}

@Composable
private fun GenderChoice(
    label: String,
    selected: Boolean,
    onClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    Card(
        modifier = modifier
            .heightIn(min = 52.dp)
            .selectable(selected = selected, onClick = onClick)
            .semantics { contentDescription = label },
        shape = RoundedCornerShape(12.dp),
        colors = CardDefaults.cardColors(
            containerColor = if (selected) BrandPlum100 else BrandIvory,
            contentColor = if (selected) BrandPlum700 else TextMuted
        )
    ) {
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .heightIn(min = 52.dp)
                .padding(horizontal = 12.dp),
            contentAlignment = Alignment.Center
        ) {
            Text(label, style = MaterialTheme.typography.bodyLarge)
        }
    }
}
