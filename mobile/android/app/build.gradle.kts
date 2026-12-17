import java.io.FileInputStream
import java.util.Properties

plugins {
    id("com.android.application")
    // No Kotlin plugin here any more: Flutter 3.50 applies it (see "migrate to built-in Kotlin").
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// Clave de subida a Google Play. Vive FUERA del proyecto, en ~/.android/w2w/ (key.properties + upload-keystore.jks),
// para que no viaje con el repo, backups ni sincronizaciones. Si no está ahí, se busca android/key.properties (antiguo).
val keystoreProperties = Properties()
val keystorePropertiesFile = File(System.getProperty("user.home"), ".android/w2w/key.properties")
    .takeIf { it.exists() } ?: rootProject.file("key.properties")
if (keystorePropertiesFile.exists()) {
    keystoreProperties.load(FileInputStream(keystorePropertiesFile))
}

android {
    namespace = "dev.huergalabs.word_to_word"
    // flutter_local_notifications 23 needs compileSdk 37 (Flutter 3.50 defaults to 36).
    compileSdk = 37
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
        // flutter_local_notifications usa java.time en Android antiguos
        isCoreLibraryDesugaringEnabled = true
    }

    defaultConfig {
        // Identificador en Google Play: no se puede cambiar después de subirla.
        applicationId = "dev.huergalabs.w2w"
        // You can update the following values to match your application needs.
        // For more information, see: https://flutter.dev/to/review-gradle-config.
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        // Uses the version code from pubspec.yaml. When using split APKs, 1000 * ABI_VERSION
        // is added automatically by Flutter. (https://developer.android.com/studio/build/configure-apk-splits#configure-APK-versions)
        // You can force using the value of versionCode by specifying the `-P force-version-code-ignoring-abi=true`
        // flag during build.
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    signingConfigs {
        if (keystorePropertiesFile.exists()) {
            create("release") {
                keyAlias = keystoreProperties["keyAlias"] as String
                keyPassword = keystoreProperties["keyPassword"] as String
                storeFile = keystorePropertiesFile.parentFile.resolve(keystoreProperties["storeFile"] as String)
                storePassword = keystoreProperties["storePassword"] as String
            }
        }
    }

    buildTypes {
        release {
            // Firmada con la clave de subida si existe; si no (otro ordenador), con la de depuración.
            signingConfig = if (keystorePropertiesFile.exists()) signingConfigs.getByName("release") else signingConfigs.getByName("debug")
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}

dependencies {
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.4")
    // WindowCompat.enableEdgeToEdge(window) in MainActivity (edge-to-edge on every Android version; Play asks for it).
    implementation("androidx.core:core-ktx:1.17.0")
}
