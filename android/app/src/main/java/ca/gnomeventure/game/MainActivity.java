package ca.gnomeventure.game;

import android.app.Activity;
import android.app.ActivityManager;
import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.ClipData;
import android.content.ClipboardManager;
import android.content.Intent;
import android.graphics.Color;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.util.Log;
import android.view.Gravity;
import android.view.View;
import android.view.WindowInsets;
import android.webkit.CookieManager;
import android.webkit.RenderProcessGoneDetail;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceRequest;
import android.webkit.WebResourceResponse;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.FrameLayout;
import android.widget.TextView;

import java.io.BufferedInputStream;
import java.io.File;
import java.io.FileInputStream;
import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.HashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.TreeMap;

/** One full-screen web view on the game's own server inside the app. */
public class MainActivity extends Activity {
    private FrameLayout root;
    private WebView web;
    private TextView note;
    private GameServer server;
    private volatile boolean starting;

    @Override protected void onCreate(Bundle state) {
        super.onCreate(state);
        server = new GameServer(this);
        root = new FrameLayout(this);
        root.setBackgroundColor(getColor(R.color.bark));
        root.setOnApplyWindowInsetsListener((v, in) -> {   // keep the game clear of the status bar, camera hole, gesture bar and keyboard
            if (Build.VERSION.SDK_INT >= 30) {
                android.graphics.Insets i = in.getInsets(WindowInsets.Type.systemBars() | WindowInsets.Type.displayCutout() | WindowInsets.Type.ime());
                v.setPadding(i.left, i.top, i.right, i.bottom);
                return WindowInsets.CONSUMED;
            }
            v.setPadding(in.getSystemWindowInsetLeft(), in.getSystemWindowInsetTop(), in.getSystemWindowInsetRight(), in.getSystemWindowInsetBottom());
            return in.consumeSystemWindowInsets();
        });
        note = new TextView(this);
        note.setTextColor(0xFFF1ECE0);
        note.setTextSize(18);
        note.setGravity(Gravity.CENTER);
        note.setPadding(48, 48, 48, 48);
        note.setTextIsSelectable(true);
        setContentView(root);
        makeWeb();
        begin();
        speedReport(getIntent());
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
        web.setWebChromeClient(new WebChromeClient());   // the game's own "are you sure?" boxes
        web.setWebViewClient(new Client());
        root.addView(web, new FrameLayout.LayoutParams(-1, -1));
        root.addView(note, new FrameLayout.LayoutParams(-1, -1));
    }

    private void say(String s) { runOnUiThread(() -> { note.setText(s); note.setVisibility(s.isEmpty() ? View.GONE : View.VISIBLE); }); }

    /** Starts the server when it isn't running, then opens (or reopens) the game. */
    private void begin() {
        if (starting) return;
        starting = true;
        new Thread(() -> {
            try {
                server.start(this::say);
                runOnUiThread(() -> {
                    CookieManager cm = CookieManager.getInstance();
                    cm.setAcceptCookie(true);
                    cm.setCookie(GameServer.base(), "gvapp=" + GameServer.token() + "; Path=/; HttpOnly; SameSite=Strict",
                            ok -> web.loadUrl(GameServer.base() + "/app-enter"));
                });
            } catch (Throwable e) {
                Log.e(GameServer.TAG, "start failed", e);
                say("The game could not start.\n\n" + e.getMessage());
            } finally { starting = false; }
        }, "server-start").start();
    }

    @Override protected void onResume() {
        super.onResume();
        if (web != null) web.onResume();
        if (!starting && web != null && web.getUrl() != null && !GameServer.alive()) begin();   // Android may stop the server while the app sleeps
    }

    @Override protected void onPause() {
        if (web != null) web.onPause();
        CookieManager.getInstance().flush();
        super.onPause();
    }

    @Override protected void onNewIntent(Intent i) { super.onNewIntent(i); speedReport(i); }

    @SuppressWarnings("deprecation")
    @Override public void onBackPressed() {
        if (web.canGoBack()) web.goBack(); else moveTaskToBack(true);
    }

    @Override protected void onDestroy() {
        if (web != null) web.destroy();
        if (isFinishing()) GameServer.stop();
        super.onDestroy();
    }

    private final class Client extends WebViewClient {
        private boolean ours(Uri u) { return "http".equals(u.getScheme()) && "127.0.0.1".equals(u.getHost()) && GameServer.base().endsWith(":" + u.getPort()); }

        @Override public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest r) {
            Uri u = r.getUrl();
            if (ours(u)) return false;
            if (r.isForMainFrame() && r.hasGesture() && ("https".equals(u.getScheme()) || "http".equals(u.getScheme()) || "mailto".equals(u.getScheme()))) {
                try { startActivity(new Intent(Intent.ACTION_VIEW, u)); } catch (ActivityNotFoundException ignored) { }
            }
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

        @Override public void onPageCommitVisible(WebView v, String url) { say(""); }

        @Override public void onReceivedError(WebView v, WebResourceRequest r, android.webkit.WebResourceError e) {
            if (r.isForMainFrame() && !GameServer.alive()) begin();
        }

        @Override public boolean onRenderProcessGone(WebView v, RenderProcessGoneDetail d) {   // Android took the page's memory back
            v.destroy();
            makeWeb();
            begin();
            return true;
        }
    }

    // ---- speed report (press and hold the app icon) ----

    private void speedReport(Intent i) {
        if (i == null || !"ca.gnomeventure.game.SPEED".equals(i.getAction())) return;
        String t = reportText();
        new AlertDialog.Builder(this).setTitle(R.string.speed).setMessage(t).setNegativeButton("Close", null)
                .setPositiveButton("Copy", (d, w) -> getSystemService(ClipboardManager.class).setPrimaryClip(ClipData.newPlainText("speed", t))).show();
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
