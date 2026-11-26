#!/usr/bin/env bash
# GermanDactyl V2 – deutsche Übersetzung für Pterodactyl Panel v2 (Beta)
#
#   curl -fsSL https://raw.githubusercontent.com/DasEric/GermanDactyl-V2/main/install.sh | sudo bash -s --
#
# Ohne Option erscheint ein Auswahlmenü (Installieren, Aktualisieren, Deinstallieren, Sicherung
# wiederherstellen, Nur prüfen). Optionen für den Aufruf ohne Menü:
#   -i          Installieren (fragt nach einer Sicherung von Panel-Verzeichnis und Datenbank)
#   -a          Aktualisieren (neue Übersetzungen einspielen, gleiche Panel-Version)
#   -u          Deinstallieren (Originaldateien und Sprache wiederherstellen)
#   -r          Sicherung von Panel-Verzeichnis und Datenbank wiederherstellen
#   -c          Nur prüfen, nichts ändern
#   -d <pfad>   Panel-Verzeichnis (Standard: /var/www/pterodactyl)
#   -y          Keine Rückfragen und kein Countdown (Sicherung wird angelegt)
#   -h          Hilfe anzeigen
#
# Der Installer wendet nur den fertigen, geprüften Patch an. Er erzeugt keine Übersetzungen.
set -Eeuo pipefail
umask 022

REPO="${GERMANDACTYL_REPO:-DasEric/GermanDactyl-V2}"
BRANCH="${GERMANDACTYL_BRANCH:-main}"
RAW="https://raw.githubusercontent.com/${REPO}/${BRANCH}"
SUPPORTED_VERSIONS=("2.0.0-beta.3")
NODE_MAJOR_MIN=22
NODE_MINOR_MIN=12

PANEL=/var/www/pterodactyl
ACTION=
ASSUME_YES=0
BACKUP_ROOT="${GERMANDACTYL_BACKUP_DIR:-/var/backups/germandactyl}"

TMP=
STAGE=
TRANSACTION=0
OUR_MAINTENANCE=0
CONFIG_WAS_CACHED=0
LOCALE_CHANGED=0
FULL_BACKUP=
LOG=
CHANGED=()
ADDED=()
BUILT=()
UPDATE_TRANSACTION=0
UPDATE_ARCHIVE=
PATCH_SUM=
# Dateien in storage/germandactyl, die den Installationsstand beschreiben (ohne Sprach-Sicherung).
STATE_FILES=(installed patch.sha256 backup.tar.gz backup.sha256 original.sha256 backup-files.list
    added-files.list added-directories.list changed-files.list)

if [[ -t 1 ]]; then
    C_RED=$'\e[31m' C_GREEN=$'\e[32m' C_YELLOW=$'\e[33m' C_BLUE=$'\e[34m' C_BOLD=$'\e[1m' C_RESET=$'\e[0m'
else
    C_RED='' C_GREEN='' C_YELLOW='' C_BLUE='' C_BOLD='' C_RESET=''
fi

info() { printf '%s[GermanDactyl]%s %s\n' "$C_BLUE" "$C_RESET" "$*"; }
ok() { printf '%s[OK]%s %s\n' "$C_GREEN" "$C_RESET" "$*"; }
warn() { printf '%s[Warnung]%s %s\n' "$C_YELLOW" "$C_RESET" "$*" >&2; }
die() { printf '%s[Fehler]%s %s\n' "$C_RED" "$C_RESET" "$*" >&2; exit 1; }

usage() {
    cat <<HELP
${C_BOLD}GermanDactyl V2${C_RESET} – deutsche Übersetzung für Pterodactyl Panel v2

Aufruf (zeigt ein Auswahlmenü):
  curl -fsSL ${RAW}/install.sh | sudo bash -s --

Optionen für den Aufruf ohne Menü:
  -i          Installieren (fragt, ob Panel-Verzeichnis und Datenbank gesichert werden sollen)
  -a          Aktualisieren: neue Übersetzungen einspielen (nur bei unveränderter Panel-Version;
              nach einem Panel-Update stattdessen mit -i neu installieren)
  -u          Deinstallieren: Originaldateien und vorherige Sprache wiederherstellen
  -r          Eine Sicherung von Panel-Verzeichnis und Datenbank wiederherstellen
  -c          Nur prüfen, ob die Übersetzung installiert werden kann
  -d <pfad>   Panel-Verzeichnis (Standard: /var/www/pterodactyl)
  -y          Keine Rückfragen und kein Countdown (bei -i wird eine Sicherung angelegt)
  -h          Diese Hilfe

Sicherungen liegen in: ${BACKUP_ROOT}

Unterstützte Panel-Versionen: ${SUPPORTED_VERSIONS[*]}
HELP
}

while getopts ':d:iaurcyh' option; do
    case "$option" in
        d) PANEL=$OPTARG ;;
        i) ACTION=install ;;
        a) ACTION=update ;;
        u) ACTION=uninstall ;;
        r) ACTION=restore ;;
        c) ACTION=check ;;
        y) ASSUME_YES=1 ;;
        h) usage; exit 0 ;;
        :) die "Die Option -$OPTARG benötigt einen Wert." ;;
        *) die "Unbekannte Option: -$OPTARG (Hilfe: -h)" ;;
    esac
done

# Fragen auch dann stellen, wenn das Skript über "curl | bash" läuft.
ask() {
    local answer=''
    ((ASSUME_YES)) && return 0
    if [[ -r /dev/tty ]]; then
        read -r -p "$1 [j/N] " answer < /dev/tty || true
    fi
    [[ "$answer" =~ ^[jJyY]$ ]]
}

# Wie ask(), aber "Enter" bedeutet Ja.
ask_default_yes() {
    local answer=''
    ((ASSUME_YES)) && return 0
    if [[ -r /dev/tty ]]; then
        read -r -p "$1 [J/n] " answer < /dev/tty || true
    else
        return 0
    fi
    [[ ! "$answer" =~ ^[nN]$ ]]
}

