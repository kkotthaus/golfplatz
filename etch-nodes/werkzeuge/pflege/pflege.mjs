// Werkzeug für Websites, die in WordPress gepflegt werden (siehe docs/pflege.md). Läuft direkt aus etch-nodes/,
// alles Projektspezifische steht in pflege.json im Hauptordner des Projekts.
// Aufruf im Projekt: node etch-nodes/werkzeuge/pflege/pflege.mjs <befehl> [--staging|--live] [--ausfuehren]
//   sichern       Inhalte aus WordPress ins Repo holen (nur lesend)
//   festhalten    Titel, Beschreibungen, strukturierte Daten, llms.txt und alte Adressen der Website merken (nur lesend)
//   vergleichen   Website mit dem gemerkten Stand vergleichen (nur lesend)
//   felder-holen  im Meta-Box-Builder geänderte Felder von der lokalen Seite ins Repo holen
//   felder        Felddefinitionen (JSON) in den Meta-Box-Builder einlesen
//   titel         Seitentitel und alte Adressen nach SEOPress übernehmen
//   formular      Empfänger und Betreff ins Formular (WS Form), Formular-ID in die Etch-Komponente
//   schutz        Härtung vom Snippet auf das Plugin Bausteine Schutz umstellen
// Ohne --staging/--live: lokale Seite. Die letzten vier ändern WordPress: ohne --ausfuehren nur ein Probelauf.

