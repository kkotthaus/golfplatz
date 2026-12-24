# Werkzeuge für die Pflege in WordPress

Zum Standard: [docs/pflege.md](../../docs/pflege.md). Node ohne weitere Pakete, WP-CLI lokal über Local, sonst über SSH. Aufruf im Projekt:

```bash
node etch-nodes/werkzeuge/pflege/pflege.mjs <befehl> [--staging|--live] [--ausfuehren]
```

| Befehl | Zweck | Ändert WordPress |
| --- | --- | --- |
| `sichern` | Inhalte nach `wordpress/inhalte/` (Staging und live nach `inhalte-staging/`, `inhalte-live/`) | nein |
| `festhalten` | Stand der Website merken (im `.git`-Ordner, wird nicht committet) | nein |
| `vergleichen` | Website mit dem gemerkten Stand vergleichen, Fehlercode 1 bei Unterschieden | nein |
| `felder-holen` | im Meta-Box-Builder geänderte Felder von der lokalen Seite ins Repo | nein |
| `felder` | Felddefinitionen in den Meta-Box-Builder einlesen | mit `--ausfuehren` |
| `titel` | Seitentitel und alte Adressen nach SEOPress, „MB Revision“ aus, Ausgangsstand als Revision (zweimal aufrufen) | mit `--ausfuehren` |
| `formular` | Empfänger, Betreff und Formular-ID eintragen | mit `--ausfuehren` |
| `schutz` | vom Snippet auf Bausteine Schutz umstellen | mit `--ausfuehren` |

`sichern` enthält keine Beiträge, eigenen Beitragstypen, Medien, Einstellungen und Anfragen; dafür gibt es die Datenbank-Sicherung.

Vorhandene Titel, Weiterleitungen und neuere Felder bleiben. `formular` trägt dagegen genau das ein, was in `pflege.json` steht: nach der Umstellung nicht mehr benutzen, sonst überschreibt es Änderungen aus WS Form.

## pflege.json (Hauptordner des Projekts)

Nur `prefix` und `lokal.seite` sind Pflicht. Keine Zugangsdaten eintragen.

```json
{
  "prefix": "<prefix>",
  "lokal": { "seite": "<Name in Local>", "adresse": "https://<name>.local" },
  "staging": { "ssh": "<SSH-Alias>", "wp": "<PHP des Webservers> <Pfad zu wp> --path=<WordPress-Ordner>", "adresse": "https://<staging>" },
  "live": { "ssh": "<SSH-Alias>", "wp": "<wie oben>", "adresse": "https://<domain>" },
  "seitenfelder": ["<eigenes Feld an Seiten, das mitgesichert wird>"],
  "adressen": ["/<Seite, die nicht in der Sitemap steht>/"],
  "formulare": [
    { "id": 1, "empfaenger": "<adresse>", "betreff": "Anfrage von {name} {firma}", "komponente": "<Key der Etch-Komponente>" }
  ],
  "schutz": { "snippet": "<Titel in WPCodeBox>", "marker": "<PREFIX>-Schutz", "rest_offen": ["<prefix>/v1"], "pfade_gesperrt": ["wp-content/<prefix>/daten/"] }
}
```

- `wp` immer mit dem PHP des Webservers, das PHP der Konsole kann eine andere Version ohne MySQL sein.
- `{name}` im Betreff steht für das Feld mit der Klasse `<prefix>-kf-name` (anderer Anfang: `feldklasse`). Hat das Formular mehrere Mail-Aktionen, mit `aktion` den Namen angeben.
- Andere Ordner: `inhalte`, `metabox`, `titel` (Pfade ab dem Hauptordner); `komponenten_ohne` ist ein Muster für Komponenten, die nicht gesichert werden (Standard: OhMyEtch und EMMP).

## wordpress/pflege-titel.json (nur für die Umstellung)

```json
{
  "seiten": { "<pfad ohne Schrägstriche außen>": { "titel": "<Titel> | %%sitetitle%%", "felder": { "<meta-key>": "<Wert>" } } },
  "weiterleitungen": { "/alte-adresse/": "/neue-adresse/" }
}
```
