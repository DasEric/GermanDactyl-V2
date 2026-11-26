# Translation coverage

Status: 26 November 2026. Target: **Pterodactyl Panel v2.0.0-beta.3** (`patches/v2.0.0-beta.3.patch`, 442 files, 40 of them new).

English texts keep their exact upstream wording; every German text is an explicit, hand-written pair or catalog entry. User content, game-server console output, Wings/remote messages and third-party extensions are intentionally left untouched.

| Area | Translated | How it was checked |
| --- | --- | --- |
| Laravel/PHP language catalogs | All 14 panel catalogs plus the Laravel standard catalogs (auth, passwords, pagination, validation) and the added catalogs (`notifications`, `extensions`, `request_fields`, `requests`, `rules`, `security`, `eggs`, `themes`, `server/errors`, `server/operations`, `command/cli`) | Key/placeholder parity tests; PHP test suite |
| Emails | All six notifications (account created ± setup link, added to / removed from server, password reset, server installed, test mail), HTML and plain-text layout, recipient language also in queue workers | Real SMTP delivery to Mailpit through the panel's queue worker (test mail, account created, password reset); PHP mail tests for all six |
| Login, password reset, 2FA, reCAPTCHA | Pages, validation, API errors | Browser check, frontend and PHP tests |
| Account | Overview, email, password (incl. new password generator), avatar (new in beta.3), API keys, SSH keys, 2FA, activity | Browser check, tests |
| Dashboard and search | Server list, filters, status, server search dialog | Browser check, tests |
| Server area | Console (incl. panel status lines), files and editor, uploads (incl. new upload-limit message), archives, databases, schedules, users and permissions, backups, network, startup (incl. new copy button), settings | Frontend tests (no live Wings node in the test environment) |
| Administration | Overview, activity, settings (general incl. avatars and logo upload, mail, advanced), users (incl. avatar), locations, nodes, servers, database hosts, mounts, eggs and catalog, tags, extensions, themes, API keys | Browser check of every admin page, tests |
| Backend messages | Validation, field names, form requests, auth/API guards, server and operation errors, egg import, extension compatibility and install/download errors, image upload checks | PHP tests |
| Admin CLI | `p:environment:setup/database/mail`, `p:node:make`, `p:node:configuration`, `p:upgrade`, `p:user:*`, `p:location:*`, schedule/backup maintenance commands | Catalog parity; manual review |
| Installer | German output, version check, checksum, backup, rollback, uninstall | Full install/uninstall cycle and failure tests in Docker (see VERIFICATION.txt) |

## Deliberately not translated

- Data entered by users or admins (server/egg names and descriptions, variables, file contents).
- Game-server console output and messages that Wings or other remote services send.
- Third-party extensions and themes.
- Diagnostics aimed at extension developers (manifest schema checks, `p:extensions:*` developer commands) and internal exceptions that are never shown to users.
- API field names, error codes and other technical identifiers.

## Known limits of the verification

- No live Wings node was used, so server pages were checked with the frontend test suite rather than with a running game server.
- The installer's automatic Node.js installation via NodeSource (Debian/Ubuntu only) was not exercised; the test environment already had Node.js.
- The unmodified upstream npm lockfile reports dependency advisories; GermanDactyl does not change upstream dependencies.
