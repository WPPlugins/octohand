=== Octohand ===
Contributors: shahzaibhassan
Tags: mcp, ai, claude, ai agent, woocommerce
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn your site into an MCP server so Claude, Cursor and other AI agents can manage your content, WooCommerce store and SEO fields, with undo.

== Description ==

Octohand lets the AI app you already use work on your WordPress site. Connect the Claude desktop app, Claude Code, Cursor, VS Code, Gemini CLI or any app that speaks the [Model Context Protocol (MCP)](https://modelcontextprotocol.io), then ask in plain words: "draft a post about our autumn menu", "find pages without a meta description", "which products are low on stock?".

The plugin runs inside WordPress. There is nothing to install on your computer and no outside server in between: the AI app talks straight to your site.

**Safe by design**

* **Content only, never administration.** An AI connection never has administrator powers, even when an administrator creates its token. While it works, WordPress itself refuses it every admin capability: plugins, themes, users, site settings, files, code and updates. Site administration stays in wp-admin, with you.
* **Undo for most changes.** Before a change, a copy of how things looked is saved. One click on the Change History screen puts it back — including trashed posts, edited products and SEO fields. The AI can also undo its own work with the `wp_rollback_change` tool. The exception is media files that are permanently deleted: the file itself is gone, so those tools are marked "deletes" and say so before they run.
* **Activity log.** Every action an AI takes is recorded: which token, which user, what it asked for, and whether it worked.
* **Your permissions, never more.** A connection acts as a WordPress user and can only do what that user can, minus every admin capability. Tokens can be limited to reading only.
* **Drafts only, if you like.** One setting makes every new post, page and product a draft, so nothing goes live without you.
* **Rate limit and IP allowlist** to stop runaway loops and unknown callers.

**Easy to connect**

* **Tokens** for the Claude desktop app, Claude Code, Cursor, VS Code and Gemini CLI, with ready-to-paste settings for each app. Tokens are sent in the Authorization header and stored only as a keyed hash.
* **Connection checks** find common hosting problems (missing HTTPS, stripped Authorization headers, blocked REST API) and explain the fix.

**170 tools**

* **88 WordPress tools:** posts, pages, any custom post type, revisions, custom fields, media (including upload from a URL), categories, tags and custom taxonomies, comments, menus, reusable blocks, block theme templates, global styles, site settings (read-only: title, tagline, timezone, homepage and similar), search, and find-and-replace inside a post.
* **82 plugin tools:** WooCommerce (37: products, variations, attributes, orders, order notes, coupons, shipping zones, tax rates and sales reports), Advanced Custom Fields, The Events Calendar, BuddyPress, and six SEO plugins — Yoast SEO, Rank Math, All in One SEO, SEOPress, Slim SEO and The SEO Framework. Tools only appear when their plugin is active.

It also provides MCP **resources** (site information, drafts, scheduled posts, recent media and more) and **prompts** (SEO audit, editorial review, write a post, housekeeping check, store sales report).

Fewer tools make AI apps faster and more accurate, so every group and every single tool can be switched off on the Tools screen.

== Installation ==

1. Install and activate Octohand from Plugins → Add New, or upload the plugin folder to `/wp-content/plugins/`.
2. Open **Octohand** in the admin menu. The Dashboard shows your connection address and step-by-step instructions for each AI app.
3. Go to **Octohand → Connections**, create a token, and copy the ready-made settings for your app.

Your site should use HTTPS; most AI apps refuse plain HTTP addresses.

== Frequently Asked Questions ==

= What is MCP? =

The Model Context Protocol is an open standard that lets AI apps use "tools" provided by other software. This plugin makes your WordPress site one of those tools.

= Does it cost anything? Does it use my AI credits? =

The plugin is free. Your AI app runs the conversation, so it uses your subscription with that app.

= Can the AI break my site? =

It can only do what the connected WordPress user can do, minus every administrator capability, and only with the tools you leave switched on. Every change is recorded with a copy of the previous state and can be undone from Change History. For extra safety, create the token for an Editor or Author account and turn on "Always save new posts as drafts". Media files that are permanently deleted cannot be restored; those tools say so and are marked "deletes".

= Can the AI manage users, plugins or security settings? =

No. While an AI app is connected, Octohand removes every administrator capability from the request, whoever created the token. The AI cannot manage plugins, themes, users, roles, passwords, site settings, files or updates, and cannot list users or installed plugins. Those stay in wp-admin, with you.

= Which AI apps work? =

Any app that supports MCP over HTTP ("Streamable HTTP") and lets you add an Authorization header, including Claude Code, Cursor, VS Code with GitHub Copilot, Gemini CLI and Windsurf. The Claude desktop app connects through the free `mcp-remote` bridge. The Dashboard shows the exact settings for each.

= The app says it cannot connect. =

Open **Octohand → Dashboard** and click **Run checks**. The most common causes are:

* The site is not on HTTPS.
* The server strips the `Authorization` header. The check shows a one-line `.htaccess` fix, or the app can send the token in the `X-Octohand-Token` header instead.
* A security plugin or firewall blocks the REST API. Allow `/wp-json/octohand/`.

= How are tokens stored? =

Only a keyed hash of each token is stored, so a token cannot be read back even from the database. A token is shown once, when you create it, and can be revoked at any time on the Connections screen.

= Does it work on multisite? =

Yes. Each site has its own connection address, tokens, logs and settings.

= What happens when I uninstall? =

Deactivating keeps everything. Deleting the plugin removes its database tables, settings and scheduled task.

== External services ==

This plugin does not contact any outside service on its own.

**Files you ask it to fetch** — the `wp_upload_media_from_url` tool downloads a file from the public HTTPS address the AI gives it, to add it to your media library. Only that address is contacted.

Separately, the AI app you connect receives whatever content its tools read from your site. That exchange is between you and that app's provider under their terms.

== Screenshots ==

1. Dashboard: your connection address and step-by-step setup for each AI app.
2. Connections: create and revoke tokens.
3. Tools: switch tool groups and single tools on or off.
4. Change History: see what an AI changed and undo it in one click.
5. Settings: drafts-only mode, rate limit, IP allowlist and logging.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
