# Lancovo AirSensor Monitor — slovenske opombe

Glej [README.md](README.md) za polna navodila (v angleščini); tukaj je samo
kontekst, zakaj je ta projekt nastal in zakaj je objavljen javno.

## Zakaj

V Lancovem (in podobnih krajih) marsikdo zaradi enega neodgovornega
kurjača redno diha slab zrak, brez kakršnega koli preverljivega dokaza o
tem, razen občutka. BleBox AirSensor sam po sebi že da dober lokalni API,
ta projekt pa iz njega naredi:

- javen, vedno dostopen dashboard (brez prijave) za vso soseščino,
- zgodovino, ki ostane tvoja — ne odvisna od tega, koliko nazaj BleBoxov
  oblak hrani podatke,
- pragovni alarm, ki lahko resnično nekaj sproži (sirena/rele), ne samo
  pokaže številko,
- widget, ki ga lahko kdorkoli prilepi na svojo stran (vaška stran, forum,
  karkoli) — brez lastnega strežnika.

## Razmerje do BleBoxovega AirMap-a

BleBox ima svoj globalen, javen zemljevid meritev vseh AirSensor naprav na
[airmap.blebox.eu](https://airmap.blebox.eu/en) — če želiš svojo napravo
tudi tam, je to ločena nastavitev v BleBoxovem oblaku, popolnoma neodvisna
od tega projekta. Oboje lahko teče hkrati na isti napravi brez težav — ta
projekt bere isti lokalni API, ne glede na to, ali je oblačno poročanje
vklopljeno ali ne.

Ideja: tvoja naprava lahko hkrati prispeva k **globalnemu** pregledu
kakovosti zraka (BleBox AirMap) IN služi **lokalni skupnosti** kot
konkreten, preverljiv in nastavljiv alarm — eno ne izključuje drugega.

## Stanje pri meni (Lancovo)

Zajem, javni dashboard, admin orodjarna in widget tečejo v produkciji.
Sirena (ESP8266 + rele) je pripravljena strojno, še ni ožičena — ko bo,
samo vklopim `siren_enabled` v admin orodjarni.