choose_action() {
    local choice=''
    if ((ASSUME_YES)); then
        ACTION=install
        return
    fi
    [[ -r /dev/tty ]] || die 'Keine Eingabe möglich. Bitte eine Option angeben (z. B. -i zum Installieren, -h für Hilfe).'
    printf '\n%sGermanDactyl V2%s – deutsche Übersetzung für Pterodactyl Panel v2\n\n' "$C_BOLD" "$C_RESET"
    printf '  1) Übersetzung installieren\n'
    printf '  2) Übersetzung aktualisieren\n'
    printf '  3) Übersetzung deinstallieren\n'
    printf '  4) Sicherung (Panel-Verzeichnis + Datenbank) wiederherstellen\n'
    printf '  5) Nur prüfen, ob die Übersetzung installiert werden kann\n'
    printf '  0) Abbrechen\n\n'
    while :; do
        read -r -p 'Auswahl: ' choice < /dev/tty || die 'Abgebrochen.'
        case "$choice" in
            1) ACTION=install; return ;;
            2) ACTION=update; return ;;
            3) ACTION=uninstall; return ;;
            4) ACTION=restore; return ;;
            5) ACTION=check; return ;;
            0) info 'Abgebrochen. Es wurde nichts verändert.'; exit 0 ;;
            *) warn 'Bitte 0, 1, 2, 3, 4 oder 5 eingeben.' ;;
        esac
    done
}

# ---------------------------------------------------------------- Datenbank-Hilfen

GD_DB_DRIVER='' GD_DB_HOST='' GD_DB_PORT='' GD_DB_NAME='' GD_DB_USER='' GD_DB_PASS='' GD_DB_SOCKET=''

# Liest die Datenbankverbindung des Panels über Laravel aus (berücksichtigt .env und Umgebungsvariablen).
read_db_config() {
    local output line key value
    output=$(cd -- "$1" && php artisan tinker --no-interaction --execute '
        $c = config("database.connections.".config("database.default"));
        foreach (["driver", "host", "port", "database", "username", "password", "unix_socket"] as $k) {
            echo "GDDB_", $k, "=", base64_encode((string) ($c[$k] ?? "")), PHP_EOL;
        }
    ' 2>/dev/null) || return 1
    GD_DB_DRIVER='' GD_DB_HOST='' GD_DB_PORT='' GD_DB_NAME='' GD_DB_USER='' GD_DB_PASS='' GD_DB_SOCKET=''
    while IFS= read -r line; do
        [[ "$line" == GDDB_*=* ]] || continue
        key=${line%%=*}
        value=$(printf '%s' "${line#*=}" | base64 -d)
        case "$key" in
            GDDB_driver) GD_DB_DRIVER=$value ;;
            GDDB_host) GD_DB_HOST=$value ;;
            GDDB_port) GD_DB_PORT=$value ;;
            GDDB_database) GD_DB_NAME=$value ;;
            GDDB_username) GD_DB_USER=$value ;;
            GDDB_password) GD_DB_PASS=$value ;;
            GDDB_unix_socket) GD_DB_SOCKET=$value ;;
        esac
    done <<< "$output"
    [[ ("$GD_DB_DRIVER" == mysql || "$GD_DB_DRIVER" == mariadb) && -n "$GD_DB_NAME" && -n "$GD_DB_USER" ]]
}

db_connection_args() {
    GD_DB_ARGS=("--user=$GD_DB_USER")
    if [[ -n "$GD_DB_SOCKET" ]]; then
        GD_DB_ARGS+=("--socket=$GD_DB_SOCKET")
    else
        GD_DB_ARGS+=("--host=${GD_DB_HOST:-127.0.0.1}" "--port=${GD_DB_PORT:-3306}")
    fi
}

first_command() {
    local candidate
    for candidate in "$@"; do
        if command -v "$candidate" >/dev/null; then printf '%s' "$candidate"; return 0; fi
    done
    return 1
}

# ---------------------------------------------------------------- Vollständige Sicherung

