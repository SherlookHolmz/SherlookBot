# SherlookBot

SherlookBot is the modified, independently maintained deployment and development line for the Telegram VPN sales and service-management platform.

## Development status

This branch imports the SherlookBot application source snapshot from 2026-12-31 so the code can be reviewed and maintained here. It excludes the live `config.php`, `.env` files, `storage/`, Composer `vendor/`, database contents, and uploaded runtime data. Importing source does not deploy or change the live server.

## Development and updates

- GitHub is the source of truth for SherlookBot.
- Changes should be committed in small, reviewable commits.
- Releases will use version tags and a changelog.
- The installer and updater must fetch SherlookBot releases only, never silently pull from the upstream MirzaBot repository.
- Updates must preserve local configuration, database contents, uploaded assets, and backups. Database migrations must be explicit and backed up before execution.
- A rollback path must be available before production updates.

## Runtime configuration

Keep `config.php`, `.env`, database contents, logs, backups, and customer data outside Git. The repository `.gitignore` excludes the live `config.php` file. Use a documented example with placeholder values for any future configuration template.

## Backup and recovery scope

The baseline includes an automated backup job at `cronbot/backupbot.php`. It currently:
- archives reseller-bot data directories and selected product JSON files;
- dumps the MySQL/MariaDB database (using `mysqldump`, with a PDO fallback);
- sends generated backup files to the configured Telegram report channel and removes the temporary local files.

The source installer also exposes database backup and SQL import commands. These capabilities must be retained and adapted to Sherlook, then audited before production use.

Sherlook's backup/recovery acceptance criteria:
1. Back up the database and all required application/user data.
2. Keep secrets and runtime configuration out of public Git history.
3. Support a local backup destination as well as optional Telegram delivery.
4. Verify archive integrity and report failures clearly.
5. Provide a documented restore/import flow with a dry-run or confirmation step.
6. Never overwrite an existing database or application directory without explicit confirmation.
7. Test restore on an isolated staging database before production use.

## Safety boundary

The eventual installer must be isolated to Sherlook-owned paths and services. It must not purge, replace, or reconfigure unrelated Apache, MySQL/MariaDB, firewall, DNS, networking, PasarGuard, WireGuard, GRE, or other existing services. Production installation is blocked until code review and tests pass.

## Upstream provenance and license

This codebase is derived from MirzaBot. Preserve the upstream `LICENSE` and `NOTICE`, including the required attribution and modified-version notice. Sherlook changes must be clearly identified as modifications. See those files for the complete applicable terms.

## Verification plan

Before a production release, audit:
- customer menus, callbacks, state transitions, and payment flows;
- admin panel routes, actions, and role-based permissions;
- panel drivers and payment adapters;
- scheduled jobs, backup, restore, and database import;
- installer, updater, rollback, and configuration preservation;
- automated tests and isolated end-to-end smoke tests.

Items are not considered verified merely because source code exists. Test results and known limitations must be recorded in the release notes.
