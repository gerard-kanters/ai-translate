---
name: ai-translate
description: Projectkennis voor de WordPress-plugin AI Translate. Altijd lezen bij wijzigingen aan README.md, wordpress.org-vermelding, plugin-header, versie of publicatie.
---

# AI Translate

WordPress-plugin. Bron: `/opt/ai-translate` op productie (85.215.200.94). GitHub-commits gaan **vanuit deze map**. Remote: `git@github.com:gerard-kanters/ai-translate.git`, branch `master`.

## Werkomgeving (Codex op Windows)

Codex draait **lokaal op de Windows-laptop**, niet via SSH op een Linux-server. Geen `ssh`, geen `scp`, geen `rsync` naar de server vanuit de shell.

- **Code lezen en bewerken:** via Samba. `Z:\opt\ai-translate` (ook bereikbaar als `\\ai-server\Data\opt\ai-translate`) is `/opt/ai-translate` op de ontwikkelserver 192.168.1.22. Gebruik Read, Edit, Write, Glob en Grep op dat Windows-pad. Wijzigingen staan direct op de server.
- **Linux-commando's:** alleen via de MCP `linux-tools-development` (draait op 192.168.1.22). Gebruik daar `execute_shell_command`, `git_command`, `wp_cli`, `mysql_query`, `log_tail`, `restart_service` en `reload_service`. Paden in die commando's zijn Linux-paden (`/opt/ai-translate/...`), nooit `Z:\`.
- **Git:** Codex doet commit en push voor de gebruiker, op verzoek. De MCP-tool `git_command` faalt op deze repo met `dubious ownership`; gebruik: `execute_shell_command` met `export HOME=/root; git -C /opt/ai-translate <commando>` (zonder `HOME` faalt git met `$HOME not set`; `/opt/ai-translate` staat als safe.directory in `/root/.gitconfig`). Draai geen git in PowerShell/Bash op `Z:\`: de Windows-git ziet de Samba-map met afwijkende eigenaar en regeleinden. Bij commit en push: eerst `git status` bekijken, alleen de bedoelde bestanden stagen (er kunnen ongerelateerde wijzigingen in de werkmap staan).
- **Commando's draaien als:** `root` (`execute_shell_command` meldt `user: root`). Gebruik daarom `wp ... --allow-root`.
- **Productie (85.215.200.94) en `W:\`:** geen MCP-toegang en `W:\` is niet gemapt op deze machine. Niets op productie wijzigen zonder uitdrukkelijke opdracht. Productie is ook geen bron voor de SVN-release.
- **SVN:** de release draait lokaal op deze machine in `C:\ai-translate-svn` (PowerShell, `release.ps1`), niet op de Linux-server en niet via de MCP.
- **Regeleinden:** bestanden via Samba schrijven met LF (zie readme-regels). Controleer na een Write dat er geen CRLF in staat.
- **Code zoeken: gebruik graft eerst.** De MCP-server `graft` indexeert de PHP-code van deze plugin (getest: `apply_html_lang_dir` in `includes/class-ai-ob.php` wordt gevonden). Gebruik graft vóór Grep of Read:
  - Waar staat X / hoe werkt Y: `graft_find_code` (met `in: "ai-translate"` om binnen deze plugin te blijven).
  - Alle voorkomens van een symbool of string: `graft_find_all`.
  - Wie roept dit aan, wat raakt een wijziging: `graft_trace_calls`, altijd vóór een hernoeming of signatuurwijziging.
  - API van één bestand (bijv. `class-ai-ob.php`): `graft_file_api` in plaats van het hele bestand te lezen.
  - Oriëntatie: `graft_repo_map`. Verse index controleren: `graft_check_freshness`.
  - De graft-tools zijn deferred. Laad ze in één keer met ToolSearch: `select:mcp__graft__graft_find_code,mcp__graft__graft_find_all,mcp__graft__graft_trace_calls,mcp__graft__graft_file_api,mcp__graft__graft_repo_map,mcp__graft__graft_check_freshness`.
  - De graft-server indexeert heel `/opt` (meerdere repo's); paden in resultaten beginnen met `ai-translate/`. Lees daarna alleen de bestanden of regels die graft aanwijst, via het Samba-pad `Z:\opt\ai-translate\...`.
  - Grep blijft nodig voor tekst in README, `.po`/`.pot`, JS/CSS, strings en SQL die graft niet als symbool kent.
  - Staat `graft_check_freshness` op STALE voor `ai-translate/` of kloppen regelnummers niet na een recente wijziging: herbouw met `execute_shell_command` (`export HOME=/root; graft build /opt/ai-translate`). De index wordt elke 5 minuten door een cron van root herbouwd (`graft build /opt/ai-translate`, naast dezelfde cron voor `davilex-nabouw`). Net na een wijziging kan hij dus tot 5 minuten achterlopen; herbouw dan zelf met het commando hierboven.
  - `/graft/` en `.ignore` in de repo zijn lokale graft-bestanden en horen niet in GitHub.
- **Skill koppelen:** `.Codex/skills/ai-translate` is een symlink naar `.cursor/skills/ai-translate`. Aanmaken met `execute_shell_command` op de server, niet via Windows (Samba maakt geen werkende Linux-symlink).

Nooit een clone of checkout over `/opt/ai-translate` zetten: dat wist `.git` en lokale bestanden die niet in GitHub staan (`.syncignore`). Nooit uitwijken naar `/tmp/ai-translate-gh`. Als `.git` ontbreekt: alleen de `.git`-map terugzetten, geen `checkout`/`reset --hard`.

Publicatie naar wordpress.org gaat via SVN (`plugins.svn.wordpress.org/ai-translate`), niet automatisch vanuit GitHub.

Lokale SVN-checkout op deze Windows-machine: `C:\ai-translate-svn` (`trunk`, `tags`, `assets`, `languages`, plus `release.ps1`, `sync-to-trunk.ps1`, `exclude.txt`). Alle SVN-commando's draaien lokaal in PowerShell (niet via de Linux-MCP). Zie ook de skill `ai-translate-svn` in `C:\ai-translate-svn\.cursor\skill\`.

**Broncode voor een release komt van `Z:\opt\ai-translate` (development).** Productie (`W:\`, 85.215.200.94) is geen bron meer voor wordpress.org en gaat uit. `W:\` is op deze machine niet gemapt. Wat op Z: staat met het gevraagde versienummer, ís de release; zet dus eerst `Version:` en `Stable tag:` goed en commit naar GitHub.

Release: publiceer altijd met `.\release.ps1 -Tag x.y.z -Message "x.y.z: korte tekst voor gebruikers"` in `C:\ai-translate-svn`. `-Message` is het commitbericht van trunk (zichtbaar in de ontwikkellog op wordpress.org): kort, gericht op gebruikers, zonder jargon; de tag-commit heet vast `Tag x.y.z`. Het script vraagt via `Read-Host` om `ja`; dat kan Codex niet in de niet-interactieve shell invullen en het hoort bij de gebruiker, dus de gebruiker draait het commando zelf in een eigen terminal. `exclude.txt` sluit ook `graft/` en `.ignore` uit. Robocopy, `svn copy` en `svn commit` niet zelf nabouwen. Het script synct Z: → trunk (robocopy zonder `/MIR`, uitsluitingen uit `exclude.txt`), controleert `Version` = `Stable tag` = `-Tag`, doet `svn update`, maakt `tags/{versie}`, en vraagt vóór de commit om `ja`; trunk en tag worden in twee commits gepubliceerd. Zonder `-Tag` gaat alleen trunk (stable tag blijft). `sync-to-trunk.ps1` is alleen de lokale sync zonder commit. Commitaccount: `gkanters`, wachtwoord in de Subversion-credentialstore; niet in de repo zetten. De `ja`-bevestiging komt van de gebruiker, niet van Codex, en `release.ps1` start Codex alleen op uitdrukkelijk verzoek omdat het naar wordpress.org publiceert.

Let op: `release.ps1` verwijdert een bestaande tag met hetzelfde nummer en maakt die opnieuw. Dat botst met de regel dat bestaande tags niet wijzigen. Gebruik `-Tag` dus alleen met een nieuw versienummer, tenzij de gebruiker uitdrukkelijk om vervanging vraagt. Verwijderde bestanden in Z: verdwijnen niet vanzelf uit trunk (geen `/MIR`); controleer `svn status` op wezen. `/MIR` of een map-overschrijven over `trunk` vernielt `.svn`. Bovenste SVN-map `assets\` zijn banners/screenshots van de pluginpagina; plugin-JS/CSS staat in `trunk\assets\`. Release: `svn update`, Git → `trunk` (zelfde uitsluitingen als `.syncignore`), controleren dat `Version` en `Stable tag` gelijk zijn, `svn copy trunk tags/{versie}`, daarna één commit van trunk én de nieuwe tag. Bestaande tags niet wijzigen. `/MIR` of een map-overschrijven over `trunk` vernielt `.svn`.

## Readme (wordpress.org-titel)

De grote titel op https://wordpress.org/plugins/ai-translate/ komt uit de **eerste regel** van `README.md`.

Verplicht formaat:

```
=== AI Translate: Affordable Context-Aware Translation ===
Contributors: gkanters
Tags: ...
Requires at least: ...
Tested up to: ...
Stable tag: ...
Requires PHP: ...
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Translate your site using AI in any language. Fast caching, SEO-friendly and cost-effective. Auto detect browser language.
```

Live op wordpress.org: tag **2.3.17** (SVN r3773695, 29-10-2026; trunk en `tags/2.3.17` hebben `Stable tag` 2.3.17; zie https://wordpress.org/plugins/ai-translate/advanced/). Er is bewust geen tag 2.3.16: die versie staat alleen op GitHub en zit in 2.3.17. GitHub-bron staat op **2.3.18** (commit 486a9b3), nog niet naar wordpress.org: dat vraagt `release.ps1 -Tag 2.3.18 -Message "…"` door de gebruiker. GitHub alleen wijzigt wordpress.org niet. `release.ps1` stopt nu als de tag al bestaat (`-ReplaceTag` om te vervangen) en waarschuwt voor bestanden in trunk die niet meer in de bron staan.

- Titel = pluginnaam + korte belofte. Geen hele marketingzin; wordpress.org toont titel én korte beschrijving onder elkaar.
- Titel en korte beschrijving mogen **niet identiek** zijn. De korte beschrijving herhaalt de titel niet.
- `Contributors` op een **eigen regel**. Nooit op dezelfde regel als `=== titel ===`.
- Contributors is de wordpress.org-accountnaam `gkanters`, niet "Gerard Kanters".
- Na de kopregels een **lege regel**, daarna de korte beschrijving als gewone zin. Niet wrappen in `= ... =` (dat wordt een tussenkop).
- Alleen LF-regeleinden. Geen CRLF: die plakken kopregels aan elkaar.
- In `ai-translate.php` blijft `Plugin Name: AI Translate` (dat is de naam in wp-admin).

Misser 13-08-2026: titel en Contributors stonden op één regel. wordpress.org toonde daardoor `AI Translate === Contributors: Gerard Kanters`.

Een readme-only correctie op wordpress.org vereist commit in SVN `trunk` én in de map van de huidige `Stable tag` (live: 2.3.15). Alleen GitHub wijzigt de pluginpagina niet.

Controle bij "SVN bijgewerkt maar pagina ongewijzigd": vergelijk de eerste regel van de live tag-readme (`https://plugins.svn.wordpress.org/ai-translate/tags/2.3.15/README.md`, de huidige stable tag) met GitHub. wordpress.org leest de titel uit de stable-tag-readme, niet uit git. `Stable tag` in trunk moet gelijk zijn aan een bestaande map onder `tags/`. Een tag in de readme zonder die map (of een lagere tag) zet de directory terug of maakt de plugin onbereikbaar. Volgorde bij een release: Git-versie eerst, daarna SVN `trunk` én `tags/{versie}` in één keer met `release.ps1 -Tag {versie}`.

