#!/usr/bin/env bash
# GermanDactyl V2 – deutsche Übersetzung für Pterodactyl Panel v2 (Beta)
#
#   curl -fsSL https://raw.githubusercontent.com/DasEric/GermanDactyl-V2/main/install.sh | sudo bash -s --
#
# Optionen:
#   -d <pfad>   Panel-Verzeichnis (Standard: /var/www/pterodactyl)
#   -u          GermanDactyl deinstallieren (Originaldateien und Sprache wiederherstellen)
#   -c          Nur prüfen, nichts ändern
#   -y          Keine Rückfragen und kein Countdown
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
ACTION=install
ASSUME_YES=0

TMP=
STAGE=
TRANSACTION=0
OUR_MAINTENANCE=0
CONFIG_WAS_CACHED=0
LOCALE_CHANGED=0
CHANGED=()
ADDED=()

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

Installation:
  curl -fsSL ${RAW}/install.sh | sudo bash -s --

Optionen:
  -d <pfad>   Panel-Verzeichnis (Standard: /var/www/pterodactyl)
  -u          Deinstallieren: Originaldateien und vorherige Sprache wiederherstellen
  -c          Nur prüfen, ob die Übersetzung installiert werden kann
  -y          Keine Rückfragen und kein Countdown
  -h          Diese Hilfe

Unterstützte Panel-Versionen: ${SUPPORTED_VERSIONS[*]}
HELP
}

while getopts ':d:ucyh' option; do
    case "$option" in
        d) PANEL=$OPTARG ;;
        u) ACTION=uninstall ;;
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

finish() {
    local status=$?
    trap - EXIT INT TERM
    if ((TRANSACTION)); then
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
    ((status == 0)) || warn "Details stehen im Protokoll: $LOG"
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
    rm -f -- "$STATE/installed"
    mv -- "$STATE/backup.tar.gz" "$STATE/backup-$(date +%Y%m%d-%H%M%S).tar.gz"
    ok 'GermanDactyl wurde deinstalliert. Das Panel ist wieder im Originalzustand.'
    exit 0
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

if [[ -f "$STATE/installed" ]]; then
    installed=$(cat "$STATE/installed")
    if [[ "$installed" == "$VERSION" ]]; then
        ok "GermanDactyl ist für $VERSION bereits installiert. Es wurde nichts verändert."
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

mapfile -t CHANGED < <(git apply --numstat "$PATCH" | cut -f3)
mapfile -t ADDED < <(git apply --summary "$PATCH" | sed -nE 's/^ create mode [0-7]+ (.*)$/\1/p')
((${#CHANGED[@]} > 0)) || die 'Der Patch enthält keine Dateien.'
for file in "${CHANGED[@]}"; do validate_path "$file"; done

if git apply --reverse --check "$PATCH" 2>/dev/null; then
    ok 'Die Übersetzung ist in diesem Panel bereits vorhanden. Es wurde nichts verändert.'
    exit 0
fi
if ! git apply --check "$PATCH" 2>> "$LOG"; then
    die 'Der Patch passt nicht zu den Panel-Dateien. Wurden Dateien des Panels verändert (z. B. durch Addons oder Themes)? Es wurde nichts verändert.'
fi
ok "Patch passt zum Panel ($((${#CHANGED[@]})) Dateien, davon ${#ADDED[@]} neu)."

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

info "GermanDactyl wird jetzt für Panel $VERSION installiert."
info 'Das Panel geht dabei kurz in den Wartungsmodus.'
countdown

# ---------------------------------------------------------------- Oberfläche getrennt bauen

info 'Baue die deutsche Oberfläche (das dauert einige Minuten) …'
STAGE=$(mktemp -d "$STATE/stage.XXXXXXXX")
tar --exclude='./.git' --exclude='./node_modules' --exclude='./vendor' --exclude='./storage' \
    --exclude='./.env' --exclude='./public/assets' -cf - . | tar -xf - -C "$STAGE"
(
    cd "$STAGE"
    export GIT_CEILING_DIRECTORIES="$STATE"
    git apply "$PATCH"
    npm ci --no-audit --no-fund
    npm run build:production
    test -s public/assets/manifest.json
) >> "$LOG" 2>&1 || die 'Das Bauen der Oberfläche ist fehlgeschlagen. Das Panel wurde nicht verändert.'
ok 'Oberfläche erfolgreich gebaut.'

# ---------------------------------------------------------------- Sichern

info 'Sichere die Originaldateien …'
git apply --check "$PATCH" 2>> "$LOG" || die 'Die Panel-Dateien haben sich während des Builds geändert. Es wurde nichts verändert.'
: > "$STATE/backup-files.list"
# Der neue Build (Vite leert public/assets nicht) überschreibt oder ergänzt nur einzelne Dateien.
# Extension-Dateien unter public/assets/extensions werden nie angefasst.
mapfile -t BUILT < <(cd "$STAGE" && find public/assets -type f | LC_ALL=C sort)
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

# ---------------------------------------------------------------- Installieren

enter_maintenance
TRANSACTION=1
git apply "$PATCH"
mkdir -p public/assets
cp -a "$STAGE/public/assets/." public/assets/
LOCALE_CHANGED=1
set_german_locale || warn 'Die Sprache konnte nicht automatisch umgestellt werden. Du kannst sie unter Administration → Einstellungen ändern.'
clear_caches
fix_ownership
printf '%s\n' "$VERSION" > "$STATE/installed"
TRANSACTION=0
if ((OUR_MAINTENANCE)); then php artisan up --no-interaction >> "$LOG" 2>&1; OUR_MAINTENANCE=0; fi

printf '\n'
ok "${C_BOLD}GermanDactyl wurde erfolgreich installiert.${C_RESET}"
info 'Lade das Panel im Browser neu (ggf. mit Strg+F5).'
info "Deinstallieren: curl -fsSL $RAW/install.sh | sudo bash -s -- -u"
