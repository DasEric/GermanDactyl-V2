# GermanDactyl V2 – Umsetzungsplan

Stand: 26. November 2026. Zielversion: Pterodactyl Panel **v2.0.0-beta.3**.

> **Stand 26. November 2026 (Umstieg auf beta.3):**
> - Unterstützt wird nur noch **v2.0.0-beta.3** (`patches/v2.0.0-beta.3.patch` + `patches/SHA256SUMS`). Der beta.2-Stand wurde per 3-Wege-Merge auf beta.3 übertragen (Arbeitskopie `.work/panel-beta3`, Branch `codex/translation-beta3`); die in beta.3 neu hinzugekommenen Texte (Avatare, Logo-Upload, Passwortgenerator, Startbefehl kopieren, Upload-Limit) sind übersetzt.
> - Der Installer arbeitet jetzt wie GermanDactyl V1: Einzeiler `curl … | sudo bash -s --`, Optionen `-d/-u/-c/-y/-h`, deutsche Ausgaben, Versionserkennung aus `config/app.php`, Patch-Download mit SHA-256-Prüfung, Build in getrenntem Ordner, Sicherung, automatischer Rückbau bei Fehlern, Deinstallation mit `-u`. Wie V1 stellt er die Panel-Standardsprache und alle englischen Benutzer auf Deutsch um (die Deinstallation stellt genau diese wieder zurück).
> - `ROLLBACK.sh`, `manifests/` und `release.sha256` entfallen; ihre Aufgaben übernimmt `install.sh -u` bzw. `SHA256SUMS`. Ein `--allow-incomplete`-Schalter existiert nicht mehr.
> - Zusätzlich übersetzt: Server-Suche, WebSocket-/Konsolen-Statusmeldungen, Datei-Upload- und Archivmeldungen, Zugriffsfehler, Extension-Installationsfehler, Upload-Prüfungen für Bilder sowie die Admin-Konsolenbefehle (`p:environment:*`, `p:node:make`, `p:upgrade` u. a.). Bewusst englisch bleiben Entwicklerdiagnosen für Extension-Manifeste und `p:extensions:*`-Entwicklerbefehle.
> - Die unten folgenden Abschnitte dokumentieren den ursprünglichen Planungsstand (beta.2).

> **Aktualisierte Architekturentscheidung:** Auf ausdrücklichen Wunsch wird das Projekt wie GermanDactyl V1 als versionsgebundener Panel-Patch mit Installationsskript umgesetzt. Die Extension wird zurückgestellt. Alle unten genannten Extension-spezifischen Umsetzungsschritte sind dadurch ersetzt: Der Panel-Code wird direkt von Hand internationalisiert, als geprüfter Patch ausgeliefert und durch einen Installer mit Backup, Versionsprüfung, Build und Rückbau installiert. Ein Skript zum automatischen Erzeugen von Übersetzungen wird weiterhin nicht erstellt. Die Anforderungen an Vollständigkeit, E-Mails, Tests und englische Dokumentation bleiben bestehen.

## 1. Auftrag und aktueller Stand

Ziel ist eine vollständige deutsche Übersetzung des Panels einschließlich Administration, Benutzeroberfläche, Fehlermeldungen und sämtlicher vom Panel versandter E-Mails. Das Ergebnis soll verständlich dokumentiert und für eine spätere Veröffentlichung auf GitHub vorbereitet werden.

- Projektziel: `C:\Users\Eric\Desktop\GermanDactyl-V2`.
- Bisheriges Projekt: `C:\Users\Eric\Documents\GitHub\GermanDactyl`.
- Unveränderte V2-Referenz: `C:\Users\Eric\Desktop\panel-2.0.0-beta.2`.
- Die Planung ist abgeschlossen; die Umsetzung als Panel-Patch läuft. Eine Extension wird vorerst nicht gebaut.
- Der aktuelle Umsetzungs- und Prüfstand steht in `COVERAGE.md` und `VERIFICATION.txt`; die folgenden Befunde dokumentieren auch den ursprünglichen Planungsstand.
- Der ausdrücklich nachträglich gewünschte Installer wendet einen von Hand entwickelten Patch an und baut das Panel. Es entstehen keine Skripte zum automatischen Übersetzen oder pauschalen Ersetzen von Texten. Reguläre Build-Werkzeuge und Tests prüfen die manuellen Änderungen.

## 2. Bereits geprüfte Befunde

### 2.1 Das V1-Projekt dient als sprachliche Referenz, nicht als technische Vorlage

GermanDactyl V1 arbeitet mit versionsgebundenen Patches, deutschen Sprachdateien und direkten Änderungen an Panel-Dateien. Der vorhandene Installer baut das Panel anschließend neu. Für V2 werden weder dieser Installer noch der V1-Patch übernommen. Bestehende Übersetzungen werden nur nach Prüfung der neuen Bedeutung wiederverwendet. Das bisherige Glossar und die Du-Ansprache sind eine gute Ausgangsbasis.

### 2.2 V2 enthält bereits das Extension-System