## Page-cache voor ingelogde admins (2.3.12)

Jetpack Subscriptions zet `DONOTCACHEPAGE` op elke frontend-request van iemand met `manage_options` (`is_user_auth()`). AI Translate slaat daardoor de page-cache **niet** meer over voor die admins: de gedeelde cache wordt wél gelezen, daarna plakt `post_process_cached_content()` een eenvoudige admin-balk. Schrijven naar de cache blijft uit (geen admin-HTML in de bezoekerscache). Uitzonderingen die wél skip-read blijven: WooCommerce cart/checkout/myaccount (`AI_Cache_Meta::get_never_cached_post_ids()`), dynamische query-params, en `DONOTCACHEPAGE` zonder `manage_options` (paywall).

De geïnjecteerde balk volgt WordPress: `html { margin-top: 32px }` (46px op smalle schermen) en class `admin-bar` op `<body>`. Vaste menu's (Hestia `.navbar-fixed-top`) blijven op `top: 0`; thema-`margin-top` schuift ze niet onder een `position:fixed` balk. De injectie zet daarom `.navbar-fixed-top` / `.fixed-top` zelf op `top: 32px` (46px op smal scherm) en zet `margin-top` op 0 zodat het niet dubbel verschuift.

Versie staat in `ai-translate.php` (plugin-header) én `README.md` (`Stable tag`).

