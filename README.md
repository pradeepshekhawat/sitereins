# SiteReins – MCP Server & AI Agent Control

[![Tests](https://github.com/pradeepshekhawat/sitereins/actions/workflows/tests.yml/badge.svg)](https://github.com/pradeepshekhawat/sitereins/actions/workflows/tests.yml)

**Let AI work on your site. You hold the reins.**

SiteReins turns a WordPress site into a [Model Context Protocol](https://modelcontextprotocol.io) (MCP) server. Claude, ChatGPT, Cursor, VS Code, Gemini and other MCP clients can connect to it and work with your content, comments, media and WooCommerce store, within the limits you set.

## What you control

- **Permissions per agent.** Choose the areas each agent can use, and whether it can read, create and edit, or make high-impact changes in each one.
- **Approvals.** Deletes, refunds and other high-impact changes can wait until you click Approve.
- **Activity log.** See every connection and tool call, with its arguments and result.
- **No site administration.** Agents cannot install, update, activate or remove plugins and themes, manage users, or change critical settings.
- **Update history.** See every WordPress, plugin and theme update recorded on the site.
- **Instant revoke.** Cut off an agent at any time.

## Requirements

- WordPress 6.5 or later
- PHP 7.4 or later
- WooCommerce is optional; its tools appear when it is active
- Web apps such as ChatGPT and claude.ai need a public https site

## Install

1. Download this repository as a ZIP and extract it.
2. Rename the folder to `sitereins` and put it in `wp-content/plugins/`.
3. Activate SiteReins, then open **SiteReins > Connect**.

## Connect

Your server URL is:

```
https://example.com/wp-json/sitereins/v1/mcp
```

- **Web apps:** paste the URL into the app's connector settings, sign in to your site and choose what the app may do.
- **Desktop and code tools:** create an agent and key on the Connect screen, then copy the config for your tool. For Claude Code:

```
claude mcp add --transport http my-site https://example.com/wp-json/sitereins/v1/mcp --header "Authorization: Bearer YOUR_KEY"
```

If your host removes the `Authorization` header, send the key in `X-SiteReins-Key` instead.

## For developers

Add or change tools with the `sitereins_tools` filter. Read-only abilities that other plugins register with the WordPress Abilities API are also available as tools.

### Tests

The PHPUnit tests cover permissions, approvals, access keys and the limits on what agents can change. They need PHP, Composer and an empty MySQL or MariaDB database, `sitereins_tests` by default. **Its tables are deleted on every run, so never use a real site's database.**

```
composer install
composer test
```

Set `SITEREINS_TEST_DB_NAME`, `SITEREINS_TEST_DB_USER`, `SITEREINS_TEST_DB_PASSWORD` and `SITEREINS_TEST_DB_HOST` if yours differ from `sitereins_tests`, `root`, no password and `127.0.0.1`.

## Contributing

See the [contributing guide](.github/CONTRIBUTING.md). Report security problems privately, as described in the [security policy](.github/SECURITY.md).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).