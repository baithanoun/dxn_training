# Plan 8 post-release review (2f9d91c..7d51aec)

Read-only review of the UI/UX changes shipped in 1.2.2.

## Confirmed issues
None found.

## Checked
- Navigation: games are only reachable from `Lesson`, so `popUpTo(Screen.Lesson.route)` on completion always finds the lesson; Back from the result returns home; Review re-opens the lesson. Onboarding/sign-in clear the whole graph.
- Register field errors: the keys `AuthViewModel` maps (`fullName`, `email`, `phone`, `password`, `dxnId`, `leaderDxnId`, `gender`, `acceptTerms`) match `RegisterRequest` rules; gender/terms errors fall back to the general message line.
- Consent row uses `toggleable(role = Checkbox)` with `onCheckedChange = null`, so the whole row is one accessible target.

## Possible (not confirmed)
- `AuthViewModel.errorMessage` shows only the first 422 field; a request with several invalid fields reveals them one at a time.

## Not run
- Registration form and gesture/3-button navigation on the emulator.
- Production check of the new admin layout.
- In-app update prompt on a real phone.