## Cache-invalidatie per post (multi-domain)

netcare.nl en fortis-ai.eu delen één WordPress-installatie. Cachebestanden staan per domein (`uploads/ai-translate/cache/{domein}/`), maar de metadata-tabel had `UNIQUE (post_id, language_code)`. `$wpdb->replace()` overschreef daardoor de netcare-rij met het fortis-pad (of omgekeerd). Na publicatie van één post werd de admin-tabel-transient geleegd; de rebuild toonde voor netcare.nl bijna alles als 0% gecached, terwijl de HTML-bestanden er nog stonden.

Metadata heeft sindsdien `site_dir` en `UNIQUE (post_id, language_code, site_dir)`. Publicatie wist alleen de cachebestanden van díe post op het huidige domein (via cache-key + metadata), niet de rest van de site.

## Blogindex en `?blogpage` (2.3.15)

Een statische voorpagina plus een aparte berichtenpagina: `is_home()` is daar true en `is_singular()` false. Die index wordt vertaald (`should_skip_page_structure()`).

`AI_URL::map_blog_pagination()` hangt aan `parse_request` prioriteit 100, ná de taalrouter. Alleen de ingestelde berichtenpagina krijgt `paged` uit `?blogpage=N`.

De paginacache voor een gewone `is_paged()`-URL gebruikt het pad. Voor de blogindex telt het paginanummer mee (`posts:{id}:page:{n}`), anders delen `?blogpage=2` en `?blogpage=3` één bestand.

