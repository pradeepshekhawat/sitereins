=== SiteReins – MCP Server & AI Agent Control ===
Contributors: robustdecoders, pradeepshekhawat
Tags: mcp, ai, claude, chatgpt, ai agent
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect Claude, ChatGPT, Cursor, VS Code, Gemini and any MCP client to your site, and control what each AI agent may do.

== Description ==

**Let AI work on your site. You hold the reins.**

SiteReins turns your site into a Model Context Protocol (MCP) server. Any AI app or agent that speaks MCP can connect to it and work with your content, comments, media and WooCommerce store.

You stay in control:

* **Per-agent permissions.** Each connection gets its own key or sign-in, acts as a user you choose, and only sees the areas you allow. Each area has its own access: read, create and edit, or delete and high-impact changes. For example, one agent can work only with WooCommerce, while another edits posts and can only read orders.
* **Approval queue.** Choose which actions wait for you. Deletes, refunds and other high-impact changes are held until you click Approve.
* **Activity log.** Every connection and tool call is logged with the agent, the arguments and the result.
* **No site administration.** Agents cannot install, update, activate or remove plugins and themes, manage users, or change critical settings. That stays with you in wp-admin.
* **Instant revoke.** Revoke an agent and its key stops working at once.

= Works with every MCP client =

* **ChatGPT, claude.ai and Claude Desktop connectors** sign in with OAuth 2.1. Paste the server URL, log in to your site, pick the permissions, done.
* **Claude Code, Cursor, VS Code, Windsurf, Gemini CLI, OpenAI Codex** and any other client use an access key. SiteReins shows a ready-to-paste config for each.

The server uses the Streamable HTTP transport and supports MCP protocol versions 2024-11-05 to 2025-11-25.

= Tools included =

* Site info, post types, search
* Posts, pages and custom post types: list, read, create, update, delete
* Categories, tags and custom taxonomies
* Comments: list, moderate, reply
* Media: list, upload from a URL
* Users: list
* Site settings: read, and change display settings such as the title, tagline and date format
* Plugins and themes: list (read only)
* Updates: list available updates and the history of every update on the site (read only)
* WooCommerce products: list, create, update, delete, stock and prices
* WooCommerce orders: list, create, update, change status, add notes, refund
* WooCommerce customers, coupons, sales reports and stock reports
* Other content and store data in the WordPress and WooCommerce REST APIs, such as menus, product variations and reviews, through four API tools that follow the same permissions and approvals
* Read-only abilities that other plugins register with the WordPress Abilities API

Developers can add tools with the `sitereins_tools` filter.

= Privacy =

SiteReins does not contact any outside service, and no SiteReins server sits between your site and your AI app. The AI app you connect calls your site directly and receives the content it asks for, within the permissions you set. The activity log stays in your database and is cleaned up after the number of days you choose. The upload-from-URL tool downloads a file only when an agent you allowed asks for it.

== Installation ==

1. Install and activate SiteReins.
2. Go to SiteReins > Connect.
3. For a web app such as ChatGPT or claude.ai, paste the server URL into the app's connector settings and sign in when asked.
4. For a desktop or code tool, click "Create an agent and key", pick the permissions, and paste the config shown into your tool.

== Frequently Asked Questions ==

= Can an agent do more than I allow? =

No. A tool must be switched on, be in the agent's allowed areas and levels, and the user the agent acts as must have the WordPress capability for it. All three are checked on every call.

= Can an agent administer my site? =

No. Installing, updating, activating or removing plugins and themes, managing users and changing critical settings are not possible through SiteReins, whatever permissions an agent has.

= My host removes the Authorization header. =

Use the `X-SiteReins-Key` header instead in your client config. The Connect screen has a check that tells you if this is needed.

= Does ChatGPT or claude.ai work with a local site? =

No. Web apps need a public https address. Desktop and code tools on your own computer work with a local site.

== Changelog ==

= 0.1.0 =
* First version.
