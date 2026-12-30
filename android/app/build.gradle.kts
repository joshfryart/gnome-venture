plugins { id("com.android.application") }

val run = (findProperty("appBuild") as String? ?: System.getenv("GITHUB_RUN_NUMBER") ?: "1").toInt()
val gameVersion = Regex("define\\('APP_VERSION', '([0-9.]+)'\\)").find(file("../../game/includes/bootstrap.php").readText())!!.groupValues[1]

val rework = "3.1.0-rework"   // the version the test app shows, with the number of its build behind it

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
    // One key for all test APKs, kept by the build machine between runs, so that a newer one installs over an older one and the garden stays.
    val testKey = System.getenv("GV_TEST_KEYSTORE")
    if (testKey != null) signingConfigs.getByName("debug") {
        storeFile = file(testKey); storePassword = "android"; keyAlias = "androiddebugkey"; keyPassword = "android"
    }
    buildTypes {
        release {
            isMinifyEnabled = false
            signingConfig = signingConfigs.getByName(if (keyFile != null) "lasting" else "debug")
            buildConfigField("String", "UPDATES", "\"https://api.github.com/repos/joshfryart/gnome-venture/releases?per_page=30\"")
            buildConfigField("String", "UPDATE_FILES", "\"https://github.com/joshfryart/gnome-venture/releases/download/\"")
            buildConfigField("boolean", "WEBSITE_MOVE", "true")   // offers "Bring my garden from gnomeventure.ca"
        }
        // The test app "Gnome Mend": the reworked game. Its own name, id and icon, so it sits beside the real app (ca.gnomeventure.game) and the older
        // test app (.test); Android keeps each one's save apart.
        debug {
            applicationIdSuffix = ".rework"
            // no updates for the test app; the emulator test passes its own made-up release list
            buildConfigField("String", "UPDATES", "\"${findProperty("updates") ?: ""}\"")
            buildConfigField("String", "UPDATE_FILES", "\"${(findProperty("updates") as String? ?: "").substringBeforeLast('/')}/\"")
            // a website garden belongs to the old world of 14 regions; only the test of that move asks for it (-PwebsiteMove=true)
            buildConfigField("boolean", "WEBSITE_MOVE", "${findProperty("websiteMove") ?: "false"}")
        }
    }
    buildFeatures { buildConfig = true }
    compileOptions { sourceCompatibility = JavaVersion.VERSION_17; targetCompatibility = JavaVersion.VERSION_17 }
    androidResources { noCompress += "zip" }              // game.zip is packed already
    packaging { jniLibs { useLegacyPackaging = true } }   // libphp.so is a program: it must be a real file on the phone to be started
    lint { checkReleaseBuilds = false; abortOnError = false }
}

androidComponents {
    onVariants(selector().withBuildType("debug")) { v -> v.outputs.forEach { it.versionName.set("$rework.$run") } }
}