Een menu-item met dezelfde slug als de berichtenpagina mag die URL niet claimen. `resolve_path_to_post()` en `get_or_generate()` slaan types over die geen publieke pagina zijn. Categorie- en tagpaden blijven een archief in `rewriteSingularWithSlugMap()`.

De eenvoudige adminbalk op gecachte pagina's blijft. Die zet vaste menu's (Hestia `.navbar-fixed-top`) onder de balk. De native balk uit PR 11 doet dat niet en valt weg als de extractie niets vindt.

Bij een cache-hit vervangt `AI_OB::refresh_cached_stylesheets()` de WordPress-stylesheetlinks (`rel="stylesheet"`, id eindigt op `-css`) door de links uit het huidige verzoek. De vertaalde tekst en het cachebestand blijven. Zo houdt een menu zijn opmaak na een plugin-update die CSS-bestanden hernoemt. Inline `<style>` en scripts worden niet ververst. Geen versiebump: dit zit in dezelfde bron als 2.3.15 (PR 12, `3faa5a9`).

## Parent/child-pagina's (hiërarchische URL)

De slug-map slaat alleen de leaf (`post_name`) op, niet het pad `parent/child`. Twee bugs mengden die pagina's in een andere taal:

- Cache-`route_id` nam het **eerste** padsegment na `/{lang}/`. Bezoek aan `/es/parent/child/` werd daardoor gecached als de parent. De parent-URL toonde daarna de child-HTML (canonical/title van de child). Ticket: https://wordpress.org/support/topic/mixing-up-parent-child-pages/
- `resolve_path_to_post()` fuzzy-prefix matchte `parent` op `parent/child` en 301'de de child-URL naar de parent.

Fix: `route_id` gebruikt het laatste segment; fuzzy prefix slaat paden met `/` over. `get_page_by_path()` blijft het hiërarchische pad oplossen.

## RTL en geplakte dir="ltr"

Google Docs en Word plakken `dir="ltr"` op koppen, alinea's en lijsten. Dat wint van `dir="rtl"` op `<html>`, waardoor Arabisch en Hebreeuws links uitgelijnd blijven. `apply_html_lang_dir()` haalt die `dir="ltr"` van geneste elementen af. Een expliciete `dir="rtl"` op een genest element blijft staan. `<html>` zelf wordt niet gestript. Bij een LTR-doeltaal blijft `dir="ltr"` staan.

## Site-sync (`.syncignore`)

**Wijzigingen testen op een site:** per site is er een eigen watch-script op de ontwikkelserver in `/root/scripts/`: `watch_update_myvox.sh`, `watch_update_netcare.sh`, `watch_update_vioolles.sh`, `watch_update_heksenendraken.sh`, `watch_update_traders.sh`. De gebruiker start het script in een eigen terminal (`cd /root/scripts && ./watch_update_myvox.sh`, stoppen met Ctrl+C). Het draait in de voorgrond en vergelijkt elke 2 seconden `/opt/ai-translate`; bij een wijziging rsynct het naar de pluginmap van die site (myvox: `/var/www/myvox.eu/wp-content/plugins/ai-translate`, met `--delete`) en herlaadt `php8.5-fpm`. Wijzigingen via Samba op `Z:\opt\ai-translate` staan dus binnen een paar seconden live op die site. De graft-index (`/opt/ai-translate/graft`, elke 5 minuten door cron herbouwd) staat in `.syncignore` en is uit de wijzigingscontrole van de scripts myvox, netcare, vioolles en heksenendraken gehaald; anders volgde elke 5 minuten een sync plus PHP-FPM-reload en kreeg een lopend AJAX-verzoek (bijv. Warm Cache) HTTP 503. `watch_update_traders.sh` heeft die uitsluitingen niet. Na een wijziging van een script moet de gebruiker het opnieuw starten. Codex start of stopt deze scripts niet en laat het draaien; controleer met `ps aux | grep watch_update` of het script actief is voordat je op een site test. Ontbreekt het, vraag de gebruiker het te starten. De sites staan op de ontwikkelserver (myvox.nl: DocumentRoot `/var/www/myvox.eu`, log `/var/log/myvox/apache-error.log`, PHP-log `wp-content/debug.log`).

