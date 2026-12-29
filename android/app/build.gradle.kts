plugins { id("com.android.application") }

val run = (findProperty("appBuild") as String? ?: System.getenv("GITHUB_RUN_NUMBER") ?: "1").toInt()
val gameVersion = Regex("define\\('APP_VERSION', '([0-9.]+)'\\)").find(file("../../game/includes/bootstrap.php").readText())!!.groupValues[1]

android {
    namespace = "ca.gnomeventure.game"
    compileSdk = 35
    defaultConfig {
        applicationId = "ca.gnomeventure.game"
        minSdk = 28
        targetSdk = 35
        versionCode = run
        versionName = "$gameVersion.$run"
        // PHP for x86_64 is only there for the emulator test: -PtestAbi=x86_64
        ndk { abiFilters += (findProperty("testAbi") as String?) ?: "arm64-v8a" }
    }
    // The lasting key only exists where a release is made (see .github/workflows/android-release.yml). Without it a release build gets the throw-away debug key.
    val keyFile = System.getenv("GV_KEYSTORE")
    if (keyFile != null) signingConfigs.create("lasting") {
        storeFile = file(keyFile); storePassword = System.getenv("GV_KEYSTORE_PASS"); keyAlias = "gnome"; keyPassword = System.getenv("GV_KEYSTORE_PASS")
    }
    buildTypes {
        release {
            isMinifyEnabled = false
            signingConfig = signingConfigs.getByName(if (keyFile != null) "lasting" else "debug")
            buildConfigField("String", "UPDATES", "\"https://api.github.com/repos/joshfryart/gnome-venture/releases?per_page=30\"")
            buildConfigField("String", "UPDATE_FILES", "\"https://github.com/joshfryart/gnome-venture/releases/download/\"")
        }
        // The test app: its own name and id, so a later real app installs beside it. Signed with the build machine's throw-away debug key.
        debug {
            applicationIdSuffix = ".test"
            versionNameSuffix = "-test"
            // no updates for the test app; the emulator test passes its own made-up release list
            buildConfigField("String", "UPDATES", "\"${findProperty("updates") ?: ""}\"")
            buildConfigField("String", "UPDATE_FILES", "\"${(findProperty("updates") as String? ?: "").substringBeforeLast('/')}/\"")
        }
    }
    buildFeatures { buildConfig = true }
    compileOptions { sourceCompatibility = JavaVersion.VERSION_17; targetCompatibility = JavaVersion.VERSION_17 }
    androidResources { noCompress += "zip" }              // game.zip is packed already
    packaging { jniLibs { useLegacyPackaging = true } }   // libphp.so is a program: it must be a real file on the phone to be started
    lint { checkReleaseBuilds = false; abortOnError = false }
}
