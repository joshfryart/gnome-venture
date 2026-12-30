package ca.gnomeventure.game;

import android.content.Context;
import android.content.SharedPreferences;
import android.system.Os;
import android.util.Log;

import org.json.JSONObject;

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
 * Unpacks the game and runs PHP's own small web server on 127.0.0.1.
 * Folders in the app's private storage: app/ (game code and art, replaced by an app update), save/ (the player's save, see Saves).
 */
final class GameServer {
    interface Progress { void say(String line); }

    static final String TAG = "GnomeVenture";
    private static final int FIRST_PORT = BuildConfig.DEBUG ? 47913 : 47813;   // the test app sits beside the real one. The same port each time: the web view keeps the game's own settings per address

    private static Process process;   // one server for the whole app process
    private static int port;
    private static String token;

    private final Context ctx;
    final File dir, cache, app, save;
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

    volatile boolean cutOff;   // a change of save was cut off and has been undone; the person is told once

    boolean hasSave() { return new File(save, "config.php").exists(); }

    /** Puts the game's files in place. Runs off the main thread, like everything below. Returns whether a newer app was just installed over a save. */
    boolean prepare(Progress p) throws Exception {
        synchronized (GameServer.class) {
            if (alive()) return false;
            for (String d : new String[]{"sessions", "tmp", "opcache"}) new File(cache, d).mkdirs();
            Saves saves = new Saves(this);
            if (saves.undoCutOff()) cutOff = true;
            saves.liveFile().delete();   // left by a move that was cut off
            long t0 = System.currentTimeMillis();
            boolean fresh = unpackIfNew(p);
            if (fresh) prefs().edit().putLong("unpackMs", System.currentTimeMillis() - t0).apply();
            return fresh && hasSave();
        }
    }

    /** Starts the server on the save there is. */
    void start(Progress p) throws Exception {
        synchronized (GameServer.class) {
            if (alive()) return;
            long t = System.currentTimeMillis();
            p.say("Waking the gnomes…");
            serve();
            t = System.currentTimeMillis() - t;
            Log.i(TAG, "server " + t + " ms");
            prefs().edit().putLong("serverMs", t).apply();
        }
    }

    private boolean unpackIfNew(Progress p) throws Exception {
        String want = BuildConfig.VERSION_CODE + "-" + ctx.getPackageManager().getPackageInfo(ctx.getPackageName(), 0).lastUpdateTime;
        File mark = new File(app, "version.txt");
        if (mark.exists() && want.equals(read(mark))) return false;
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
        return true;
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

    /** Runs one of the app's own scripts (server/) on the game folder. Returns the line of JSON it ends with; an "error" in it is thrown. */
    JSONObject script(String name, String... args) throws Exception {
        File out = new File(cache, "script-log.txt");
        List<String> a = new ArrayList<>();
        a.add(new File(app, "server/" + name).getPath());
        a.addAll(Arrays.asList(args));
        Process s = phpRun(a.toArray(new String[0])).redirectOutput(out).start();
        if (!s.waitFor(20, TimeUnit.MINUTES)) { s.destroyForcibly(); throw new IOException("That took too long."); }
        String t = tail(out, 1 << 22).trim(), last = t.substring(t.lastIndexOf('\n') + 1);
        out.delete();
        if (last.startsWith("{")) {
            JSONObject o = new JSONObject(last);
            if (!o.optBoolean("ok")) throw new IOException(o.optString("error", "It did not work."));
            return o;
        }
        if (s.exitValue() != 0) throw new IOException("It stopped (" + s.exitValue() + ").\n" + t.substring(Math.max(0, t.length() - 1500)));
        return new JSONObject();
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
            if (!process.isAlive()) throw new IOException("PHP stopped (" + process.exitValue() + ").\n" + tail(log, 1500));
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
        throw new IOException("PHP did not answer.\n" + tail(log, 1500));
    }

    static synchronized void stop() {
        if (process == null) return;
        process.destroy();
        try { if (!process.waitFor(5, TimeUnit.SECONDS)) process.destroyForcibly().waitFor(); } catch (InterruptedException e) { Thread.currentThread().interrupt(); }
        process = null;
    }

    static String read(File f) throws IOException { return new String(Files.readAllBytes(f.toPath()), StandardCharsets.UTF_8); }
    static void write(File f, String s) throws IOException { Files.write(f.toPath(), s.getBytes(StandardCharsets.UTF_8)); }
    private static String tail(File f, int n) {
        try { String s = read(f); return s.substring(Math.max(0, s.length() - n)); } catch (IOException e) { return ""; }
    }

    /** Deletes a folder. Links inside it are removed, never followed, so the save behind them stays. */
    static void delete(File f) {
        if (!Files.isSymbolicLink(f.toPath())) {
            File[] in = f.listFiles();
            if (in != null) for (File x : in) delete(x);
        }
        f.delete();
    }

    static InputStream none() { return new java.io.ByteArrayInputStream(new byte[0]); }
}