De watch-scripts (`/root/scripts/watch_update_vioolles.sh` en dezelfde scripts voor myvox, netcare, heksenendraken) rsyncen `/opt/ai-translate` naar de live pluginmap. Ze eisen `/opt/ai-translate/.syncignore` als rsync `--exclude-from`. Na elke sync herladen ze PHP-FPM. Een admin-ajax die dan nog loopt (modelvalidatie) krijgt HTTP 503 als HTML-pagina; de plugin-UI toont dat als `Unexpected token '<'`.

`.syncignore` staat **niet** in GitHub (staat in `.gitignore`). Zonder dit bestand stopt rsync met: `failed to open exclude file .../.syncignore`.

Uitsluitingen: `vendor/`, `tests/`, `.git/`, `.cursor/`, `.Codex/`, `.vscode/`, `.phpunit.cache/`, `.github/`, `composer.json`, `composer.lock`, `phpunit.xml.dist`, `phpcs.xml.dist`, `.gitignore`, `.syncignore`, `AGENTS.md`, `AGENTS.md`, `*.code-workspace`, `update_readme_translations.py`.

## Admin-UI testen (myvox.nl)

Testsite is myvox.nl (draait op de ontwikkelserver, DocumentRoot `/var/www/myvox.eu`, geen belangrijke site; mag even uit). Gebruik Codex in Chrome; de gebruiker logt zelf in. Zorg dat `watch_update_myvox.sh` draait (zie Site-sync).

- Native `confirm()`/`alert()` blokkeren de tab voor de automatisering (screenshots en scripts krijgen een time-out). Overschrijf ze vóór de klik: `window.confirm=()=>true; window.alert=m=>{window.__alert=m}`. Doe dat opnieuw na elke herlading.
- Een JS-aanroep die langer dan ~45 s duurt (bijv. een lus over Warm Cache) geeft een time-out; poll liever met korte aanroepen.
- Admin-JS/CSS krijgt als `ver` de bestandstijd (`filemtime`), zodat browsers na een wijziging direct de nieuwe versie laden. Hardcoded versienummers lieten de oude JS in de browsercache staan.
- Providerwissel, taalkeuze (INSTANT SAVE), Generate Meta/Context en Save Changes slaan direct op de live site op. Noteer vooraf de bestaande waarden en zet ze na de test terug (controleer met `wp option get ai_translate_settings --format=json` in `/var/www/myvox.eu` als `www-data`).
- Het antwoord van `ai_translate_get_api_key` bevat de volledige sleutel van een provider; schrijf die niet in logs of chat. Mask sleutels in testscripts.
- Op myvox.nl verbergt de mu-plugin `disable-update-emails.php` admin-meldingen (`notice-success` enz.), behalve op `page=ai-translate`. Backup van het origineel: `/root/disable-update-emails.php.bak-20261029`.
- Warm Cache werkt per batch (`offset` en `limit` in `ai_translate_warm_cache`); één aanroep voor alle talen liep tegen PHP `max_execution_time = 90` aan (HTTP 500). De knop in `admin-cache-table.js` werkt als een crawler: één taal per aanroep (`limit` 1), 4 aanroepen tegelijk (pool), een mislukte aanroep (bijv. PHP-FPM-reload) wordt één keer herhaald. Dat is veel sneller dan batches die op hun langzaamste taal wachten: een koude pagina met 37 talen kost ~39 s (batches: ~3,5 min), dezelfde orde als het script `/root/scripts/cache-warming.sh` (4 parallel, `curl` met UA `CacheWarmer`). Let op: een `CacheWarmer`-UA zet de API-gelijktijdigheid per pagina op 2 in plaats van 6 (`AI_Batch::translate_plan`) en was in een test juist trager (6,7 s tegen 3,6 s per taal). Het script is snel omdat de segmenten al in de cache staan; voor nieuwe tekst bepaalt de LLM de tijd. Per aanroep geldt `set_time_limit(150)` en een HTTP-timeout van 100 s.
- Snelheid warmen (gemeten op myvox.nl, gpt-6.1-terra, pagina van 59 segmenten): met gecachte segmenten (transients in memcached, sleutel `ai_tr_seg_{taal}_{md5}`, blijft na "Delete Cache" bestaan) 0,5–1 s per taal. Een koude taal kost ~15 s: eerst de inhoud (41 segmenten in 3 parallelle aanroepen, ~7 s), daarna drie opeenvolgende kleine `AI_Batch::translate_plan`-rondes (4, 1 en 1 segmenten, 3,5 s + 2 s + 2 s: titel/meta/slug/inline-JSON) die elk een eigen LLM-roundtrip zijn. Parallel over talen schaalt wel. Opgelost (nog niet uitgebracht): `AI_SEO::prefetch_segments()` zet de meta-teksten (titel, omschrijving, Twitter Cards, JSON-LD) als extra `pf`-segmenten in dezelfde `translate_plan`-aanroep als de pagina (`AI_OB::callback`), en `AI_SEO::mark_translated()` meldt teksten die de paginavertaling al heeft opgeleverd, zodat `maybeTranslateMeta` ze niet nog eens naar de API stuurt (dat gaf een dubbelvertaalde titel zoals "Information om MyVox"). Koude taal: ~14 s → ~10 s. De rest is de LLM-tijd voor de inhoud (~7–10 s per ronde, nauwelijks afhankelijk van de chunkgrootte; chunks van ~8 in plaats van 15 won maar 1–2 s). Nog open: publiceren van een nieuwe pagina duurt ~70 s omdat `AI_Slugs::get_or_generate` de slug per taal een voor een vertaalt (37 × ~2 s); parallel doen zou dat tot enkele seconden terugbrengen. Meten zonder de plugin te wijzigen kan niet: de aanroepen lopen via `Requests::request_multiple`; ik gebruikte tijdelijke `error_log`-regels in `class-ai-batch.php` en heb die weer teruggezet.
- Transients (segmentcache) staan in memcached; `wp transient delete --all` raakt ze niet en `wp cache flush` wist ook de cache van andere sites op dezelfde memcached.

