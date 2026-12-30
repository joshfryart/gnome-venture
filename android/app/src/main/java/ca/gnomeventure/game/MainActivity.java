package ca.gnomeventure.game;

import android.app.Activity;
import android.app.ActivityManager;
import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.ClipData;
import android.content.ClipboardManager;
import android.content.Intent;
import android.content.pm.ShortcutInfo;
import android.content.pm.ShortcutManager;
import android.graphics.Color;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.provider.DocumentsContract;
import android.util.Log;
import android.view.DisplayCutout;
import android.view.Gravity;
import android.view.View;
import android.view.WindowInsets;
import android.view.WindowInsetsController;
import android.view.WindowManager;
import android.webkit.CookieManager;
import android.webkit.RenderProcessGoneDetail;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceRequest;
import android.webkit.WebResourceResponse;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.FrameLayout;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.BufferedInputStream;
import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.Date;
import java.util.HashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.TreeMap;
import java.util.concurrent.Callable;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.util.concurrent.atomic.AtomicInteger;

/** One full-screen web view on the game's own server inside the app. */
public class MainActivity extends Activity {
    private FrameLayout root;
    private WebView web;
    private TextView note;
    private GameServer server;
    private Saves saves;
    private final ExecutorService work = Executors.newSingleThreadExecutor();   // everything that touches the save happens one after the other
    private final AtomicInteger jobs = new AtomicInteger();
    private boolean busy() { return jobs.get() > 0; }
    private boolean forget, toWebsite;
    private AlertDialog box;
    private ValueCallback<Uri[]> pagePick;

    @Override protected void onCreate(Bundle state) {
        super.onCreate(state);
        server = new GameServer(this);
        saves = new Saves(server);
        root = new FrameLayout(this);
        root.setBackgroundColor(getColor(R.color.bark));
        WindowManager.LayoutParams lp = getWindow().getAttributes();   // the window reaches under the camera hole on either short side; the padding below keeps the game out of it
        lp.layoutInDisplayCutoutMode = WindowManager.LayoutParams.LAYOUT_IN_DISPLAY_CUTOUT_MODE_SHORT_EDGES;
        getWindow().setAttributes(lp);
        root.setOnApplyWindowInsetsListener((v, in) -> {   // full screen: only the camera hole and the keyboard take room; bars swiped in lie over the game for a moment
            if (Build.VERSION.SDK_INT >= 30) {
                android.graphics.Insets i = in.getInsets(WindowInsets.Type.displayCutout() | WindowInsets.Type.ime());
                v.setPadding(i.left, i.top, i.right, i.bottom);
                return WindowInsets.CONSUMED;
            }
            DisplayCutout c = in.getDisplayCutout();
            int low = in.getSystemWindowInsetBottom();   // before Android 11 the keyboard and the button bar share this number: more than the bar's own height is the keyboard
            v.setPadding(c == null ? 0 : c.getSafeInsetLeft(), c == null ? 0 : c.getSafeInsetTop(), c == null ? 0 : c.getSafeInsetRight(),
                    low > in.getStableInsetBottom() ? low : c == null ? 0 : c.getSafeInsetBottom());
            return in.consumeSystemWindowInsets();
        });
        note = new TextView(this);
        note.setTextColor(0xFFF1ECE0);
        note.setTextSize(18);
        note.setGravity(Gravity.CENTER);
        note.setPadding(48, 48, 48, 48);
        note.setTextIsSelectable(true);
        setContentView(root);
        fullScreen();
        makeWeb();
        shortcuts();
        begin();
        shortcut(getIntent());
        if (Updates.on() && System.currentTimeMillis() - server.prefs().getLong("asked", 0) > 20 * 3_600_000L) lookForUpdate(false);
    }

