# Sasipea Lisatööd

Töötajate lisatööde (e-pood, sotsiaalmeedia, ladu, koolitused jms) ja lisatasu arvestus. Eraldi WordPressi plugin: kasutab samu kasutajakontosid mis ülejäänud leht, aga ei sõltu broneerimispluginast ja töötab ka siis, kui see on välja lülitatud.

- Rakenduse aadress: `<lehe aadress>/tood/`. Domeen tuleb WordPressi seadetest, koodis seda kirjas ei ole.
- Admin on WordPressi administraator ja roll „Salongi omanik“. Töötaja on igaüks, kes on vaates „Töötajad“ kirjas ja kontoga seotud.
- Makse ega netopalka ei arvutata. Tulemus on bruto lisatasu, mis sisestatakse käsitsi Saloninfrasse.

## Paigaldamine

1. WordPressi adminis: Pluginad → Lisa uus → Laadi plugin üles → `sasipea-lisatood-0.3.3.zip` → Aktiveeri.
2. Ava `<lehe aadress>/tood/` ja logi sisse admini kontoga.
3. Töötajad: kontrolli nimed ja e-postid, lisa tunnihinnad, vajuta „Loo konto ja saada kutse“.
4. Seaded: Google'i kalender (vt allpool).

Plugina eemaldamisel andmeid ei kustutata.

## Google'i kalendri seadistus (üks kord)

1. Ava <https://console.cloud.google.com/>, loo projekt (nt „Sasipea“).
2. APIs & Services → Library → otsi „Google Calendar API“ → Enable.
3. APIs & Services → Credentials → Create credentials → Service account. Pane nimi (nt „sasipea-kalender“), rolle pole vaja.
4. Ava loodud teenuskonto → Keys → Add key → Create new key → JSON. Arvutisse laaditakse fail. See on salajane, ära saada seda e-postiga.
5. Jäta meelde teenuskonto aadress kujul `…@….iam.gserviceaccount.com`.
6. Google'i kalendris loo kalender „Sasipea töötajad“ (ja aastaplaani kalendrid „Sotsiaalmeedia“, „Sasipea tiim“, „Sasipea Akadeemia“, kui neid veel pole).
7. Iga kalendri juures: Seaded ja jagamine → Jaga kindlate inimestega → lisa teenuskonto aadress õigusega „Sündmuste muutmine“.
8. Samas vaates allpool „Kalendri integreerimine“ on „Kalendri ID“. Kopeeri see.
9. Lisatööde vaates Seaded: kleebi kalendrite ID-d ja JSON-faili kogu sisu, salvesta ja vajuta „Kontrolli ühendust“.

Töötajatele ja endale jaga kalendreid Google'is tavalisel viisil, et need oleksid telefonis näha.

### Kuidas sünk käib

- Töökanded lähevad ainult süsteemist kalendrisse. Kalendris tehtud muudatusi tagasi ei loeta.
- Kanne salvestub alati enne. Kui kalendrisse kirjutamine ebaõnnestub, jääb see järjekorda, süsteem proovib uuesti (5 min, 10 min, 20 min … kuni 6 h vahega) ja admini avalehel on veateade nupuga „Proovi kohe uuesti“.
- Aastaplaani kalendrite sündmused elavad Google'is. Vaade „Aastaplaan“ loeb neid sealt (kuni 5-minutilise viitega) ja kirjutab muudatused kohe tagasi.
- Uuesti proovimine kasutab WordPressi taustatöid, mis käivituvad lehe külastustel. Kui leht on väga vaikne, lisa cPanelis cron, mis avab iga 5 minuti järel `<lehe aadress>/wp-cron.php`.

## Arendajale

- `php tests/run.php` käivitab arvutusreeglite testid.
- Tabelid on eesliitega `sl_` (kanded, tööliigid, tunnihinnad, ajalugu, lukud, töötajad).
- Testimiseks saab Google'i aadressid asendada konstantidega `SL_GCAL_BASE` ja `SL_GCAL_TOKEN_URL`.

## Liikumine pluginate vahel ja tagasi WordPressi (alates 0.3.0)