## Segmentcache, modelparameters en achtergrondtaken (2.3.18)

- **Segmentcache:** vertaalde segmenten staan in de tabel `{prefix}ai_translate_segments` (`AI_Segment_Store`), niet meer alleen in transients. Hash = `md5("type|md5(tekst)")`, plus `|g{signature}` als een glossary-regel op de tekst past (`AI_Translate_Core::glossary_signature`). Oude `ai_tr_seg_*`-transients worden eenmalig gelezen en gekopieerd, tot de gebruiker de cache wist (`ai_translate_seg_legacy_off`). Taal wissen, alles wissen en menucache wissen raken nu echt de opslag (menu: alleen type `menu`). Dagelijkse opruimtaak `ai_translate_segments_purge`. Delete Cache per pagina wist alleen de pagina-cache, niet de segmenten.
- **Modelparameters** (`AI_Translate_Core::adjust_body_for_model`): GPT-5 en nieuwer (incl. `gpt-6-luna`, `gpt-6.1-terra`; `is_gpt5_or_newer`) krijgen expliciet `reasoning_effort` (`low`, origineel gpt-5: `minimal`; GPT-6 weigert `minimal`). `deepseek-flash` krijgt `thinking: disabled`. Zonder dit denken de modellen zelf mee: 3,7–6,3 s en 2–3× zoveel output tegen ~2 s. Controleer nieuwe modelnamen tegen deze regexen, maar die zijn alleen de valbak: bij het activeren van een model meet `AI_Translate_Core::probe_reasoning_params()` (aangeroepen in `validate_api_settings`) of het model denkt (`reasoning_tokens` zonder parameter, ≥ 20) en probeert `REASONING_PROBE_CANDIDATES` tot één de tokens tot een vijfde of minder terugbrengt (een ontbrekend veld telt als 0: DeepSeek laat het weg zodra denken uit staat). Het resultaat staat in `settings['reasoning_params'][provider][model]` en wint van de regexen in `adjust_body_for_model`; bij geen resultaat blijven de regexen gelden. Gemeten: gpt-6-luna → `reasoning_effort low` (113 → 0 tokens), deepseek-flash → `none` (434 → 0), deepseek-v4-pro → `none` (1924 → 0), gpt-4.1-mini → niets nodig. De probe duurt 2–30 s (tijdslimiet 150 s) en draait alleen als er nog geen resultaat voor dat model staat (`reasoning_probe_needed`, ook "niets nodig" wordt bewaard, met `v` = `REASONING_PROBE_VERSION`), omdat de instellingenpagina bij elke keer openen valideert (JS `scheduleApiValidation` bij het laden); een mislukte basisaanvraag wordt niet bewaard en dus opnieuw geprobeerd. Ook de temperatuurproef wordt overgeslagen als `temperature_supported` al bekend is. De sanitizer geeft `temperature_supported` en `reasoning_params` door; voorheen verdwenen die in admin-aanroepen.
- **Publiceren:** `save_post` roept `AI_Slugs::prime()` aan, dat de slugtitels voor alle talen parallel vertaalt (`AI_Batch::prefetch_for_languages`); daarna zijn de `get_or_generate`-aanroepen cache-treffers (45–70 s → ~8 s).
- **Achtergrond voorwarmen:** `AI_Prewarm`, instelling `prewarm_on_publish` (standaard uit): `save_post` plant `ai_translate_prewarm_post` (WP-Cron, +30 s); werkt talen in groepjes van 4 af via `warm_cache_batch`, binnen ~200 s, daarna een vervolgtaak. Getest: 37 talen in 47 s.
- **API-sleutel:** de pagina en `ai_translate_get_api_key` geven alleen `KEY_MASK` terug. `resolve_posted_api_key()` vervangt het masker door de bewaarde sleutel in `get_models` en `validate_api`; opslaan met het masker laat de sleutel staan. Een getypte sleutel wordt gewoon gebruikt.
- **Meldingen:** resultaten van Delete/Warm Cache staan op de pagina (`.ai-translate-notice`, geen `.notice`, want sites verbergen die); bij een herlading via `sessionStorage`.
- **Tests:** `php vendor/bin/phpunit` in `/opt/ai-translate` (141 tests); stubs in `tests/stubs/class-stubs.php` (echte `AI_Translate_Core` wordt niet geladen).

