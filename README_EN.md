# GermanDactyl V2

**English** | [Deutsch](README.md)

German translation for **Pterodactyl Panel v2** (currently the beta releases).

GermanDactyl V2 translates the complete panel into German: the login pages, the dashboard, your account, every server page (console, files, databases, schedules, users, backups, network, startup, settings), the whole admin area, error and validation messages, the emails the panel sends, and the admin command-line prompts.

It works like the [original GermanDactyl](https://github.com/pavl21/GermanDactyl) for Panel v1: you run one command and choose in a menu whether to install, uninstall or restore a backup. When installing, it checks your panel version, offers a full backup of the panel folder and database, applies the translation and rebuilds the panel's web interface.

> **This is not an official Pterodactyl project.** Pterodactyl v2 is still in beta. Test the translation on a staging panel before using it on a production panel, and keep your own backups.

## Supported versions

| Panel version | Supported |
|---|---|
| **2.0.0-beta.3** | ✅ Yes |
| 2.0.0-beta.2 and older | ❌ No – please update your panel first |
| 1.x | ❌ No – use the [original GermanDactyl](https://github.com/pavl21/GermanDactyl) |

The installer reads the version from your panel and refuses to run on any version that is not listed above. Panels installed straight from the Git source (version `canary`) are not supported.

## Requirements

- A working **Pterodactyl Panel 2.0.0-beta.3**, installed from the official release.
- **Root access** to the server (`sudo`).
- **Node.js 22.12 or newer** and npm, used to rebuild the web interface. On Debian and Ubuntu the installer offers to install Node.js 22 for you.
- `git`, `curl` and `tar` (already installed on most servers).
- For the optional full backup: `mysqldump` or `mariadb-dump` (package `mysql-client` or `mariadb-client`, usually present on panel servers) and enough free space in `/var/backups`.
- About **2 GB of RAM** (RAM + swap) for the build step.
- A normal (non-Docker) panel installation. The official Pterodactyl Docker image keeps the panel files inside the image, so the translation would be lost whenever the container is recreated.
- Your panel files must be unmodified. Addons or themes that change the panel's own source files can prevent the translation from applying – the installer then stops without changing anything.

## Installation

Run this on your panel server:

```bash
curl -fsSL https://raw.githubusercontent.com/DasEric/GermanDactyl-V2/main/install.sh | sudo bash -s --
```

A menu appears (in German):

```
  1) Übersetzung installieren          – install the translation
  2) Übersetzung aktualisieren         – update the translation
  3) Übersetzung deinstallieren        – uninstall the translation
  4) Sicherung … wiederherstellen      – restore a full backup
  5) Nur prüfen …                      – only check, change nothing
  0) Abbrechen                         – cancel
```

Choose **1**. Before anything is changed, the installer asks whether it should create a full backup (see [Backup and restore](#backup-and-restore)). Answering **yes** is recommended.

If your panel is not in `/var/www/pterodactyl`, add `-d` with your path:

```bash
curl -fsSL https://raw.githubusercontent.com/DasEric/GermanDactyl-V2/main/install.sh | sudo bash -s -- -d /path/to/panel
```

What the installer does:

1. Checks that it runs as root and that the folder contains a panel.
2. Reads your panel version and stops if it is not supported.
3. Downloads the translation patch and verifies its SHA-256 checksum.
4. Checks that the patch fits your panel files exactly (nothing is changed if it does not).
5. Installs Node.js if needed (asks first).
6. Creates a full backup of the panel folder and database, if you chose to.
7. Builds the German web interface in a separate temporary folder – your running panel is not touched while it builds.
8. Additionally saves a backup of every file it will change to `storage/germandactyl/backup.tar.gz` inside your panel folder.
9. Puts the panel into maintenance mode for a few seconds, applies the translation and copies in the new interface.
10. Sets German as the panel's default language and switches all users who use English to German.
11. Clears the caches, fixes file ownership, restarts the queue workers and ends maintenance mode.

If anything goes wrong after the backup was made, the installer restores the original files automatically.

Afterwards reload the panel in your browser (if it still shows English, press `Ctrl` + `F5`).

### Installer options

Instead of using the menu you can pass the action as an option:

| Option | Meaning |
|---|---|
| `-i` | Install the translation (asks about the backup) |
| `-a` | Update the translation (install new translations, same panel version) |
| `-u` | Uninstall the translation |
| `-r` | Restore a full backup |
| `-c` | Only check whether the translation can be installed; change nothing |
| `-d <path>` | Panel folder (default: `/var/www/pterodactyl`) |
| `-y` | Do not ask questions and skip the 10-second countdown (with `-i` the backup is created, with `-r` the newest backup is used) |
| `-h` | Show the help |

Example – check first, then install:

```bash
curl -fsSL https://raw.githubusercontent.com/DasEric/GermanDactyl-V2/main/install.sh | sudo bash -s -- -c
```

A log of every run is written to `storage/germandactyl/install.log` inside your panel folder.

## Language

After installing, German is the default language for the panel, for guests on the login page and for emails.

- Users who had **English** selected are switched to **German** once, during installation.
- Every user can still change their own language under **Account → Language**.
- Admins can change the default language under **Admin → Settings → General**.

Emails are sent in the language of the person receiving them.

## Backup and restore

During installation the installer asks:

```
Vollständige Sicherung von Panel-Verzeichnis und Datenbank anlegen? [J/n]
```

("Create a full backup of the panel folder and database?") If you answer yes (or just press `Enter`), it saves – before anything is changed:

- the complete panel folder including `.env` (without `node_modules`), and
- the complete panel database.

Each backup gets its own folder, for example:

```
/var/backups/germandactyl/backup-2.0.0-beta.3-20261126-153000/
├── panel.tar.gz       # panel folder
├── database.sql.gz    # database
├── info.txt           # panel path, version, date, database name
└── SHA256SUMS         # checksums
```

The folder is readable by root only, because it contains your `.env` with credentials. If the backup fails, the installer stops without changing anything.

**To restore** if something goes wrong – menu item **4** or:

```bash
curl -fsSL https://raw.githubusercontent.com/DasEric/GermanDactyl-V2/main/install.sh | sudo bash -s -- -r
```

The installer lists all backups; you pick one and confirm. It then verifies the checksums, moves the current panel folder aside (`…/pterodactyl.vor-wiederherstellung-<date>`), restores the saved panel folder and database, clears the caches, restarts the queue workers and asks whether the moved-aside old folder should be deleted.

> **Note:** Restoring loses every change made since the backup, including new servers, users and settings. Game-server files on your Wings nodes are not affected.

Delete old backups yourself from `/var/backups/germandactyl/` when you no longer need them.

## Updating the translation

When new or improved translations are available for your panel version, install them with menu item **2** or:

```bash
curl -fsSL https://raw.githubusercontent.com/DasEric/GermanDactyl-V2/main/install.sh | sudo bash -s -- -a
```

The installer first checks whether a newer translation exists at all – if not, nothing is changed. Otherwise it builds the new interface in a separate folder again, swaps the old translation for the new one and keeps your language settings. If anything fails, the previous translation is restored automatically.

> **Important:** "Update" is only meant for new translations on the **same** panel version. If you updated the panel itself (new Pterodactyl version), install GermanDactyl again (menu item **1**) – see [Updating your panel](#updating-your-panel). The installer also detects this and stops the update.

## Uninstall

Menu item **3** or:

```bash
curl -fsSL https://raw.githubusercontent.com/DasEric/GermanDactyl-V2/main/install.sh | sudo bash -s -- -u
```

This restores the original panel files and web interface from the backup and sets the default language back to what it was before. Only the users that the installer switched to German are set back to English.

## Updating your panel

When a new Pterodactyl version comes out:

1. Update your panel as described in the Pterodactyl documentation. The update replaces the panel files, which also removes the translation.
2. Run the installer again and choose **install** (menu item 1, not "update"). If the new version is supported, it installs the matching translation. If it is not supported yet, the panel keeps working in English until a new GermanDactyl version is released.

You do not need to uninstall before updating the panel.

## Troubleshooting

| Message | What to do |
|---|---|
| `Panel-Version … wird nicht unterstützt` | Your panel version is not supported. Update the panel to a supported version (see the table above). |
| `Der Patch passt nicht zu den Panel-Dateien` | Some panel files were changed, usually by an addon or theme that edits the panel source. Remove those changes or reinstall the panel files, then try again. |
| `Das Bauen der Oberfläche ist fehlgeschlagen` | Usually not enough memory or an old Node.js version. Check `storage/germandactyl/install.log`, add swap or update Node.js, then run the installer again. Your panel was not changed. |
| `Es läuft bereits eine andere GermanDactyl-Installation` | Wait until the other run has finished. |
| `mysqldump bzw. mariadb-dump wurde nicht gefunden` | Install the database client (`apt install mariadb-client` or `mysql-client`) or install without a backup. |
| `Die Sicherung ist fehlgeschlagen` | Usually not enough disk space or missing database privileges. See `storage/germandactyl/install.log`. Nothing was installed. |
| Something is broken after installing | Uninstall first (menu item 3). If that does not help, restore the full backup (menu item 4). |
| The panel still shows English | Reload with `Ctrl` + `F5`. Check that your own account language is set to German under **Account**. |

## What is translated – and what is not

Translated: all panel pages and dialogs, notifications, validation and error messages, activity log entries, the six emails the panel sends (account created, added to / removed from a server, password reset, server installed, test email), and the admin command-line prompts.

Deliberately **not** translated:

- Anything you or your users typed (server names, descriptions, file contents, egg names and variables, …).
- Game-server console output – it comes from the game server itself.
- Messages from Wings and other remote services; they are shown as they arrive.
- Third-party extensions and themes – they bring their own texts.
- Technical diagnostics meant for extension developers (manifest schema checks and `p:extensions:*` developer commands), API field names and error codes.

## For developers

The translation is a reviewed, version-specific patch (`patches/v<version>.patch`), created by hand from the upstream source – no translations are generated automatically. English texts keep their exact upstream wording, so the panel behaves identically when English is selected.

- `patches/` – one patch per supported panel version plus `SHA256SUMS`.
- `install.sh` – the installer. When it runs from a local clone, it uses the patch from `patches/` instead of downloading it.

Frontend texts use `localeText` / `useLocaleText` (an English/German text pair). The patch adds these helpers to the panel's shared SDK runtime, so translated views keep working when a theme ejects them.

## Credits and license

Based on [Pterodactyl Panel](https://github.com/pterodactyl/panel) and inspired by [GermanDactyl](https://github.com/pavl21/GermanDactyl) by pavl21. This is an independent translation project, not an official Pterodactyl release. Pterodactyl® is a registered trademark of Dane Everitt. GermanDactyl V2 is released under the MIT license – see [LICENSE.md](LICENSE.md). The patch contains modified parts of the Pterodactyl source code; Pterodactyl's copyright notice and MIT license, which still apply to those parts, are included in [LICENSE.md](LICENSE.md) as well.