import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { dirname, join, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const hier = dirname(fileURLToPath(import.meta.url));
const ende = (text) => { console.error(`Abbruch: ${text}`); process.exit(1); };
const [befehl, ...optionen] = process.argv.slice(2);
const falsch = optionen.filter((o) => !['--staging', '--live', '--ausfuehren'].includes(o));
if (falsch.length) ende(`Unbekannt: ${falsch.join(' ')}`);
if (optionen.includes('--staging') && optionen.includes('--live')) ende('Entweder --staging oder --live.');
const umgebung = optionen.includes('--live') ? 'live' : optionen.includes('--staging') ? 'staging' : 'lokal';
const ausfuehren = optionen.includes('--ausfuehren');

let wurzel = process.cwd();
while (!existsSync(join(wurzel, 'pflege.json'))) {
  if (dirname(wurzel) === wurzel) ende('Keine pflege.json gefunden. Im Projekt aufrufen, Vorlage in etch-nodes/werkzeuge/pflege/README.md.');
  wurzel = dirname(wurzel);
}
const e = JSON.parse(readFileSync(join(wurzel, 'pflege.json'), 'utf8'));
if (!/^[a-z][a-z0-9]*$/.test(e.prefix ?? '')) ende('„prefix“ fehlt in pflege.json.');
const ort = e[umgebung];
if (!ort) ende(`„${umgebung}“ fehlt in pflege.json.`);
const ordner = (name, standard) => resolve(wurzel, e[name] ?? standard);
const lf = (t) => t.replace(/\r\n/g, '\n');

function lokaleSeite() {
  const local = join(process.env.APPDATA ?? '', 'Local');
  const [id, seite] = Object.entries(JSON.parse(readFileSync(join(local, 'sites.json'), 'utf8'))).find(([, s]) => s.name === ort.seite) ?? [];
  if (!id) ende(`Local-Seite „${ort.seite}“ nicht gefunden.`);
  return { local, id, seite, pfad: join(seite.path.replace(/^~/, homedir()), 'app/public') };
}

/** PHP-Datei dieses Ordners in WordPress ausführen. Sie geht über die Standardeingabe, auf dem Server entsteht keine Datei. */
function wp(datei, daten = {}) {
  const parameter = Buffer.from(JSON.stringify({ ...daten, prefix: e.prefix, ausfuehren })).toString('base64');
  const input = readFileSync(join(hier, datei));
  const wahl = { input, encoding: 'utf8', maxBuffer: 1 << 28, timeout: 180000, stdio: ['pipe', 'pipe', 'pipe'] };
  try {
    if (umgebung !== 'lokal') {
      return execFileSync('ssh', ['-o', 'BatchMode=yes', '-o', 'ConnectTimeout=15', ort.ssh, `${ort.wp} eval-file - ${parameter}`], wahl);
    }
    const { local, id, seite, pfad } = lokaleSeite();
    const dienste = join(local, 'lightning-services');
    const php = readdirSync(dienste).filter((n) => n.startsWith(`php-${seite.services.php.version}+`)).sort().at(-1);
    const wpcli = [join(homedir(), '.wps/wp-cli.phar'), 'C:/Program Files (x86)/Local/resources/extraResources/bin/wp-cli/wp-cli.phar'].find((p) => existsSync(p));
    return execFileSync(join(dienste, php, 'bin/win64/php.exe'),
      ['-d', 'display_errors=0', '-d', 'display_startup_errors=0', '-c', join(local, 'run', id, 'conf/php/php.ini'), wpcli, `--path=${pfad}`, 'eval-file', '-', parameter], wahl);
  } catch (x) {
    return ende(`WordPress (${umgebung}) antwortet nicht oder meldet einen Fehler.\n${String(x.stdout || '').slice(-600)}\n${String(x.stderr || x.message).slice(0, 600)}`);
  }
}

function sichern() {
  const ziel = ordner('inhalte', 'wordpress/inhalte') + (umgebung === 'lokal' ? '' : `-${umgebung}`);
  const json = wp('inhalte.php', { seitenfelder: e.seitenfelder ?? [], ohne: e.komponenten_ohne ?? '^(Ome|Dwc|Mega)' }).match(/@@PFLEGE@@([\s\S]*)@@ENDE@@/)?.[1];
  if (!json) ende('Unerwartete Antwort von WordPress, Sicherung bleibt unverändert.');
  const dateien = JSON.parse(json);
  if (!Object.keys(dateien).some((n) => n.startsWith('seiten/'))) ende('Keine Seiten erhalten, Sicherung bleibt unverändert.');
  let neu = 0;
  for (const [name, inhalt] of Object.entries(dateien)) {
    const datei = join(ziel, name);
    if (existsSync(datei) && lf(readFileSync(datei, 'utf8')) === inhalt) continue;
    mkdirSync(dirname(datei), { recursive: true });
    writeFileSync(datei, inhalt);
    console.log(`gesichert: ${name}`);
    neu++;
  }
  // Was es in WordPress nicht mehr gibt, verschwindet auch aus der Sicherung (bleibt in der Git-Historie).
  for (const d of readdirSync(ziel, { recursive: true, withFileTypes: true })) {
    if (!d.isFile()) continue;
    const name = relative(ziel, join(d.parentPath, d.name)).replaceAll('\\', '/');
    if (name in dateien || name === 'README.md') continue;
    rmSync(join(ziel, name));
    console.log(`entfernt: ${name}`);
    neu++;
  }
  console.log(`${umgebung}: ${neu ? `${neu} Dateien geändert.` : 'Keine Änderungen.'}`);
}

const titelDatei = () => {
  const datei = ordner('titel', 'wordpress/pflege-titel.json');
  return existsSync(datei) ? JSON.parse(readFileSync(datei, 'utf8')) : { seiten: {}, weiterleitungen: {} };
};

async function stand() {
  const basis = String(ort.adresse ?? '').replace(/\/$/, '') || ende(`„adresse“ fehlt bei „${umgebung}“ in pflege.json.`);
  if (new URL(basis).hostname.endsWith('.local')) {
    process.removeAllListeners('warning');
    process.env.NODE_TLS_REJECT_UNAUTHORIZED = '0'; // Local nutzt ein selbstsigniertes Zertifikat
  }
  const hole = (u) => fetch(u, { redirect: 'manual', headers: { 'User-Agent': 'Mozilla/5.0 (compatible; pflege-vergleich)' } });
  const frisch = async (u) => { const r = await hole(`${u}?pruef=${Date.now()}`); return { status: r.status, text: await r.text() }; };
  const orte = (xml) => [...xml.matchAll(/<loc>\s*(?:<!\[CDATA\[)?\s*([^<\]\s]+)/g)].map((m) => new URL(m[1]).pathname);
  const adressen = new Set(['/', ...(e.adressen ?? []), ...Object.keys(titelDatei().seiten ?? {}).map((p) => `/${p}/`)]);
  for (const teil of orte((await frisch(`${basis}/sitemaps.xml`)).text)) for (const p of orte((await frisch(basis + teil)).text)) adressen.add(p);
  const erg = {};
  const liste = [...adressen];
  // höchstens vier Abrufe gleichzeitig, damit weder Local noch eine Firewall überläuft
  await Promise.all([0, 1, 2, 3].map(async () => {
    for (let p; (p = liste.shift());) {
      const { status, text } = await frisch(basis + p);
      const eins = (r) => text.match(r)?.[1] ?? '';
      erg[p] = {
        status, titel: eins(/<title>([\s\S]*?)<\/title>/), beschreibung: eins(/name="description" content="([^"]*)"/), og: eins(/property="og:title" content="([^"]*)"/),
        schema: [...text.matchAll(/<script[^>]*application\/ld\+json[^>]*>([\s\S]*?)<\/script>/g)].map((m) => m[1].replace(/"dateModified":\s*"[^"]*"/g, '')).join('\n'),
        inhalt: text.slice(text.indexOf('<main'), text.lastIndexOf('</main>')).replace(/<(script|style)[\s\S]*?<\/\1>/g, '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim(),
      };
    }
  }));
  for (const p of ['/llms.txt', '/llms-full.txt']) { const r = await frisch(basis + p); erg[p] = { status: r.status, inhalt: r.status === 200 ? lf(r.text) : '' }; }
  for (const p of Object.keys(titelDatei().weiterleitungen ?? {})) { const r = await hole(basis + p); erg[`alt: ${p}`] = { status: r.status, ziel: (r.headers.get('location') ?? '').replace(basis, '') }; }
  return erg;
}

async function vergleich(nurMerken) {
  const git = execFileSync('git', ['rev-parse', '--absolute-git-dir'], { cwd: wurzel, encoding: 'utf8' }).trim();
  const datei = join(git, `pflege-stand-${umgebung}.json`); // im .git-Ordner: bleibt erhalten, wird nie committet
  if (!nurMerken && !existsSync(datei)) ende('Noch kein Stand gemerkt, zuerst „festhalten“.');
  const neu = await stand();
  if (nurMerken) {
    writeFileSync(datei, JSON.stringify(neu));
    console.log(`${umgebung}: ${Object.keys(neu).length} Adressen gemerkt.`);
    for (const [p, x] of Object.entries(neu)) if (x.status >= 400 && !p.startsWith('/llms')) console.log(`Achtung: ${p} antwortet mit ${x.status}`);
    return;
  }
  const alt = JSON.parse(readFileSync(datei, 'utf8'));
  let anders = 0;
  for (const p of new Set([...Object.keys(alt), ...Object.keys(neu)])) {
    for (const k of new Set([...Object.keys(alt[p] ?? {}), ...Object.keys(neu[p] ?? {})])) {
      const a = String(alt[p]?.[k] ?? '(fehlt)'), b = String(neu[p]?.[k] ?? '(fehlt)');
      if (a === b) continue;
      let i = 0;
      while (a[i] === b[i]) i++;
      console.log(`ANDERS ${p} – ${k}\n  vorher:  ${a.slice(Math.max(0, i - 40), i + 120)}\n  nachher: ${b.slice(Math.max(0, i - 40), i + 120)}`);
      anders++;
    }
  }
  console.log(anders ? `${anders} Unterschiede.` : `${umgebung}: alles wie vorher (${Object.keys(neu).length} Adressen).`);
  if (anders) process.exitCode = 1;
}

/** Felddefinitionen aus wp-content/<prefix>/metabox der lokalen Seite ins Repo; was nur im Repo steht, wird gemeldet. */
function felderHolen() {
  if (umgebung !== 'lokal') ende('Felder werden nur lokal geändert und von dort geholt.');
  const repo = ordner('metabox', 'wordpress/metabox');
  const seite = join(lokaleSeite().pfad, 'wp-content', e.prefix, 'metabox');
  const jsons = (o) => (existsSync(o) ? readdirSync(o).filter((n) => n.endsWith('.json')) : []);
  const lies = (d) => JSON.parse(readFileSync(d, 'utf8'));
  let neu = 0;
  mkdirSync(repo, { recursive: true });
  for (const n of jsons(seite)) {
    const j = lies(join(seite, n));
    if (existsSync(join(repo, n)) && Number(j.modified ?? 0) <= Number(lies(join(repo, n)).modified ?? 0)) continue;
    // Der Builder lässt „inline“ weg, solange es an ist, macht beim nächsten Einlesen und Speichern aber „aus“ daraus.
    for (const f of j.fields ?? []) if (f.type === 'button_group') f.inline ??= true;
    writeFileSync(join(repo, n), JSON.stringify(j, null, 4) + '\n');
    console.log(`geholt: ${n}`);
    neu++;
  }
  for (const n of jsons(repo)) if (!existsSync(join(seite, n))) console.log(`nur im Repo: ${n}`);
  if (!neu) console.log('Nichts Neues im Meta-Box-Builder.');
}

const schreiben = (datei, daten) => {
  console.log(`${umgebung}, ${ausfuehren ? 'wird ausgeführt' : 'Probelauf (nichts geändert, ausführen mit --ausfuehren)'}`);
  console.log(wp(datei, daten).trim());
};
const befehle = {
  sichern,
  festhalten: () => vergleich(true),
  vergleichen: () => vergleich(false),
  'felder-holen': felderHolen,
  felder: () => schreiben('felder.php'),
  titel: () => schreiben('titel.php', titelDatei()),
  formular: () => schreiben('formular.php', { formulare: e.formulare ?? ende('„formulare“ fehlt in pflege.json.') }),
  schutz: () => schreiben('schutz.php', { schutz: e.schutz ?? {} }),
};
if (!Object.hasOwn(befehle, befehl ?? '')) ende(`Befehl fehlt oder ist unbekannt. Möglich: ${Object.keys(befehle).join(', ')}`);
await befehle[befehl]();