create_full_backup() {
    local stamp dir parent name dump used free
    stamp=$(date +%Y%m%d-%H%M%S)
    dir="$BACKUP_ROOT/backup-$VERSION-$stamp"
    parent=$(dirname -- "$PANEL")
    name=$(basename -- "$PANEL")

    dump=$(first_command mysqldump mariadb-dump) || { warn 'mysqldump bzw. mariadb-dump wurde nicht gefunden (Paket mysql-client/mariadb-client).'; return 1; }
    read_db_config "$PANEL" || { warn 'Die Datenbankverbindung des Panels konnte nicht ausgelesen werden (nur MySQL/MariaDB wird unterstützt).'; return 1; }
    db_connection_args

    mkdir -p -- "$BACKUP_ROOT" && chmod 700 -- "$BACKUP_ROOT" || return 1
    used=$(du -sm --exclude=node_modules -- "$PANEL" 2>/dev/null | cut -f1)
    free=$(df -Pm -- "$BACKUP_ROOT" | awk 'NR == 2 { print $4 }')
    if [[ -n "$used" && -n "$free" ]] && ((free < used)); then
        warn "Wenig freier Speicher in $BACKUP_ROOT (${free} MB frei, Panel-Verzeichnis ca. ${used} MB)."
        ask 'Trotzdem versuchen?' || return 1
    fi
    mkdir -m 700 -- "$dir" || return 1

    info 'Sichere die Datenbank …'
    if ! MYSQL_PWD="$GD_DB_PASS" "$dump" "${GD_DB_ARGS[@]}" --single-transaction --quick --routines --triggers \
        --no-tablespaces --add-drop-database --databases "$GD_DB_NAME" 2>> "$LOG" | gzip > "$dir/database.sql.gz"; then
        rm -rf -- "$dir"
        warn 'Die Datenbank konnte nicht gesichert werden.'
        return 1
    fi

    info 'Sichere das Panel-Verzeichnis (kann einige Minuten dauern) …'
    if ! tar -czpf "$dir/panel.tar.gz" -C "$parent" --exclude="$name/node_modules" \
        --exclude="$name/storage/germandactyl" "$name" 2>> "$LOG"; then
        rm -rf -- "$dir"
        warn 'Das Panel-Verzeichnis konnte nicht gesichert werden.'
        return 1
    fi

    {
        printf 'panel=%s\n' "$PANEL"
        printf 'version=%s\n' "$VERSION"
        printf 'date=%s\n' "$(date '+%d.%m.%Y %H:%M:%S')"
        printf 'database=%s\n' "$GD_DB_NAME"
    } > "$dir/info.txt"
    (cd -- "$dir" && sha256sum database.sql.gz panel.tar.gz > SHA256SUMS)
    chmod 600 -- "$dir"/*
    FULL_BACKUP=$dir
    ok "Sicherung erstellt: $dir"
}

# ---------------------------------------------------------------- Sicherung wiederherstellen

backup_value() { sed -nE "s/^$2=(.*)$/\1/p" "$1/info.txt" | head -n 1; }

restore_full_backup() {
    local backups=() dir choice index target parent stamp old client
    command -v tar >/dev/null && command -v gzip >/dev/null && command -v php >/dev/null \
        || die 'tar, gzip und php werden zum Wiederherstellen benötigt.'
    client=$(first_command mysql mariadb) || die 'Der MySQL-Client (mysql bzw. mariadb) wurde nicht gefunden.'

    mapfile -t backups < <(find "$BACKUP_ROOT" -mindepth 1 -maxdepth 1 -type d -name 'backup-*' 2>/dev/null | LC_ALL=C sort -r)
    ((${#backups[@]} > 0)) || die "Keine Sicherungen in $BACKUP_ROOT gefunden."

    printf '\nVorhandene Sicherungen (neueste zuerst):\n\n'
    index=1
    for dir in "${backups[@]}"; do
        printf '  %d) %s – Panel %s – %s\n' "$index" "$(backup_value "$dir" date)" \
            "$(backup_value "$dir" version)" "$(backup_value "$dir" panel)"
        index=$((index + 1))
    done
    printf '\n'
    if ((ASSUME_YES)); then
        choice=1
        info 'Ohne Rückfrage (-y) wird die neueste Sicherung verwendet.'
    else
        [[ -r /dev/tty ]] || die 'Keine Eingabe möglich.'
        read -r -p 'Welche Sicherung soll wiederhergestellt werden? (0 = Abbrechen) ' choice < /dev/tty || die 'Abgebrochen.'
    fi
    [[ "$choice" =~ ^[0-9]+$ ]] || die 'Ungültige Auswahl.'
    ((choice != 0)) || { info 'Abgebrochen. Es wurde nichts verändert.'; exit 0; }
    ((choice <= ${#backups[@]})) || die 'Ungültige Auswahl.'
    dir=${backups[$((choice - 1))]}

    [[ -f "$dir/info.txt" && -f "$dir/panel.tar.gz" && -f "$dir/database.sql.gz" && -f "$dir/SHA256SUMS" ]] \
        || die "Die Sicherung $dir ist unvollständig."
    (cd -- "$dir" && sha256sum --check --status SHA256SUMS) || die 'Die Sicherung ist beschädigt (Prüfsumme stimmt nicht). Es wurde nichts verändert.'
    target=$(backup_value "$dir" panel)
    [[ "$target" == /* && "$target" != / ]] || die 'Der Panel-Pfad in der Sicherung ist ungültig.'
    parent=$(dirname -- "$target")

    warn "Das Panel-Verzeichnis $target und die Datenbank \"$(backup_value "$dir" database)\" werden auf den Stand vom $(backup_value "$dir" date) zurückgesetzt."
    warn 'Alle Änderungen seit dieser Sicherung (auch neue Server, Benutzer und Einstellungen) gehen verloren.'
    ask 'Wirklich wiederherstellen?' || { info 'Abgebrochen. Es wurde nichts verändert.'; exit 0; }

    mkdir -p -- "$BACKUP_ROOT"
    LOG="$BACKUP_ROOT/restore.log"
    exec 8> "$BACKUP_ROOT/.restore.lock"
    flock -n 8 || die 'Es läuft bereits eine Wiederherstellung.'

    stamp=$(date +%Y%m%d-%H%M%S)
    old="$target.vor-wiederherstellung-$stamp"
    if [[ -e "$target" ]]; then
        if [[ -f "$target/artisan" ]]; then (cd -- "$target" && php artisan down --no-interaction >> "$LOG" 2>&1) || true; fi
        mv -- "$target" "$old" || die "Das aktuelle Panel-Verzeichnis konnte nicht verschoben werden."
    fi

    info 'Stelle das Panel-Verzeichnis wieder her …'
    if ! tar -xzpf "$dir/panel.tar.gz" -C "$parent" 2>> "$LOG"; then
        rm -rf -- "$target"
        [[ -e "$old" ]] && mv -- "$old" "$target"
        die "Das Panel-Verzeichnis konnte nicht wiederhergestellt werden. Der vorherige Stand wurde zurückgelegt. Details: $LOG"
    fi
    ok 'Panel-Verzeichnis wiederhergestellt.'

    info 'Stelle die Datenbank wieder her …'
    read_db_config "$target" || die "Die Datenbankverbindung konnte nicht ausgelesen werden. Die Dateien sind wiederhergestellt, die Datenbank nicht. Vorheriger Stand: $old"
    db_connection_args
    if ! gzip -dc "$dir/database.sql.gz" | MYSQL_PWD="$GD_DB_PASS" "$client" "${GD_DB_ARGS[@]}" 2>> "$LOG"; then
        die "Die Datenbank konnte nicht wiederhergestellt werden (Details: $LOG). Die Dateien sind wiederhergestellt; der vorherige Stand liegt in $old."
    fi
    ok 'Datenbank wiederhergestellt.'

    (
        cd -- "$target"
        php artisan view:clear --no-interaction
        php artisan queue:restart --no-interaction
        php artisan up --no-interaction
    ) >> "$LOG" 2>&1 || warn "Cache/Queue konnten nicht vollständig neu gestartet werden. Details: $LOG"

    if [[ -e "$old" ]]; then
        if ask_default_yes "Den vorherigen Stand ($old) löschen?"; then
            rm -rf -- "$old"
            ok 'Vorheriger Stand gelöscht.'
        else
            info "Der vorherige Stand bleibt erhalten: $old"
        fi
    fi
    ok "Die Sicherung vom $(backup_value "$dir" date) wurde wiederhergestellt."
    info 'Starte zur Sicherheit auch PHP-FPM und die Queue-Worker neu (z. B. systemctl restart php8.3-fpm pteroq).'
}

countdown() {
    ((ASSUME_YES)) && return 0
    local seconds=10
    printf '%s' "Start in "
    while ((seconds > 0)); do
        printf '%s ' "$seconds"
        sleep 1
        seconds=$((seconds - 1))
    done
    printf '\n'
}

# ---------------------------------------------------------------- Vorprüfung

[[ $EUID -eq 0 ]] || die 'Bitte als root ausführen (z. B. mit sudo).'
[[ -n "$ACTION" ]] || choose_action
if [[ "$ACTION" == restore ]]; then
    restore_full_backup
    exit 0
fi
for command in git tar sha256sum php find stat flock; do
    command -v "$command" >/dev/null || die "Benötigtes Programm fehlt: $command"
done

[[ -d "$PANEL" ]] || die "Panel-Verzeichnis nicht gefunden: $PANEL (anderer Pfad mit -d <pfad>)"
PANEL=$(cd -- "$PANEL" && pwd -P)
[[ "$PANEL" != / && -f "$PANEL/artisan" && -f "$PANEL/config/app.php" ]] \
    || die "$PANEL ist kein Pterodactyl-Panel-Verzeichnis."
[[ -f "$PANEL/vendor/autoload.php" ]] || die 'Die Panel-Abhängigkeiten fehlen (composer install wurde nicht ausgeführt).'

VERSION=$(sed -nE "s/^[[:space:]]*'version'[[:space:]]*=>[[:space:]]*'([^']+)'.*/\1/p" "$PANEL/config/app.php" | head -n 1)
[[ -n "$VERSION" ]] || die 'Die Panel-Version konnte nicht aus config/app.php gelesen werden.'

STATE="$PANEL/storage/germandactyl"
[[ ! -L "$PANEL/storage" && ! -L "$STATE" ]] || die 'storage/ und storage/germandactyl dürfen keine symbolischen Links sein.'
mkdir -p -m 700 -- "$STATE"
LOG="$STATE/install.log"
exec 9>"$STATE/lock"
flock -n 9 || die 'Es läuft bereits eine andere GermanDactyl-Installation.'
cd -- "$PANEL"
export GIT_CEILING_DIRECTORIES
GIT_CEILING_DIRECTORIES=$(dirname -- "$PANEL")

info "Panel: $PANEL"
info "Erkannte Version: $VERSION"

artisan() { php artisan "$@" --no-interaction >> "$LOG" 2>&1; }

validate_path() {
    case "$1" in app/*|resources/*|bootstrap/*|public/assets/*) ;; *) die "Unerwarteter Pfad im Patch: $1" ;; esac
    [[ "$1" != *'..'* && "$1" != /* && "$1" != *$'\r'* ]] || die "Ungültiger Pfad im Patch: $1"
}

# ---------------------------------------------------------------- Sprache

set_german_locale() {
    # Vorherige Werte sichern, damit die Deinstallation genau diese wiederherstellt.
    # .env kann ein Symlink sein (z. B. Docker); bearbeitet wird immer die echte Datei.
    local env_file
    if [[ -f .env ]]; then
        env_file=$(readlink -f .env)
        if grep -q '^APP_LOCALE=' "$env_file"; then
            sed -nE 's/^APP_LOCALE=(.*)$/\1/p' "$env_file" | tail -n 1 > "$STATE/previous-env-locale"
            sed -i 's/^APP_LOCALE=.*/APP_LOCALE=de/' "$env_file"
        else
            printf '%s\n' '__absent__' > "$STATE/previous-env-locale"
            printf '\nAPP_LOCALE=de\n' >> "$env_file"
        fi
    fi

    GD_STATE="$STATE" php artisan tinker --no-interaction --execute '
        $state = getenv("GD_STATE");
        $previous = \Pterodactyl\Models\Setting::fetch("settings::app:locale");
        file_put_contents($state."/previous-panel-locale", $previous === null ? "" : $previous);
        \Pterodactyl\Models\Setting::put("settings::app:locale", "de");
        $ids = \Pterodactyl\Models\User::query()->where("language", "en")->pluck("id");
        file_put_contents($state."/switched-users", $ids->implode("\n"));
        \Pterodactyl\Models\User::query()->whereIn("id", $ids)->update(["language" => "de"]);
        echo "USERS_SWITCHED=".$ids->count().PHP_EOL;
    ' >> "$LOG" 2>&1 || return 1
    ok "Panel-Standardsprache auf Deutsch gestellt ($(grep -o 'USERS_SWITCHED=[0-9]*' "$LOG" | tail -n 1 | cut -d= -f2) Benutzer von Englisch auf Deutsch umgestellt)."
}

restore_locale() {
    if [[ -f .env && -f "$STATE/previous-env-locale" ]]; then
        local previous env_file
        env_file=$(readlink -f .env)
        previous=$(cat "$STATE/previous-env-locale")
        if [[ "$previous" == '__absent__' ]]; then
            sed -i '/^APP_LOCALE=de$/d' "$env_file"
        else
            previous=${previous//\\/\\\\}
            previous=${previous//&/\\&}
            sed -i "s|^APP_LOCALE=.*|APP_LOCALE=${previous//|/\\|}|" "$env_file"
        fi
    fi

    GD_STATE="$STATE" php artisan tinker --no-interaction --execute '
        $state = getenv("GD_STATE");
        $file = $state."/previous-panel-locale";
        $previous = is_file($file) ? trim(file_get_contents($file)) : "";
        if ($previous === "") {
            \Pterodactyl\Models\Setting::query()->where("key", "settings::app:locale")->delete();
        } else {
            \Pterodactyl\Models\Setting::put("settings::app:locale", $previous);
        }
        $users = $state."/switched-users";
        $ids = is_file($users) ? array_filter(array_map("intval", explode("\n", file_get_contents($users)))) : [];
        // Nur Benutzer zurückstellen, die der Installer umgestellt hat und die noch Deutsch nutzen.
        \Pterodactyl\Models\User::query()->whereIn("id", $ids)->where("language", "de")->update(["language" => "en"]);
    ' >> "$LOG" 2>&1 || return 1
    ok 'Vorherige Sprache wiederhergestellt.'
}

clear_caches() {
    artisan view:clear || return 1
    artisan config:clear || return 1
    if ((CONFIG_WAS_CACHED)); then artisan config:cache || return 1; fi
    artisan queue:restart || return 1
}

# Jede Datei bekommt den Besitzer ihres Ordners; so bleiben die Rechte der Installation erhalten,
# auch wenn z. B. storage/ einem anderen Benutzer gehört als app/.
owner_of() { stat -c '%u:%g' "$1"; }

fix_ownership() {
    local file failed=0
    for file in "${CHANGED[@]}"; do
        if [[ -e "$file" ]]; then chown "$(owner_of "$(dirname -- "$file")")" "$file" 2>> "$LOG" || failed=1; fi
    done
    if [[ -d public/assets ]]; then chown -R "$(owner_of public)" public/assets 2>> "$LOG" || failed=1; fi
    for file in bootstrap/cache storage/logs storage/framework; do
        if [[ -d "$file" ]]; then chown -R "$(owner_of "$file")" "$file" 2>> "$LOG" || failed=1; fi
    done
    ((failed == 0)) || warn 'Die Dateibesitzer konnten nicht vollständig gesetzt werden.'
    return 0
}

# ---------------------------------------------------------------- Rückbau

restore_files() {
    local file directory
    [[ -f "$STATE/backup.tar.gz" && -f "$STATE/added-files.list" && -f "$STATE/backup.sha256" ]] || return 1
    (cd "$STATE" && sha256sum --check --status backup.sha256) || return 1
    while IFS= read -r file; do
        [[ -n "$file" ]] || continue
        validate_path "$file"
        rm -f -- "$PANEL/$file" || return 1
    done < "$STATE/added-files.list"
    # Vom Installer neu angelegte, inzwischen leere Ordner entfernen.
    if [[ -f "$STATE/added-directories.list" ]]; then
        while IFS= read -r directory; do
            [[ -n "$directory" && -d "$directory" ]] && rmdir -- "$directory" 2>/dev/null || true
        done < "$STATE/added-directories.list"
    fi
    tar -xzpf "$STATE/backup.tar.gz" -C "$PANEL" || return 1
    sha256sum --check --status "$STATE/original.sha256" || return 1
}

# Legt vor einer Aktualisierung eine Sicherung des aktuellen (übersetzten) Stands aller Dateien an,
# die dabei angefasst werden. Schlägt die Aktualisierung fehl, wird genau dieser Stand zurückgelegt.
prepare_update_rollback() {
    local file
    : > "$STATE/update-rollback.list"
    : > "$STATE/update-created.list"
    while IFS= read -r file; do
        [[ -n "$file" ]] || continue
        validate_path "$file"
        if [[ -f "$file" ]]; then
            printf '%s\n' "$file" >> "$STATE/update-rollback.list"
        else
            printf '%s\n' "$file" >> "$STATE/update-created.list"
        fi
    done < <({
        cat -- "$STATE/backup-files.list" "$STATE/added-files.list" 2>/dev/null || true
        printf '%s\n' "${CHANGED[@]}" "${ADDED[@]}" "${BUILT[@]}"
    } | LC_ALL=C sort -u)
    tar -czpf "$STATE/update-rollback.tar.gz" -T "$STATE/update-rollback.list" \
        || die 'Der aktuelle Stand konnte nicht gesichert werden. Es wurde nichts verändert.'
    (cd "$STATE" && sha256sum update-rollback.tar.gz > update-rollback.sha256)
}

remove_update_rollback() {
    rm -f -- "${STATE:?}/update-rollback.tar.gz" "${STATE:?}/update-rollback.sha256" \
        "${STATE:?}/update-rollback.list" "${STATE:?}/update-created.list"
}

rollback_update() {
    local file name
    (cd "$STATE" && sha256sum --check --status update-rollback.sha256) || return 1
    while IFS= read -r file; do
        [[ -n "$file" ]] || continue
        rm -f -- "${PANEL:?}/$file" || return 1
    done < "$STATE/update-created.list"
    tar -xzpf "$STATE/update-rollback.tar.gz" -C "$PANEL" || return 1
    if [[ -n "$UPDATE_ARCHIVE" && -d "$UPDATE_ARCHIVE" ]]; then
        for name in "${STATE_FILES[@]}"; do rm -f -- "${STATE:?}/$name"; done
        cp -a -- "$UPDATE_ARCHIVE/." "$STATE/" || return 1
        rm -rf -- "${UPDATE_ARCHIVE:?}"
    fi
    remove_update_rollback
}

finish() {
    local status=$?
    trap - EXIT INT TERM
    if ((UPDATE_TRANSACTION)); then
        warn 'Aktualisierung abgebrochen – der vorherige Stand der Übersetzung wird wiederhergestellt.'
        if rollback_update; then
            clear_caches || true
            fix_ownership
            ok 'Vorheriger Stand der Übersetzung wiederhergestellt. Es wurde nichts dauerhaft verändert.'
        else
            warn "Wiederherstellung fehlgeschlagen. Sicherung: $STATE/update-rollback.tar.gz – das Panel bleibt im Wartungsmodus."
            status=1
            OUR_MAINTENANCE=0
        fi
    elif ((TRANSACTION)); then
        warn 'Vorgang abgebrochen – die Originaldateien werden wiederhergestellt.'
        if restore_files; then
            if ((LOCALE_CHANGED)); then restore_locale || warn 'Die vorherige Sprache konnte nicht wiederhergestellt werden.'; fi
            clear_caches || true
            fix_ownership
            ok 'Originalzustand wiederhergestellt. Es wurde nichts dauerhaft verändert.'
        else
            warn "Wiederherstellung fehlgeschlagen. Sicherung: $STATE/backup.tar.gz – das Panel bleibt im Wartungsmodus."
            status=1
            OUR_MAINTENANCE=0
        fi
    fi
    if ((OUR_MAINTENANCE)); then php artisan up --no-interaction >> "$LOG" 2>&1 || status=1; fi
    [[ -n "$STAGE" && "$STAGE" == "$STATE"/stage.* ]] && rm -rf -- "$STAGE"
    [[ -n "$TMP" && -d "$TMP" ]] && rm -rf -- "$TMP"
    if ((status != 0)) && [[ -n "$LOG" && -s "$LOG" ]]; then warn "Details stehen im Protokoll: $LOG"; fi
    exit "$status"
}
trap finish EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

enter_maintenance() {
    if [[ ! -f storage/framework/down ]]; then
        artisan down
        OUR_MAINTENANCE=1
    fi
}

[[ -f bootstrap/cache/config.php ]] && CONFIG_WAS_CACHED=1

# ---------------------------------------------------------------- Deinstallation

if [[ "$ACTION" == uninstall ]]; then
    [[ -f "$STATE/installed" ]] || die 'GermanDactyl ist in diesem Panel nicht installiert.'
    installed=$(cat "$STATE/installed")
    [[ "$installed" == "$VERSION" ]] \
        || die "GermanDactyl wurde für $installed installiert, das Panel ist jetzt $VERSION. Ein Panel-Update hat die Übersetzung bereits ersetzt; es gibt nichts zurückzubauen."
    info 'GermanDactyl wird deinstalliert.'
    countdown
    enter_maintenance
    TRANSACTION=1
    restore_files || die 'Die Originaldateien konnten nicht wiederhergestellt werden.'
    TRANSACTION=0
    restore_locale || warn 'Die vorherige Sprache konnte nicht wiederhergestellt werden.'
    clear_caches || warn 'Der Cache konnte nicht vollständig geleert werden.'
    mapfile -t CHANGED < "$STATE/changed-files.list"
    fix_ownership
    rm -f -- "$STATE/installed" "$STATE/patch.sha256"
    mv -- "$STATE/backup.tar.gz" "$STATE/backup-$(date +%Y%m%d-%H%M%S).tar.gz"
    ok 'GermanDactyl wurde deinstalliert. Das Panel ist wieder im Originalzustand.'
    exit 0
fi

# ---------------------------------------------------------------- Aktualisieren: Vorprüfung

if [[ "$ACTION" == update ]]; then
    [[ -f "$STATE/installed" ]] \
        || die 'GermanDactyl ist in diesem Panel nicht installiert. Bitte zuerst installieren (Menüpunkt 1 bzw. Option -i).'
    installed=$(cat "$STATE/installed")
    [[ "$installed" == "$VERSION" ]] \
        || die "GermanDactyl wurde für Panel $installed installiert, das Panel ist jetzt $VERSION. Nach einem Panel-Update bitte GermanDactyl neu installieren (Menüpunkt 1 bzw. Option -i), nicht aktualisieren."
    [[ -f "$STATE/backup.tar.gz" && -f "$STATE/backup.sha256" && -f "$STATE/added-files.list" && -f "$STATE/original.sha256" ]] \
        || die "Die Sicherung der Originaldateien in $STATE fehlt. Eine Aktualisierung ist so nicht möglich."
    (cd "$STATE" && sha256sum --check --status backup.sha256) \
        || die 'Die Sicherung der Originaldateien ist beschädigt. Es wurde nichts verändert.'
fi

# ---------------------------------------------------------------- Version prüfen

supported=0
for candidate in "${SUPPORTED_VERSIONS[@]}"; do
    [[ "$VERSION" == "$candidate" ]] && supported=1
done
if ((!supported)); then
    [[ "$VERSION" == canary ]] && die 'Panel-Installationen aus dem Git-Quellcode (Version "canary") werden nicht unterstützt. Bitte das offizielle Release installieren.'
    die "Panel-Version $VERSION wird nicht unterstützt. Unterstützt: ${SUPPORTED_VERSIONS[*]}. Bitte das Panel auf eine unterstützte Version aktualisieren."
fi
ok "Panel-Version $VERSION wird unterstützt."

if [[ "$ACTION" != update && -f "$STATE/installed" ]]; then
    installed=$(cat "$STATE/installed")
    if [[ "$installed" == "$VERSION" ]]; then
        ok "GermanDactyl ist für $VERSION bereits installiert. Es wurde nichts verändert."
        info 'Neue Übersetzungen einspielen: Menüpunkt 2 bzw. Option -a.'
        exit 0
    fi
    # Ein Panel-Update hat die übersetzten Dateien überschrieben; der alte Stand ist hinfällig.
    warn "Alte Installation für $installed gefunden (Panel wurde aktualisiert). Sie wird archiviert."
    archive="$STATE/old-$installed-$(date +%Y%m%d-%H%M%S)"
    mkdir -m 700 -- "$archive"
    for file in "$STATE"/*; do
        if [[ -f "$file" && "$file" != "$STATE/lock" && "$file" != "$LOG" ]]; then mv -- "$file" "$archive/"; fi
    done
fi

# ---------------------------------------------------------------- Patch laden

TMP=$(mktemp -d)
PATCH_NAME="v$VERSION.patch"
SCRIPT_DIR=''
if [[ -n "${BASH_SOURCE[0]:-}" && -f "${BASH_SOURCE[0]}" ]]; then
    SCRIPT_DIR=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)
fi
if [[ -n "$SCRIPT_DIR" && -f "$SCRIPT_DIR/patches/$PATCH_NAME" && -f "$SCRIPT_DIR/patches/SHA256SUMS" ]]; then
    info 'Verwende den Patch aus dem lokalen Repository.'
    cp -- "$SCRIPT_DIR/patches/$PATCH_NAME" "$SCRIPT_DIR/patches/SHA256SUMS" "$TMP/"
else
    command -v curl >/dev/null || die 'curl wird zum Herunterladen des Patches benötigt.'
    info "Lade den Patch für $VERSION herunter …"
    curl -fsSL --proto '=https' --tlsv1.2 -o "$TMP/$PATCH_NAME" "$RAW/patches/$PATCH_NAME" \
        || die "Für Version $VERSION ist kein Patch verfügbar ($RAW/patches/$PATCH_NAME)."
    curl -fsSL --proto '=https' --tlsv1.2 -o "$TMP/SHA256SUMS" "$RAW/patches/SHA256SUMS" \
        || die 'Die Prüfsummen (SHA256SUMS) konnten nicht geladen werden.'
fi
PATCH="$TMP/$PATCH_NAME"
[[ "$(head -c 10 "$PATCH")" == 'diff --git' ]] || die 'Die Patch-Datei ist ungültig.'
(cd "$TMP" && awk -v name="$PATCH_NAME" '{ file = $2; sub(/^\*/, "", file) } file == name { print $1 "  " file }' SHA256SUMS | sha256sum --check --status) \
    || die 'Die Prüfsumme des Patches stimmt nicht. Es wurde nichts verändert.'
ok 'Patch geladen und Prüfsumme bestätigt.'
PATCH_SUM=$(sha256sum -- "$PATCH" | cut -d' ' -f1)

mapfile -t CHANGED < <(git apply --numstat "$PATCH" | cut -f3)
mapfile -t ADDED < <(git apply --summary "$PATCH" | sed -nE 's/^ create mode [0-7]+ (.*)$/\1/p')
((${#CHANGED[@]} > 0)) || die 'Der Patch enthält keine Dateien.'
for file in "${CHANGED[@]}"; do validate_path "$file"; done

if [[ "$ACTION" == update ]]; then
    # Muss überhaupt aktualisiert werden? Gleicher Patch wie installiert, oder die Panel-Dateien
    # entsprechen bereits genau dem neuen Patch (Installationen ohne gespeicherte Prüfsumme).
    if [[ -f "$STATE/patch.sha256" && "$(cat "$STATE/patch.sha256")" == "$PATCH_SUM" ]] \
        || git apply --reverse --check "$PATCH" 2>/dev/null; then
        printf '%s\n' "$PATCH_SUM" > "$STATE/patch.sha256"
        ok 'Die Übersetzung ist bereits auf dem neuesten Stand. Eine Aktualisierung ist nicht nötig.'
        exit 0
    fi
    ok 'Eine neuere Übersetzung ist verfügbar.'
else
    if git apply --reverse --check "$PATCH" 2>/dev/null; then
        ok 'Die Übersetzung ist in diesem Panel bereits vorhanden. Es wurde nichts verändert.'
        exit 0
    fi
    if ! git apply --check "$PATCH" 2>> "$LOG"; then
        die 'Der Patch passt nicht zu den Panel-Dateien. Wurden Dateien des Panels verändert (z. B. durch Addons oder Themes)? Es wurde nichts verändert.'
    fi
    ok "Patch passt zum Panel ($((${#CHANGED[@]})) Dateien, davon ${#ADDED[@]} neu)."
fi

# ---------------------------------------------------------------- Build-Voraussetzungen

node_ok() {
    command -v node >/dev/null && command -v npm >/dev/null || return 1
    node -e "const [a,b]=process.versions.node.split('.').map(Number);process.exit(a>$NODE_MAJOR_MIN||(a===$NODE_MAJOR_MIN&&b>=$NODE_MINOR_MIN)?0:1)"
}

if ! node_ok; then
    if [[ "$ACTION" == check ]]; then
        warn "Node.js $NODE_MAJOR_MIN.$NODE_MINOR_MIN oder neuer fehlt; die Installation würde ihn einrichten (nur Debian/Ubuntu)."
    elif command -v apt-get >/dev/null; then
        warn "Node.js $NODE_MAJOR_MIN.$NODE_MINOR_MIN oder neuer wird zum Bauen der Oberfläche benötigt."
        ask "Node.js $NODE_MAJOR_MIN über NodeSource installieren?" || die 'Abgebrochen. Bitte Node.js selbst installieren und den Installer erneut starten.'
        info 'Installiere Node.js …'
        curl -fsSL "https://deb.nodesource.com/setup_${NODE_MAJOR_MIN}.x" | bash - >> "$LOG" 2>&1 || die 'Die NodeSource-Paketquelle konnte nicht eingerichtet werden.'
        apt-get install -y nodejs >> "$LOG" 2>&1 || die 'Node.js konnte nicht installiert werden.'
        node_ok || die 'Node.js wurde installiert, ist aber älter als benötigt.'
    else
        die "Node.js $NODE_MAJOR_MIN.$NODE_MINOR_MIN oder neuer und npm werden benötigt. Bitte selbst installieren."
    fi
fi
node_ok && ok "Node.js $(node --version) gefunden."

memory_mb=$(awk '/^(MemTotal|SwapTotal):/ { sum += $2 } END { print int(sum / 1024) }' /proc/meminfo 2>/dev/null || echo 0)
if ((memory_mb > 0 && memory_mb < 2048)); then
    warn "Nur ${memory_mb} MB Arbeitsspeicher + Swap. Das Bauen der Oberfläche kann fehlschlagen; mindestens 2 GB werden empfohlen."
fi

if [[ "$ACTION" == check ]]; then
    ok 'Prüfung abgeschlossen: GermanDactyl kann installiert werden. Es wurde nichts verändert.'
    exit 0
fi

if [[ "$ACTION" == update ]]; then
    printf '\n'
    warn "${C_BOLD}Wichtig:${C_RESET} \"Aktualisieren\" spielt nur neue Übersetzungen für die gleiche Panel-Version ein."
    warn 'Wurde das Panel selbst aktualisiert (neue Pterodactyl-Version), bitte NICHT aktualisieren,'
    warn 'sondern GermanDactyl neu installieren (Menüpunkt 1 bzw. Option -i).'
    ask "Das Panel ist seit der Installation von GermanDactyl unverändert (Version $VERSION). Fortfahren?" \
        || { info 'Abgebrochen. Es wurde nichts verändert.'; exit 0; }
fi

WANT_BACKUP=0
printf '\n'
info 'Optional kann vorher eine vollständige Sicherung angelegt werden: das ganze Panel-Verzeichnis'
info "und die Panel-Datenbank, gespeichert in $BACKUP_ROOT. Sie lässt sich später mit"
info 'diesem Skript (Menüpunkt 4 bzw. Option -r) wiederherstellen, falls etwas schiefgeht.'
ask_default_yes 'Vollständige Sicherung von Panel-Verzeichnis und Datenbank anlegen?' && WANT_BACKUP=1

if [[ "$ACTION" == update ]]; then
    info "Die Übersetzung für Panel $VERSION wird jetzt aktualisiert."
    info 'Das Panel geht dabei kurz in den Wartungsmodus.'
else
    info "GermanDactyl wird jetzt für Panel $VERSION installiert."
    info 'Das Panel geht dabei kurz in den Wartungsmodus.'
    countdown
fi

if ((WANT_BACKUP)); then
    create_full_backup || die 'Die Sicherung ist fehlgeschlagen. Es wurde nichts installiert und nichts verändert.'
fi

# ---------------------------------------------------------------- Oberfläche getrennt bauen

info 'Baue die deutsche Oberfläche (das dauert einige Minuten) …'
STAGE=$(mktemp -d "$STATE/stage.XXXXXXXX")
tar --exclude='./.git' --exclude='./node_modules' --exclude='./vendor' --exclude='./storage' \
    --exclude='./.env' --exclude='./public/assets' -cf - . | tar -xf - -C "$STAGE"
if [[ "$ACTION" == update ]]; then
    # Im Build-Ordner die Originaldateien wiederherstellen, dann den neuen Patch darauf anwenden.
    while IFS= read -r file; do
        [[ -n "$file" && "$file" != public/assets/* ]] || continue
        validate_path "$file"
        rm -f -- "${STAGE:?}/$file"
    done < "$STATE/added-files.list"
    tar -xzpf "$STATE/backup.tar.gz" -C "$STAGE" --exclude='public/assets/*' 2>> "$LOG" \
        || die 'Die Originaldateien konnten nicht gelesen werden. Es wurde nichts verändert.'
    (cd "$STAGE" && GIT_CEILING_DIRECTORIES="$STATE" git apply --check "$PATCH") 2>> "$LOG" \
        || die 'Die neue Übersetzung passt nicht zu den Original-Dateien des Panels. Es wurde nichts verändert.'
    ok "Neuer Patch passt zum Panel ($((${#CHANGED[@]})) Dateien, davon ${#ADDED[@]} neu)."
fi
(
    cd "$STAGE"
    export GIT_CEILING_DIRECTORIES="$STATE"
    git apply "$PATCH"
    npm ci --no-audit --no-fund
    npm run build:production
    test -s public/assets/manifest.json
) >> "$LOG" 2>&1 || die 'Das Bauen der Oberfläche ist fehlgeschlagen. Das Panel wurde nicht verändert.'
ok 'Oberfläche erfolgreich gebaut.'
# Der neue Build (Vite leert public/assets nicht) überschreibt oder ergänzt nur einzelne Dateien.
# Extension-Dateien unter public/assets/extensions werden nie angefasst.
mapfile -t BUILT < <(cd "$STAGE" && find public/assets -type f | LC_ALL=C sort)

# ---------------------------------------------------------------- Sichern

backup_originals() {
local file directory
info 'Sichere die Originaldateien …'
git apply --check "$PATCH" 2>> "$LOG" || die 'Die Panel-Dateien haben sich während des Builds geändert. Es wurde nichts verändert.'
: > "$STATE/backup-files.list"
: > "$STATE/added-files.list"
for file in "${ADDED[@]}"; do printf '%s\n' "$file" >> "$STATE/added-files.list"; done
for file in "${CHANGED[@]}" "${BUILT[@]}"; do
    if [[ -f "$file" ]]; then
        printf '%s\n' "$file" >> "$STATE/backup-files.list"
    elif [[ "$file" == public/assets/* ]]; then
        printf '%s\n' "$file" >> "$STATE/added-files.list"
    fi
done
LC_ALL=C sort -u "$STATE/backup-files.list" -o "$STATE/backup-files.list"
LC_ALL=C sort -u "$STATE/added-files.list" -o "$STATE/added-files.list"
tar -czpf "$STATE/backup.tar.gz" -T "$STATE/backup-files.list"
(cd "$STATE" && sha256sum backup.tar.gz > backup.sha256)
while IFS= read -r file; do sha256sum -- "$file"; done < "$STATE/backup-files.list" > "$STATE/original.sha256"
printf '%s\n' "${CHANGED[@]}" > "$STATE/changed-files.list"
: > "$STATE/added-directories.list"
while IFS= read -r file; do
    directory=$(dirname -- "$file")
    while [[ ! -d "$directory" && "$directory" != . ]]; do
        printf '%s\n' "$directory" >> "$STATE/added-directories.list"
        directory=$(dirname -- "$directory")
    done
done < "$STATE/added-files.list"
LC_ALL=C sort -ru "$STATE/added-directories.list" -o "$STATE/added-directories.list"
ok "Sicherung erstellt: $STATE/backup.tar.gz"
}

# ---------------------------------------------------------------- Installieren

# $1 = 1: zusätzlich die Panel-Sprache auf Deutsch stellen (nur bei der Erstinstallation).
apply_translation() {
    git apply "$PATCH"
    mkdir -p public/assets
    cp -a "$STAGE/public/assets/." public/assets/
    if (($1)); then
        LOCALE_CHANGED=1
        set_german_locale || warn 'Die Sprache konnte nicht automatisch umgestellt werden. Du kannst sie unter Administration → Einstellungen ändern.'
    fi
    clear_caches
    fix_ownership
    printf '%s\n' "$VERSION" > "$STATE/installed"
    printf '%s\n' "$PATCH_SUM" > "$STATE/patch.sha256"
}

if [[ "$ACTION" == update ]]; then
    info 'Sichere den aktuellen Stand der Übersetzung …'
    prepare_update_rollback
    enter_maintenance
    UPDATE_TRANSACTION=1
    info 'Entferne die alte Übersetzung …'
    restore_files || die 'Die alte Übersetzung konnte nicht entfernt werden.'
    archive="$STATE/old-update-$(date +%Y%m%d-%H%M%S)"
    mkdir -m 700 -- "$archive"
    for name in "${STATE_FILES[@]}"; do
        if [[ -f "$STATE/$name" ]]; then cp -a -- "$STATE/$name" "$archive/"; fi
    done
    UPDATE_ARCHIVE=$archive
    backup_originals
    info 'Spiele die neue Übersetzung ein …'
    apply_translation 0
    UPDATE_TRANSACTION=0
    rm -rf -- "${UPDATE_ARCHIVE:?}"
    remove_update_rollback
    if ((OUR_MAINTENANCE)); then php artisan up --no-interaction >> "$LOG" 2>&1; OUR_MAINTENANCE=0; fi

    printf '\n'
    ok "${C_BOLD}GermanDactyl wurde erfolgreich aktualisiert.${C_RESET}"
    info 'Lade das Panel im Browser neu (ggf. mit Strg+F5).'
    if [[ -n "$FULL_BACKUP" ]]; then info "Vollständige Sicherung: $FULL_BACKUP (wiederherstellen mit Option -r)"; fi
    exit 0
fi

backup_originals
enter_maintenance
TRANSACTION=1
apply_translation 1
TRANSACTION=0
if ((OUR_MAINTENANCE)); then php artisan up --no-interaction >> "$LOG" 2>&1; OUR_MAINTENANCE=0; fi

printf '\n'
ok "${C_BOLD}GermanDactyl wurde erfolgreich installiert.${C_RESET}"
info 'Lade das Panel im Browser neu (ggf. mit Strg+F5).'
[[ -n "$FULL_BACKUP" ]] && info "Vollständige Sicherung: $FULL_BACKUP (wiederherstellen mit Option -r)"
info "Aktualisieren:  curl -fsSL $RAW/install.sh | sudo bash -s -- -a"
info "Deinstallieren: curl -fsSL $RAW/install.sh | sudo bash -s -- -u"