    private void makeWeb() {
        root.removeAllViews();
        web = new WebView(this);
        web.setBackgroundColor(Color.TRANSPARENT);
        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setAllowFileAccess(false);
        s.setAllowContentAccess(false);
        s.setTextZoom(100);
        s.setMediaPlaybackRequiresUserGesture(false);
        WebView.setWebContentsDebuggingEnabled(BuildConfig.DEBUG);
        web.setWebChromeClient(new WebChromeClient() {   // also shows the game's own "are you sure?" boxes
            @Override public boolean onShowFileChooser(WebView v, ValueCallback<Uri[]> done, FileChooserParams how) {
                if (pagePick != null) pagePick.onReceiveValue(null);
                pagePick = done;
                if (pick(how.createIntent(), PAGE_FILE)) return true;
                pagePick = null;
                return false;
            }
        });
        web.setWebViewClient(new Client());
        root.addView(web, new FrameLayout.LayoutParams(-1, -1));
        root.addView(note, new FrameLayout.LayoutParams(-1, -1));
    }

    private void say(String s) { runOnUiThread(() -> { note.setText(s); note.setVisibility(s.isEmpty() ? View.GONE : View.VISIBLE); }); }

    /** One piece of work off the main thread, with the page put away while it runs. */
    private void job(String what, GameJob j) {
        jobs.incrementAndGet();
        root.setKeepScreenOn(true);   // a sleeping phone may stop a long move halfway
        work.execute(() -> {
            try { j.run(); } catch (Throwable e) {
                Log.e(GameServer.TAG, what + " failed", e);
                runOnUiThread(() -> {
                    if (!server.hasSave()) say("");
                    show(new AlertDialog.Builder(this).setTitle(what + " did not work").setMessage(e.getMessage()).setPositiveButton("OK", (d, w) -> begin()).setCancelable(false));
                });
            } finally { if (jobs.decrementAndGet() == 0) runOnUiThread(() -> root.setKeepScreenOn(busy())); }
        });
    }
    private interface GameJob { void run() throws Exception; }

    /** Starts the server when it isn't running, then opens (or reopens) the game. Without a save it asks how to begin. */
    private void begin() {
        job("Starting the game", () -> {
            boolean updated = server.prepare(this::say);
            if (!server.hasSave()) { runOnUiThread(this::firstScreen); return; }
            if (updated) {
                say("Keeping a copy of your garden…");
                try { saves.keepCopy("before " + BuildConfig.VERSION_NAME); } catch (Exception e) { Log.w(GameServer.TAG, "no copy kept", e); }
            }
            server.start(this::say);
            enter();
            if (server.cutOff) { server.cutOff = false; runOnUiThread(() -> tell("Your garden is as it was", CUT_OFF)); }
        });
    }
    private static final String CUT_OFF = "The app was closed while it was bringing a garden in, so that was undone. Nothing is lost. You can start it again.";

    private void enter() {
        runOnUiThread(() -> {
            CookieManager cm = CookieManager.getInstance();
            cm.setAcceptCookie(true);
            forget = true;   // back must not lead into the page before
            cm.setCookie(GameServer.base(), "gvapp=" + GameServer.token() + "; Path=/; HttpOnly; SameSite=Strict", ok -> web.loadUrl(GameServer.base() + "/app-enter"));
        });
    }

    /** Hide the status bar and the navigation bar; a swipe from the edge brings them back for a moment. */
    private void fullScreen() {
        if (Build.VERSION.SDK_INT >= 30) {
            getWindow().setDecorFitsSystemWindows(false);
            WindowInsetsController c = getWindow().getInsetsController();   // there once the content view is set
            if (c == null) return;
            c.setSystemBarsBehavior(WindowInsetsController.BEHAVIOR_SHOW_TRANSIENT_BARS_BY_SWIPE);
            c.hide(WindowInsets.Type.systemBars());
            return;
        }
        getWindow().getDecorView().setSystemUiVisibility(View.SYSTEM_UI_FLAG_IMMERSIVE_STICKY | View.SYSTEM_UI_FLAG_FULLSCREEN | View.SYSTEM_UI_FLAG_HIDE_NAVIGATION
                | View.SYSTEM_UI_FLAG_LAYOUT_STABLE | View.SYSTEM_UI_FLAG_LAYOUT_FULLSCREEN | View.SYSTEM_UI_FLAG_LAYOUT_HIDE_NAVIGATION);
    }

    @Override public void onWindowFocusChanged(boolean has) {   // a dialog, the keyboard, a call or the recent apps bring the bars back
        super.onWindowFocusChanged(has);
        if (has) fullScreen();
    }

