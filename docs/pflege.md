# Pflege in WordPress

**Standard für jede neue Website** und Ziel für alle vorhandenen: Die Website lässt sich ganz in WordPress pflegen, ohne Skripte und ohne das Repo. WordPress ist die Quelle, das Repo enthält davon nur eine Sicherung.

**Woran man den Stand erkennt:** In der CLAUDE.md des Projekts steht „Pflege in WordPress seit <Datum>“. Fehlt der Satz, ist die Website noch nicht umgestellt, und es gilt der frühere Weg (siehe [unten](#noch-nicht-umgestellte-websites)). Umgestellt wird je Website einzeln und nur auf Auftrag.

## Wo was gepflegt wird

| Bereich | Quelle | Im Repo |
| --- | --- | --- |
| Seiten, Templates, Komponenten, Loops, Stylesheet, häufige Fragen | Etch | Sicherung |
| Farben, Buttons, Schriftzuordnung, Abstände | Automatic.css | Sicherung |
| Seitentitel | SEOPress an der Seite | Sicherung |
| Beschreibung für Suchmaschinen | Auszug der Seite | Sicherung |
| Alte Adressen (301) | SEOPress › Weiterleitungen (Pro) | Sicherung |
| Formulare: Felder, Empfänger, Betreff, Texte | WS Form | Sicherung |
| Härtung | Bausteine Schutz (Einstellungen › Schutz) | – |
| Felder, Beitragstypen, Einstellungsseiten | Meta-Box-Builder, lokal | Quelle für die Übertragung (JSON) |
| Eingetragene Werte, Beiträge, Mediathek | Backend | nie |
| PHP-Snippets, Technik-Doku | Repo | Quelle |

- **Ein Ort je Inhalt:** Texte und Bilder ändert die Redaktion direkt live, größere Umbauten entstehen lokal und werden live nachgebaut oder gezielt übertragen. Nie ein ganzes Paket nach live.
- **Snippets nur für das, was kein vorhandenes Plugin kann**, z. B. strukturierte Daten und `llms.txt`, Spamschutz der Formulare, KI-Kennzeichnung, berechnete Werte. Vor jedem neuen Snippet prüfen, ob Etch, ACSS, SEOPress, WS Form, Meta Box oder ein eigenes Plugin es abdeckt.
- **Snippets lesen aus der Seite, nie aus einer Datei des Builds:** Titel aus SEOPress, Beschreibung aus dem Auszug, Fragen und Antworten aus dem Markup der Seite. Sonst veralten die Daten für Suchmaschinen, sobald jemand den Text ändert.

## Regeln für Claude

- **Vor jeder Änderung an Inhalten den heutigen Stand aus WordPress lesen** und gezielt nur die gewünschte Stelle ändern. Nie einen älteren Stand aus dem Repo zurückschreiben, auch nicht aus der Sicherung.
- **Aufbau einer neuen Website:** Bis zur Übergabe darf Claude Seiten und Komponenten aus Dateien anlegen (Inhalte nie als MCP-Parameter, siehe [konventionen.md](konventionen.md#block-markup)). Mit der Übergabe werden das Überschreiben gesperrt und der Satz in der CLAUDE.md eingetragen.
- **Sperre:** Eigene MCP-Funktionen, die Inhalte, Stylesheet oder ACSS-Einstellungen aus Dateien überschreiben, brechen nach der Übergabe ab. Aufheben nur per WP-CLI mit einer Konstante für einen einzelnen Aufruf (z. B. `<PREFIX>_INHALTE_UEBERSCHREIBEN`) und nur auf ausdrückliche Anweisung.
- **Revisionen müssen entstehen**, sie sind der Rückweg für die Redaktion. Die Erweiterung „MB Revision“ von Meta Box verhindert sie beim Speichern in Etch: ausschalten (Meta Box › Extensions), wenn keine Feldgruppe Revisionen nutzt, und einmal prüfen.
- **Nach Änderungen sichern** (`pflege.mjs sichern`, für Staging und live mit `--staging`/`--live`) und den Unterschied vor dem Committen ansehen.

## Felder im Meta-Box-Builder

- Felder stehen im Builder und als JSON im Repo (`wordpress/metabox/`, „Local JSON“). Der Filter `mb_json_paths` zeigt auf `wp-content/<prefix>/metabox/`. Der Ordner muss für PHP beschreibbar sein, sonst beachtet Meta Box ihn nicht, und die Felder fehlen im Backend.
- Geändert wird lokal. `pflege.mjs felder-holen` holt die Änderung ins Repo, `pflege.mjs felder` liest sie auf der Zielseite ein. Der Build darf neuere Felder nicht überschreiben.
- Feld-IDs und Schlüssel von Auswahllisten nicht umbenennen, Snippets und Komponenten lesen sie. Gespeicherte Werte bleiben bei gleichen Feldnamen und gleichem Speicherort erhalten.
- **Etch ersetzt Meta Box nicht** (Stand Etch 1.9.5): Etch-Felder gibt es nur für Beiträge und Taxonomien, nicht für Medien und Einstellungsseiten, und der Builder von Etch hat keine Maske zum Ausfüllen. Meta-Box-Felder liest Etch als dynamische Daten.

## Formulare

- Empfänger und Betreff stehen in der Mail-Aktion des Formulars, der Betreff mit Feldvariablen (`#field(<id>)`). Eine neue Firmenadresse in den Stammdaten ändert den Empfänger nicht mit – im Handbuch erwähnen.
- Das Etch-Element bzw. die Komponente enthält die feste Formular-ID.
- Im Snippet bleibt nur der Spamschutz (siehe [konventionen.md](konventionen.md#formulare)). Es erkennt das Formular an den Klassen der Felder, nicht an ID oder Namen.

## Werkzeuge

Sie liegen in [`werkzeuge/pflege/`](../werkzeuge/pflege/README.md) und laufen direkt aus `etch-nodes/`, nichts ins Projekt kopieren. Projektspezifisches steht in `pflege.json` im Hauptordner des Projekts. Befehle, die WordPress ändern, machen ohne `--ausfuehren` nur einen Probelauf.

## Eine vorhandene Website umstellen

Zuerst lokal, dann Staging, dann live – jede Stufe nur auf Anweisung. Reihenfolge einhalten, sonst fehlen zwischendurch Titel oder Felder.

1. **Sichern:** Datenbank, `.htaccess`, `wp-content/<prefix>/` und der Code der Snippets. Von live auf den eigenen Rechner, nicht ins Webverzeichnis.
2. **Abgleichen:** Weicht WordPress vom letzten Stand im Repo ab (Inhalte, Snippets in WPCodeBox)? Abweichungen klären, bevor etwas überschrieben wird. Gepflegte Inhalte bleiben, wie sie in WordPress sind.
3. **`festhalten`:** Titel, Beschreibungen, strukturierte Daten, `llms.txt` und alte Adressen merken.
4. **Felder:** Ordner `metabox/` hochladen, dann die Snippets, die bisher Felder registriert haben, dann `felder`.
5. **`titel`:** Seitentitel und alte Adressen nach SEOPress. Erst danach das Snippet für Suchmaschinen und das mit der Sperre übertragen.
6. **`formular`**, danach das Snippet mit dem Spamschutz.
7. **`schutz`:** Bausteine Schutz muss installiert und aktiv sein (siehe [sicherheit.md](sicherheit.md#plugin-bausteine-schutz)). Danach live OpenLiteSpeed neu starten (macht der Nutzer) und die Snippet-Datei aus `wp-content/<prefix>/snippets/` entfernen, sonst legt eine Übertragung aller Snippets sie wieder an.
8. **Prüfen:** Cache leeren, `vergleichen` ohne Unterschiede, Textänderung in Etch kommt auf der Seite und in den strukturierten Daten an, Revision entsteht, Testanfrage über das Formular (live nur nach Absprache, sie kommt wirklich an), Sicherheitsprüfung mit 0 Lücken.
9. **Abschließen:** `sichern`, Generator und gebaute Inhalte aus dem Repo entfernen (sie bleiben in der Git-Historie), Satz in der CLAUDE.md, Handbuch („Was ändere ich wo?“) und Technik-Doku anpassen.

## Noch nicht umgestellte Websites

Bis zur Umstellung gilt dort der frühere Weg unverändert: Generator → Build → Sync, das Repo ist die Quelle, und der Sync überschreibt Änderungen aus dem Etch-Editor. Abschnitte in dieser Doku, die davon handeln, sind mit „nicht umgestellt“ gekennzeichnet. Beide Wege nie auf einer Website mischen.
