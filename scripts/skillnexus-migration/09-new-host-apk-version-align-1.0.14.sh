#!/usr/bin/env bash
# [NEW HOSTING] Align route-fix APK (1.0.14+23) on disk + /api/app-version.
# Run only after uploading the signed private APK and with operator approval.
# Maintenance may stay ON during prep; do not enable force_update without approval.
set -euo pipefail
umask 077

APP="$HOME/skillnexus_restore/fieldtrack/Backend"
DOMAIN="skillnexus.codevizor.com"
EXPECTED_SHA="733FD2FC7E8A793E656D47A009747E3A96BB668983F97DA8F2B2C75CB0C94F31"
EXPECTED_SIZE=71913472
VERSION="1.0.14"
BUILD=23
REPORT="$HOME/skillnexus_apk_align_1.0.14_$(date -u +%Y%m%dT%H%M%SZ).txt"

sn_apk_align_main() {
echo "SkillNexus APK + app-version alignment (1.0.14+23) — $(date -u '+%Y-%m-%d %H:%M:%S UTC')"
echo "app=$APP"
echo

[ -d "$APP" ] || { echo "FATAL: missing $APP"; exit 1; }
[ -f "$APP/storage/framework/down" ] || echo "WARN: maintenance down file missing (expected ON during prep)"

PUBLIC_APK="$APP/public/apk/paramfieldtrack-latest.apk"
STORAGE_APK="$APP/storage/app/public/apk/paramfieldtrack-latest.apk"
BACKUP_DIR="$HOME/skillnexus_apk_backup_1.0.14_$(date -u +%Y%m%dT%H%M%SZ)"
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

cd "$APP"
php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$row = App\Models\MobileAppSetting::query()->first();
file_put_contents($argv[1], json_encode($row?->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
' "$BACKUP_DIR/mobile_app_settings.json"
echo "Backed up mobile_app_settings -> $BACKUP_DIR/mobile_app_settings.json"

for f in "$PUBLIC_APK" "$STORAGE_APK"; do
  if [ -f "$f" ]; then
    cp -a "$f" "$BACKUP_DIR/"
    echo "Backed up $(basename "$f") -> $BACKUP_DIR/"
    ls -la "$f"
    sha256sum "$f"
  fi
done

SOURCE=""
for candidate in "$PUBLIC_APK" "$STORAGE_APK"; do
  [ -f "$candidate" ] || continue
  SZ=$(stat -c%s "$candidate" 2>/dev/null || wc -c <"$candidate")
  SHA=$(sha256sum "$candidate" | awk '{print toupper($1)}')
  if [ "$SZ" = "$EXPECTED_SIZE" ] && [ "$SHA" = "$EXPECTED_SHA" ]; then
    SOURCE="$candidate"
    break
  fi
done
if [ -z "$SOURCE" ]; then
  echo "FATAL: no APK on server matches 1.0.14+23 size/SHA. Upload first."
  exit 1
fi
echo "Using verified source APK: $SOURCE"

grep -q '^MOBILE_APP_EXPECTED_APK_SHA256=' "$APP/.env" 2>/dev/null || \
  printf '\nMOBILE_APP_EXPECTED_APK_SHA256=%s\nMOBILE_APP_EXPECTED_APK_SIZE=%s\n' "$EXPECTED_SHA" "$EXPECTED_SIZE" >>"$APP/.env"

php artisan mobile-app:publish-release \
  --release-version="$VERSION" \
  --build="$BUILD" \
  --source="$SOURCE" \
  --expect-sha256="$EXPECTED_SHA" \
  --expect-size="$EXPECTED_SIZE" \
  --force-update=0

php artisan config:cache --no-interaction

echo
echo "=== Live verification (read-only HTTP) ==="
API_JSON="$(curl -fsS "https://$DOMAIN/api/app-version")"
echo "$API_JSON" | head -c 2048
echo

echo "$API_JSON" | grep -q '"latest_version":"1.0.14"' || { echo "FAIL: latest_version"; exit 1; }
echo "$API_JSON" | grep -q '"latest_build":23' || { echo "FAIL: latest_build"; exit 1; }
echo "$API_JSON" | grep -q '"force_update":false' || { echo "FAIL: force_update"; exit 1; }

curl -sS -D - -o /dev/null "https://$DOMAIN/apk/paramfieldtrack-latest.apk" | head -n 12

TMP="$(mktemp "${TMPDIR:-/tmp}/sn_apk_dl.XXXXXX.apk")"
curl -fsS "https://$DOMAIN/apk/paramfieldtrack-latest.apk" -o "$TMP"
DL_SHA=$(sha256sum "$TMP" | awk '{print toupper($1)}')
DL_SZ=$(stat -c%s "$TMP" 2>/dev/null || wc -c <"$TMP")
rm -f "$TMP"

echo "Downloaded APK size=$DL_SZ sha256=$DL_SHA"
if [ "$DL_SZ" != "$EXPECTED_SIZE" ] || [ "$DL_SHA" != "$EXPECTED_SHA" ]; then
  echo "FAIL: live APK does not match expected artifact"
  exit 1
fi

echo "PASS: 1.0.14+23 APK hash + API version aligned (force_update=false)"
echo "Report: $REPORT"
}

sn_apk_align_main 2>&1 | tee "$REPORT"
exit "${PIPESTATUS[0]}"