    @Override protected void onResume() {
        super.onResume();
        if (web != null) web.onResume();
        if (toWebsite) { toWebsite = false; liveSteps(); }
        if (!busy() && web != null && web.getUrl() != null && !GameServer.alive()) begin();   // Android may stop the server while the app sleeps
    }

    @Override protected void onPause() {
        if (web != null) web.onPause();
        CookieManager.getInstance().flush();
        super.onPause();
    }

    @Override protected void onNewIntent(Intent i) { super.onNewIntent(i); shortcut(i); }

    @SuppressWarnings("deprecation")
    @Override public void onBackPressed() {
        web.evaluateJavascript("!!(window.gvBack&&gvBack())", shut -> {   // first what is open on the page: a card, a menu, the fight's own menu
            if ("true".equals(shut) || web == null) return;
            if (web.canGoBack()) web.goBack(); else moveTaskToBack(true);
        });
    }

    @Override protected void onDestroy() {
        if (web != null) web.destroy();
        if (isFinishing()) { if (busy()) work.execute(GameServer::stop); else GameServer.stop(); }   // never wait here for a long job: Android would call the app stuck
        work.shutdown();
        super.onDestroy();
    }

    private final class Client extends WebViewClient {
        private boolean ours(Uri u) { return "http".equals(u.getScheme()) && "127.0.0.1".equals(u.getHost()) && GameServer.base().endsWith(":" + u.getPort()); }

        @Override public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest r) {
            Uri u = r.getUrl();
            if (ours(u) && "/app-menu".equals(u.getPath())) { menu(); return true; }
            if (ours(u)) return false;
            if (r.isForMainFrame() && r.hasGesture() && ("https".equals(u.getScheme()) || "http".equals(u.getScheme()) || "mailto".equals(u.getScheme()))) {
                try { startActivity(new Intent(Intent.ACTION_VIEW, u)); } catch (ActivityNotFoundException ignored) { }
            }
            return true;
        }

        /** Android may end the page's own process, for example when memory runs low. Unless it is caught here, the whole app goes with it. */
        @Override public boolean onRenderProcessGone(WebView v, RenderProcessGoneDetail d) {
            Log.w(GameServer.TAG, "the page's process ended, crash: " + d.didCrash());
            if (v != web) { v.destroy(); return true; }
            makeWeb();
            v.destroy();
            job("Starting the game", () -> { if (server.hasSave()) begin(); });   // after any job that is running
            return true;
        }

        /** Pictures, styles and scripts come straight from the phone's storage, so PHP only has pages to make. Nothing is fetched from anywhere else. */
        @Override public WebResourceResponse shouldInterceptRequest(WebView v, WebResourceRequest r) {
            Uri u = r.getUrl();
            String scheme = u.getScheme();
            if ("data".equals(scheme) || "blob".equals(scheme)) return null;
            if (!ours(u)) return reply(403, "text/plain", null);
            String p = u.getPath();
            if (p == null || !"GET".equals(r.getMethod()) || !p.startsWith("/assets/") || p.contains("..")) return null;
            File f = new File(server.gameDir(), p.substring(1));
            if (!f.isFile()) return reply(404, "text/plain", null);
            try { return reply(200, null, f); } catch (Exception e) { return null; }
        }

        private WebResourceResponse reply(int code, String mime, File f) {
            Map<String, String> h = new HashMap<>();
            if (f == null) return new WebResourceResponse(mime, "utf-8", code, code == 404 ? "Not Found" : "Forbidden", h, GameServer.none());
            try {
                BufferedInputStream in = new BufferedInputStream(new FileInputStream(f), 1 << 15);
                String type = type(f.getName(), in);
                h.put("Cache-Control", "max-age=2592000");
                boolean text = type.startsWith("text/") || type.endsWith("json") || type.endsWith("xml");
                return new WebResourceResponse(type, text ? "utf-8" : null, 200, "OK", h, in);
            } catch (IOException e) { throw new RuntimeException(e); }
        }

