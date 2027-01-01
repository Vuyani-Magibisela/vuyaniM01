# Claude connection (MCP server)

Lets Claude on the web, desktop, phone and in Claude Code read the private side
of the site: workLOG tasks and time, morning recaps, contact messages, blog
posts and projects. It can also add and update tasks, mark messages read, and
save blog posts and projects as drafts, and publish posts. It cannot delete
anything, edit published posts, change logged time, move tasks between weeks or
change images. It sends email only when publishing, and only if told to.

Only the admin whose user ID is `WORKLOG_OWNER_ID` can connect. If that setting
changes, or the account is disabled or loses its admin role, every connection
stops working.

## Connect Claude

1. In Claude, open **Customize → Connectors → Add custom connector**.
2. Enter `https://vuyanimagibisela.co.za/public/mcp`. Use this exact
   address, without `www`: Claude requires it to match the one the site reports,
   which comes from `APP_URL`. Opening it in a browser shows "Sign in required",
   which is normal.
3. Sign in with the owner account and choose **Approve**.
4. Open the connector's settings in **Customize → Connectors** and set
   `add_task`, `update_task`, `mark_message_read`, `save_post_draft`,
   `save_project` and `publish_post` to **Needs approval**.
   Claude then asks before each change.

For Claude Code:

```powershell
claude mcp add --transport http vuyani https://vuyanimagibisela.co.za/public/mcp
```

Then run `/mcp` inside Claude Code and sign in.

## What Claude can change

| Tool | Effect |
|---|---|
| `add_task` | Adds a task at the end of the current week, the inbox or a chosen week. |
| `update_task` | Changes only the fields given. Needs the task's current version, so it never overwrites a newer edit. Marking a task done sets the finished date; reopening clears it. |
| `mark_message_read` | Marks a contact message read. |
| `save_post_draft` | Creates a draft post, or edits a draft. Published posts are refused. Nothing is published and no subscriber is emailed. |
| `publish_post` | Publishes a draft. `notify_subscribers` is required every time: `true` emails verified subscribers now; `false` publishes quietly and records that, so a later admin save never emails them. Already published posts are refused. |
| `save_project` | Creates a draft project, or edits an existing project's text. **Editing a published project changes the live page.** Its title, status and images can't be changed. |

Task changes are saved the same way as edits on the website, so they reach
Obsidian the next time the Windows bridge syncs, and they never create sync
conflicts. Each change is recorded in `mcp_audit_log` with the record's ID.

Post and project content is cleaned before it is saved
(`app/core/Mcp/Html.php`), because the draft preview, the admin editor and
project pages print it as written. Scripts, frames, forms, event attributes
and `javascript:` links are removed. Posts may also be Markdown, but without
HTML tags. Titles, excerpts, tags and other text fields may not contain `<` or
`>`, because several pages print them unescaped.

## Disconnect

**Admin → Connected Apps → Disconnect** stops one app immediately. To switch
everything off, set `MCP_ENABLED=false` in the server's `.env`.

## Settings

| Key | Purpose |
|---|---|
| `MCP_ENABLED` | `true` turns on `/mcp`, `/oauth/*` and the discovery addresses. Anything else makes them answer 404. |
| `APP_URL` | The public origin, with no path: `https://vuyanimagibisela.co.za`. Also used for links in emails. Changing it disconnects every app. |
| `APP_BASE_URL` | `/public` in production, empty in Docker. |
| `WORKLOG_OWNER_ID` | The one user who may connect. |

## Deploy

Follow [DEPLOY.md](DEPLOY.md). For the first release:

1. Back up the database, then run only `012_create_mcp_oauth_tables.sql`.
2. Check `APP_URL` in the server's `.env` and add `MCP_ENABLED=false`.
3. Upload the changed files. No `.htaccess` or `vendor/` change is needed.
4. Check the site, `/admin/todo` and the recap upload, then set `MCP_ENABLED=true`.
5. Check from outside:

```bash
curl -si -X POST https://vuyanimagibisela.co.za/public/mcp | grep -iE '^HTTP|^www-authenticate'
curl -s https://vuyanimagibisela.co.za/.well-known/oauth-authorization-server/public
curl -s https://vuyanimagibisela.co.za/.well-known/oauth-protected-resource/public/mcp
```

The first must show `401` and a `WWW-Authenticate` header. The other two must
return JSON whose addresses all start with `https://vuyanimagibisela.co.za/public`.

## How it works

- `McpController` checks the token and passes the message to `app/core/Mcp/Server.php`.
  Tools live in `app/core/Mcp/Tools/` and use the existing models.
- `OauthController` and `app/models/OAuth.php` handle sign-in: OAuth 2.1
  authorization code with PKCE. Access tokens last one hour. Refresh tokens last
  30 days, are replaced on every use, and are stored only as hashes.
- Claude and Claude Code are recognised by their published client addresses,
  which are fixed in `OAuth.php`. Other clients can register, but only with
  Claude's callback address or one on the same computer.
- `Router` answers the `/.well-known/` discovery addresses.
- `mcp_audit_log` keeps tool names, outcomes and record IDs for 180 days. It
  never holds content, search text or tokens.

## Troubleshooting

| Problem | Likely cause |
|---|---|
| Everything answers 404 | `MCP_ENABLED` is not `true`, or `WORKLOG_OWNER_ID` is empty. |
| Sign-in says the app is not recognised | Remove the connector in Claude and add it again. |
| Connects, then fails straight away | The host may be dropping the `Authorization` header, or its firewall may be blocking Claude. |
| Claude says the addresses do not match | `APP_URL` is wrong, or the connector was added with `www`. |
| Claude cannot see a recent task | It reads the live database. Tasks in a local Docker copy are separate. |

To see which protocol version Claude uses:

```sql
SELECT tool, record_ref, COUNT(*) FROM mcp_audit_log
WHERE tool IN ('initialize', 'unsupported_version') GROUP BY tool, record_ref;
```

## Tests

```powershell
docker compose exec -T -e DB_NAME=worklog_test app php tools/mcp-test.php
```

This needs the separate `worklog_test` database described in
[WORKLOG.md](WORKLOG.md), and rebuilds its tables on each run.
