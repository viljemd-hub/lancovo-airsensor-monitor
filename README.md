# Lancovo AirSensor Monitor

Javni dashboard kakovosti zraka (PM1/PM2.5/PM10) za lokacijo Lancovo, z
admin orodjarno za pragove in zunanjo sireno. Povsem ločen projekt od
glavnega CM (channel manager) ekosistema — lasten repo, lastna SQLite baza,
brez odvisnosti od CM podatkov ali kode.

## Arhitektura

```
BleBox AirSensor (192.168.2.157)
  lokalni HTTP/JSON API, brez oblaka, brez prijave
        |
        v  (cron, vsako minuto)
collector.php -> SQLite (data/airsensor.sqlite)
        |                    |
        v                    v
index.php (javni)     admin/index.php (CM Admin login)
api/current.php              - pragovi PM2.5/PM10 + histereza
api/history.php              - ročna potrditev alarma
widget.js / embed.php        - ročni test sirene
        |
        v (POST /relay, ko bo rele ožičen)
ESP8266 + 3V rele -> sirena
```

## Zakaj POST, ne GET za rele

Na izrecno uporabnikovo željo: GET URL se lahko sproži po nesreči (predogled
povezave v brskalniku, proxy/access logi, crawlerji). Glej `esp-firmware/README.md`.

## Alarm logika

- Prag se šteje za preseženega po `confirm_readings` zaporednih meritvah nad
  pragom (privzeto 2) — prepreči lažni alarm ob enkratnem izstopajočem vzorcu.
- Sirena tuli, dokler: (a) admin ročno potrdi preko orodjarne (ugasne sireno,
  a se alarm ne bo ponovno sprožil za isto trajajočo prekoračitev — šele ko
  vrednost pade pod mejo histereze, se sistem "re-arm-a"), ali (b) vrednost
  sama pade pod prag minus histereza (`hysteresis_pct`, privzeto 10%) za
  `confirm_readings` zaporednih meritev.

## Vgradnja na druge strani

Glej dno javnega dashboarda (`index.php`) za generirane snippet-e — JS widget
(`widget.js`) ali `<iframe>` (`embed.php`). **Widget.js namenoma ne vsebuje
trdo kodirane domene** — API naslov izpelje iz lastnega `<script src>`, zato
ob morebitni menjavi domene ni treba spreminjati kode, samo URL v snippetu.

## Deploy

**Pomembna past, ugotovljena 2026-12-24**: ta repo/razvoj živi na GN7, a
GN7-jev `/etc/hosts` preusmerja `apartmamatevz.si` na `192.168.2.146` (t630)
— pravi produkcijski strežnik. GN7-jev lasten Apache je nastavljen z istim
`ServerName`, a ga javnost (in celo GN7 sam) nikoli ne doseže za to domeno.
**Vsaka sprememba mora biti ročno prekopirana na t630**, enako kot pri drugih
CM modulih (glej `t630_57_commit_policy` / `a1_gn7_t630_architecture_split`
projektne opombe za širši kontekst te arhitekture).

```bash
rsync -a --exclude 'data/' /var/www/html/cloude/zrak-lancovo/ 192.168.2.146:/tmp/zrak-lancovo-sync/
ssh 192.168.2.146 "sudo rsync -a /tmp/zrak-lancovo-sync/ /var/www/html/zrak-lancovo/ --exclude data/ \
    && sudo chown -R server:www-data /var/www/html/zrak-lancovo \
    && rm -rf /tmp/zrak-lancovo-sync"
```

Na t630 pazi: `/etc/apache2/sites-enabled/000-default*.conf` tam NISO
symlinki na `sites-available` (za razliko od GN7) — vsaka Apache sprememba
(nov `<Directory>` blok ipd.) mora iti neposredno v `sites-enabled/`.

Cron (`/etc/cron.d/airsensor-collector`, teče kot `www-data` vsako minuto)
in Apache `<Directory>` zaščita za `admin/` (deljena CM Admin prijava,
`/etc/apache2/cm_admin.htpasswd`) ter `data/` (popoln deny) morata biti
nastavljena na OBEH straneh (GN7 dev kopija + t630 produkcija).

## Stanje (2026-12-24)

- Zajem, javni dashboard, admin orodjarna, widget/embed: **zgrajeno in
  preverjeno v produkciji na t630**.
- ESP8266 + 3V rele sirena: uporabnik ima strojno opremo, **še ni ožičena/
  flashana**. `siren_enabled` je privzeto izklopljen — collector le beleži
  alarme v dnevnik, brez klica releja, dokler se to ne spremeni v admin
  orodjarni.
