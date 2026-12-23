# Contributing to SiteReins

Bug reports, ideas and pull requests are welcome.

**Found a security problem?** Do not open a public issue. Follow the [security policy](https://github.com/pradeepshekhawat/sitereins/security/policy).

## Issues

Search the [existing issues](https://github.com/pradeepshekhawat/sitereins/issues) first. For a larger change, open an issue before you write code so the approach can be agreed.

## Pull requests

1. Fork the repository and create a branch from `main`.
2. Keep each pull request to one change, and explain why it is needed.
3. Support PHP 7.4 and WordPress 6.5, the oldest versions the plugin runs on.
4. Add or update tests when you change permissions, approvals, access keys or what a tool can do.
5. Run the tests. GitHub runs them again on several PHP and WordPress versions.

## Running the tests

You need PHP, Composer and an empty MySQL or MariaDB database. **Its tables are deleted on every run, so never use a real site's database.**

```
composer install
composer test
```

The [README](https://github.com/pradeepshekhawat/sitereins#tests) lists the database settings.

## License

Contributions are released under GPL-2.0-or-later, the same license as the plugin.