        private String type(String n, BufferedInputStream in) throws IOException {
            n = n.substring(n.lastIndexOf('.') + 1).toLowerCase(Locale.ROOT);
            switch (n) {
                case "css": return "text/css";
                case "js": case "mjs": return "text/javascript";
                case "svg": return "image/svg+xml";
                case "json": return "application/json";
                case "woff2": return "font/woff2";
                case "woff": return "font/woff";
                case "ttf": return "font/ttf";
                case "gif": return "image/gif";
                case "jpg": case "jpeg": return "image/jpeg";
                case "mp3": return "audio/mpeg";
                case "ogg": return "audio/ogg";
                case "wav": return "audio/wav";
                case "txt": return "text/plain";
                case "png": case "webp": {   // the packed art is WebP under .png names
                    in.mark(16);
                    int b = in.read();
                    in.reset();
                    return b == 'R' ? "image/webp" : "image/png";
                }
                default: return "application/octet-stream";
            }
        }

        @Override public void onPageCommitVisible(WebView v, String url) { if (url.startsWith("http")) say(""); }

        /** Adds "App" to the bottom of the game's own menu, and takes out Log out, which has no meaning here. */
        @Override public void onPageFinished(WebView v, String url) {
            if (!url.startsWith("http")) return;
            if (forget) { forget = false; v.clearHistory(); }
            v.evaluateJavascript("(()=>{const n=document.querySelector('.navacct');if(!n||document.getElementById('gvapp'))return;const a=document.createElement('a');a.id='gvapp';a.className='navtile';"
                    + "a.href='/app-menu';a.innerHTML='<span class=\"nti\">📱</span><span class=\"ntl\">App and backup</span>';n.append(a);document.querySelectorAll('.navlogout').forEach(l=>l.hidden=true)})()", null);
        }

