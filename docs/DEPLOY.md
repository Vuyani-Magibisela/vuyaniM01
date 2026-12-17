# Deploying to production

This is the **only** deployment guide for this repo. Older guides (zip upload,
cPanel File Manager, web migration manager, "deploy from Git") were removed
because they no longer describe how the site is deployed.

## How it works

- Production is cPanel shared hosting. There is **no SSH** (port 22 is
  firewalled) and no Git deploy on the server.
- Files go up with **WinSCP scripting over FTP** (port 21), using the saved
  WinSCP site `vuyanim`. Its stored password is used; never write the password
  into a script, the repo, or a command line.
- Remote `/public_html` is the server copy of local `portfolio-website/`.
  The live site is served from `/public_html/public` (URL base `/public`).
- The server has its own `.env` (`APP_ENV=production`, `APP_DEBUG=false`,
  `APP_BASE_URL=/public`, real database and SMTP credentials). It is never
  uploaded or overwritten.

Always deploy from `main`, after the work is merged and pushed, with a clean
working tree (`git status` shows nothing).

## Run WinSCP from PowerShell, not Git Bash

Git Bash rewrites `/script=` and `//` as paths and the script never runs.

Every script opens the session like this:

```
open %1% -rawsettings FSProtocol=5 PortNumber=21 Ftps=0 LocalDirectory=%2%
```

- `FSProtocol=5 PortNumber=21` pins FTP; SFTP cannot reach the host.
- `LocalDirectory=%2%` overrides the saved site's local folder, which points at
  a folder that no longer exists and makes `open` fail.
- `Ftps=0` sends the password unencrypted. Switch to `Ftps=3` once the
  certificate has been accepted in the WinSCP GUI.
- FTP `ls <file>` fails on single files. Use `get` and `put` only.

## Release order

1. **Database first** if the release has a migration in
   `portfolio-website/database/migrations/`: follow
   [Running a migration](#running-a-migration). New code against an
   un-migrated database breaks pages; old code ignores new tables.
2. **`.env` next**: add any new required key to the server's `.env` by hand
   before the code that reads it goes live.
3. **Files**: back up, upload, verify (below).
4. **`vendor/`**: only when `composer.lock` changed. Composer can't run on the
   server, so run `.\dev.ps1 composer install --no-dev --optimize-autoloader`,
   upload `portfolio-website/vendor/`, then restore your dev dependencies with
   `.\dev.ps1 composer install`.

## Running a migration

This is the way to run SQL migrations on production: cPanel phpMyAdmin in the
browser. Claude can do it through Chrome once you are signed in to cPanel and
give it the phpMyAdmin link. That link contains a session token, so never save
it in the repo.

1. Open phpMyAdmin and select the database ending in `_vuyanim`. The account
   holds databases for other sites, so confirm the **Structure** tab lists
   `worklog_records` and `blog_posts`. Note the row counts.
2. **Export → Quick → SQL → Export.** Save the file as
   `backups/<yyyy-mm-dd>/<database>-before-<number>.sql` (git-ignored). Check
   that it has a `CREATE TABLE` for every table and that the last lines restore
   `COLLATION_CONNECTION`; a cut-off export lacks them. If Chrome is set to ask
   where to save, the file stays a `.tmp` in Downloads until that is answered.
3. **Import → Choose File**, pick only the new migration file, leave the other
   options alone, and check that the heading names the right database. Click
   **Import**.
4. Every statement must show a green tick. Open **Structure** again: the new
   tables or columns are there and the old row counts have not dropped.

Run only the new file. Never use the all-migrations runner on production: it
also replays seeds. If a statement fails, stop and do not upload the code.

## Files: back up, upload, verify

List what changed since the last deploy:

```powershell
git diff --name-only <last-deployed-commit> main -- portfolio-website
```

Upload only those files. Leave out `.env`, `uploads/`, logs, `tools/`, and
anything that must stay out of `public/`.

### 1. Back up the live copies

Save them under `backups/<yyyy-mm-dd>/public_html/...`. The `backups/` folder is
git-ignored. Example script `wl-backup.txt`:

```
option batch abort
option confirm off
option reconnecttime 120
open %1% -rawsettings FSProtocol=5 PortNumber=21 Ftps=0 LocalDirectory=%2%
cd /public_html/public
get js/worklog.js "%2%\js\"
get css/worklog.css "%2%\css\"
exit
```

```powershell
& 'C:\Program Files (x86)\WinSCP\WinSCP.com' /script=wl-backup.txt /parameter // vuyanim 'D:\...\vuyaniM01\backups\2026-12-03\public_html\public'
```

Compare the backups with the previous `main`. If they differ, someone changed
production by hand. Stop and find out why before overwriting.

### 2. Upload

Same header, then one `put` per file:

```
cd /public_html/public
put "%2%\js\worklog.js" js/
put "%2%\css\worklog.css" css/
exit
```

```powershell
& 'C:\Program Files (x86)\WinSCP\WinSCP.com' /script=wl-deploy.txt /parameter // vuyanim 'D:\...\vuyaniM01\portfolio-website\public'
```

Paths under `app/` go to `/public_html/app/...`, and so on: always mirror
`portfolio-website/`.

### 3. Verify from outside

Download each public file from the live URL and compare it with `main`:

```bash
curl -s "https://www.vuyanimagibisela.co.za/public/js/worklog.js?v=$RANDOM" | cmp - portfolio-website/public/js/worklog.js
```

For PHP changes, load the affected pages. Hard-refresh (Ctrl+F5) to bypass the
browser cache.

## Rolling back

Upload the files saved in step 1 with the same `put` script, pointed at the
backup folder.
