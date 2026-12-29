package ca.gnomeventure.game;

import android.app.Activity;
import android.app.PendingIntent;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.pm.PackageInstaller;
import android.os.Build;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.function.Consumer;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/**
 * Newer versions of the app, from the releases of its GitHub repository (tags app-3.0.10.7: game version, then the app's build number).
 * Nothing about the player is sent. Android only installs an update that carries the same signature, and asks first.
 */
final class Updates {
    static final class Update { int code; String version, url; long size; }

    /** Android's installer answers here (not open to other apps). */
    public static final class Result extends BroadcastReceiver {
        static Consumer<Intent> on;
        @Override public void onReceive(Context c, Intent i) { if (on != null) on.accept(i); }
    }

    private static final Pattern TAG = Pattern.compile("app-([0-9]+(?:\\.[0-9]+)+)");

    static boolean on() { return !BuildConfig.UPDATES.isEmpty(); }

    /** The newest release above this app, or null. */
    static Update check() throws Exception {
        HttpURLConnection c = open(BuildConfig.UPDATES);
        ByteArrayOutputStream b = new ByteArrayOutputStream();
        try (InputStream in = c.getInputStream()) { Saves.copy(in, b, 5_000_000); }
        JSONArray all = new JSONArray(b.toString("UTF-8"));
        Update best = null;
        for (int i = 0; i < all.length(); i++) {
            JSONObject r = all.getJSONObject(i);
            Matcher m = TAG.matcher(r.optString("tag_name"));
            if (!m.matches() || r.optBoolean("draft") || r.optBoolean("prerelease")) continue;
            int code = Integer.parseInt(m.group(1).substring(m.group(1).lastIndexOf('.') + 1));
            if (code <= (best == null ? BuildConfig.VERSION_CODE : best.code)) continue;
            JSONArray files = r.getJSONArray("assets");
            for (int k = 0; k < files.length(); k++) {
                JSONObject f = files.getJSONObject(k);
                if (!f.getString("name").endsWith(".apk") || !f.getString("browser_download_url").startsWith(BuildConfig.UPDATE_FILES)) continue;
                best = new Update();
                best.code = code;
                best.version = m.group(1);
                best.url = f.getString("browser_download_url");
                best.size = f.getLong("size");
            }
        }
        return best;
    }

    private static HttpURLConnection open(String url) throws IOException {
        HttpURLConnection c = (HttpURLConnection) new URL(url).openConnection();
        c.setConnectTimeout(15_000);
        c.setReadTimeout(30_000);
        if (c.getResponseCode() != 200) throw new IOException("GitHub answered " + c.getResponseCode() + ".");
        return c;
    }

    @SuppressWarnings("deprecation")
    /** Downloads the update into Android's own installer, which then asks the player. */
    static void install(Activity a, Update u, GameServer.Progress p, Consumer<String> failed) throws Exception {
        PackageInstaller pi = a.getPackageManager().getPackageInstaller();
        for (PackageInstaller.SessionInfo s : pi.getMySessions()) pi.abandonSession(s.getSessionId());
        PackageInstaller.SessionParams sp = new PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL);
        sp.setAppPackageName(a.getPackageName());
        int id = pi.createSession(sp);
        try (PackageInstaller.Session s = pi.openSession(id)) {
            HttpURLConnection c = open(u.url);
            long n = 0;
            try (InputStream in = c.getInputStream(); OutputStream o = s.openWrite("app.apk", 0, u.size)) {
                byte[] b = new byte[1 << 16];
                int told = -1;
                for (int k; (k = in.read(b)) > 0; ) {
                    o.write(b, 0, k);
                    n += k;
                    int pct = (int) (n * 100 / Math.max(1, u.size));
                    if (pct != told) p.say("Downloading " + u.version + "… " + (told = pct) + "%");
                }
                s.fsync(o);
            }
            if (n != u.size) throw new IOException("The download broke off.");
            Result.on = i -> {
                int st = i.getIntExtra(PackageInstaller.EXTRA_STATUS, PackageInstaller.STATUS_FAILURE);
                if (st == PackageInstaller.STATUS_PENDING_USER_ACTION) {
                    Intent ask = i.getParcelableExtra(Intent.EXTRA_INTENT);
                    if (ask != null) a.startActivity(ask);
                } else if (st != PackageInstaller.STATUS_SUCCESS)   // after a success Android has closed this app already
                    failed.accept(st == PackageInstaller.STATUS_FAILURE_ABORTED ? "" : i.getStringExtra(PackageInstaller.EXTRA_STATUS_MESSAGE));
            };
            s.commit(PendingIntent.getBroadcast(a, id, new Intent(a, Result.class),
                    PendingIntent.FLAG_UPDATE_CURRENT | (Build.VERSION.SDK_INT >= 31 ? PendingIntent.FLAG_MUTABLE : 0)).getIntentSender());
        } catch (Throwable e) {
            try { pi.abandonSession(id); } catch (RuntimeException ignored) { }
            throw e;
        }
    }
}
