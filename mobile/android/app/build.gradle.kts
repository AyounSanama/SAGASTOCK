import java.util.Base64
import java.util.Properties

// S-06 : le HTTP en clair n'est autorisé que dans les versions de test.
// Flutter transmet les --dart-define encodés en base64 (propriété « dart-defines ») ;
// une version APP_ENV=production n'autorise que le HTTPS.
val dartDefines: Map<String, String> = (project.findProperty("dart-defines") as String?)
    ?.split(",")
    ?.mapNotNull { encoded ->
        val pair = String(Base64.getDecoder().decode(encoded)).split("=", limit = 2)
        if (pair.size == 2) pair[0] to pair[1] else null
    }
    ?.toMap() ?: emptyMap()
val isProductionBuild = dartDefines["APP_ENV"] == "production"

// La signature prouve que l'application vient bien de nous.
// Le fichier key.properties dit où est notre clé secrète. Il ne va jamais dans Git.
val keyFile = rootProject.file("key.properties")
// Est-ce que la clé est là ?
val hasReleaseKey = keyFile.exists()
// On lit le fichier, seulement s'il existe.
val keyProperties = Properties().apply {
    if (hasReleaseKey) keyFile.inputStream().use { load(it) }
}

plugins {
    id("com.android.application")
    id("kotlin-android")
    // L'outil Flutter doit venir après ceux d'Android et de Kotlin.
    id("dev.flutter.flutter-gradle-plugin")
}

android {
    namespace = "org.sagastock.sagastock_mobile"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        // Le nom unique de l'application. Ne jamais le changer après publication.
        applicationId = "org.sagastock.sagastock_mobile"
        // Les versions d'Android acceptées, données par Flutter.
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        versionCode = flutter.versionCode
        versionName = flutter.versionName
        manifestPlaceholders["usesCleartextTraffic"] = (!isProductionBuild).toString()
    }

    signingConfigs {
        // Notre vraie signature, seulement si la clé est là.
        if (hasReleaseKey) {
            create("release") {
                // Le fichier de la clé.
                storeFile = rootProject.file(keyProperties.getProperty("storeFile"))
                // Le mot de passe du fichier.
                storePassword = keyProperties.getProperty("storePassword")
                // Le nom de la clé dans le fichier.
                keyAlias = keyProperties.getProperty("keyAlias")
                // Le mot de passe de la clé.
                keyPassword = keyProperties.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            // Avec la clé : vraie signature. Sans la clé : signature d'essai, pour les tests.
            signingConfig = signingConfigs.getByName(if (hasReleaseKey) "release" else "debug")
        }
    }
}

kotlin {
    compilerOptions {
        // Le code Kotlin est fabriqué pour Java 17, comme le reste.
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}

// La version de production sans la vraie clé est interdite : on arrête tout.
gradle.taskGraph.whenReady {
    // Est-on en train de fabriquer une version finale ?
    val buildsRelease = allTasks.any { it.project == project && it.name.endsWith("Release") }
    if (isProductionBuild && buildsRelease && !hasReleaseKey) {
        throw GradleException(
            "Version de production refusée : le fichier mobile/android/key.properties est absent. " +
                "Voir docs/24-signature-android.md.",
        )
    }
}
