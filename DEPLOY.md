# Deploy TutorBuddy (clickable public link)

## Why not Vercel?

TutorBuddy is **PHP + MySQL**. Vercel is built for Node/static apps and does **not** run classic PHP/MySQL websites well.

Use one of these instead (same idea: you get a normal `https://…` link):

| Host | Best for | Notes |
|------|----------|--------|
| **Railway** | College demo / real use | Easiest PHP + MySQL together |
| **Render** | Alternative to Railway | Free tier sleeps when idle |
| **Shared PHP hosting** (Hostinger, etc.) | Long-term campus use | Upload via FTP, create MySQL in panel |

---

## Fastest path: Railway

1. Create a free account at [railway.app](https://railway.app)
2. New Project → **Deploy from GitHub** (push this folder first) **or** empty project + Docker
3. Add a **MySQL** plugin/service to the same project
4. Add a **web service** from this repo (uses the included `Dockerfile`)
5. In the web service **Variables**, set:

```
DB_HOST=<Railway MySQL host>
DB_PORT=<Railway MySQL port>
DB_NAME=<Railway MySQL database>
DB_USER=<Railway MySQL user>
DB_PASS=<Railway MySQL password>
APP_URL=https://your-app.up.railway.app
APP_TIMEZONE=Asia/Kuala_Lumpur
SHEETS_SYNC_ENABLED=false
```

6. Import `sql/schema_and_seed.sql` into the Railway MySQL console (or upload your dump)
7. Open the generated public URL — that is your shareable link for students

Admin login after seed/reset:

- Email / username: `tutorbuddy@admin`
- Password: `tutorbuddy`

**Change that password after first login.**

---

## Local XAMPP (why localhost failed before)

Apache was running, but the code lived on your Desktop — **not** inside `C:\xampp\htdocs`.

This project is now linked to:

`http://localhost/tutorbuddy`

If it still fails: open XAMPP Control Panel → start **Apache** + **MySQL**, then retry that URL.

---

## Database protection (admin-only)

Students **never** get raw database access.

| Layer | Protection |
|-------|------------|
| MySQL | Private host/password in `.env` only — never put credentials in frontend JS |
| `/config` | Blocked by `.htaccess` |
| `.env` / `.sql` | Blocked from browser |
| Admin pages | Require `role === 'admin'` |
| Spreadsheet sync | Server-side webhook only; Sheet stays in **your** Google account |
| phpMyAdmin | Keep it on `localhost` only — do **not** expose it on the public internet |

Students only see their own schedules/requests through the app UI.
Admin sees everyone via Admin Dashboard / Users / Reports / Sessions.

---

## Optional: auto Google Sheet (no manual export)

1. Create a Google Spreadsheet
2. Extensions → Apps Script → paste `scripts/google_sheets_sync.gs`
3. Deploy as **Web App** (Execute as Me, access Anyone)
4. Put the URL in `.env`:

```
SHEETS_WEBHOOK_URL=https://script.google.com/macros/s/..../exec
SHEETS_SYNC_ENABLED=true
```

Bookings and registrations then append rows automatically. Share the Sheet only with campus admins.

## Long-term / pilot checklist

1. **Billing**: keep Railway on a paid plan (trial credit ends and services stop).
2. **Profile photos**: Railway service -> Settings -> Volumes -> add a volume (any mount path, e.g. `/data`). The app auto-detects `RAILWAY_VOLUME_MOUNT_PATH` and stores photos there so they survive redeploys.
3. **Backups**: Admin -> Security & backup -> Download backup (.sql) weekly. The Google Sheet is a second copy.
4. **Passwords**: new/changed passwords use bcrypt; old MD5 accounts upgrade automatically at next login.
5. **Secrets**: rotate the MySQL password in Railway if it was ever shared, and change the admin password in Admin -> Security & backup.
6. **Ownership**: give a lecturer/college account access to Railway, GitHub, and the Google Sheet.
