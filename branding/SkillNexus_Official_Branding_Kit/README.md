# SkillNexus ERP — Official branding asset kit

Approved product: SkillNexus ERP
Tagline: Everything in One Ecosystem.
Developer: Codevizor Technologies Pvt. Ltd.
Android application ID: com.codevizor.skillnexus
Navy #0B2D6B; Electric blue #0D6EFD; Teal #00C2A8.
Font: Poppins.

## Important distinction

The user approved the NEW alphabet-free ecosystem icon (hexagonal hub, orbit, six module pictograms). Do not use the previous S emblem, SN wordmark, or any alphabet in the launcher, adaptive icon, splash mark or favicon.
The original corporate logo remains unchanged for web login / corporate headers as separately approved. Its name and original S emblem are intentionally retained there. Do not replace it without further approval.
The Play feature graphic uses the new icon and the existing SkillNexus ERP wordmark and tagline.

## Asset mapping
- 01_Logos/SkillNexus_Corporate_Original.png: original approved corporate logo on white; keep as authoritative.
- 01_Logos/SkillNexus_Horizontal_Wordmark.png: wordmark/tagline crop from original source, white background.
- 01_Logos/SkillNexus_Corporate_Transparent_Derivative.png: AI-assisted transparency rendition of original corporate logo; optional only, inspect alpha edges before use. For dark headers use original logo in a white panel; a separate monochrome white logo is not supplied.
- 02_Android/SkillNexus_App_Icon_1024.png: new approved icon, opaque white.
- 02_Android/SkillNexus_Icon_Transparent.png: AI-assisted transparent derivative of the approved icon (minor edge/geometry variation possible).
- 02_Android/SkillNexus_Adaptive_Foreground_432.png: transparent foreground, padded to protect artwork within central area. Background is white; validate Android adaptive mask on device.
- 02_Android/SkillNexus_Adaptive_Background_432.png: white background.
- 02_Android/SkillNexus_Splash_1024.png: transparent padded splash mark.
- 03_Google_Play/SkillNexus_Play_Icon_512.png: opaque 512 x 512 PNG.
- 03_Google_Play/SkillNexus_Feature_Graphic_1024x500.png: opaque 1024 x 500 PNG; new marketing composition, no simulated app screens.
- 04_Web/: favicon PNGs and multi-size ICO.
- 05_References/: original branding board (legacy S icon examples are superseded) and newly approved alphabet-free icon.

## Cursor implementation
Extract into the existing project's branding directory, e.g. C:\Projects\ParamFieldtrack\branding\SkillNexus_Official_Branding_Kit.
Replace the temporary recolored legacy launcher/adaptive/splash marks and full-logo favicon using the new icon assets.
Reuse the corporate logo already in web/mobile headers.
Update Android resource XML and density-specific raster resources as needed. Verify adaptive foreground/background, Android splash resource selection and Flutter asset declarations; avoid clipped symbols and duplicate splash marks.
The product display name may remain SkillNexus; text under the launcher icon is normal, but the icon artwork itself must contain no text.
Maintain app ID com.codevizor.skillnexus. Preserve API URL, login, role permissions, financial business logic, and all modules.
Use Play assets locally for later store listing. Do not publish anything.
Perform static validation and available UI tests. Document any emulator/device verification pending.
Commit and push only verified source and necessary assets. Do not commit caches, secrets, or unrelated files.
Do not build an APK or AAB; do not increment version 1.0.12+21; no production deployment or migrations.

## Verification limitations
The package contains raster exports, not source vector master artwork. The opaque icon exports use the exact approved new icon, resized without redrawing. The transparent derivatives were generated from their respective approved references, so review edges at final usage size. Android actual launcher/splash appearance and Play Console acceptance remain unverified.
