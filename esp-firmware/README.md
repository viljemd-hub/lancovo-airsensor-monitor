# Lancovo rele krmilnik (sirena + ostali izhodi)

Referenčni Arduino sketch za ESP8266 + 3.3V rele modul(e), ki ga kliče
`lib/siren.php` (POST `/relay`). **Še ni flashan/ožičen** — čaka na fizični
priklop, glej glavni pogovor s uporabnikom 2026-12-24.

## Zakaj POST, ne GET

Na uporabnikovo izrecno željo: GET URL se lahko sproži po nesreči (predogled
povezave, brskalnikova zgodovina, proxy/access logi, crawler), POST pa ne.

## API

```
POST /relay
Content-Type: application/json
{"output": "siren", "state": "on", "key": "<skupni ključ>"}
```

Odgovor `200 {"ok":true}`, ali `401`/`404`/`405` ob napaki.

```
GET /status
```
→ seznam imen razpoložljivih izhodov (za preverjanje, da je firmware pravilen).

## Dodajanje novega izhoda

V `main.ino` dodaj vrstico v `OUTPUTS[]`, npr.:
```cpp
OutputDef OUTPUTS[] = {
    { "siren", D1 },
    { "luc_na_dvoriscu", D2 },
};
```
Nič drugega se ne spremeni — `output` v POST telesu izbere pravi GPIO.

## Konfiguracija

Ob prvem zagonu (ali ob resetu WiFi nastavitev) naprava odpre WiFiManager
portal `Lancovo-Rele-Setup` (geslo `nastavitev`), kjer se poleg WiFi
poverilnic vnese tudi skupni ključ — ta mora biti enak tistemu, ki ga admin
vnese v orodjarno (`/zrak-lancovo/admin/`, polje "Skupni ključ").

## Pred fizičnim priklopom na pravo sireno

1. Bench-test z LED namesto releja (varnostno pravilo iz ostalih ESP
   projektov na tej strani — glej access-control projektno memo).
2. Preveri polariteto releja (`RELAY_ACTIVE_LOW` v kodi, večina cenenih
   modulov je active-LOW).
3. Šele nato priklopi na pravo sireno/napajanje.

## Stanje

- Koda: napisana, ni compile-tested (potreben PlatformIO/Arduino IDE z
  ESP8266WiFi + WiFiManager + ArduinoJson knjižnicami).
- Strojna oprema (ESP8266 + 3V rele) je pri uporabniku na zalogi, še ni
  ožičena.
- `siren_relay_ip` in `siren_relay_key` v admin orodjarni ostaneta prazna /
  `siren_enabled` izklopljen, dokler se to ne zgodi — collector.php takrat
  samo beleži alarme v dnevnik, brez klica releja.
