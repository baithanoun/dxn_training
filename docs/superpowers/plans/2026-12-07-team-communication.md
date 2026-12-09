---
kind: plan
status: active
base_branch: feat/plan9-improvements
parent_spec: null
covers_chunks: []
created: 2026-12-07
updated: 2026-12-07
next_action: "Execute Task 1"
---

# ميزة التواصل بين أعضاء الفريق (Team Chat) — خطة التنفيذ

> الهدف: تمكين أعضاء الفريق من المراسلة بينهم، وتمكين مسؤول الفريق من مراسلة أعضائه، عبر واجهة برمجة Laravel وواجهة أندرويد.

**المرجع التصميمي:** ملخص تصميم مقبول من المحادثة (الميزة مطلوبة من المستخدم مباشرة، لا يوجد مواصفات في المستودع).

## التصميم المعتمد

### قاعدة البيانات ( Laravel )
- `team_conversations`: id, participant_a_id (users), participant_b_id (users), created_at, updated_at. فهرس فريد على الزوج المرتبة.
- `team_messages`: id, conversation_id (team_conversations), sender_id (users), body (text), created_at, read_at (nullable). فهرس على (conversation_id, created_at).

### منطق التفويض
يمكن لمستخدمَين iniciar محادثة إذا:
- أحدهما راعي الآخر (قائد-عضو)، أو
- يشتركان في نفس الراعي (عضو-عضو تحت قائد واحد)، أو
- أحدهما مدير (admin يستطيع التحدث مع أي مستخدم).

### نقاط النهاية (mobile، sous `auth:sanctum`)
- `GET /api/team/conversations` — قائمة محادثات المستخدم الحالي.
- `POST /api/team/conversations` — بدء محادثة مع مستخدم آخر (body: participant_id).
- `GET /api/team/conversations/{id}/messages` — رسائل المحادثة (مُصفَّحة).
- `POST /api/team/conversations/{id}/messages` — إرسال رسالة (body: body).

### أندرويد
- موديلات: `TeamMessage`, `TeamConversation`.
- نقاط نهاية في `ApiService` + `TeamRepository` + `ViewModel` + شاشة `TeamChatScreen` + مسار في `Screen.kt` و `AppNavigation.kt`.

---

## المهام

### Task 1: هجرات ونماذج Laravel
- [ ] **Outcome:** وجود جدولَين `team_conversations` و `team_messages` ونموذجيهما مع العلاقات والتحويلات.
- Create: `database/migrations/2026_12_07_*_create_team_conversations_table.php`
- Create: `database/migrations/2026_12_07_*_create_team_messages_table.php`
- Create: `app/Models/TeamConversation.php`
- Create: `app/Models/TeamMessage.php`
- Test: `tests/Feature/Team/TeamConversationModelTest.php` (اختصار: إنشاء محادثة ورسالة والتحقق من العلاقات)
- Constraints: يجب استخدام `$table->id()` (متوافق مع المستخدمين)، وفهرس فريد يمنع تكرار المحادثة بين الزوج نفسه.
- Dependencies: None
- Proof: `php artisan test --filter=TeamConversationModelTest`pass

### Task 2: متحكمات ومسارات المحادثات
- [ ] **Outcome:** نقاط نهاية قائمة المحادثات وبدء محادثة، مع رفض المحادثات غير المسموح بها (403/422).
- Modify: `routes/api.php` — إضافة مجموعة `/api/team/*` sous `auth:sanctum`.
- Create: `app/Http/Controllers/Mobile/TeamConversationController.php` (index, store)
- Test: `tests/Feature/Team/TeamConversationControllerTest.php` (قائمة فارغة للمستخدم الجديد، بدء محادثة صالحة، رفض مستخدم غير في الفريق)
- Dependencies: Task 1
- Proof: `php artisan test --filter=TeamConversationControllerTest` pass

### Task 3: متحكمات ومسارات الرسائل
- [ ] **Outcome:** إرسال واستعراض رسائل محادثة مع حمايات التفويض وتحديد المستقبل كمقروء.
- Create: `app/Http/Controllers/Mobile/TeamMessageController.php` (index, store)
- Test: `tests/Feature/Team/TeamMessageControllerTest.php` (إرسال رسالة، استعراضها، رفض مرسل غير مشارك، تحديث read_at)
- Dependencies: Task 2
- Proof: `php artisan test --filter=TeamMessageControllerTest` pass

### Task 4: التحقق الكامل من واجهة API
- [ ] **Outcome:** جميع اختبارات Laravel تمر (190+ اختبار).
- Run: `php artisan test --compact` في `dxn-api`
- Dependencies: Task 3
- Proof: सभी الاختبارات pass

### Task 5: موديلات ونقاط نهاية أندرويد
- [ ] **Outcome:** موديلات `TeamMessage`/`TeamConversation` ونقاط نهاية Retrofit في `ApiService`.
- Create: `DXNTrainingApp/app/src/main/java/com/dxn/training/data/model/TeamMessage.kt`
- Create: `DXNTrainingApp/app/src/main/java/com/dxn/training/data/model/TeamConversation.kt`
- Modify: `DXNTrainingApp/app/src/main/java/com/dxn/training/data/remote/ApiService.kt` — إضافة endpoints للمحادثات والرسائل.
- Dependencies: Task 4
- Proof: `./gradlew :app:compileDebugKotlin` pass

### Task 6: مستودع ومُشاهد ومستقبل أندرويد
- [ ] **Outcome:** `TeamRepository` لجلب وإرسال الرسائل، `TeamChatViewModel` لعرض الحالة.
- Create: `DXNTrainingApp/app/src/main/java/com/dxn/training/data/repository/TeamChatRepository.kt`
- Create: `DXNTrainingApp/app/src/main/java/com/dxn/training/ui/viewmodel/TeamChatViewModel.kt`
- Test: `DXNTrainingApp/app/src/test/java/com/dxn/training/data/repository/TeamChatRepositoryTest.kt`
- Dependencies: Task 5
- Proof: `./gradlew :app:testDebugUnitTest` pass

### Task 7: شاشة الدردشة والتوجيه
- [ ] **Outcome:** شاشة `TeamChatScreen` مع قائمة الرسائل وإرسال جديدة، ومسار `Screen.TeamChat` في `AppNavigation.kt` من تفاصيل العضو.
- Create: `DXNTrainingApp/app/src/main/java/com/dxn/training/ui/screens/TeamChatScreen.kt`
- Modify: `DXNTrainingApp/app/src/main/java/com/dxn/training/ui/navigation/Screen.kt` — إضافة `TeamChat`
- Modify: `DXNTrainingApp/app/src/main/java/com/dxn/training/ui/navigation/AppNavigation.kt` — ربط المسار
- Dependencies: Task 6
- Proof: `./gradlew :app:testDebugUnitTest :app:assembleDebug` pass

---

## Commit
commit واحد لكل مهمة، no push/merge without owner approval.
