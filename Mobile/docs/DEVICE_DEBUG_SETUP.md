# SkillNexus — USB Android device debugging

## Installed apps

| Build | Package ID | Purpose |
|-------|------------|---------|
| **Debug** (`flutter run`, F5) | `com.param.fieldtrack.dev` | Side-by-side with production; does not replace the private APK |
| **Release private** (`build_apk.bat`) | `com.param.fieldtrack` | Production sideload / in-place updates |

Release **play** flavor remains `com.codevizor.skillnexus` (unchanged).

## 1. Phone + PC

1. On the phone: **Developer options** → **USB debugging** ON.
2. Connect USB; accept the **Allow USB debugging** prompt.
3. Install Android SDK **Platform-Tools** (adb) — via Android Studio or Flutter SDK.

Verify:

```powershell
flutter devices
adb devices
```

## 2. API target

**Default USB F5 (`dart_defines/dev.json`):** live API **`https://skillnexus.codevizor.com/api`**. Sign in with production credentials. Avoid unapproved expense, payroll, or payment actions on live data.

**Optional local testing (`dart_defines/local.json`):** `http://127.0.0.1:8000/api` with `adb reverse tcp:8000 tcp:8000` and `php artisan serve --host=127.0.0.1 --port=8000`. Use F5 **SkillNexus · USB Android (local API + SQLite)**.

Debug builds skip **force-update** gates and **Firebase** on the `.dev` package (`SKILLNEXUS_USB_DEBUG`). Sessions persist across Hot Restart via secure storage.

### Isolated development database (local profile only)

Local `Backend/.env` should stay on **SQLite** (`DB_CONNECTION=sqlite`, file `database/database.sqlite`) or a dedicated local MySQL schema — **never** production credentials.

```powershell
cd Backend
php artisan migrate
php artisan db:seed
```

`DemoOrganizationSeeder` runs only when `APP_ENV` is not `production`.

### Local mobile test accounts (password → login)

| Role | `login_id` | Password |
|------|------------|----------|
| Director | `fielddirector` | `Director@123` |
| Center coordinator | `centercoord` | `Coordinator@123` |
| Center manager | `centermgr` | `CenterMgr@123` |
| Finance team | `finance` | `Finance@123` |
| Employee (mobile) | `9876543210` | `Employee@123` |

## 3. Cursor / VS Code (F5)

1. Install the **Dart** extension.
2. Open the **ParamFieldtrack** workspace root.
3. **Run and Debug** → **SkillNexus · USB Android (live API)** → **F5**.

For SQLite-only testing, choose **SkillNexus · USB Android (local API + SQLite)** (starts backend + port forward).

Optional task: **SkillNexus: verify USB API** (login + dashboard smoke test from the PC).

Hot **Reload**: save with hot reload on, or **`r`**.  
Hot **Restart**: **Ctrl+Shift+F5** or **`R`**.

## 4. Firebase (optional on dev build)

**private debug** uses `com.param.fieldtrack.dev`. Google Services processing is skipped for that variant; Firebase init is skipped in debug when `SKILLNEXUS_API_BASE_URL` is set.

Production private and Play Firebase clients are unchanged. See Firebase Console steps in prior docs if you add FCM for `.dev`.

## 5. One-shot CLI (live API)

```powershell
cd C:\Projects\ParamFieldtrack\Mobile
flutter run -d <device-id> --flavor private --dart-define-from-file=dart_defines/dev.json
```

Local API instead: use `dart_defines/local.json` plus Laravel + `adb reverse` (see §2).

Verify API:

```powershell
powershell -File C:\Projects\ParamFieldtrack\scripts\skillnexus-verify-usb-api.ps1
```

Do **not** use `build_apk.bat` for day-to-day USB debugging.