package com.dxn.training.ui.screens

import com.dxn.training.ui.components.PasswordToggle
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.dxn.training.ui.components.BrandMark
import com.dxn.training.ui.components.BrandMarkSize
import com.dxn.training.ui.components.DxButton
import com.dxn.training.ui.components.dxTextFieldColors
import com.dxn.training.ui.theme.*
import com.dxn.training.ui.text.g
import com.dxn.training.ui.viewmodel.AuthUiState
import com.dxn.training.ui.viewmodel.AuthViewModel

@Composable
fun LoginScreen(
    authViewModel: AuthViewModel,
    onLogin: () -> Unit,
    onRegister: () -> Unit
) {
    var login by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    val state by authViewModel.state.collectAsState()
    var showForgot by remember { mutableStateOf(false) }

    LaunchedEffect(state) {
        if (state is AuthUiState.LoggedIn) onLogin()
    }

    if (showForgot) {
        AlertDialog(
            onDismissRequest = { showForgot = false },
            confirmButton = { TextButton(onClick = { showForgot = false }) { Text("حسناً") } },
            title = { Text("نسيت كلمة المرور؟") },
            text = {
                Text("تواصل مع قائد فريقك أو إدارة الجهة، فهم يستطيعون إنشاء كلمة مرور مؤقتة لك. ادخل بها، وسيطلب منك التطبيق اختيار كلمة مرور جديدة.")
            }
        )
    }

    (state as? AuthUiState.MustChangePassword)?.let { pending ->
        NewPasswordForm(pending.error) { a, b -> authViewModel.setNewPassword(a, b) }
        return
    }

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(Surface)
            .verticalScroll(rememberScrollState())
            .imePadding()
            .padding(horizontal = 24.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Spacer(modifier = Modifier.height(48.dp))
        BrandMark(size = BrandMarkSize.Large)
        Spacer(modifier = Modifier.height(24.dp))
        Text(
            text = "تسجيل الدخول",
            style = MaterialTheme.typography.headlineMedium,
            color = BrandPlum700
        )

        Spacer(modifier = Modifier.height(40.dp))

        AuthTextField(
            value = login,
            onValueChange = { login = it },
            label = "البريد / رقم الهاتف",
            keyboardType = KeyboardType.Email
        )
        Spacer(modifier = Modifier.height(16.dp))
        AuthTextField(
            value = password,
            onValueChange = { password = it },
            label = "كلمة المرور",
            isPassword = true,
            keyboardType = KeyboardType.Password,
            imeAction = ImeAction.Done,
            onDone = { authViewModel.login(login, password) }
        )

        (state as? AuthUiState.Error)?.let { error ->
            Spacer(modifier = Modifier.height(12.dp))
            Text(
                text = error.message,
                color = Error,
                style = MaterialTheme.typography.bodyMedium,
                textAlign = TextAlign.Center
            )
        }

        Spacer(modifier = Modifier.height(32.dp))
        DxButton(
            text = if (state is AuthUiState.Loading) "جاري الدخول..." else "دخول",
            onClick = { authViewModel.login(login, password) },
            enabled = state !is AuthUiState.Loading
        )

        TextButton(onClick = { showForgot = true }) {
            Text(text = "نسيت كلمة المرور؟", color = TextMuted, style = MaterialTheme.typography.bodyMedium)
        }
        Spacer(modifier = Modifier.height(8.dp))
        TextButton(onClick = onRegister) {
            Text(
                text = g("ليس لديك حساب؟ سجّل", "ليس لديكِ حساب؟ سجّلي"),
                color = BrandPlum,
                style = MaterialTheme.typography.bodyLarge
            )
        }
        Spacer(modifier = Modifier.height(24.dp))
    }
}

@Composable
private fun AuthTextField(
    value: String,
    onValueChange: (String) -> Unit,
    label: String,
    isPassword: Boolean = false,
    keyboardType: KeyboardType = KeyboardType.Text,
    imeAction: ImeAction = ImeAction.Next,
    onDone: (() -> Unit)? = null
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
            visualTransformation = if (isPassword && !visible) PasswordVisualTransformation() else VisualTransformation.None,
            trailingIcon = if (isPassword) {
                { PasswordToggle(visible) { visible = !visible } }
            } else null,
            keyboardOptions = KeyboardOptions(
                keyboardType = keyboardType,
                imeAction = imeAction
            ),
            keyboardActions = KeyboardActions(onDone = { onDone?.invoke() }),
            singleLine = true
        )
    }
}

/** Shown after signing in with a temporary password: the user picks a new one before entering the app. */
@Composable
private fun NewPasswordForm(error: String?, onSubmit: (String, String) -> Unit) {
    var first by remember { mutableStateOf("") }
    var second by remember { mutableStateOf("") }
    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(Surface)
            .verticalScroll(rememberScrollState())
            .imePadding()
            .padding(horizontal = 24.dp),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Spacer(modifier = Modifier.height(48.dp))
        BrandMark(size = BrandMarkSize.Large)
        Spacer(modifier = Modifier.height(24.dp))
        Text(text = "اختر كلمة مرور جديدة", style = MaterialTheme.typography.headlineMedium, color = BrandPlum700)
        Spacer(modifier = Modifier.height(8.dp))
        Text(
            text = "دخلت بكلمة مرور مؤقتة. اختر كلمة مرور خاصة بك (8 أحرف على الأقل).",
            style = MaterialTheme.typography.bodyMedium,
            color = TextMuted,
            textAlign = TextAlign.Center
        )
        Spacer(modifier = Modifier.height(32.dp))
        AuthTextField(value = first, onValueChange = { first = it }, label = "كلمة المرور الجديدة", isPassword = true, keyboardType = KeyboardType.Password)
        Spacer(modifier = Modifier.height(16.dp))
        AuthTextField(
            value = second,
            onValueChange = { second = it },
            label = "تأكيد كلمة المرور",
            isPassword = true,
            keyboardType = KeyboardType.Password,
            imeAction = ImeAction.Done,
            onDone = { onSubmit(first, second) }
        )
        error?.let {
            Spacer(modifier = Modifier.height(12.dp))
            Text(text = it, color = Error, style = MaterialTheme.typography.bodyMedium, textAlign = TextAlign.Center)
        }
        Spacer(modifier = Modifier.height(32.dp))
        DxButton(text = "حفظ والمتابعة", onClick = { onSubmit(first, second) })
    }
}
