package ca.gnomeventure.game;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.BufferedInputStream;
import java.io.BufferedOutputStream;
import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.text.SimpleDateFormat;
import java.util.Arrays;
import java.util.Date;
import java.util.Locale;
import java.util.zip.ZipEntry;
import java.util.zip.ZipInputStream;
import java.util.zip.ZipOutputStream;

/**
 * The player's save: new, backup, restore, and a garden brought over from the website.
 * A new save is always built beside the old one: while save-old/ exists the change is not finished, and the next start puts the old one back.
 * Before a save is replaced, and after an app update, a copy goes to backups/ (the newest five are kept).
 */
final class Saves {
    static final String SITE = "https://www.gnomeventure.ca/";
    private static final int KEEP = 5;
    private static final long MOST = 2_000_000_000L;   // no save is this big: a zip that unpacks to more is broken or a trick
    /** Same names as the game's own uploads. */
    private static final String PICTURE = "uploads/([a-f0-9]{24}\\.(png|jpg|gif|webp)|(items|creatures|npcs|buildings|skins|yard)/[a-z0-9_-]+\\.png|puzzles/[a-f0-9]{24}(\\.gif|-still\\.png)|jigsaw/[a-f0-9]{24}(-thumb)?\\.jpg)";

    interface Build { void run() throws Exception; }

    private final GameServer g;
    private final File old, copies, building;   // building: a mark that stands while a new save is being made

    Saves(GameServer server) {
        g = server;
        old = new File(g.dir, "save-old");
        copies = new File(g.dir, "backups");
        building = new File(g.dir, "save-unfinished");
    }

    /** Undoes a change of save that was cut off. Returns whether there was one. */
    boolean undoCutOff() throws IOException {
        if (old.exists()) {
            building.delete();   // first, so that the mark can never outlive the half-made save
            GameServer.delete(g.save);
            if (!old.renameTo(g.save)) throw new IOException("The earlier save could not be put back.");
            return true;
        }
        if (!building.exists()) return false;
        GameServer.delete(g.save);   // half made, with no earlier save: it must not pass for a garden
        building.delete();
        return true;
    }

    private void folders() {
        new File(g.save, "data").mkdirs();
        new File(g.save, "uploads").mkdirs();
    }

    /** Builds a new save in place of the one there is. When anything goes wrong the old one is back, untouched. */
    private void replace(Build b) throws Exception {
        synchronized (GameServer.class) {
            GameServer.stop();
            if (g.hasSave() && !g.save.renameTo(old)) throw new IOException("The save could not be moved aside.");
            GameServer.delete(g.save);   // nothing there, or a first start that was cut off
            try {
                if (!building.createNewFile() && !building.exists()) throw new IOException("There is no room for a new save.");   // only once the earlier save is out of the way
                folders();
                b.run();
                if (!building.delete()) throw new IOException("The new save could not be kept.");
            } catch (Throwable e) {
                GameServer.delete(g.save);
                undoCutOff();
                throw e;
            }
            File gone = new File(g.dir, "save-gone");
            GameServer.delete(gone);
            if (old.exists() && !old.renameTo(gone)) throw new IOException("The new save could not be kept.");
            GameServer.delete(gone);
        }
    }

    void fresh(GameServer.Progress p) throws Exception {
        long t = System.currentTimeMillis();
        p.say("Planting your garden…");
        replace(() -> g.script("first_run.php", g.gameDir().getPath()));
        g.prefs().edit().putLong("setupMs", System.currentTimeMillis() - t).apply();
    }

    // ---- backup ----

    /** Writes the whole save as one zip. The game may be running. Returns the gnome's name. */
    String backup(OutputStream to) throws Exception {
        synchronized (GameServer.class) {
            File db = new File(g.cache, "backup.sqlite");
            try {
                JSONObject who = g.script("save_tool.php", "snapshot", g.gameDir().getPath(), db.getPath());
                who.remove("ok");
                who.put("made", new SimpleDateFormat("yyyy-MM-dd HH:mm", Locale.ROOT).format(new Date()));
                try (ZipOutputStream z = new ZipOutputStream(new BufferedOutputStream(to, 1 << 16))) {
                    z.putNextEntry(new ZipEntry("gnome-save.json"));
                    z.write(who.toString().getBytes("UTF-8"));
                    z.closeEntry();
                    add(z, db, "game.sqlite");
                    pictures(z, new File(g.save, "uploads"), "uploads");
                }
                return who.getString("name");
            } finally { db.delete(); }
        }
    }

    private void pictures(ZipOutputStream z, File d, String name) throws IOException {
        File[] in = d.listFiles();
        if (in != null) for (File f : in) {
            String n = name + "/" + f.getName();
            if (f.isDirectory()) pictures(z, f, n);
            else if (n.matches(PICTURE)) add(z, f, n);
        }
    }

    private static void add(ZipOutputStream z, File f, String name) throws IOException {
        z.putNextEntry(new ZipEntry(name));
        try (InputStream i = new FileInputStream(f)) { copy(i, z, MOST); }
        z.closeEntry();
    }

    static long copy(InputStream i, OutputStream o, long most) throws IOException {
        byte[] b = new byte[1 << 16];
        long n = 0;
        for (int k; (k = i.read(b)) > 0; ) {
            if ((n += k) > most) throw new IOException("That file is too big.");
            o.write(b, 0, k);
        }
        return n;
    }

