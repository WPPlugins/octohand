=== Octohand – MCP Server for Claude, Cursor & AI Agents, with Undo ===
Contributors: shahzaibhassan
Tags: mcp, mcp-server, claude, ai-agent, woocommerce
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WordPress MCP server for Claude, Cursor & AI agents: 170 free tools for posts, WooCommerce and SEO. No admin access for AI. One-click undo.

== Description ==

**Octohand turns your WordPress site into an MCP server**, so the AI app you already use can work on your site for you. Connect Claude Code, the Claude desktop app, Cursor, VS Code, Gemini CLI or Windsurf, then ask in plain words:

* "Draft a post about our autumn menu and add it to the Recipes category."
* "Find every page without a meta description and write one in Yoast."
* "Which products are low on stock? Raise the price of the blue mug to $14."
* "Fix the broken link to /old-pricing/ in every post that has it."
* "Undo the last change you made."

The AI reads your site, makes the change through WordPress itself, and every change it makes can be undone from one screen.

**Free, with nothing else to sign up for.** Octohand runs inside your WordPress. There is no account, no cloud relay, no API key to buy and no daily limit. Your AI app talks straight to your own site.

= What is a WordPress MCP server? =

MCP (the [Model Context Protocol](https://modelcontextprotocol.io)) is the open standard AI apps use to call "tools" in other software. A WordPress MCP server gives your AI a set of WordPress tools: list posts, update a product, set an SEO title and so on. The AI decides which tool to use for your request, and WordPress checks every call against the connected user's permissions, the same way it checks a person in wp-admin.

Octohand is that server. Install it, create a token, paste the ready-made settings into your AI app, and your site appears in the app as "wordpress".

= Why Octohand =

* **AI never gets administrator powers.** While an AI app is connected, WordPress refuses it every admin capability, even when an administrator created the token: no plugins, themes, users, passwords, site settings, files, code or updates. Your site's administration stays in wp-admin, with you.
* **Undo for most changes.** Before each change Octohand saves how things looked. One click on Change History puts it back: post text, trashed pages, product prices, SEO fields and more.
* **Every action is logged.** The Activity Log shows when, which app, which user, which tool, what it sent and whether it worked.
* **No account, no cloud, no limits.** Nothing to register, no relay server in the middle, no credits and no cap on tool calls.
* **170 tools, all free.** WordPress content, WooCommerce, Advanced Custom Fields, The Events Calendar, BuddyPress and six SEO plugins. Nothing is held back for a paid version.
* **Fast, focused AI.** Switch off any tool group or single tool you don't need. Fewer tools make AI apps quicker and more accurate.
* **Drafts only, if you like.** One setting makes every new post, page and product a draft, so nothing goes live until you publish it.
* **Built for hosting reality.** Connection checks find missing HTTPS, stripped Authorization headers and blocked REST API calls, and tell you the fix.

= Connect Claude Code to WordPress =

Create a token on **Octohand → Connections**, then run the command it gives you in any terminal:

`claude mcp add --transport http --scope user wordpress https://your-site.com/wp-json/octohand/v1/mcp --header "Authorization: Bearer YOUR_TOKEN"`

Start Claude Code and type `/mcp`. "wordpress" shows as connected, and you can ask Claude to work on your site from any project.

= Connect the Claude desktop app to WordPress =

The Claude desktop app reaches your site through the free `mcp-remote` bridge, which needs Node.js. In Claude open **Settings → Developer → Edit Config**, paste the settings Octohand gives you into `claude_desktop_config.json`, and restart Claude.

= Connect Cursor to WordPress =

In Cursor open **Settings → MCP → Add new MCP server**, paste the settings from Octohand into `mcp.json` and save. "wordpress" shows a green dot when it is connected.

= Connect VS Code (GitHub Copilot) to WordPress =

Create `.vscode/mcp.json` in your project, paste the settings from Octohand, click **Start** above the server entry and use Copilot Chat in Agent mode.

= Connect Gemini CLI to WordPress =

Paste the settings from Octohand into `.gemini/settings.json` in your home folder, start Gemini CLI and type `/mcp` to see the tools.

= Windsurf and any other MCP app =

Any app that supports MCP over HTTP ("Streamable HTTP") and lets you add an Authorization header works. Use your site's address `https://your-site.com/wp-json/octohand/v1/mcp` and send the token as `Authorization: Bearer YOUR_TOKEN`.

The Octohand Dashboard shows these steps for each app with your real address and token already filled in.

= Safe by design =

* **Content only, never administration.** The admin lock works inside WordPress's own permission system, so it also covers super admins on multisite.
* **Your permissions, never more.** A connection acts as a WordPress user and can only do what that user can, minus every admin capability. Create the token for an Editor or Author account for even tighter limits.
* **Read-only tokens.** A token can be limited to reading, so the AI can look but not change.
* **Undo, with one exception said out loud.** Media files that are permanently deleted can't be restored, because the file itself is gone. Those tools are marked "deletes" and say so before they run.
* **Rate limit and IP allowlist** stop runaway loops and unknown callers.
* **Tokens are stored as a keyed hash.** A token is shown once, can't be read back even from the database, and can be revoked at any time.

= WooCommerce MCP tools =

37 tools for your store: products, variations and attributes, orders and order notes, refunds, coupons, shipping zones, tax rates, and sales, top-seller, order and customer reports. Ask "what sold best last month?", "create a 15% coupon for the newsletter" or "set every winter jacket to draft".

= SEO tools for Yoast, Rank Math and four more =

Read and write SEO titles, meta descriptions, focus keywords, robots, canonical and social fields in **Yoast SEO, Rank Math, All in One SEO, SEOPress, Slim SEO and The SEO Framework**. Ask your AI to audit a page, fill in missing meta descriptions or check what a page's head really outputs.

= Full tool list: all 170 tools =

88 WordPress tools work on every site. The plugin tools appear only when their plugin is active.

= Posts (11) =

List posts · Get post · Get post with everything · Create post · Update post · Delete post · Count posts by status · Search content · Search everything · Find and replace in a post · Add terms to a post

= Pages (5) =

List pages · Get page · Create page · Update page · Delete page

= Custom post types (5) =

List custom type items · Get custom type item · Create custom type item · Update custom type item · Delete custom type item

= Revisions (4) =

List revisions · Get revision · Restore revision · Delete revision

= Custom fields (post meta) (3) =

Get post meta · Update post meta · Delete post meta

= Media library (7) =

List media · Get media item · Update media details · Delete media item · Upload media (base64) · Upload media from a URL · Count media

= Categories, tags and taxonomies (20) =

List categories · Get category · Create category · Update category · Delete category · List tags · Get tag · Create tag · Update tag · Delete tag · List terms · Get term · Create term · Update term · Delete term · Count terms · Get term meta · Update term meta · Delete term meta · List taxonomies

= Comments (5) =

List comments · Get comment · Create comment · Update or moderate comment · Delete comment

= Menus (9) =

List menus · Get menu · Create menu · Update menu · Delete menu · List menu items · Add menu item · Update menu item · Delete menu item

= Reusable blocks, templates and global styles (10) =

List reusable blocks · Get reusable block · Create reusable block · Update reusable block · Delete reusable block · List templates · Get template · Update template · Get global styles · Update global styles

= Site (4) =

Get site settings · Get active theme · List post types · List post statuses

= Change history and undo (5) =

List changes · Get change · Compare changes · List changes that can be undone · Undo a change

= WooCommerce (37) =

List products · Get product · Create product · Update product · Delete product · Batch update products · List product categories · List product attributes · Create product attribute · Set product attributes · List variations · Get variation · Create variation · Update variation · Delete variation · Batch update variations · List orders · Get order · Create order · Update order · Batch update orders · List order notes · Add order note · List order refunds · List coupons · Get coupon · Create coupon · Update coupon · Delete coupon · List shipping zones · List shipping methods in a zone · List tax rates · Sales report · Top sellers report · Orders by status · Products by type · Customer totals

= Advanced Custom Fields (5) =

List ACF field groups · Get ACF fields of a post · Update ACF fields of a post · Get ACF fields of a term · Update ACF fields of a term

= The Events Calendar (10) =

List events · Get event · Create event · Update event · Delete event · List venues · Get venue · Create venue · List organizers · Create organizer

= BuddyPress (10) =

List community members · Get community member · List activity · Post activity update · Delete activity · List groups · Get group · List group members · List my message threads · Get message thread

= SEO plugins (20) =

Yoast: get SEO data · Yoast: update SEO data · Yoast: get page head · Rank Math: get SEO data · Rank Math: update SEO data · Rank Math: get page head · All in One SEO: get SEO data · All in One SEO: update SEO data · All in One SEO: get breadcrumb trail · SEOPress: get SEO data · SEOPress: get term SEO data · SEOPress: get content analysis · SEOPress: update title and description · SEOPress: update robots and canonical · SEOPress: update social data · SEOPress: update target keywords · Slim SEO: get SEO data · Slim SEO: update SEO data · The SEO Framework: get SEO data · The SEO Framework: update SEO data
= MCP resources and prompts =

**Resources** the AI can read at any time: site information, content statistics, post types, taxonomies, theme and templates, menus, reading and discussion settings, recent posts, drafts, scheduled posts, recent media and the tool catalog.

**Prompts** ready to start from: SEO audit of a page, editorial review, write a new post, site housekeeping check and store sales report.

== Installation ==

1. In wp-admin go to **Plugins → Add New**, search for **Octohand**, then click **Install Now** and **Activate**.
2. Open **Octohand** in the admin menu. The Dashboard shows your connection address and step-by-step setup for each AI app.
3. Go to **Octohand → Connections**, create a token, and copy the ready-made settings for your app.
4. Ask your AI app to do something on your site, for example "list my latest drafts".

Your site should use HTTPS; most AI apps refuse plain HTTP addresses on the internet.

== Frequently Asked Questions ==

= What is MCP? =

The Model Context Protocol is an open standard that lets AI apps use "tools" provided by other software. Octohand makes your WordPress site one of those tools.

= Is connecting AI to WordPress with MCP safe and secure? =

It depends on the server, so check what yours allows. With Octohand an AI connection can never use administrator capabilities: it can't install plugins, change users or passwords, edit site settings, touch files or run updates, whoever created the token. It acts with the connected user's own permissions, every action is logged, most changes can be undone, and tokens are stored only as a keyed hash. For extra safety, connect an Editor or Author account, use a read-only token, and turn on "Always save new posts as drafts".

= Is Octohand free? Are there limits? =

Yes, it is free, with no account, no credits and no cap on tool calls. Your AI app runs the conversation, so it uses your plan with that app.

= Which AI apps work? =

Claude Code, the Claude desktop app (through the free `mcp-remote` bridge), Cursor, VS Code with GitHub Copilot, Gemini CLI, Windsurf, and any other app that supports MCP over HTTP with an Authorization header.

= Does it work with ChatGPT or claude.ai in the browser? =

Not yet. ChatGPT and claude.ai on the web connect only through a sign-in flow (OAuth) that this version does not include. The Claude desktop app and Claude Code work today.

= Do I need the WordPress MCP Adapter or the Abilities API? =

No. Octohand is a complete MCP server on its own and works on WordPress 6.2 and newer. You don't need any other plugin.

= Can the AI break my site? =

It can only do what the connected WordPress user can do, minus every administrator capability, and only with the tools you leave switched on. Every change is recorded with a copy of the previous state and can be undone from Change History. Media files that are permanently deleted are the exception; those tools say so before they run.

= Can the AI manage users, plugins or security settings? =

No. While an AI app is connected, Octohand removes every administrator capability from the request. The AI cannot manage plugins, themes, users, roles, passwords, site settings, files or updates, and cannot list users or installed plugins.

= How do I undo something the AI did? =

Open **Octohand → Change History**, find the change and click **Undo**. You can also ask the AI: "undo the last change you made". It uses the same history.

= Can I see everything the AI did? =

Yes. **Octohand → Activity Log** lists every tool call with the time, app, user, tool, result, how long it took and the arguments the AI sent.

= Can I limit which tools the AI can use? =

Yes. On **Octohand → Tools** switch whole groups (for example all WooCommerce tools) or single tools on or off. A token can also be read-only.

= Does it work with WooCommerce? =

Yes. 37 WooCommerce tools cover products, variations, attributes, orders, notes, refunds, coupons, shipping zones, tax rates and sales reports. They appear when WooCommerce is active.

= Which SEO plugins are supported? =

Yoast SEO, Rank Math, All in One SEO, SEOPress, Slim SEO and The SEO Framework. The AI reads and writes their titles, descriptions, keywords, robots, canonical and social fields.

= Does it work on a local site (LocalWP, DevKinsta, localhost)? =

Yes, for apps on the same computer that accept a plain http:// address, such as Claude Code and Cursor. Apps that only accept HTTPS need a site with an SSL certificate.

= The app says it cannot connect. =

Open **Octohand → Dashboard** and click **Run checks**. The most common causes are:

* The site is not on HTTPS.
* The server strips the `Authorization` header. The check shows a one-line `.htaccess` fix, or the app can send the token in the `X-Octohand-Token` header instead.
* A security plugin or firewall blocks the REST API. Allow `/wp-json/octohand/`.

= How are tokens stored? =

Only a keyed hash of each token is stored, so a token cannot be read back even from the database. A token is shown once, when you create it, and can be revoked at any time on the Connections screen.

= Does it work on multisite? =

Yes. Each site has its own connection address, tokens, logs and settings.

= Does Octohand send my content anywhere? =

Octohand itself contacts no outside service. Your AI app receives the content its tools read from your site, under that app's own terms.

= What happens when I uninstall? =

Deactivating keeps everything. Deleting the plugin removes its database tables, settings and scheduled task.

== External services ==

This plugin does not contact any outside service on its own.

**Files you ask it to fetch** — the `wp_upload_media_from_url` tool downloads a file from the public HTTPS address the AI gives it, to add it to your media library. Only that address is contacted.

Separately, the AI app you connect receives whatever content its tools read from your site. That exchange is between you and that app's provider under their terms.

== Screenshots ==

1. Dashboard: your connection address and copy-ready settings for Claude Code, the Claude desktop app, Cursor, VS Code, Gemini CLI and any other MCP app.
2. Change History: every change an AI makes is saved with how it looked before. See each field that changed and undo it in one click.
3. Activity Log: every tool call with the time, app, user, tool, result and the arguments the AI sent. Refused and failed calls are logged too.
4. Connections: one token per AI app. Pick the WordPress user it acts as, read-only or read and write, and an expiry date. Revoke any time.
5. Tools: 170 tools in groups. Switch off whole groups or single tools so your AI stays fast and focused.
6. Settings: drafts-only mode, rate limit, IP allowlist, and how long the activity log and change history are kept.
7. Connection checks: find missing HTTPS, a stripped Authorization header or a blocked REST API, with the fix for each.

== Changelog ==

= 1.0.1 =
* New plugin name that says what Octohand does: "MCP Server for Claude, Cursor & AI Agents, with Undo".
* Readme: setup for each AI app, the full list of 170 tools, more answers in the FAQ, and screenshots.
* No code changes.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.1 =
New name and a clearer plugin page. No code changes.
