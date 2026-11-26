# GermanDactyl V2

[English](README_EN.md) | **Deutsch**

Deutsche Übersetzung für das **Pterodactyl Panel v2** (aktuell die Beta-Versionen).

GermanDactyl V2 übersetzt das komplette Panel ins Deutsche: die Anmeldeseiten, das Dashboard, dein Konto, alle Serverseiten (Konsole, Dateien, Datenbanken, Zeitpläne, Benutzer, Sicherungen, Netzwerk, Startparameter, Einstellungen), den gesamten Administrationsbereich, Fehler- und Prüfmeldungen, die E-Mails, die das Panel verschickt, und die Admin-Befehle auf der Kommandozeile.

Es funktioniert wie das [originale GermanDactyl](https://github.com/pavl21/GermanDactyl) für Panel v1: Du führst einen Befehl aus und wählst im Menü, ob du installieren, deinstallieren oder eine Sicherung wiederherstellen möchtest. Bei der Installation prüft der Installer deine Panel-Version, bietet eine vollständige Sicherung von Panel-Verzeichnis und Datenbank an, spielt die Übersetzung ein und baut die Weboberfläche neu.

> **Dies ist kein offizielles Pterodactyl-Projekt.** Pterodactyl v2 befindet sich noch in der Beta-Phase. Teste die Übersetzung möglichst zuerst auf einem Testpanel, bevor du sie auf einem Produktivsystem einsetzt, und lege eigene Sicherungen an.

## Unterstützte Versionen

| Panel-Version | Unterstützt |
|---|---|
| **2.0.0-beta.3** | ✅ Ja |
| 2.0.0-beta.2 und älter | ❌ Nein – bitte zuerst das Panel aktualisieren |
| 1.x | ❌ Nein – nutze das [originale GermanDactyl](https://github.com/pavl21/GermanDactyl) |

Der Installer liest die Version aus deinem Panel aus und bricht bei jeder Version ab, die nicht in der Tabelle steht. Panels, die direkt aus dem Git-Quellcode installiert wurden (Version `canary`), werden nicht unterstützt.

## Voraussetzungen

- Ein funktionierendes **Pterodactyl Panel 2.0.0-beta.3**, installiert aus dem offiziellen Release.
- Eine normale Installation (kein Docker). Beim offiziellen Docker-Image liegen die Panel-Dateien im Image – die Übersetzung ginge verloren, sobald der Container neu erstellt wird.
- **Root-Rechte** auf dem Server (`sudo`).
- **Node.js 22.12 oder neuer** und npm, um die Weboberfläche neu zu bauen. Unter Debian und Ubuntu bietet der Installer an, Node.js 22 automatisch zu installieren.
- `git`, `curl` und `tar` (auf den meisten Servern bereits vorhanden).
- Für die optionale vollständige Sicherung: `mysqldump` bzw. `mariadb-dump` (Paket `mysql-client` oder `mariadb-client`, auf Panel-Servern meist vorhanden) und genug freier Speicher in `/var/backups`.
- Etwa **2 GB Arbeitsspeicher** (RAM + Swap) für den Build.
- Unveränderte Panel-Dateien. Addons oder Themes, die Quelldateien des Panels verändern, können verhindern, dass die Übersetzung passt – der Installer bricht dann ab, ohne etwas zu verändern.

## Installation

Führe auf deinem Panel-Server aus:

```bash
curl -fsSL https://raw.githubusercontent.com/DasEric/GermanDactyl-V2/main/install.sh | sudo bash -s --
```

Es erscheint ein Menü:

```
  1) Übersetzung installieren
  2) Übersetzung aktualisieren
  3) Übersetzung deinstallieren
  4) Sicherung (Panel-Verzeichnis + Datenbank) wiederherstellen
  5) Nur prüfen, ob die Übersetzung installiert werden kann
  0) Abbrechen
```

Wähle **1**. Bevor etwas verändert wird, fragt der Installer, ob er eine vollständige Sicherung anlegen soll (siehe [Sicherung und Wiederherstellung](#sicherung-und-wiederherstellung)). Die Antwort **Ja** wird empfohlen.

Liegt dein Panel nicht unter `/var/www/pterodactyl`, gib den Pfad mit `-d` an:

```bash
curl -fsSL https://raw.githubusercontent.com/DasEric/GermanDactyl-V2/main/install.sh | sudo bash -s -- -d /pfad/zum/panel
```

Das macht der Installer:

1. Prüft, ob er als root läuft und ob im Ordner ein Panel liegt.
2. Liest die Panel-Version aus und bricht ab, wenn sie nicht unterstützt wird.
3. Lädt den Übersetzungs-Patch herunter und prüft dessen SHA-256-Prüfsumme.
4. Prüft, ob der Patch exakt zu deinen Panel-Dateien passt (sonst wird nichts verändert).
5. Installiert bei Bedarf Node.js (fragt vorher nach).
6. Legt auf Wunsch eine vollständige Sicherung von Panel-Verzeichnis und Datenbank an.
7. Baut die deutsche Weboberfläche in einem separaten, temporären Ordner – dein laufendes Panel bleibt währenddessen unberührt.
8. Sichert zusätzlich jede Datei, die er ändern wird, in `storage/germandactyl/backup.tar.gz` innerhalb deines Panel-Ordners.
9. Schaltet das Panel für einige Sekunden in den Wartungsmodus, spielt die Übersetzung ein und kopiert die neue Oberfläche hinein.
10. Stellt Deutsch als Standardsprache des Panels ein und stellt alle Benutzer, die Englisch verwenden, auf Deutsch um.
11. Leert die Caches, setzt die Dateibesitzer, startet die Queue-Worker neu und beendet den Wartungsmodus.

Geht nach dem Anlegen der Sicherung etwas schief, stellt der Installer die Originaldateien automatisch wieder her.

Lade danach das Panel im Browser neu (falls noch Englisch angezeigt wird: `Strg` + `F5`).

### Optionen des Installers

Statt des Menüs kannst du die Aktion auch direkt als Option angeben:

| Option | Bedeutung |
|---|---|
| `-i` | Übersetzung installieren (fragt nach der Sicherung) |
| `-a` | Übersetzung aktualisieren (neue Übersetzungen einspielen, gleiche Panel-Version) |
| `-u` | Übersetzung deinstallieren |
| `-r` | Vollständige Sicherung wiederherstellen |
| `-c` | Nur prüfen, ob die Übersetzung installiert werden kann – nichts verändern |
| `-d <pfad>` | Panel-Ordner (Standard: `/var/www/pterodactyl`) |
| `-y` | Keine Rückfragen und kein 10-Sekunden-Countdown (bei `-i` wird die Sicherung angelegt, bei `-r` die neueste Sicherung verwendet) |
| `-h` | Hilfe anzeigen |

Beispiel – erst prüfen, dann installieren:

```bash
curl -fsSL https://raw.githubusercontent.com/DasEric/GermanDactyl-V2/main/install.sh | sudo bash -s -- -c
```

Jeder Durchlauf wird in `storage/germandactyl/install.log` innerhalb deines Panel-Ordners protokolliert.

## Sprache

Nach der Installation ist Deutsch die Standardsprache des Panels – für Gäste auf der Anmeldeseite und für E-Mails.

- Benutzer, die **Englisch** eingestellt hatten, werden bei der Installation einmalig auf **Deutsch** umgestellt.
- Jeder Benutzer kann seine Sprache weiterhin selbst unter **Konto → Sprache** ändern.
- Admins können die Standardsprache unter **Administration → Einstellungen → Allgemein** ändern.

E-Mails werden in der Sprache des jeweiligen Empfängers verschickt.

## Sicherung und Wiederherstellung

Bei der Installation fragt der Installer:

```
Vollständige Sicherung von Panel-Verzeichnis und Datenbank anlegen? [J/n]
```

Mit **Ja** (oder einfach `Enter`) sichert er, bevor irgendetwas verändert wird:

- das komplette Panel-Verzeichnis inklusive `.env` (ohne `node_modules`) und
- die komplette Panel-Datenbank.

Die Sicherung wird in einem eigenen Ordner gespeichert, z. B.:

```
/var/backups/germandactyl/backup-2.0.0-beta.3-20261126-153000/
├── panel.tar.gz       # Panel-Verzeichnis
├── database.sql.gz    # Datenbank
├── info.txt           # Panel-Pfad, Version, Datum, Datenbankname
└── SHA256SUMS         # Prüfsummen
```

Der Ordner ist nur für root lesbar, denn er enthält die `.env` mit deinen Zugangsdaten. Schlägt die Sicherung fehl, bricht der Installer ab, ohne etwas zu verändern.

**Wiederherstellen**, falls etwas schiefgeht – Menüpunkt **4** oder:

```bash
curl -fsSL https://raw.githubusercontent.com/DasEric/GermanDactyl-V2/main/install.sh | sudo bash -s -- -r
```

Der Installer zeigt alle vorhandenen Sicherungen an, du wählst eine aus und bestätigst. Dann:

1. wird die Prüfsumme der Sicherung kontrolliert,
2. wird das aktuelle Panel-Verzeichnis zur Seite gelegt (`…/pterodactyl.vor-wiederherstellung-<datum>`),
3. wird das gesicherte Panel-Verzeichnis zurückgespielt,
4. wird die Datenbank auf den gesicherten Stand zurückgesetzt,
5. werden Caches geleert und die Queue-Worker neu gestartet,
6. wirst du gefragt, ob der zur Seite gelegte alte Stand gelöscht werden soll.

> **Achtung:** Beim Wiederherstellen gehen alle Änderungen seit der Sicherung verloren – auch neue Server, Benutzer und Einstellungen. Die Dateien deiner Gameserver auf den Wings-Nodes sind davon nicht betroffen.

Alte Sicherungen löschst du bei Bedarf einfach selbst aus `/var/backups/germandactyl/`.

## Übersetzung aktualisieren

Gibt es neue oder verbesserte Übersetzungen für deine Panel-Version, spielst du sie mit Menüpunkt **2** ein oder:

```bash
curl -fsSL https://raw.githubusercontent.com/DasEric/GermanDactyl-V2/main/install.sh | sudo bash -s -- -a
```

Der Installer prüft zuerst, ob überhaupt eine neuere Übersetzung vorliegt – wenn nicht, wird nichts verändert. Andernfalls baut er die neue Oberfläche wieder in einem separaten Ordner, tauscht dann die alte gegen die neue Übersetzung aus und behält deine Spracheinstellungen bei. Schlägt dabei etwas fehl, wird automatisch der vorherige Stand der Übersetzung wiederhergestellt.

> **Wichtig:** „Aktualisieren“ ist nur für neue Übersetzungen bei **gleicher** Panel-Version gedacht. Hast du das Panel selbst aktualisiert (neue Pterodactyl-Version), installiere GermanDactyl neu (Menüpunkt **1**) – siehe [Panel aktualisieren](#panel-aktualisieren). Der Installer erkennt das auch selbst und bricht die Aktualisierung dann ab.

## Deinstallation

Menüpunkt **3** oder:

```bash
curl -fsSL https://raw.githubusercontent.com/DasEric/GermanDactyl-V2/main/install.sh | sudo bash -s -- -u
```

Dabei werden die originalen Panel-Dateien und die Weboberfläche aus der Sicherung wiederhergestellt und die Standardsprache auf den vorherigen Wert zurückgesetzt. Nur die Benutzer, die der Installer auf Deutsch umgestellt hat, werden wieder auf Englisch gestellt.

## Panel aktualisieren

Wenn eine neue Pterodactyl-Version erscheint:

1. Aktualisiere dein Panel wie in der Pterodactyl-Dokumentation beschrieben. Das Update ersetzt die Panel-Dateien und entfernt damit auch die Übersetzung.
2. Starte den Installer erneut und wähle **Installieren** (Menüpunkt 1, nicht „Aktualisieren“). Wird die neue Version unterstützt, installiert er die passende Übersetzung. Wird sie noch nicht unterstützt, läuft dein Panel weiter auf Englisch, bis eine neue GermanDactyl-Version erscheint.

Vor einem Panel-Update musst du GermanDactyl nicht deinstallieren.

## Fehlerbehebung

| Meldung | Lösung |
|---|---|
| `Panel-Version … wird nicht unterstützt` | Deine Panel-Version wird nicht unterstützt. Aktualisiere das Panel auf eine unterstützte Version (siehe Tabelle oben). |
| `Der Patch passt nicht zu den Panel-Dateien` | Einige Panel-Dateien wurden verändert, meist durch ein Addon oder Theme, das den Quellcode bearbeitet. Entferne diese Änderungen oder spiele die Panel-Dateien neu ein und versuche es erneut. |
| `Das Bauen der Oberfläche ist fehlgeschlagen` | Meist zu wenig Arbeitsspeicher oder eine zu alte Node.js-Version. Sieh in `storage/germandactyl/install.log` nach, lege Swap an oder aktualisiere Node.js und starte den Installer erneut. Dein Panel wurde nicht verändert. |
| `Es läuft bereits eine andere GermanDactyl-Installation` | Warte, bis der andere Durchlauf beendet ist. |
| `mysqldump bzw. mariadb-dump wurde nicht gefunden` | Installiere den Datenbank-Client (`apt install mariadb-client` bzw. `mysql-client`) oder installiere ohne Sicherung. |
| `Die Sicherung ist fehlgeschlagen` | Meist zu wenig Speicherplatz oder fehlende Datenbankrechte. Details stehen in `storage/germandactyl/install.log`. Es wurde nichts installiert. |
| Nach dem Installieren funktioniert etwas nicht | Erst deinstallieren (Menüpunkt 3). Hilft das nicht, die vollständige Sicherung wiederherstellen (Menüpunkt 4). |
| Das Panel ist immer noch englisch | Lade die Seite mit `Strg` + `F5` neu. Prüfe, ob in deinem Konto unter **Konto** Deutsch als Sprache eingestellt ist. |

## Was übersetzt wird – und was nicht

Übersetzt: alle Seiten und Dialoge des Panels, Benachrichtigungen, Prüf- und Fehlermeldungen, Einträge im Aktivitätsprotokoll, die sechs E-Mails des Panels (Konto erstellt, zu einem Server hinzugefügt / von einem Server entfernt, Passwort zurücksetzen, Server installiert, Test-E-Mail) sowie die Admin-Befehle auf der Kommandozeile.

Bewusst **nicht** übersetzt:

- Alles, was du oder deine Benutzer eingegeben haben (Servernamen, Beschreibungen, Dateiinhalte, Egg-Namen und -Variablen, …).
- Die Konsolenausgabe des Gameservers – sie stammt vom Gameserver selbst.
- Meldungen von Wings und anderen externen Diensten; sie werden so angezeigt, wie sie ankommen.
- Extensions und Themes von Drittanbietern – sie bringen ihre eigenen Texte mit.
- Technische Diagnosen für Extension-Entwickler (Manifest-Prüfungen und die Entwicklerbefehle `p:extensions:*`), API-Feldnamen und Fehlercodes.

## Für Entwickler

Die Übersetzung ist ein geprüfter, versionsgebundener Patch (`patches/v<version>.patch`), der von Hand aus dem Originalquellcode erstellt wurde – Übersetzungen werden nicht automatisch erzeugt. Englische Texte behalten exakt ihren Originalwortlaut, sodass sich das Panel bei Auswahl von Englisch unverändert verhält.

- `patches/` – ein Patch pro unterstützter Panel-Version sowie `SHA256SUMS`.
- `install.sh` – der Installer. Wird er aus einem lokalen Klon gestartet, verwendet er den Patch aus `patches/`, statt ihn herunterzuladen.

Frontend-Texte verwenden `localeText` / `useLocaleText` (ein englisch-deutsches Textpaar). Der Patch fügt diese Hilfsfunktionen der gemeinsamen SDK-Laufzeit des Panels hinzu, damit übersetzte Ansichten auch dann funktionieren, wenn ein Theme sie überschreibt.

## Danksagung und Lizenz

Basiert auf dem [Pterodactyl Panel](https://github.com/pterodactyl/panel) und inspiriert von [GermanDactyl](https://github.com/pavl21/GermanDactyl) von pavl21. Dies ist ein unabhängiges Übersetzungsprojekt und keine offizielle Pterodactyl-Veröffentlichung. Pterodactyl® ist eine eingetragene Marke von Dane Everitt.

GermanDactyl V2 steht unter der MIT-Lizenz – siehe [LICENSE.md](LICENSE.md). Der Patch enthält geänderte Teile des Pterodactyl-Quellcodes; dafür gelten weiterhin der Urheberrechtshinweis und die MIT-Lizenz von Pterodactyl, die ebenfalls in [LICENSE.md](LICENSE.md) enthalten sind.
