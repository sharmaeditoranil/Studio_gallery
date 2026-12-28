import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

// The signing key and its password stay on the owner's computer (keystore/ is never committed)
val keys = Properties().apply { rootProject.file("keystore/key.properties").takeIf { it.exists() }?.inputStream()?.use { load(it) } }

// A studio's own app (studio_app.sh): its name and logo come from another folder, its address and package from the command
fun own(k: String) = project.findProperty(k) as String?

android {
    namespace = "app.studiogallery"
    compileSdk = 36

    defaultConfig {
        applicationId = own("appId") ?: "in.aiphotoflow.studiogallery"
        minSdk = 29
        targetSdk = 36
        versionCode = own("appCode")?.toInt() ?: 2
        versionName = own("appVersion") ?: "1.1.0"
        buildConfigField("String", "SITE", "\"${own("appSite") ?: "https://studiogallery.aiphotoflow.in/"}\"")
        buildConfigField("boolean", "OWN", (own("appSite") != null).toString())
    }
    signingConfigs {
        if (keys.containsKey("storePassword")) create("release") {
            storeFile = own("appKey")?.let { file(it) } ?: rootProject.file("keystore/studiogallery-upload.jks")
            storePassword = own("appPass") ?: keys.getProperty("storePassword")
            keyAlias = if (own("appKey") != null) "app" else "studiogallery"
            keyPassword = own("appPass") ?: keys.getProperty("storePassword")
        }
    }
    buildTypes {
        release {
            signingConfig = signingConfigs.findByName("release")
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
        }
        debug {
            // Talks to the test website on this computer (tests/app_server.sh, then: adb reverse tcp:3500 tcp:3500 and tcp:4200 tcp:4200)
            applicationIdSuffix = ".debug"
            // ./gradlew assembleDebug -Psmall : shrunk like the release, to try exactly that against the test website
            if (project.hasProperty("small")) { isDebuggable = false; isMinifyEnabled = true; isShrinkResources = true; proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro") }
            buildConfigField("String", "SITE", "\"${project.findProperty("site") ?: "http://127.0.0.1:3500/"}\"")
        }
    }
    own("appRes")?.let { r -> listOf("release", "debug").forEach { sourceSets.getByName(it).res.srcDir(r) } }
    compileOptions { sourceCompatibility = JavaVersion.VERSION_17; targetCompatibility = JavaVersion.VERSION_17 }
    buildFeatures { buildConfig = true }
    packaging { resources.excludes += "/META-INF/{AL2.0,LGPL2.1}" }
}
kotlin { compilerOptions { jvmTarget.set(org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17) } }

dependencies {
    implementation("androidx.core:core-ktx:1.17.0")
    implementation("androidx.core:core-splashscreen:1.0.1")
    implementation("androidx.activity:activity-ktx:1.11.0")
    implementation("androidx.work:work-runtime-ktx:2.10.5")
}