- Lehe adminil (õigus `manage_options`) on menüüs link **WordPressi töölaud**. Töötajad seda ei näe.
- Kui inimesel on ligipääs ka salongi töölauale (nt juhendaja, kes on ühtlasi töötaja), tekib menüü ülaossa vahetaja **Broneerimine | Lisatööd**. Kumbki pool näitab ainult seda, mida tema roll seal lubab.
- Sidumine on nõrk: plugin lisab end filtrisse `sasipea_apps` ja loeb sealt teiste ridu. Broneerimisplugina koodi ei kutsuta. Kui broneerimisplugin on väljas või katki, kaob lihtsalt vahetaja ja see plugin töötab edasi.

## 0.3.1

- Ainult töötaja rolliga inimene ei näe enam WordPressi töölauda (`/wp-admin/` suunab lehele `/tood/`). Varem pääses ta WordPressi profiililehele.
- Zip ei sisalda enam testide kausta; testijooksja töötab ainult käsurealt.

## 0.3.2

Broneerimisplugina avalehel (0.21.0, seade "Lehe kujundus") on sisselogimise kaart "Töötaja", mis viib aadressile `/tood/`.

## 0.3.3

Kuu kinnitatud lisatasu on nähtav ka broneerimisplugina töötaja kaardil (Palgalehed, Broneering 0.22.0). Sidumine on nõrk: see plugin vastab filtrile `sasipea_pay_extra` ja broneerimisplugina koodi ei kutsu.

## 0.4.0

- Ühine Meeskonna vaade broneerimispluginaga (0.27.0), nõrga sidumisega: see plugin annab filtritesse oma töötajad (`sasipea_people`), rolli "Lisatööde töötaja" lisamise vormi (`sasipea_person_roles`, `sasipea_person_add`) ja jaotise "Lisatööd" inimese kaardile (`sasipea_person_sections`: lisa töötajaks, tunnihind, kutse, eemalda).
- Kaardilt tulnud vormid (`sl_return`) viivad pärast salvestamist kaardile tagasi; teade läheb kaasa.
- Vaade Töötajad töötab endiselt ka üksi; kui broneerimisplugin on sees, on seal viide Meeskonnale.
- Ilma kutseta loodud konto saab kutse kirjas parooli seadmise lingi.

## 0.4.1

Turvaülevaatus (koos Broneering 0.38.0-ga): /tood/ leht saadab turvapäised (ei lase lehte võõrasse raami, otsimootorid ei indekseeri) ja CSV eksport keeldub selgelt, kui kasutaja pole seotud ühegi töötajaga.

## 0.4.2

Broneerimisplugina tervisekontrollis (0.39.0) on rida "Lisatööde kalender": hoiatab, kui kandeid ei õnnestu Google'i kalendrisse saata (filter `sasipea_health_checks`).

## 0.4.3

Nimi "Muud tööd" on igal pool "Lisatööd": sisselogimise leht, menüü päis, vahetaja, Meeskonna rollimärk ja jaotis, tervisekontrolli rida "Lisatööde kalender" ja kutsekiri. Aadress /tood/ ja andmed ei muutunud.

## 0.5.0: Sotsiaalmeedia

Uus vaade **Sotsiaalmeedia** (`/tood/?v=sotsiaalmeedia`), toodud siia üle broneerimisplugina töölaualt (seal 0.47.0 ja 0.48.0).

- Kuukalender postitustega (Kinnitamata, Kinnitatud, Ajastatud, Avaldatud), „Järgmisena üles laadida“, postituse kaart (tekst koos konto ühise lõpuga, story pealkiri, albumi link, üles laaditud pildid ja videod), nimekiri „Pildid ja videod“ ning import CSV-failist. Plugin ise Instagrami ega Facebooki ei postita.
- Näevad ja muudavad admin ning töötaja, kellel on lehel Töötajad linnuke „Sotsiaalmeedia“ (veerg `social` tabelis `sl_employees`). Sama saab lubada ka Meeskonna kaardilt (jaotis Lisatööd).
- Andmed: tabelid `sl_social_posts` ja `sl_social_tasks`, seade `sl_social`. Uuendamisel tuuakse read üks kord üle tabelitest `sb_social_*` ja seadest `sb_social`; vana tabel kustutatakse alles siis, kui kõik read on kohal. Kellel oli broneerimisplugina roll Sotsiaalmeedia ja kes on lisatööde töötaja, saab linnukese ise. DB versioon 2.
- Kood: `includes/Social.php`, `assets/social.css`; testid failis `tests/run.php`.

## 0.6.0: automaatne postitamine Instagrami ja Facebooki