## Plugin-UI-vertalingen (`languages/`)

Broncatalogus: `wp i18n make-pot . languages/ai-translate.pot --exclude=vendor,tests,docs --allow-root`. Compileren: `wp i18n make-mo languages --allow-root`. Controle: `msgfmt --check --check-format` en `msgcmp languages/ai-translate-XX.po languages/ai-translate.pot`.

Dit gaat vaak fout. Niet gebruiken:

- `msgmerge` met fuzzy matching: koppelt ongelijke zinnen (bijv. "Show language flags" → "Geen taal geselecteerd").
- `msguniq` zonder `--use-first`: plakt twee `msgstr` achter elkaar tot één string.

Regels:

- Exact 1 `msgid` bij 1 `msgstr` (meervoud: `msgstr[0]` … `msgstr[n]` volgens `Plural-Forms`).
- Geen `#~`-regels (verouderde strings die niet meer in de `.pot` staan).
- Geen `#, fuzzy`.
- Placeholders in `msgstr` moeten overeenkomen met de `msgid` (`%s` vs `%1$s`).
- Geen dubbele vertaling in één `msgstr` (twee zinnen aan elkaar geplakt).

Admin-JS-teksten horen via `wp_localize_script()` uit PHP-`__()` te komen, anders staan ze niet in de `.pot`. Engelse `|| 'fallback'` in JS is alleen noodtekst; de bronstring moet in PHP staan.

## RTL (Arabisch, Hebreeuws)

`dir="rtl"` op `<html>` is niet genoeg. Plakken vanuit Google Docs of Word zet `dir="ltr"` op koppen, alinea's en lijsten. Dat attribuut overschrijft de paginarichting, dus de tekst blijft links uitgelijnd terwijl `<html dir="rtl">` klopt. `AI_OB::apply_html_lang_dir()` haalt die geneste `dir="ltr"` weg bij ar/he (ook bij een cache-hit). Een expliciete `dir="rtl"` op een element blijft staan.

## Temperature bij modelactivering

Vertaalverzoeken sturen `temperature` 0 mee. GPT-6 (Luna, Sol) weigert die waarde met HTTP 400 (`param: temperature`). De batch slaat een niet-200 stil over, dus de pagina blijft onvertaald.

Een mislukte chat-test in de admin toont de `error.message` van de provider, niet de ruwe JSON. `esc_html` op die JSON maakte aanhalingstekens zichtbaar als `&quot;` omdat de status via `textContent` wordt gezet.

Bij activeren in de admin (`validate_api_settings`) gaat er een extra test met `temperature` 0 mee. Wijst de provider die waarde af, dan komt het model in `ai_translate_settings['temperature_supported'][provider][model] = false` en laten latere verzoeken de parameter weg. Een geslaagde test zet `true`. Geen uitkomst (timeout, andere fout) overschrijft niets. GPT-5 en de o-serie blijven zonder opgeslagen uitslag zonder temperature, tot de admin het model opnieuw activeert.

Ontbreekt die uitslag toch (model via het formulier opgeslagen, of Luna opnieuw gekozen zonder afgeronde test), dan weigert de provider de vertaling en blijft de pagina in de brontaal. De batch ziet die afwijzing, bewaart `false` en probeert hetzelfde verzoek meteen opnieuw zonder `temperature`.

`tests/probe-admin-models.php` (niet live, staat in `.syncignore`) loopt de dropdown na. `list` telt alleen. Een providernaam of `all` roept per model `validate_api_settings` aan, dezelfde check als een model kiezen in de admin (chat plus temperature 0). Het actieve model blijft staan.

Admin-dropdown (`AI_Translate_Core::filter_admin_models`): naast image/audio/embedding ook OpenAI-families die de chat-test falen (`instruct`, `search-preview`, `search-api`, `-chat-latest`, `gpt-*-pro` snapshots, `gpt-live`, `o3-pro`) en Groq Orpheus (spraak). OpenRouter/DeepInfra: `:batch`, embedding-IDs zonder het woord embedding (bge/e5/gte/…), muse-spark (18+), sakana (regio), plus concrete IDs die privacy/guardrails/credits, een default-`max_tokens`=context of een chat-timeout van 20s falen. Tijdelijke 429 blijft in de lijst. Provider custom wordt niet meegenomen in de alle-modellen-test: daar vult de beheerder zelf URL en model in. Provider **custom** blijft de bestaande `/models`-flow houden (URL + model invullen).