    /** Keeps a copy of the save inside the app. */
    void keepCopy(String why) throws Exception {
        if (!g.hasSave()) return;
        copies.mkdirs();
        File part = new File(copies, "part");
        backup(new FileOutputStream(part));
        File f = new File(copies, new SimpleDateFormat("yyyy-MM-dd HH.mm.ss", Locale.ROOT).format(new Date()) + " " + why + ".zip");
        if (!part.renameTo(f)) throw new IOException("The copy of your save could not be kept.");
        File[] all = copies();
        for (int i = KEEP; i < all.length; i++) all[i].delete();
    }

    /** Newest first. */
    File[] copies() {
        File[] a = copies.listFiles((d, n) -> n.endsWith(".zip"));
        if (a == null) return new File[0];
        Arrays.sort(a, (x, y) -> y.getName().compareTo(x.getName()));
        return a;
    }

    // ---- restore ----

    JSONObject restore(InputStream from, GameServer.Progress p) throws Exception {
        synchronized (GameServer.class) {
            File in = new File(g.cache, "restore");
            GameServer.delete(in);
            in.mkdirs();
            try {
                p.say("Reading the backup…");
                long left = MOST;
                try (ZipInputStream z = new ZipInputStream(new BufferedInputStream(from, 1 << 16))) {
                    for (ZipEntry e; (e = z.getNextEntry()) != null; ) {
                        String n = e.getName();
                        if (!n.equals("game.sqlite") && !n.matches(PICTURE)) continue;   // nothing else has a place in a save
                        File f = new File(in, n);
                        f.getParentFile().mkdirs();
                        try (OutputStream o = new FileOutputStream(f)) { left -= copy(z, o, left); }
                    }
                }
                File db = new File(in, "game.sqlite");
                if (!db.exists()) throw new IOException("That is not a backup from this app.");
                g.script("save_tool.php", "check", g.gameDir().getPath(), db.getPath());
                if (g.hasSave()) keepCopy("before opening a backup");
                p.say("Putting the garden back…");
                JSONObject[] r = new JSONObject[1];
                replace(() -> {
                    g.script("first_run.php", g.gameDir().getPath());   // makes this phone's own config.php
                    File data = new File(g.save, "data"), up = new File(in, "uploads");
                    for (String x : new String[]{"-wal", "-shm", ""}) new File(data, "game.sqlite" + x).delete();
                    if (!db.renameTo(new File(data, "game.sqlite"))) throw new IOException("The backup could not be put in place.");
                    if (up.exists()) {
                        GameServer.delete(new File(g.save, "uploads"));
                        if (!up.renameTo(new File(g.save, "uploads"))) throw new IOException("The pictures could not be put in place.");
                    }
                    r[0] = g.script("save_tool.php", "open", g.gameDir().getPath());
                });
                return r[0];
            } finally { GameServer.delete(in); }
        }
    }

    // ---- the garden on the website ----

    /** The app's own copy of the picked file. It holds other players' details, so it is deleted as soon as it has been used. */
    File liveFile() { return new File(g.cache, "live.sql"); }

    JSONObject liveAccounts() throws Exception { return g.script("import_live.php", "list", g.gameDir().getPath(), liveFile().getPath()); }

    JSONObject bringLive(int id, GameServer.Progress p) throws Exception {
        synchronized (GameServer.class) {
            if (g.hasSave()) keepCopy("before bringing the website garden");
            String game = g.gameDir().getPath();
            JSONObject[] r = new JSONObject[1];
            replace(() -> {
                p.say("Making room for your garden…");
                g.script("first_run.php", game);
                g.script("import_live.php", "tables", game);
                p.say("Moving your garden…");
                g.script("import_live.php", "load", game, liveFile().getPath(), String.valueOf(id));
                p.say("Checking every row…");
                r[0] = g.script("import_live.php", "finish", game);
            });
            liveFile().delete();
            r[0].put("missing", livePictures(r[0].getJSONArray("pictures"), p));
            return r[0];
        }
    }

    /** Pictures that were uploaded on the website are files there, not part of its backup. They are fetched like any visitor's browser would. */
    private int livePictures(JSONArray names, GameServer.Progress p) throws Exception {
        int missing = 0, inRow = 0;
        for (int i = 0; i < names.length(); i++) {
            String n = names.getString(i);
            if (inRow >= 3 || !n.matches(PICTURE)) { missing++; continue; }   // no internet, or the site says no
            p.say("Fetching pictures… " + (i + 1) + " of " + names.length());
            File f = new File(g.save, n), part = new File(g.cache, "picture");
            try {
                HttpURLConnection c = (HttpURLConnection) new URL(SITE + n).openConnection();
                c.setConnectTimeout(10_000);
                c.setReadTimeout(15_000);
                try (InputStream in = c.getInputStream(); OutputStream o = new FileOutputStream(part)) { copy(in, o, 30_000_000); }
                byte[] h = new byte[4];
                try (InputStream in = new FileInputStream(part)) { if (in.read(h) < 4) throw new IOException("empty"); }
                String s = new String(h, "ISO-8859-1");
                if (!s.startsWith("\u0089PNG") && !s.startsWith("GIF8") && !s.startsWith("\u00ff\u00d8") && !s.startsWith("RIFF")) throw new IOException("not a picture");
                f.getParentFile().mkdirs();
                if (!part.renameTo(f)) throw new IOException("not kept");
                inRow = 0;
            } catch (IOException e) { missing++; inRow++; }
        }
        return missing;
    }
}
