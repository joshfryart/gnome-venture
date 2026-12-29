package ca.gnomeventure.game;

import android.content.Context;
import android.content.SharedPreferences;
import android.system.Os;
import android.util.Log;

import java.io.BufferedInputStream;
import java.io.File;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.InetAddress;
import java.net.ServerSocket;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.security.SecureRandom;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;
import java.util.Map;
import java.util.concurrent.TimeUnit;
import java.util.zip.ZipEntry;
import java.util.zip.ZipInputStream;

/**
 * Unpacks the game, makes the save on the first start and runs PHP's own small web server on 127.0.0.1.
 * Folders in the app's private storage: app/ (game code and art, replaced by an app update), save/ (the player's save, never replaced).
 */
final class GameServer {
    interface Progress { void say(String line); }

    static final String TAG = "GnomeVenture";
    private static final int FIRST_PORT = 47813;   // the same port each time: the web view keeps the game's own settings per address

    private static Process process;   // one server for the whole app process
    private static int port;
    private static String token;

    private final Context ctx;
    private final File dir, cache, app, save;
    private final String php;

    GameServer(Context c) {
        ctx = c.getApplicationContext();
        dir = ctx.getFilesDir();
        cache = ctx.getCacheDir();
        app = new File(dir, "app");
        save = new File(dir, "save");
        php = ctx.getApplicationInfo().nativeLibraryDir + "/libphp.so";
    }

    File gameDir() { return new File(app, "game"); }
    File timesFile() { return new File(save, "times.txt"); }
    SharedPreferences prefs() { return ctx.getSharedPreferences("server", Context.MODE_PRIVATE); }
    static String base() { return "http://127.0.0.1:" + port; }
    static String token() { return token; }
    static synchronized boolean alive() { return process != null && process.isAlive(); }

    /** Everything needed before the first page. Runs off the main thread. */
    synchronized void start(Progress p) throws Exception {
        synchronized (GameServer.class) {
            if (alive()) return;
            long t0 = System.currentTimeMillis();
            for (String d : new String[]{"sessions", "tmp", "opcache"}) new File(cache, d).mkdirs();
            new File(save, "data").mkdirs();
            new File(save, "uploads").mkdirs();
            unpackIfNew(p);
            long t1 = System.currentTimeMillis();
            boolean first = !new File(save, "config.php").exists();
            if (first) {
                p.say("Planting your garden…");
                makeSave();
            }
            long t2 = System.currentTimeMillis();
            p.say("Waking the gnomes…");
            serve();
            long t3 = System.currentTimeMillis();
            Log.i(TAG, "unpack " + (t1 - t0) + " ms, setup " + (t2 - t1) + " ms, server " + (t3 - t2) + " ms");
            SharedPreferences.Editor e = prefs().edit().putLong("serverMs", t3 - t2);
            if (t1 - t0 > 1000) e.putLong("unpackMs", t1 - t0);
            if (first) e.putLong("setupMs", t2 - t1);
            e.apply();
        }
    }

    private void unpackIfNew(Progress p) throws Exception {
        String want = BuildConfig.VERSION_CODE + "-" + ctx.getPackageManager().getPackageInfo(ctx.getPackageName(), 0).lastUpdateTime;
        File mark = new File(app, "version.txt");
        if (mark.exists() && want.equals(read(mark))) return;
        p.say("Unpacking the garden…");
        File fresh = new File(dir, "app-new");
        delete(fresh);
        String root = fresh.getCanonicalPath() + File.separator;
        byte[] buf = new byte[1 << 16];
        int n = 0;
        try (ZipInputStream z = new ZipInputStream(new BufferedInputStream(ctx.getAssets().open("game.zip"), 1 << 18))) {
            File last = null;
            for (ZipEntry e; (e = z.getNextEntry()) != null; ) {
                File f = new File(fresh, e.getName());
                if (!f.getCanonicalPath().startsWith(root)) throw new IOException("bad name in game.zip");
                File parent = f.getParentFile();
                if (!parent.equals(last)) { parent.mkdirs(); last = parent; }
                try (OutputStream o = new FileOutputStream(f)) {
                    for (int k; (k = z.read(buf)) > 0; ) o.write(buf, 0, k);
                }
                if (++n % 500 == 0) p.say("Unpacking the garden… " + n * 100 / 20400 + "%");
            }
        }
        // the parts the game writes to live in save/, so replacing app/ never touches them
        File g = new File(fresh, "game");
        Os.symlink(new File(save, "data").getPath(), new File(g, "data").getPath());
        Os.symlink(new File(save, "uploads").getPath(), new File(g, "uploads").getPath());
        Os.symlink(new File(save, "config.php").getPath(), new File(g, "config.php").getPath());
        write(new File(fresh, "version.txt"), want);
        delete(new File(cache, "opcache"));
        new File(cache, "opcache").mkdirs();
        File old = new File(dir, "app-old");
        delete(old);
        if (app.exists() && !app.renameTo(old)) throw new IOException("could not move the old game files");
        if (!fresh.renameTo(app)) throw new IOException("could not place the new game files");
        delete(old);
    }