- Postitusel on nüüd **kellaaeg**. Kui konto on Metaga ühendatud, läheb postitus planeeritud ajal ise üles ja märgitakse avaldatuks. Tingimused: olek „Kinnitatud“, kellaaeg määratud, vähemalt üks pilt või video siia üles laaditud. Kinnitamata või kellaajata postitust ei puudutata; üle 12 tunni hilinenud postitust ise enam ei postitata (kaardil nupp „Postita kohe“).
- **Seadistus** (ainult admin, vaate lõpus „Automaatne postitamine“): Meta rakenduse App ID ja App Secret, nupp „Ühenda Facebookiga“ (toob hallatavad lehed ja nendega seotud Instagrami ärikontod) ning iga kalendri konto juurde leht ja linnukesed Instagram, Facebook, „Postita ise planeeritud ajal“. Võtmeid lehel tagasi ei näidata. Seade `sl_social_meta`.
- Postitamine käib sama 5 minuti cron'iga mis kalendri sünk (`sl_sync`), kood `includes/Meta.php`. Üks pilt, karussell (kuni 10 faili) või video (Instagramis Reel). PNG/WebP/GIF pildist tehakse Instagrami jaoks JPG koopia. Instagram ja Facebook märgitakse eraldi (`pub_ig`, `pub_fb`), nii et kordus ei postita sama asja kaks korda; viga on näha postituse kaardil, kuni 3 katset.
- Story'sid, muusikat ja kleepse liidese kaudu ei lisata. DB versioon 3 (veerud `post_time`, `pub_*` tabelis `sl_social_posts`).
- Testimiseks saab Meta aadressid asendada konstantidega `SL_META_BASE` ja `SL_META_DIALOG`.

## 0.6.1: postitused aastaplaanis

Aastaplaan näitab nüüd ka sotsiaalmeedia postitusi, iga konto eraldi värvi ja linnukesega („Postitused: Fuente“ jne). Postitus on kalendris oma kuupäeval (kellaajaga, kui see on määratud); klõps avab postituse kaardi neile, kellel on Sotsiaalmeedia vaate õigus, teised näevad ainult teemat. Postitusi Google'i kalendrisse ei kirjutata. Aastaplaan avaneb postitustega ka siis, kui Google'i kalendrid on seadistamata.

## 0.6.2: tööülesanded aastaplaanis

Aastaplaanis on uus kiht „Tööülesanded“: admini antud ülesanded (kanded olekuga „planeeritud“), kujul „Nimi – tööliik“ oma kuupäeval ja kellaajal. Kiht on ainult vaatamiseks ja Google'i kalendrisse seda ei kirjutata. Töötajate enda sisestatud kandeid (ootel, kinnitatud) aastaplaanis ei ole. Legendi all on valik „Tööülesanded: Kõik töötajad / Minu ülesanded / töötaja nimi“, mis jätab näha ainult valitud töötaja ülesanded; valik jääb seadmes meelde. Klõps avab kande adminile ja ülesande saajale; teised näevad ainult nime ja tööliiki, mitte kirjeldust.

## 0.6.3: suured pildid veebisuurusse

Sotsiaalmeedia postituse juurde üles laaditud JPG, PNG ja WebP pildid tehakse üleslaadimisel
veebisuuruses JPG-ks: pikem külg kuni 2048 px, kvaliteet 85, telefoni pööramine arvesse võetud,
läbipaistev taust valgeks. Algset suurt faili ei hoita. JPG on valitud, sest Instagram teisi
formaate vastu ei võta. GIF ja videod jäävad puutumata. Ühe pildi piir pluginas on 40 MB;
tegelik piir sõltub serveri PHP seadetest (upload_max_filesize, post_max_size).

Liiga suur fail: brauser kontrollib faili suurust enne saatmist ja näitab teadet vormis
(midagi ei saadeta ja täidetud väljad jäävad alles). Kui serveri piirist suurem päring siiski
kohale jõuab, suunatakse tagasi selge veateatega, mitte PHP hoiatustega.

## 0.6.4: ka olek "Ajastatud" postitab ise

Postitus läheb planeeritud kellaajal ise üles nii olekust "Kinnitatud" kui "Ajastatud".

## 0.6.5: lühike menüü ja leht "Seadistus"

Menüüs on üks rida vaate kohta, ikoon ees. Töötajad, Tööliigid, Seaded ja WordPressi töölaud on lehel "Seadistus" kastidena (`?v=seadistus`). "Logi välja" on menüü all nime kõrval.
