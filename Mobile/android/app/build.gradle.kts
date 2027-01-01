import com.android.build.api.variant.ApplicationAndroidComponentsExtension

import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
    id("dev.flutter.flutter-gradle-plugin")
    id("com.google.gms.google-services")
}

val localProperties = Properties()
val localPropertiesFile = rootProject.file("local.properties")
if (localPropertiesFile.exists()) {
    localPropertiesFile.inputStream().use { localProperties.load(it) }
}
val googleMapsApiKey = localProperties.getProperty("google.maps.api.key")?.trim().orEmpty()

android {
    namespace = "com.codevizor.skillnexus"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
        isCoreLibraryDesugaringEnabled = true
    }

    defaultConfig {
        applicationId = "com.codevizor.skillnexus"
        minSdk = maxOf(23, flutter.minSdkVersion)
        targetSdk = flutter.targetSdkVersion
        versionCode = flutter.versionCode
        versionName = flutter.versionName
        manifestPlaceholders["GOOGLE_MAPS_API_KEY"] = googleMapsApiKey
    }

    // Play submissions need target API 36. This project takes that from the
    // installed Flutter SDK (currently 36) and does not lower it.
    flavorDimensions += "distribution"
    productFlavors {
        // Installed private APKs are com.param.fieldtrack. Changing this ID or
        // the debug signing key stops them from updating in place.
        create("private") {
            dimension = "distribution"
            isDefault = true
            applicationId = "com.param.fieldtrack"
        }
        create("play") {
            dimension = "distribution"
            applicationId = "com.codevizor.skillnexus"
        }
    }

    packaging {
        jniLibs {
            useLegacyPackaging = false
        }
    }

    buildTypes {
        debug {
            versionNameSuffix = "-dev"
        }
        release {
            signingConfig = signingConfigs.getByName("debug")
            isMinifyEnabled = false
            isShrinkResources = false
        }
    }

    lint {
        checkReleaseBuilds = false
        abortOnError = false
    }
}

dependencies {
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.4")
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}

// USB / F5 private debug only: side-by-side dev package. Play + release IDs stay unchanged.
extensions.configure<ApplicationAndroidComponentsExtension>("androidComponents") {
    onVariants(selector().withBuildType("debug").withFlavor("distribution" to "private")) { variant ->
        variant.applicationId.set("com.param.fieldtrack.dev")
    }
}

// Dev package is not registered in Firebase yet; skip Google Services for that variant only.
gradle.projectsEvaluated {
    tasks.matching { task ->
        task.name.equals("processPrivateDebugGoogleServices", ignoreCase = true)
    }.configureEach {
        enabled = false
    }
}

// Manual private release builds publish the distributable APK as skillnexus-latest.apk.
tasks.configureEach {
    if (name == "assemblePrivateRelease") {
        doLast {
            val flutterApkDir = rootProject.file("../build/app/outputs/flutter-apk")
            val candidates = listOf(
                flutterApkDir.resolve("app-private-release.apk"),
                layout.buildDirectory.file("outputs/apk/private/release/app-private-release.apk").get().asFile,
                layout.buildDirectory.file("outputs/flutter-apk/app-private-release.apk").get().asFile,
            )
            val source = candidates.firstOrNull { it.isFile } ?: return@doLast
            flutterApkDir.mkdirs()
            source.copyTo(flutterApkDir.resolve("skillnexus-latest.apk"), overwrite = true)
        }
    }
}