        @Override public void onReceivedError(WebView v, WebResourceRequest r, android.webkit.WebResourceError e) {
            if (r.isForMainFrame() && !busy() && !GameServer.alive()) begin();
        }
    }

    // ---- the app's own menu: from the game's menu, or press and hold the app icon ----

    private static final int BACKUP = 1, RESTORE = 2, LIVE = 3, PAGE_FILE = 4;
    private static final String MENU = "ca.gnomeventure.game.MENU", SPEED = "ca.gnomeventure.game.SPEED";

    private void shortcuts() {
        ShortcutManager m = getSystemService(ShortcutManager.class);
        List<ShortcutInfo> l = new ArrayList<>();
        for (String[] s : new String[][]{{MENU, getString(R.string.menu)}, {SPEED, getString(R.string.speed)}})
            l.add(new ShortcutInfo.Builder(this, s[0]).setShortLabel(s[1]).setIntent(new Intent(this, MainActivity.class).setAction(s[0])).build());
        try { m.setDynamicShortcuts(l); } catch (RuntimeException e) { Log.w(GameServer.TAG, "no shortcuts", e); }
    }

    private void shortcut(Intent i) {
        if (i == null || i.getAction() == null) return;
        if (SPEED.equals(i.getAction())) speedReport();
        if (MENU.equals(i.getAction()) && server.hasSave()) menu();
        i.setAction(null);
    }

    /** One box at a time. */
    private void show(AlertDialog.Builder b) {
        if (isFinishing() || isDestroyed()) return;
        if (box != null) box.dismiss();
        box = b.show();
    }

    private void tell(String title, String text) { show(new AlertDialog.Builder(this).setTitle(title).setMessage(text).setPositiveButton("OK", null)); }

    private static final String MOVE = "Bring my garden from gnomeventure.ca";

    private void firstScreen() {
        say("");
        List<String> a = new ArrayList<>(Arrays.asList("Plant a new garden", "Open a backup"));
        if (BuildConfig.WEBSITE_MOVE) a.add(1, MOVE);
        String title = server.cutOff ? "That was cut off. Nothing is lost, please try again." : "Welcome to " + getString(R.string.app_name);
        server.cutOff = false;
        show(new AlertDialog.Builder(this).setTitle(title).setCancelable(false).setItems(a.toArray(new String[0]), (d, w) -> {
            if (w == 0) job("Planting the garden", () -> { saves.fresh(this::say); server.start(this::say); enter(); });
            else if (MOVE.equals(a.get(w))) liveSteps();
            else pick(open(), RESTORE);
        }));
    }

    private void menu() {
        List<String> a = new ArrayList<>(Arrays.asList("Save a backup", "Open a backup", "Earlier saves on this phone", getString(R.string.speed)));
        if (BuildConfig.WEBSITE_MOVE) a.add(3, MOVE);
        if (Updates.on()) a.add("Check for an update");
        show(new AlertDialog.Builder(this).setTitle(getString(R.string.app_name) + " " + BuildConfig.VERSION_NAME).setNegativeButton("Close", null).setItems(a.toArray(new String[0]), (d, w) -> {
            if (w == 0) {
                String day = new SimpleDateFormat("yyyy-MM-dd", Locale.ROOT).format(new Date());
                pick(new Intent(Intent.ACTION_CREATE_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE).setType("application/zip").putExtra(Intent.EXTRA_TITLE, getString(R.string.app_name) + " backup " + day + ".zip"), BACKUP);
            } else if (w == 1) pick(open(), RESTORE);
            else if (w == 2) earlier();
            else if (MOVE.equals(a.get(w))) liveSteps();
            else if (a.get(w).equals(getString(R.string.speed))) speedReport();
            else lookForUpdate(true);
        }));
    }

    private Intent open() {
        return new Intent(Intent.ACTION_OPEN_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE).setType("*/*")
                .putExtra(DocumentsContract.EXTRA_INITIAL_URI, Uri.parse("content://com.android.externalstorage.documents/document/primary%3ADownload"));
    }

    private boolean pick(Intent i, int what) {
        try { startActivityForResult(i, what); return true; } catch (ActivityNotFoundException e) { tell("No file picker", "This phone has no app that can pick files."); return false; }
    }

    @Override protected void onActivityResult(int what, int result, Intent data) {
        super.onActivityResult(what, result, data);
        if (what == PAGE_FILE) {
            if (pagePick != null) pagePick.onReceiveValue(WebChromeClient.FileChooserParams.parseResult(result, data));
            pagePick = null;
            return;
        }
        Uri u = result == RESULT_OK && data != null ? data.getData() : null;
        if (u == null) { if (!busy() && !server.hasSave()) firstScreen(); return; }
        if (what == BACKUP) job("Saving the backup", () -> {
            String name;
            try (OutputStream o = getContentResolver().openOutputStream(u, "wt")) { name = saves.backup(o); }
            runOnUiThread(() -> tell("Backup saved", name + "'s garden is in that file. Keep it somewhere other than this phone too."));
        });
        else if (what == RESTORE) sure("Open this backup?", () -> restore(() -> getContentResolver().openInputStream(u)));
        else if (what == LIVE) readLive(u);
    }

    /** Asks before the garden in the app is replaced; without one there is nothing to ask. */
    private void sure(String title, Runnable go) {
        if (!server.hasSave()) { go.run(); return; }
        show(new AlertDialog.Builder(this).setTitle(title).setMessage("It takes the place of the garden in the app now. A copy of that one stays under Earlier saves on this phone.")
                .setNegativeButton("Cancel", (d, w) -> saves.liveFile().delete()).setOnCancelListener(d -> saves.liveFile().delete()).setPositiveButton("Yes, go on", (d, w) -> go.run()));
    }

    private void restore(Callable<InputStream> from) {
        web.loadUrl("about:blank");
        job("Opening the backup", () -> {
            JSONObject r;
            try (InputStream in = from.call()) { r = saves.restore(in, this::say); }
            server.start(this::say);
            enter();
            runOnUiThread(() -> tell("Welcome back", r.optString("name") + "'s garden is open."));
        });
    }

    private void earlier() {
        File[] f = saves.copies();
        if (f.length == 0) { tell("Earlier saves", "None yet. The app keeps a copy before each update, and before another garden takes this one's place."); return; }
        String[] n = new String[f.length];
        for (int i = 0; i < n.length; i++) n[i] = f[i].getName().replace(".zip", "").replaceFirst("(\\d\\d)\\.(\\d\\d)\\.\\d\\d ", "$1:$2 ");
        show(new AlertDialog.Builder(this).setTitle("Earlier saves").setNegativeButton("Close", null)
                .setItems(n, (d, w) -> sure("Open this earlier save?", () -> restore(() -> new FileInputStream(f[w])))));
    }

    // ---- the garden on the website ----

    private void liveSteps() {
        show(new AlertDialog.Builder(this).setTitle("Bring my garden").setMessage("1. Open the website and log in.\n2. In Admin, Tools, press Download SQL backup.\n3. Come back here and pick that file.\n\n"
                        + "Your garden on the website stays as it is. The file is read on this phone only.")
                .setPositiveButton("Pick the file", (d, w) -> pick(open(), LIVE))
                .setNeutralButton("Open the website", (d, w) -> {
                    try { startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(Saves.SITE + "admin/tools.php"))); toWebsite = true; } catch (ActivityNotFoundException e) { tell("No browser", "This phone has no browser."); }
                })
                .setNegativeButton("Cancel", (d, w) -> { if (!server.hasSave()) firstScreen(); }).setCancelable(false));
    }

    private void readLive(Uri u) {
        if (!server.hasSave()) say("Reading the file…");
        job("Reading that file", () -> {
            JSONObject l;
            try {
                try (InputStream in = getContentResolver().openInputStream(u); OutputStream o = new FileOutputStream(saves.liveFile())) { Saves.copy(in, o, 2_000_000_000L); }
                l = saves.liveAccounts();
                if (l.optBoolean("newer")) throw new IOException("The website runs " + l.getString("version") + " and this app " + l.getString("app") + ". Update the app first.");
            } catch (Throwable e) { saves.liveFile().delete(); throw e; }
            JSONArray who = l.getJSONArray("users");
            String[] n = new String[who.length()];
            for (int i = 0; i < n.length; i++) {
                JSONObject x = who.getJSONObject(i);
                n[i] = (x.optString("gnome").isEmpty() ? "" : x.getString("gnome") + ", ") + x.getString("username") + ", level " + x.getInt("level");
            }
            runOnUiThread(() -> {
                say("");
                show(new AlertDialog.Builder(this).setTitle("Which gnome is yours?").setItems(n, (d, w) -> sure("Bring " + n[w] + "?", () -> bring(who.optJSONObject(w).optInt("id"), u)))
                        .setNegativeButton("Cancel", (d, w) -> { saves.liveFile().delete(); if (!server.hasSave()) firstScreen(); }).setCancelable(false));
            });
        });
    }

    private void bring(int id, Uri download) {
        web.loadUrl("about:blank");
        job("Moving the garden", () -> {
            JSONObject r;
            try { r = saves.bringLive(id, this::say); } finally { saves.liveFile().delete(); }
            server.start(this::say);
            enter();
            StringBuilder t = new StringBuilder();
            t.append(r.optString("name")).append(" is here: level ").append(r.optInt("level")).append(", ").append(String.format(Locale.ROOT, "%,d", r.optInt("coins"))).append(" petals, ")
                    .append(r.optInt("items")).append(" things, ").append(r.optInt("plants")).append(" plants.\n\n");
            if (r.optInt("returned") > 0) t.append("Open trades and jobs with other players were closed, and what you had in them came back.\n\n");
            if (r.optInt("missing") > 0) t.append(r.optInt("missing")).append(" pictures uploaded on the website could not be fetched.\n\n");
            t.append("The downloaded file also holds other players' details. Delete it now?");
            runOnUiThread(() -> show(new AlertDialog.Builder(this).setTitle("Your garden moved in").setMessage(t).setCancelable(false).setNegativeButton("Keep it", null).setPositiveButton("Delete the file", (d, w) -> {
                boolean gone = false;
                try { gone = DocumentsContract.deleteDocument(getContentResolver(), download); } catch (Exception e) { Log.w(GameServer.TAG, "not deleted", e); }
                if (!gone) tell("Still there", "Android did not let the app delete it. Please delete it in your Downloads.");
            })));
        });
    }

    // ---- updates ----

    private void lookForUpdate(boolean asked) {
        new Thread(() -> {
            try {
                Updates.Update u = Updates.check();
                server.prefs().edit().putLong("asked", System.currentTimeMillis()).apply();
                runOnUiThread(() -> {
                    if (u == null) { if (asked) tell("No update", "This is the newest version."); return; }
                    if (!asked && (busy() || !server.hasSave())) return;
                    show(new AlertDialog.Builder(this).setTitle("Version " + u.version + " is ready").setMessage(Math.round(u.size / 1e6) + " MB from GitHub. Your garden stays, and a copy of it is kept first.")
                            .setNegativeButton("Later", null).setPositiveButton("Update", (d, w) -> getUpdate(u)));
                });
            } catch (Exception e) {
                Log.i(GameServer.TAG, "no update check: " + e);
                if (asked) runOnUiThread(() -> tell("Could not check", "GitHub could not be reached. The game itself needs no internet."));
            }
        }, "update-check").start();
    }

    private void getUpdate(Updates.Update u) {
        AlertDialog d = new AlertDialog.Builder(this).setTitle("Updating").setMessage("Downloading…").setCancelable(false).create();
        if (box != null) box.dismiss();
        box = d;
        d.show();
        new Thread(() -> {
            try {
                Updates.install(this, u, s -> runOnUiThread(() -> d.setMessage(s)), why -> runOnUiThread(() -> { if (why != null && why.isEmpty()) d.dismiss(); else tell("Not updated", "Android said: " + why); }));
                runOnUiThread(() -> { d.setMessage("Android will ask to install it."); d.setCancelable(true); });
            } catch (Exception e) {
                Log.w(GameServer.TAG, "update", e);
                runOnUiThread(() -> tell("Not updated", e.getMessage() + " Nothing has changed."));
            }
        }, "update").start();
    }

    // ---- speed report ----

    private void speedReport() {
        String t = reportText();
        show(new AlertDialog.Builder(this).setTitle(R.string.speed).setMessage(t).setNegativeButton("Close", null)
                .setPositiveButton("Copy", (d, w) -> getSystemService(ClipboardManager.class).setPrimaryClip(ClipData.newPlainText("speed", t))));
    }

    private String reportText() {
        ActivityManager.MemoryInfo m = new ActivityManager.MemoryInfo();
        getSystemService(ActivityManager.class).getMemoryInfo(m);
        StringBuilder b = new StringBuilder();
        b.append(BuildConfig.VERSION_NAME).append(", ").append(Build.MANUFACTURER).append(' ').append(Build.MODEL).append(", Android ").append(Build.VERSION.RELEASE)
                .append(", ").append(Math.round(m.totalMem / 1e9)).append(" GB\n");
        b.append("Unpack ").append(sec("unpackMs")).append(", garden setup ").append(sec("setupMs")).append(", last start ").append(sec("serverMs")).append("\n");
        List<Integer> all = new ArrayList<>();
        Map<String, List<Integer>> by = new TreeMap<>();
        try {
            for (String l : new String(Files.readAllBytes(server.timesFile().toPath()), StandardCharsets.UTF_8).split("\n")) {
                String[] c = l.split(" ");
                if (c.length != 4 || !c[3].matches("\\d+")) continue;
                int ms = Integer.parseInt(c[3]);
                all.add(ms);
                by.computeIfAbsent(c[1].charAt(0) + " " + c[2], k -> new ArrayList<>()).add(ms);
            }
        } catch (IOException ignored) { }
        if (all.isEmpty()) return b + "No pages yet.";
        b.append("Pages ").append(all.size()).append(": middle ").append(mid(all, 50)).append(" ms, slow 5% ").append(mid(all, 95)).append(" ms\n\nSlowest pages\n");
        List<Map.Entry<String, List<Integer>>> e = new ArrayList<>(by.entrySet());
        e.sort((x, y) -> mid(y.getValue(), 50) - mid(x.getValue(), 50));
        for (Map.Entry<String, List<Integer>> x : e.subList(0, Math.min(8, e.size()))) b.append(mid(x.getValue(), 50)).append(" ms  ").append(x.getKey()).append(" x").append(x.getValue().size()).append("\n");
        return b.toString();
    }

    private String sec(String k) { return String.format(Locale.ROOT, "%.1f s", server.prefs().getLong(k, 0) / 1000.0); }

    private static int mid(List<Integer> l, int pct) {
        Integer[] a = l.toArray(new Integer[0]);
        Arrays.sort(a);
        return a[Math.min(a.length - 1, a.length * pct / 100)];
    }
}