    private ProcessBuilder phpRun(String... args) throws IOException {
        File ini = new File(cache, "php.ini");
        write(ini, read(new File(app, "server/php.ini")).replace("@DIR@", dir.getPath()).replace("@CACHE@", cache.getPath()));
        List<String> cmd = new ArrayList<>(Arrays.asList(php, "-c", ini.getPath()));
        cmd.addAll(Arrays.asList(args));
        ProcessBuilder b = new ProcessBuilder(cmd).directory(gameDir()).redirectErrorStream(true);
        Map<String, String> env = b.environment();
        env.put("TMPDIR", new File(cache, "tmp").getPath());
        env.put("GV_TIMES", timesFile().getPath());
        return b;
    }

    private void makeSave() throws Exception {
        File out = new File(cache, "setup-log.txt");
        Process s = phpRun(new File(app, "server/first_run.php").getPath(), gameDir().getPath()).redirectOutput(out).start();
        if (!s.waitFor(10, TimeUnit.MINUTES)) { s.destroyForcibly(); throw new IOException("Setup took too long."); }
        if (s.exitValue() != 0 || !new File(save, "config.php").exists())
            throw new IOException("Setup stopped (" + s.exitValue() + ").\n" + tail(out));
    }

    private void serve() throws Exception {
        if (timesFile().length() > 400_000) timesFile().delete();
        File[] old = new File(cache, "sessions").listFiles();
        if (old != null) for (File f : old) f.delete();   // each start signs in anew
        byte[] r = new byte[32];
        new SecureRandom().nextBytes(r);
        StringBuilder h = new StringBuilder();
        for (byte b : r) h.append(String.format("%02x", b));
        token = h.toString();
        port = 0;
        for (int i = 0; i < 20 && port == 0; i++) {
            try (ServerSocket s = new ServerSocket(FIRST_PORT + i, 1, InetAddress.getByName("127.0.0.1"))) { port = FIRST_PORT + i; } catch (IOException ignored) { }
        }
        if (port == 0) throw new IOException("No free port.");
        File log = new File(cache, "server-log.txt");
        ProcessBuilder b = phpRun("-S", "127.0.0.1:" + port, "-t", gameDir().getPath(), new File(app, "server/router.php").getPath());
        b.environment().put("GV_TOKEN", token);
        process = b.redirectOutput(log).start();
        long end = System.currentTimeMillis() + 20_000;
        while (System.currentTimeMillis() < end) {
            if (!process.isAlive()) throw new IOException("PHP stopped (" + process.exitValue() + ").\n" + tail(log));
            try {
                HttpURLConnection c = (HttpURLConnection) new URL(base() + "/robots.txt").openConnection();
                c.setRequestProperty("Cookie", "gvapp=" + token);
                c.setConnectTimeout(500);
                c.setReadTimeout(5000);
                int code = c.getResponseCode();
                c.disconnect();
                if (code == 200) return;
            } catch (IOException ignored) { }
            Thread.sleep(50);
        }
        throw new IOException("PHP did not answer.\n" + tail(log));
    }

    static synchronized void stop() {
        if (process != null) process.destroy();
        process = null;
    }

    static String read(File f) throws IOException { return new String(Files.readAllBytes(f.toPath()), StandardCharsets.UTF_8); }
    static void write(File f, String s) throws IOException { Files.write(f.toPath(), s.getBytes(StandardCharsets.UTF_8)); }
    private static String tail(File f) {
        try { String s = read(f); return s.substring(Math.max(0, s.length() - 1500)); } catch (IOException e) { return ""; }
    }

    /** Deletes a folder. Links inside it are removed, never followed, so the save behind them stays. */
    private static void delete(File f) {
        if (!Files.isSymbolicLink(f.toPath())) {
            File[] in = f.listFiles();
            if (in != null) for (File x : in) delete(x);
        }
        f.delete();
    }

    static InputStream none() { return new java.io.ByteArrayInputStream(new byte[0]); }
}