`validate_api_settings` gebruikt dezelfde `adjust_body_for_model()` als de vertaalrequests.

## Beveiliging en helpers (2.3.19, nog niet gecommit)
- `includes/helpers.php`: `path_is_inside()` (realpath-containment, gebruikt bij cachebestand verwijderen), `rate_limit_hit()` (teller via object cache met incr-eerst; sommige drop-ins laten `wp_cache_add` een bestaande key overschrijven; transient-fallback), `lang_is_offered()` (taal-allowlist).
- REST `ai-translate/v1/batch-strings`: taal moet aangeboden zijn, 30 verzoeken/min per IP (429), uurbudget strings via filter `ai_translate_rest_hourly_string_budget` (standaard 1500), pagina-HTML-cache op URL zonder query.
- `AI_Slugs::get_or_generate` vertaalt niets voor onbekende talen. Slug-warm-up draait via WP-Cron (`AI_Slugs::WARMUP_HOOK`, `schedule_warmup`/`run_warmup`), niet meer in `init`.
- Test: 154 PHPUnit-tests; rate limit live getest op myvox (30x 200, daarna 429).
- REST-route `batch-strings` staat in `includes/class-ai-rest-strings.php` (`AI_REST_Strings`, kleine methoden + `tests/Unit/AI_RESTStringsTest.php`). Resultaten gaan alleen naar `AI_Segment_Store` (type `attr`); oude `ai_tr_attr_*`-transients worden nog gelezen, niet meer geschreven.
- `AI_Translate_Core::api_base_url($provider, $settings)` is de enige plek voor "basis-URL of custom URL".
- Tests: 174. REST-stubs in `tests/stubs/wp-rest-stubs.php` (aparte file: namespace-mix mag niet in class-stubs.php).
- Sync naar myvox loopt soms achter: handmatig `rsync -a includes/ <plugins>/ai-translate/includes/` + `chown www-data`.

## Bestandsindeling (2.4.0)
`ai-translate.php` (311 regels) bevat alleen de plugin-header, site-pad-helpers, textdomain, activatie/deactivatie, row-meta en action-links, en `require_once`-regels. De code die eerder in dit bestand stond staat per onderwerp in `includes/`, geladen op dezelfde plek (volgorde van hooks onveranderd): `attr-transients`, `rewrite-rules`, `request-filters`, `frontend-output`, `catalog-strings`, `request-routing`, `permalinks`, `cache-invalidation`, `fallback-routing`, `query-filters`, `language-switcher`, `nav-menus`. Plugin-bestandspad: constante `AI_TRANSLATE_PLUGIN_FILE` (niet `__FILE__` in die bestanden). Instellingen opschonen: `AI_Settings_Sanitizer`; admin-pagina: `render_*_section()`-functies in `admin-page.php`.

## Gedeelde helpers (2.4.0, alle met unit tests)
Functiebestanden zonder hooks, geladen vóór de onderwerpbestanden; nieuwe code hergebruikt deze in plaats van eigen varianten:
- `includes/request-path.php`: `ai_translate_request_uri()` (gesaneerd, dubbel gecodeerde `%25` eenmalig gedecodeerd), `ai_translate_request_path($root_when_empty)` (zonder querystring en zonder WP-submap), `ai_translate_lang_in_path($path)` (eerste segment van twee letters, of null; of de taal aangeboden wordt beslist de aanroeper).
- `includes/routing-query.php` (parse_request): `ai_translate_route_to_archive()`, `ai_translate_route_to_post()`, `ai_translate_unique_published_post()` (twijfelgeval = null), `ai_translate_clear_post_query_vars()`.
- `includes/language-redirect.php` (template_redirect): `same_lang`, `lang_prefixed_path`, `strip_lang_prefix`, `lang_param_target_path`, `served_lang`, `path_has_non_latin_script`, `lang_request_refused`, `serve_404`, `use_locale_of` (alle met prefix `ai_translate_`). De cookie bepaalt de taal alleen op de homepage; een taal in de URL wint.
- Bij elke wijziging aan routing of redirects: voor én na dezelfde URL-lijst met en zonder cookie (status + redirect) naast elkaar leggen op myvox; de PHPUnit-tests dekken alleen de beslisfuncties, niet de volgorde van de regels in de closures.
- `release.ps1`/uitsluitlijst in `C:\ai-translate-svn` controleren voor een release: de nieuwe bestanden (12 onderwerpbestanden, `request-path`, `routing-query`, `language-redirect`, `class-ai-rest-strings`, `class-ai-settings-sanitizer`) moeten meegaan.