Das lokale Panel enthält PHP-Provider, Manifestprüfung, Frontend-SDK, Übersetzungsunterstützung und den Pakettyp `.pteroext`. Eine zusätzliche V1-Erweiterungsplattform ist dafür nicht erforderlich. Die offizielle Einführung beschreibt das grundsätzliche Modell aus PHP-Backend und React-Frontend: [Building Extensions](https://docs.pterodactyl.io/v2/extensions/building).

### 2.3 Die Versionsdetails sind wichtig

- Die lokale SDK-Paketversion lautet `2.0.0-beta.6`; die Panel-Zielversion bleibt `v2.0.0-beta.2`.
- Die lokale Schnittstelle verwendet `ui.views` und `views.override`.
- Die aktuell geprüfte Web-Anleitung zeigt teilweise noch `ui.components` und `components.replace` sowie andere SDK-Beispielversionen. Deshalb bestimmt der Release-Code die konkrete Implementierung, nicht ein blind kopiertes Beispiel.
- Die lokale Panel-Konfiguration enthält `canary`, das für die Extension-Prüfung als `2.0.0-dev` behandelt wird. Eine unterstützte Release-Version und ein Entwicklungscheckout müssen bei den Kompatibilitätstests auseinandergehalten werden.
- Die lokale SDK-Paketdatei und die App-Konfiguration wurden jeweils mit den entsprechenden Dateien des offiziellen GitHub-Tags verglichen. Beide stimmen nach Normalisierung der Zeilenenden überein. Das ist kein vollständiger Abgleich des gesamten Quellbaums.

Quellen: [Release](https://github.com/pterodactyl/panel/releases/tag/v2.0.0-beta.2), [SDK des Tags](https://github.com/pterodactyl/panel/blob/v2.0.0-beta.2/packages/sdk/package.json), [SDK-Schnittstelle des Tags](https://github.com/pterodactyl/panel/blob/v2.0.0-beta.2/packages/sdk/types/sdk/index.d.ts), [Extension-Konfiguration des Tags](https://github.com/pterodactyl/panel/blob/v2.0.0-beta.2/config/extensions.php).

### 2.4 Eine Sprachdatei allein reicht nicht

- Die vorhandenen englischen Sprachdateien umfassen 14 PHP-Dateien. Das ist kein vollständiger Katalog aller sichtbaren Texte.
- Weitere Texte stehen direkt in React-Ansichten, Formularprüfungen, Navigation, API-Hooks, Meldungen und PHP-Klassen.
- Als Größenindikator wurden 98 Admin-TSX-Dateien und 99 TSX-Dateien der klassischen Views gefunden, jeweils ohne Dateien mit `.spec.` im Namen. Diese Zahlen sind weder eine Übersetzungsmenge noch ein Abdeckungsnachweis.
- Der SDK-View-Katalog umfasst 77 Einträge. Er enthält das Admin-Layout, aber keine entsprechend vollständige Sammlung einzelner Admin-Seiten. Viele Admin-Seiten werden direkt als Komponenten geroutet.
- `loadExtensionTranslations()` registriert einen eigenen Extension-Namensraum. Dadurch werden bestehende Core-Texte nicht automatisch ersetzt. Siehe [Frontend Translations](https://docs.pterodactyl.io/v2/extensions/data-and-styling#frontend-translations).
- Die verfügbare Sprachauswahl wird derzeit aus den Sprachverzeichnissen im Panel ermittelt. Ein deutscher Sprachordner ausschließlich innerhalb der Extension wird dort nicht automatisch berücksichtigt.
- Die Benutzerklasse hat standardmäßig `en`; HTTP-Anfragen berücksichtigen die Benutzersprache. Daraus folgt noch keine korrekte Sprachwahl für Hintergrund-E-Mails.
- Die sechs Notification-Klassen enthalten englische Inhalte direkt im PHP-Code. Zusätzlich enthalten die vorhandenen HTML- und Klartextvorlagen englische Standardformulierungen. Welcher Renderer beim tatsächlichen Versand verwendet wird, wird gesondert geprüft.

Wichtige lokale Prüfpunkte:

- `C:\Users\Eric\Desktop\panel-2.0.0-beta.2\app\Traits\Helpers\AvailableLanguages.php`
- `C:\Users\Eric\Desktop\panel-2.0.0-beta.2\app\Extensions\ExtensionProvider.php`
- `C:\Users\Eric\Desktop\panel-2.0.0-beta.2\resources\scripts\router\routeTree.ts`
- `C:\Users\Eric\Desktop\panel-2.0.0-beta.2\resources\scripts\views\auth\login.ts`
- `C:\Users\Eric\Desktop\panel-2.0.0-beta.2\resources\scripts\components\admin\settings\MailSettingsForm.tsx`
- `C:\Users\Eric\Desktop\panel-2.0.0-beta.2\resources\scripts\api\auth\queries.ts`
- `C:\Users\Eric\Desktop\panel-2.0.0-beta.2\app\Notifications\SendPasswordReset.php`

## 3. Architekturentscheidung vor der flächendeckenden Umsetzung

**Bevorzugtes Ziel: eine installierbare Extension ohne Veränderungen am Panel-Kern. Die vollständige Machbarkeit dieses Ziels ist mit den bisher geprüften Schnittstellen noch nicht nachgewiesen.**

Insbesondere Admin-Ansichten, hartcodierte Meldungen und die globale Sprachregistrierung dürfen nicht durch eine rein kosmetische Übersetzung verdeckt werden. Ein nachträgliches Austauschen beliebiger DOM-Texte, ein MutationObserver, pauschales Ersetzen von Antworttexten oder das heimliche Überschreiben von Core-Dateien beim Aktivieren gehört nicht zur vorgesehenen Architektur.

Vor der eigentlichen Übersetzungsarbeit wird deshalb ein kleiner, aber vollständiger technischer Durchstich geprüft:

1. Deutsch in den tatsächlich verwendeten Sprachlisten und deren Validierung verfügbar machen.
2. Anmeldung einschließlich Feldfehlern und Fehlermeldung des API-Aufrufs übersetzen.
3. Eine bestehende Admin-Seite einschließlich Hilfetexten, Validierung und Erfolgsmeldung übersetzen.
4. Eine bestehende Laravel-Sprachgruppe über den echten Locale-Endpunkt auf Deutsch ausliefern.
5. Eine Passwort-zurücksetzen-E-Mail mit deutschem Betreff, HTML- und Klartextinhalt rendern und im Testpostfach empfangen.
6. Extension deaktivieren und die vorherige englische Darstellung sowie den funktionierenden Mailversand prüfen.

**Entscheidungspunkt:** Wenn alle benötigten Textklassen über belastbare Extension-Anbindungen erreichbar sind, folgt eine reine Extension. Andernfalls wird vor dem großen Umbau eine konkrete Liste der zusätzlich erforderlichen Core-Änderungen mit Umfang und Installationsfolgen vorgelegt. Für vollständige Abdeckung wäre dann eine versionierte Internationalisierung des betroffenen Panel-Codes plus Sprach-Extension der saubere Ansatz. Das wäre ausdrücklich mehr als eine Drop-in-Extension und wird erst nach Abstimmung umgesetzt. Der Umfang solcher Core-Änderungen wird nicht vorab als klein bezeichnet.

## 4. Verbindliche Arbeitsreihenfolge

### Schritt 1 – Versionsbasis und Testumgebung festlegen

- Die bereitgestellten Originalprojekte unverändert als Referenz behalten.
- Eine getrennte Laufzeit-Testkopie auf exakt Beta 2 vorbereiten; keine produktiven Konten, Server oder Mailadressen verwenden.
- Release-Artefakt und Source-Checkout hinsichtlich gemeldeter Panel-/SDK-Version vergleichen. Die Manifestanforderungen so eng wie durch Tests belegt setzen.
- PHP-, Composer-, Node- und Datenbankanforderungen gegen die Lockdateien und die tatsächliche Installation prüfen.
- Eine Linux-Testumgebung über verfügbare Container-/WSL-Werkzeuge vorsehen, mit Datenbank, gegebenenfalls Redis, Queue-Worker und lokalem Mail-Testpostfach. Kein zusätzliches Installationsskript erstellen.
- Aktuell wurden Node/npm sowie Docker-/WSL-Befehle gefunden; PHP und Composer sind nicht im geprüften Windows-PATH vorhanden. Ein laufender Containerdienst wurde noch nicht nachgewiesen. Im Source-Checkout fehlen bisher `vendor` und `node_modules`.
- Unverändertes Panel starten und die später verwendeten Abläufe auf Englisch als Vergleich dokumentieren. Bereits vorhandene Fehler getrennt erfassen.

**Fertig, wenn:** eine reproduzierbare Beta-2-Testinstallation einschließlich funktionierendem Testmailversand vorhanden ist.

### Schritt 2 – Vollständiges Text- und Funktionsinventar erstellen

Den Code nach Bereichen lesen und jede relevante Quelle einer gepflegten Abdeckungsliste zuordnen. Die Liste enthält mindestens Originaldatei, Oberfläche/Zustand, Text oder Schlüssel, geplante Anbindung, Übersetzungsstatus und Prüffall.

| Bereich | Zu prüfende Inhalte |
| --- | --- |
| Anmeldung | Login, Passwort vergessen/zurücksetzen, Zwei-Faktor-Anmeldung, Wiederherstellungscodes, Sitzung und Zugriff |
| Konto | Profil, E-Mail, Passwort, Zwei-Faktor-Einstellungen, API-Schlüssel, SSH-Schlüssel, Aktivitäten |
| Dashboard | Suche, Filter, Serverkarten, Status, leere Listen und Ladezustände |
| Server | Konsole und Panel-Status, Dateien/Editor, Datenbanken, Zeitpläne/Aufgaben, Unterbenutzer/Berechtigungen, Backups, Netzwerk/Port-Zuweisungen, Startparameter, Einstellungen, Aktivitäten |
| Administration | Übersicht, Einstellungen, Benutzer, Standorte, Nodes, Server und sämtliche Detailtabs, Datenbank-Hosts, Mounts, Eggs/Katalog, Tags, Extensions, Themes, API-Schlüssel, Aktivitäten |
| Querschnitt | Menüs, Dialoge, Tabellen, Sortierung, Pagination, Tooltips, Platzhalter, Toasts, ARIA-Texte, Fehlermeldungen, Browser-/Seitentitel, responsive Zustände |
| Backend | Validierung, Attributnamen, Regeln, benutzerseitige Ausnahmen, Authentifizierung, HTTP-Fehlerseiten, lokalisierbare API-Meldungen |
| E-Mails | Alle sechs bestehenden Notification-Arten, tatsächliche Versandpfade, Betreff, HTML, Klartext, Standardtexte, Links, Queue-Verhalten |
| Formatierung | Datum/Uhrzeit, relative Zeit, Zahlen, Mehrzahlformen, Größenangaben, sprachabhängige Bibliotheksoberflächen |
| Administrativer Betrieb | Panel-eigene lesbare Artisan-/Wartungsmeldungen separat inventarisieren; Befehlsnamen, Optionen und maschinenlesbare Ausgaben unverändert lassen |

Die Prüfung umfasst neben dem Erfolgsfall auch Lade-, Leer-, Fehler-, Bestätigungs- und Berechtigungszustände. Suchwerkzeuge helfen beim Auffinden, ersetzen aber nicht das Lesen der betreffenden Funktionen.

**Fertig, wenn:** jeder gefundene Bereich und jede Textquelle einem Umsetzungspfad und einem Prüffall zugeordnet ist. Sprachdatei-Schlüssel allein reichen als Inventar nicht aus.

### Schritt 3 – Sprachkonventionen festlegen

- Einheitliche Du-Ansprache, natürliche Formulierungen und konsistente Schaltflächen.
- Ausgangsglossar: Konto, Unterbenutzer, Port-Zuweisung, Backup; Pterodactyl, Wings, Egg und Nest als Produkt-/Fachbezeichnungen behalten. Die Bezeichnung Node durchgehend einheitlich behandeln.
- Platzhalter, HTML-/React-Markierungen, Einzahl/Mehrzahl sowie technische Einheiten je Text prüfen.
- Sprache `de` verwenden; der vorhandene Locale-Endpunkt akzeptiert zweistellige Sprachcodes. Regionale Datums-/Zahlendarstellung kann separat `de-DE` nutzen.
- Deutsch als gewünschte Standardsprache vorsehen, Englisch erhalten. Bereits gespeicherte Benutzerpräferenzen nicht ungefragt massenhaft umschreiben; die Aktivierung für vorhandene Konten verständlich dokumentieren.

**Fertig, wenn:** Glossar, Anrede und Locale-Regeln festgehalten sind und einige typische Dialoge/E-Mails sprachlich dazu passen.

### Schritt 4 – Technischen Durchstich und Architekturentscheidung abschließen

Den in Abschnitt 3 beschriebenen Test durchführen, bevor hunderte Texte bearbeitet werden. Für jede Anbindung dokumentieren, ob es sich um eine öffentliche SDK-Schnittstelle, einen Laravel-Anbindungspunkt oder eine nötige Core-Änderung handelt. Sprachladen auf öffentlichen Login-Seiten, im angemeldeten Panel und im Queue-Prozess getrennt prüfen.

**Fertig, wenn:** die vollständige Architektur technisch belegt ist oder eine konkrete, noch abzustimmende Core-Integrationsliste vorliegt. Eine nur teilweise funktionierende Oberfläche gilt hier nicht als Erfolg.

### Schritt 5 – Projekt und Extension von Hand aufbauen

- GitHub-Projekt im gewünschten Zielordner aufbauen.
- Das installierbare Paket unter `C:\Users\Eric\Desktop\GermanDactyl-V2\germandactyl` führen. Die Extension-ID `germandactyl` stimmt damit mit ihrem Paketverzeichnis überein, ohne den gewünschten äußeren Projektordner umzubenennen.
- Manifest, PHP-Service-Provider, Sprachressourcen, benötigte Frontend-Anbindungen, Build-Konfiguration und Tests gezielt erstellen.
- Nur wirklich benötigte Abhängigkeiten aufnehmen. Keine komplette zweite Panel-Anwendung und keine duplizierten Geschäftsabläufe erstellen.
- Entwicklungsabhängigkeiten an das geprüfte SDK binden; keine persönlichen Windows-Pfade als Voraussetzung des veröffentlichten Pakets hinterlassen.
- Kein eigener Installer, kein Übersetzungsgenerator, kein Patch-Generator und keine Release-Automatisierung.

**Fertig, wenn:** Manifest und Minimalpaket geprüft sind und Installieren, Aktivieren sowie Deaktivieren in der Testkopie funktionieren.

### Schritt 6 – Backend und Sprachfluss umsetzen

- Die bestehenden englischen Sprachgruppen einzeln lesen und die deutschen Gegenstücke vollständig erstellen.
- Die in Schritt 4 belegte Registrierung für Extension- und gegebenenfalls Core-Sprachgruppen verwenden.
- Neue hartcodierte Textquellen durch gezielte, freigegebene Integrationen an die Übersetzung anbinden.
- Validierung einschließlich benutzerfreundlicher Feldnamen übersetzen; Statuscodes, Fehlercodes, API-Schlüssel und Datenstrukturen unverändert lassen.
- Gast-, Benutzer-, Administrator- und Queue-Kontext auf konsistente Sprachwahl prüfen.
- Cache-Aktualisierung mitplanen: Core-Locale-Antworten sind an den Panel-Build gebunden, Extension-Locale-Antworten besitzen eine eigene Revision. Updates der Übersetzung müssen tatsächlich neue Inhalte anzeigen.

**Fertig, wenn:** deutsche Texte serverseitig und über den Locale-Endpunkt korrekt ankommen und keine Antwortstruktur verändert wurde.

### Schritt 7 – Benutzer- und Serveroberfläche übersetzen

Reihenfolge: gemeinsame Elemente und Navigation, Anmeldung, Dashboard, Konto, danach sämtliche Serverbereiche aus der Inventarliste.

Für jeden Bereich werden die konkrete Ansicht, ihre Modelle/Hooks, Formularprüfungen, API-Rückmeldungen und Neben-Dialoge gemeinsam gelesen. View-Overrides werden nur dort eingesetzt, wo die benötigte Ansicht tatsächlich verfügbar ist. Bestehende Aktionen, Rechte, Ladezustände und Erweiterungs-Slots bleiben erhalten.

**Fertig, wenn:** jeder Bereich einschließlich Fehler- und Leerzuständen geprüft ist; weder englische Standardtexte noch sichtbare Übersetzungsschlüssel bleiben ungeklärt.

### Schritt 8 – Administration vollständig übersetzen

Alle Admin-Bereiche einschließlich Unterseiten, Einstellungen, Import-/Exportdialogen, Löschbestätigungen, Betriebsaktionen, Extensions und Themes einzeln abarbeiten. Eine deutsche Sidebar zählt nicht als übersetzte Administration.

Der in Schritt 4 festgelegte Weg für direkt geroutete Admin-Komponenten wird angewendet. Die bisherigen PHP-/API-Aktionen werden nicht als alternative deutsche Implementierung nachgebaut.

**Fertig, wenn:** die komplette Admin-Inventarliste mit realen Ansichten und den passenden Rollen-/Fehlerzuständen abgeglichen ist.

### Schritt 9 – Sämtliche E-Mail-Arten übersetzen und versenden

Für folgende sechs bereits gefundenen Notification-Klassen jeweils einen eigenen Testfall anlegen:

1. `AccountCreated`: Konto angelegt, mit und ohne Einrichtungs-Token.
2. `AddedToServer`: Zugang als Unterbenutzer hinzugefügt.
3. `RemovedFromServer`: Zugang als Unterbenutzer entfernt.
4. `SendPasswordReset`: Passwort zurücksetzen.
5. `ServerInstalled`: Serverinstallation abgeschlossen.
6. `MailTested`: Testnachricht aus der Administration, einschließlich ihres besonderen Versandpfads ohne gewöhnlichen Benutzer als Empfängerobjekt.

Je Fall prüfen:

- ausdrücklich deutscher Betreff, auch wenn der bisherige Betreff implizit aus dem Klassennamen stammt;
- Anrede, Textabsätze, Feldbezeichnungen, Schaltflächen, Grußformel, Footer und Ersatzlink-Hinweis;
- tatsächlich verwendete Laravel-Markdown-/Blade-Vorlagen statt ausschließlich vermeintlich zuständiger Dateien;
- HTML- und Klartextteil, Umlaute, Sonderzeichen, lange Namen und Escaping;
- Empfänger, URLs, Token, Gültigkeit und Versandzeitpunkt unverändert;
- synchroner Versand sowie Hintergrund-Queue, Wiederholungsversuche und genau eine Nachricht pro Ereignis;
- Empfängersprache statt versehentlich der Sprache des auslösenden Administrators; kein Sprachübertrag auf den nächsten Queue-Job;
- identisches korrektes Verhalten nach Worker-Neustart, Extension-Update und Deaktivierung.

**Fertig, wenn:** alle sechs Arten im Testpostfach angekommen sind und gerenderter Inhalt, Betreff, Empfänger und Links nachweislich stimmen.

### Schritt 10 – Formate, Bibliotheken und Sonderfälle abschließen

- Day.js-Locale und relative Zeitangaben prüfen; Sprache nicht mit der Zeitzone vermischen.
- Zahlen, Mehrzahlformen, lange deutsche Labels, Tabellen und schmale Mobilansichten prüfen.
- Oberflächen eingebundener Editoren, Suchdialoge, Diagramme und Captcha-Elemente dort lokalisieren, wo sie Sprachschnittstellen anbieten; verbliebene fremde Texte transparent erfassen.
- Panel-eigene Datei-/Konsolenstatus und Hinweise übersetzen, aber keine Game-Server-Ausgaben oder Dateiinhalte verändern.
- Fehlende Berechtigung, 404, Sitzung abgelaufen, 422, 429, Netzwerkausfall, Wartung und Serverfehler prüfen.
- Fremde Fehlerdiagnosen nicht beliebig umschreiben; eine passende deutsche Panel-Erklärung und erhaltene Originaldiagnose unterscheiden.

**Fertig, wenn:** die vereinbarten Sonderfälle geprüft und alle absichtlich unveränderten technischen Texte nachvollziehbar gekennzeichnet sind.

### Schritt 11 – Gesamtprüfung und Rückbau

- Handgeschriebene Schlüssel-, Platzhalter-, Plural-, Formatierungs-, Rendering- und Integrationstests ausführen.
- Vorhandene Panel-Tests als Regressionstest nutzen, besonders für Authentifizierung, Berechtigungen, Formulare, Serveraktionen und Benachrichtigungen.
- Reale Browserdurchläufe als Gast, Benutzer, eingeschränkter Unterbenutzer und Administrator durchführen; Desktop und schmale Ansicht prüfen.
- Deutsch/Englisch, Erstaufruf, Navigation ohne Neuladen und Neuladen prüfen.
- Installieren → Aktivieren → Übersetzungsupdate → Deaktivieren → Reaktivieren → Entfernen prüfen, einschließlich Browser-, View-/Config-Cache und laufender Queue-Worker.
- Vor Entfernen gegebenenfalls Deutsch als Standard abwählen; gespeicherte `de`-Benutzerpräferenzen nach Entfernen abfangen. Rückkehr zu Englisch darf keinen Login- oder Validierungsfehler auslösen.
- Falls eine Core-Integration ausdrücklich vereinbart wurde, deren getrennten Rückbau auf einer weiteren Testkopie prüfen. Keine anderen Änderungen oder Benutzerdaten zurücksetzen.
- Ergebnisse mit Version, Fall, Soll/Ist und noch offenen Punkten dokumentieren. Tests werden durch normale Befehle angestoßen; kein eigener Ablauf-Automatisierer wird erstellt.

**Fertig, wenn:** alle Abnahmekriterien aus Abschnitt 5 erfüllt sind und der Rückbau auf einer Testkopie erfolgreich war.

### Schritt 12 – Englische Dokumentation und Release-Paket

Die englische README richtet sich zuerst an Panel-Betreiber, nicht an Entwickler. Sie enthält:

1. Was GermanDactyl V2 übersetzt und welche Panel-Version tatsächlich getestet wurde.
2. Voraussetzungen und gegebenenfalls ausdrücklich notwendige Core-Integration.
3. Unterschied zwischen GitHub-Quellcodearchiv und installierbarer `.pteroext`-Datei.
4. Download, Installation, Aktivierung und Auswahl von Deutsch in klarer Reihenfolge.
5. Hinweise für vorhandene Benutzerkonten und E-Mail-/Queue-Konfiguration.
6. Update, Deaktivierung, Entfernen und vollständige Rückkehr zum Ausgangszustand.
7. Fehlersuche für alte Übersetzungen im Cache, fehlende Sprachwahl, E-Mails und Versionskonflikte.
8. Screenshots und Übersetzungsabdeckung mit überprüfbaren Aussagen.
9. Separater Entwicklerabschnitt für manuelle Builds, Tests und Beiträge.
10. Credits, übernommene Lizenzhinweise, Änderungsprotokoll und Hinweise für Fehlermeldungen.

Das Paket wird mit den vorgesehenen Pterodactyl-Werkzeugen geprüft und erstellt. Anschließend wird genau das gepackte Artefakt auf einer frischen Testinstallation installiert; ein funktionierender Entwicklungsordner allein genügt nicht. Paketinhalt und Prüfsumme werden kontrolliert. Siehe [Testing and Packaging](https://docs.pterodactyl.io/v2/extensions/testing-and-packaging).

**Fertig, wenn:** ein normales Benutzerkonto die geprüfte Anleitung nachvollziehen kann und das dazugehörige Release-Artefakt den Installationstest besteht. GitHub-Publishing selbst erfolgt erst als eigener, ausdrücklich beauftragter Schritt.

## 5. Abnahmekriterien für „vollständig“

- Alle inventarisierten Panel-eigenen sichtbaren Texte sind übersetzt und ihrer tatsächlichen Anzeige zugeordnet.
- Für unterstützte deutsche Sprachgruppen fehlen weder Schlüssel noch erforderliche Platzhalter/Mehrzahlformen.
- Eine englische Ersatzübersetzung verdeckt keinen fehlenden deutschen Text im Abnahmebericht.
- Alle aufgelisteten Benutzer-, Server- und Admin-Bereiche einschließlich Neben- und Fehlerzuständen sind geprüft.
- Alle sechs E-Mail-Arten sind mit deutschem Betreff und korrektem HTML-/Klartextinhalt nachgewiesen.
- Es gibt keine neuen Fehler in Authentifizierung, Berechtigungen, APIs, Serveraktionen und Versandabläufen durch die Übersetzung.
- Das gebaute Paket funktioniert nach frischer Installation, Update und erneutem Aktivieren.
- Deaktivieren/Entfernen sowie ein gegebenenfalls vereinbarter Core-Rückbau sind getestet.
- Die englische README entspricht dem wirklich getesteten Installationsweg und enthält keine unbelegte Zusage für andere Beta-Versionen oder beliebige Themes.

Benutzernamen, Servernamen, Dateinamen/-inhalte, Konsolenausgaben von Gameservern, Befehle, Tokens und Protokollwerte bleiben absichtlich unverändert. Inhalte beliebiger fremder Extensions, fremder Themes oder importierter Eggs werden nicht als Panel-eigene Texte ausgegeben. Fest eingebaute Panel-Beschriftungen rund um diese Inhalte gehören dagegen zur Übersetzung. Das wird in der Abdeckungsliste ausdrücklich unterschieden und nicht als fehlende Übersetzung versteckt.

## 6. Wartung nach dem ersten Release

Jede weitere Panel-Beta erhält vor einer Freigabe einen manuellen Vergleich der bisher übersetzten Quellen, des View-Katalogs, des SDK, der Sprachregistrierung und aller Versandpfade. Neue/geänderte Texte werden zuerst inventarisiert, dann gezielt übersetzt und getestet. Die Kompatibilitätsangabe wird erst anschließend erweitert. V1-Patches werden nicht wiederverwendet und zukünftige Versionen nicht pauschal zugesichert.

## 7. Fortsetzung nach dem Egg-Backend vom 17. November

Die Architekturentscheidung ist getroffen: versionsgebundener Panel-Patch mit Installer, keine Extension. Die isolierte Linux-Testumgebung läuft. Zusätzlich zu den bisherigen Bereichen sind Benutzerverwaltung, Tags und Datenbank-Hosts von Hand übersetzt. Die Tag-Prüfung verwendet einen festen API-Regelcode, damit die bestehende Wiederholungsoption nicht von der Sprache der Fehlermeldung abhängt. Eingabewerte, Berechtigungen und technische Kennungen bleiben unverändert.

Die nächste Reihenfolge lautet:

1. Node-Verwaltung ist jetzt im Quellcode übersetzt: Übersicht, Einstellungen, Konfigurationshilfe, Zuweisungen, Ressourcen und Tag-Zuordnungen. Echte Wings-/Browserabläufe und Fehlerfälle bleiben Teil der abschließenden Abnahme; YAML, Befehle, Tokens und bestehende Prüfbedingungen bleiben unverändert.
2. Server-Administration ist jetzt im Quellcode übersetzt: Erstellung, Detailseiten, Ressourcen/Startkonfiguration, Transfer, Neuinstallation/Sperren, Datenbanken, Mount-Zuordnungen, Benutzerzuordnung und destruktive Bestätigungen einschließlich Formularvalidierung und Meldungen. Die neuen Formulartests prüfen technische Eingaben, Limits, Bestätigungen und die ausdrückliche Tag-Ausnahme. Reale Wings-/Datenbank- und Browserabläufe bleiben offen.
3. Mount-Verwaltung, Anwendungs-API-Schlüssel und Administrationsübersicht sind jetzt im Quellcode übersetzt. Tests prüfen unveränderte Pfade, Zugriffsflags, Ressourcen-IDs, explizite Bestätigungen, API-Bitmasken, einmalige Schlüsselanzeige und Linkziele. Auch die Egg-Verwaltung (Katalog, Import/Export, Konfiguration, Variablen, Tags und Installationsskript) und die Überschrift/Beschreibung der Admin-Aktivitätsseite sind nun übersetzt. Zusätzliche Formular- und HTTP-Adaptertests prüfen unveränderte JSON-/Datei-/Skriptinhalte, Vererbung, Variablenregeln, Bestätigungen und Sprachwechsel. Verbleibende Extension- und Navigationselemente vervollständigen. Benutzerinhalte und Fremderweiterungen getrennt halten.
4. Die Theme-Verwaltung ist ebenfalls im Quellcode übersetzt: Aktivierung, persönliche Vorschau, abgesicherter Modus, Einstellungen/Bilder und Meldungen sowie zentrale Theme-Metadaten und Repository-/Controllerfehler. Gemeinsame Einstellungsfelder einschließlich impliziter Abschnitte und Zahlenfeld-Screenreadertext sind übersetzt; explizite Fremdbezeichnungen bleiben erhalten. Auch die Extension-Hauptseiten sind nun übersetzt: Installation/Ersetzungsbestätigung, Zustände, Einstellungen, Aktivierung/Deaktivierung/Entfernen, Meldungen und Controllerfehler. Tests prüfen unveränderte Dateien, Flags und Endpunkte, ausdrücklich bestätigtes Ersetzen/Entfernen, Entwürfe beim Sprachwechsel, Geheimnisfelder, HTTP-Statuscodes und Konfliktmetadaten. Als Nächstes noch fest codierte PHP-Controller-, Action-, Exception-, Extension-Service-/Validierungs- und CLI-Meldungen sowie übrige gemeinsame Bedienelemente prüfen. Englische Vergleichsfälle und sprachunabhängige Fehlercodes erhalten.
5. Gemeinsame Fehleranzeigen, Berechtigungsverweigerung, Erweiterungsabsturz-/Wiederholungsmeldungen und 13 Einstellungsprüfmeldungen sind inzwischen übersetzt. Tests erhalten Wiederholungsziele, HTTP-422-Feldschlüssel, Ausnahmearten, gültige Werte und Verschlüsselungsverhalten. Deutsche Benutzer erhalten die deutsche CAPTCHA-Sprachkonfiguration; laufende Prüfungen werden beim Sprachwechsel sauber beendet und alte Tokens nicht übernommen. Echte Google-/Browserabläufe bleiben zu prüfen. SMTP-/Queue-Nachweise, echte Browserabläufe, Barrierefreiheit, Installationsfehlerfälle und Dateiberechtigungen ergänzen; bekannte Abhängigkeitsbefunde auflösen.
6. Die API-Zugriffsprüfungen, Wings-Authentifizierungsmeldungen, Zwei-Faktor-/CAPTCHA-Fehler und generischen API-Fehler sind übersetzt. Ein echter HTTP-Test zeigte zuvor englische Antworten trotz deutschem Benutzer: Die vorhandene Sprach-Middleware wird deshalb jetzt direkt nach der API-Authentifizierung eingebunden. Installer und Rückbau behandeln bootstrap/app.php ausdrücklich mit. Tests prüfen Statuscodes, Bearer-Header, Sitzungs-/Schlüsseltypen, sämtliche ACL-Ressourcen, IP-Bereiche und unveränderte Audit-Ereignisse. Als Nächstes JSON-/SSH-Prüfmeldungen, Konto-Drosselung, übrige Framework-/Action- und CLI-Meldungen vervollständigen. Den gesamten Quellbestand nochmals auf sichtbare Resttexte prüfen, das finale Paket installieren und rückbauen und erst nach erfüllten Abnahmekriterien als vollständig freigeben.

`COVERAGE.md` beschreibt die offenen Bereiche; `VERIFICATION.txt` enthält die tatsächlich ausgeführten Prüfungen. Ein bestandener Zwischenstand ersetzt keine vollständige Produktionsabnahme.

Ergänzung Extension-Kompatibilität: 21 neue Katalogeinträge pro Sprache übersetzen Abhängigkeiten, Versionskonflikte, Zyklen, Pfad-/Namespace-/Tailwind-Konflikte, doppelte Migrationen und Composer-Autoloader sowie Schreibzugriff, Paketsperren und fehlgeschlagene Migrationen. Neun Verhaltenstests prüfen beide Sprachen, echte Admin-API-Ablehnungen, unveränderte Paket-/Datenbankzustände, Sperrverschachtelung und Freigabe nach Fehlern. Als Nächstes ist der Sprachfluss gespeicherter Startfehler zu bearbeiten: Das Original speichert Kompatibilitätsmeldungen als Text und liefert sie unverändert in der Admin-Liste aus. Weitere Extension-Services, Validatoren und CLI-Meldungen folgen. Der Upstream-Dateirechtetest überspringt die Ausführung unter root; echte Nicht-root-Dateirechte bleiben gesondert abzunehmen.

Ergänzung Egg-Backend: Zwölf Meldungen decken Katalogformat, Verbindungs-/Downloadfehler, Download-URL-Prüfung, fehlende Einträge, ungültige Definitionen, Datei-/Importfehler und fehlende Server-Eggs ab. Weitere 32 Validierungsbezeichnungen betreffen Egg-Konfiguration, Skripte, Variablen und Importe. Eigene Inhalte, technische Feldpfade, Skripte und Katalogdaten bleiben unverändert. Die nächsten Quellbereiche sind übrige Action-/Kontextfehler und Extension-Services/CLI; implizite Server-/Mount-/Aufgabenfelder sowie die vollständige Betriebsabnahme bleiben offen. Der aktuelle Prüfstand steht in VERIFICATION.txt.

Ergänzung Konto-/SMTP-Meldungen: ValidatesAllowedIps, das Kontolimit in CreateAccountApiKey und der SMTP-Treiberhinweis in MailController sind jetzt übersetzt, ebenso der interne API-Schlüsseltyp und zwei verbleibende Zwei-Faktor-Meldungen. Sieben Verhaltenstests prüfen unveränderte Grenzen, Statuscodes, Geheimnisse, Kontozuordnung und Wiederherstellungscodes. Zwei Pakettests kontrollieren zusätzlich die genaue Dateiabdeckung der Manifeste einschließlich aller sechs Build-/Abhängigkeitsdateien; sie sichern einen beim Paketexport korrigierten Vite-Dateinamen ab.

Ergänzung implizite Feldbezeichnungen: 33 weitere Bezeichnungen im deutschen Validierungskatalog decken SMTP, Kontozugang, API-IP-Listen, Benutzer-/Spracheinstellungen und Node-Konfiguration ab. Die bisherigen Application-API-Namensaliasse erhalten deutsche Anzeigenamen ohne Änderung ihrer Zuordnung. Sechs neue Tests prüfen Meldungen und Feldschlüssel in beiden Sprachen, SMTP-Normalisierung und Geheimnisbehandlung, Node-Grenzwerte und echte API-Ablehnungen ohne Datenänderung. Weitere Server-/Egg-/Mount-/Aufgabenfelder sind noch zu prüfen.

Ergänzung Framework-Kataloge: Der direkte Vergleich mit der installierten Laravel-Version hat zusätzlich zu den 21 Validierungslücken eine fehlende Passwortmeldung gezeigt. Alle 22 sind jetzt von Hand übersetzt. Ein neuer Test prüft alle 147 Standardmeldungen der vier Framework-Kataloge direkt und ohne englischen Rückfall; die bisherigen Panel-Katalogtests reichten dafür nicht aus. Echte Validierungs- und API-Tests prüfen unveränderte Entscheidungen, Eingaben, Dateien, Berechtigungen und Zuordnungen. Der Rückbau dieses Zwischenstands stellt die Originalquellen und Assets wieder her; zehn Rückbautests sowie 402 unveränderte Upstream-PHP- und 1.366 Frontendtests bestehen.

Ergänzung Formularanfragen: Die 18 vorhandenen ausdrücklichen Feldbezeichnungslisten verwenden jetzt 39 deutsche/englische Beschriftungen. Weitere 17 Meldungen übersetzen die Node-HTTPS-Nachprüfung, Extension-Eingabeformen und Verschachtelung, Deployment-Tags, Datenbanknamen, Upload-/Anfragekontext und Unterbenutzer-Berechtigungsablehnungen. Echte API-Tests prüfen unveränderte Daten nach Ablehnung. Ein doppelter Datenbankname erreicht im Original weiterhin die Action-Ablehnung mit HTTP 400; diese Logik bleibt erhalten. Als Nächstes sind implizite Feldnamen und Framework-Ersatzmeldungen, verbleibende Extension-Service-/CLI-Texte und anschließend alle Abnahmebereiche zu bearbeiten. API-Schlüssel und technische Werte bleiben unverändert.

Ergänzung Validierung: Neun eigene Laravel-Regeln verwenden jetzt 15 deutsche/englische Meldungen für Benutzernamen, E-Mail-Präfixe, Node-Adressen, Docker-Images, geschützte Mount-Pfade, numerische Tag-Kennungen und Extension-Werte/-Typen/-Farben. Neue Tests prüfen unveränderte Eingabegrenzen, Pfadnormalisierung, strenge Optionsvergleiche und echte API-Ablehnungen ohne Datenänderung. Als nächstes sind insbesondere noch englische Feldbezeichnungen in FormRequests und die HTTPS/HTTP-Nachprüfung der Node-Formulare zu bearbeiten. Danach folgen die übrigen Framework-, Extension-Service- und CLI-Texte sowie die vollständige Abnahme.

Stand 16. November: Auch Aufgaben-/Zeitplan-, Backup-, Zuweisungs- und Datenbankfehler sind jetzt von Hand übersetzt. Automatische Backup-Namen werden lokalisiert, während eigene Namen, Dateipfade, Aufgabenbefehle und technische Kennungen unverändert bleiben. Neue Tests prüfen Limits, Reihenfolge, Drosselungsheader, unveränderte Daten bei Ablehnung und Rücknahme fehlgeschlagener Transaktionen. Die 254 unveränderten Upstream-Tests laufen sowohl mit Übersetzung als auch nach Rückbau erfolgreich. Vier anfängliche Fehler wurden auf einen fehlenden HASHIDS_SALT in der Testumgebung zurückgeführt und ausschließlich durch eine prozesslokale Testkonfiguration behoben. Als Nächstes folgen verbleibende Unterbenutzer-/Benutzeraktionen, Framework-Standardtexte, Extension-Service- und CLI-Meldungen. Mehrzahlformen, dauerhafte Queue-Worker, echte SMTP-/Wings-Abläufe und Browser-/Produktionsabnahme bleiben ausdrücklich zu prüfen.

Ergänzung: JSON-Prüfmeldungen, SSH-Schlüsselprüfung und E-Mail-Drosselung sind jetzt ebenfalls von Hand übersetzt. Der vorhandene Fehler im Retry-After-Argument ist durch einen Baseline-Test belegt und gezielt korrigiert; Grenzen, Ablaufzeit, unveränderte E-Mail-Adressen und Audit-Daten werden geprüft. RSA-Mindestlängen werden korrekt in Bit benannt, ohne die Prüfgrenze zu verändern. Neue deutsch-/englische HTTP-Tests decken Passwortprüfung, Parserfehler und echte transaktionale SSH-Datenbankabläufe ab. Als Nächstes die verbleibenden Framework-Berechtigungsfehler und serverbezogenen Backend-/Action-/CLI-Meldungen vervollständigen. Browser-, SMTP-/Queue- und abschließende Produktionsabnahme bleiben offen.

Weitere Ergänzung: Die Standard-Ablehnung von API-Formularanfragen und die Dateischreibprüfung sind übersetzt; ausdrücklich formulierte Policy-/Extension-Meldungen bleiben erhalten. Serverzustände, Wings-Verbindungsfehler, fremde Serverressourcen, Konsolenbefehle, Sperr-/Transferkonflikte, Standardzuweisungen, Startvariablen, Docker-Image-Sperren und WebSocket-Berechtigungen sind nun ebenfalls berücksichtigt. Tests prüfen unveränderte Statuscodes, Zustandsreihenfolge, Schreib-/Erstellrechte, Datenbankkonsistenz und Originaldiagnosen. Fremde Wings-Fehlertexte bleiben unverändert innerhalb der deutschen Panel-Meldung. Die nächsten Backend-Bereiche sind Aufgaben, Backups, Datenbanken, Zuweisungen, Unterbenutzer sowie weitere Authentifizierungs-, Extension-Service- und CLI-Meldungen.
