# Sasipea Broneering

Sasipea Akadeemia online-broneerimine ja päevaplaan WordPressi pluginana. Versioon 0.48.0 (1. etapp + kuu töögraafik, tasemed, tasude arvestus, veebipoe ladu, käibemaksu aruanne, oma töölaud /salong/ sidumine modellide andmebaasiga ja kassa).

**NB! Paigalda esmalt staging-keskkonda, mitte päris lehele.**

## Paigaldus

1. WordPressi adminis: Pluginad → Lisa uus → Laadi plugin üles → vali `sasipea-broneering.zip` → Aktiveeri.
2. Loo leht aadressiga `/broneeri/` ja lisa sinna (Elementoris "Shortcode" vidinaga) lühikood `[sasipea_broneering]`.
3. Soovi korral loo leht `/juuksuriõpilane/` lühikoodiga `[sasipea_praktikant]`. Seal näeb sisseloginud juuksuriõpilane oma graafikut.
4. Ava Broneeringud → Juuksuriõpilased, kustuta või nimeta ümber kaks näidisõpilast ja lisa päris juuksuriõpilased koos taseme ja nädalapõhjaga.
5. Ava Broneeringud → Seaded ja kontrolli lahtiolekuajad, reeglid, privaatsuspoliitika aadress ja e-kirjade mallid.

Nõuded: PHP 8.1+, WordPress 6.2+, MySQL 5.7+ või MariaDB 10.3+ (InnoDB).

## Mis on sees

- **Avalik broneerimine** (`[sasipea_broneering]`): teenus → juuksuriõpilane ("Ükskõik kes" või konkreetne) → kuupäev ja kellaaeg → kontaktandmed ja nõusolekud → kinnitus koos "Lisa kalendrisse" (.ics) ja "Tühista või muuda aega" lingiga.
- **E-kirjad**: kliendile kinnitus (.ics manusega), meeldetuletus 24 h enne, teade aja muutmise ja tühistamise kohta; salongile teade uue, muudetud ja tühistatud broneeringu kohta. Mallid on muudetavad Seadete lehel.
- **Päevaplaan** (Broneeringud → Päevaplaan): iga juuksuriõpilane on veerg, päeva- ja nädalavaade, uue broneeringu loomine, lohistamine teisele ajale või juuksuriõpilasele, staatused, kinnised ajad ühele juuksuriõpilasele või kogu salongile.
- **Kuu töögraafik** (Broneeringud → Töögraafik): juhendaja avab kuu, märgib linnukesega, kes mis päeval töötab, muudab vajadusel kellaaegu ja salvestab. Kuu on eeltäidetud iga juuksuriõpilase nädalapõhjaga. Lahtris on näha, mitu broneeringut sel päeval juba on. Seadetes saab sisse lülitada, et aegu pakutakse ainult koostatud graafikuga kuudes.
- **Juuksuriõpilaste tasemed** (Seaded → Juuksuriõpilaste tasemed): igal tasemel on soodustus teenuse hinnast (%) ja lisaaeg teenuse kestusele (min). Vaikimisi Noorempraktikant (−10%, +30 min) ja Vanempraktikant. Juuksuriõpilasele saab määrata taseme ja vajadusel isikliku erisuse. Avalik vorm näitab iga juuksuriõpilase juures tema hinda ja kestust ning vaba aja arvutus kasutab pikemat kestust.
- **Materjal ja tooted**: päevaplaanis saab broneeringu juurde märkida kulunud materjali (grammides, hind Seadetes) ja müüdud tooted (Broneeringud → Tooted). Toote saab müüa ka ilma broneeringuta Tasude lehel.
- **Tasud** (Broneeringud → Tasud, ainult admin): iga juuksuriõpilase lehel määratakse tasu eraldi teenustelt, materjali müügilt ja toodete müügilt, kas protsendina käibest või kindla summana. Kuu aruanne näitab juuksuriõpilase kaupa käivet ja tasu, alusridu ning lubab CSV-eksporti. Teenus läheb arvesse, kui broneeringu staatus on "Kohal". See on tasu arvestus, mitte palgaleht: makse ei arvutata. Kui Seadetes on lubatud, näeb juuksuriõpilane menüüs "Minu tasu" enda kuu kokkuvõtet.
- **Veebipoe ladu** (Seaded → Veebipoe ladu): ühendus WooCommerce'i poega selle REST API kaudu. Päevaplaanis saab toodet otsida poest nime, tootekoodi või skännitud triipkoodi järgi; näha on hind ja laoseis. Müük salvestatakse poodi lõpetatud tellimusena ("Makstud salongis"), nii et WooCommerce arvab koguse ise laost maha. Müügirea eemaldamisel tellimus tühistatakse ja ladu taastub.
- **Käibemaks** (Seaded → Käibemaks, aruanne Broneeringud → Käibemaks): määrade ajalugu kujul "kehtib alates + määr". Kuu aruanne näitab teenuste, materjali ja toodete käivet käibemaksuga, käibemaksuta ja käibemaksu eraldi, koos CSV-ga. Kuni määra pole lisatud, käibemaksu ei arvestata. Veebipoe laost müüdud tooted on veebipoe ettevõtte tellimused ja käive, seega neid salongi käibemaksu aruandes ei ole (need on eraldi real teadmiseks).
- **Haldus**: juuksuriõpilased (tase, nädalapõhi, päevade erandid, teenused, seotud WP kasutaja), teenused ja kategooriad, kliendid (otsing, külastuste ajalugu, märkmed), seaded.
- **Rollid**: admin teeb kõike. Roll, mille nimes on "juhendaja", haldab kõiki broneeringuid ja töögraafikut. Roll "Juuksuriõpilane" logib sisse ja näeb oma veergu; Seadete jaotises "Juuksuriõpilase vaade" määratakse, kas ta näeb kliendi telefoni, hinda, e-posti ja kommentaari ning teiste juuksuriõpilaste veerge. Muuta ei saa ta midagi.
- **Isikuandmed**: iga nõusolek salvestatakse aja ja tekstiversiooniga; 2 aastat pärast viimast kontakti anonüümitakse klient automaatselt; WordPressi isikuandmete eksport ja kustutamine on toetatud.

## Töölaud (/salong/)

Töölaud on oma kujundusega vaade väljaspool WordPressi adminni. Aadress on vaikimisi `/salong/` (muudetav: Seaded → Salongi andmed ja lingid → Töölaua aadressi lõpp). Lehte ei ole vaja WordPressis luua, plugin näitab selle ise ilma teema ja admini ribata. Kui püsilingid on välja lülitatud, töötab aadress `/?sb_toolaud=1`.

- Sisselogimine käib töölaua enda vormiga (WordPressi kasutajanimi või e-post ja parool). Katseid piiratakse: 10 katset 10 minuti jooksul.
- Menüü sõltub rollist:
  - **Juuksuriõpilane** (roll "Juuksuriõpilane"): Avaleht, Päevaplaan (ainult see, mida juhendaja on lubanud), Minu tasu (kui lubatud), Minu konto.
  - **Juhendaja** (roll "Salongi juhendaja" või modellide plugina juhendaja): lisaks Töögraafik ja Kliendid.
  - **Omanik** (roll "Salongi omanik" või administraator): lisaks Tasud, Käibemaks, Tooted, Juuksuriõpilased, Teenused, Seaded.
- Keelatud vaate aadressi käsitsi avamine annab teate "Seda vaadet sul näha ei ole lubatud" (403). Õigusi kontrollitakse serveris nii vaate näitamisel kui ka salvestamisel.
- Rollidega "Juuksuriõpilane", "Salongi juhendaja" ja "Salongi omanik" kasutajad WP adminni ei pääse: nad suunatakse töölauale ja admini riba neile ei näidata. Administraator näeb endiselt mõlemat.
- "Minu konto" all saab igaüks oma parooli muuta.
- Kasutajakontod loob administraator WordPressis (Kasutajad → Lisa uus) ja valib rolli. Juuksuriõpilase konto seotakse juuksuriõpilasega lehel Juuksuriõpilased.

## Modellide andmebaas (plugin sasipea-modellid)

Kui samal lehel on aktiivne plugin `sasipea-modellid`, seob broneering end sellega ise (seadistada pole midagi):

- Uue broneeringu aknas on plokk "Vali modell andmebaasist". Näidatakse valitud teenusele sobivaid modelle (teenuse nimi võrreldakse modellide teenusekategooriatega, nt "Juukselõikus" ja "Lõikus"), ees need, kellega pole kõige kauem ühendust võetud. Linnuke "näita kõiki" eemaldab teenuse filtri. Arhiveeritud modelle ei näidata.
- Modellile tehtud broneering uuendab tema viimase kontakti kuupäeva (see lükkab edasi ka automaatse kustutamise tähtaega).
- Klient, kelle e-post või telefon klapib modelliga, seotakse modelliga ise. Broneeringu kaardil on märge "modell" lingiga modelli kaardile.
- Avaliku vormi linnuke "Lisa mind ka tulevikus modellide andmebaasi" loob uue modelli olekuga "Uus" ja allikaga "broneering", kui teda andmebaasis veel ei ole. Kategooriad ja pildid lisab juhendaja hiljem.
- Modelle näevad ainult juhendaja ja omanik (õigus `sb_manage_bookings`), juuksuriõpilane mitte. Andmed loetakse otse sama lehe andmebaasist ega liigu lehelt välja.
- Modellide plugina juhendaja roll (`sam_juhendaja`) saab broneeringute juhendaja õigused ja võib kasutada töölauda /salong/.

## Kassa

Kassa on juhendajale ja omanikule (õigus `sb_manage_bookings`), töölaual menüüs "Kassa" ja WP adminis Broneeringud → Kassa.

- Päeva vaade näitab maksmata broneeringuid ("Ootab maksmist"), makstud arveid ja päeva käivet makseviiside kaupa (sularaha, kaart, ülekanne).
- "Kassasse" (päeva vaates või päevaplaanis broneeringu kaardil) avab arve: teenus on juba real, juurde saab lisada materjali grammides, oma tooteid ja poe laost tooteid: otsing nime, triipkoodi või tootekoodi järgi näitab leide koos hinna ja laoseisuga (triipkoodilugejaga piisab skännimisest ja Enterist). Päevaplaanis broneeringule varem lisatud materjal ja tooted tulevad arvele kaasa.
- Teenuse hinda saab kassas muuta (soodustus). Makse lõpetamisel salvestatakse hind broneeringule, broneering läheb staatusesse "Kohal" ja teenus jõuab tasude arvestusse.
- "Müük ilma broneeringuta" teeb arve ainult toodetest või materjalist; müüjaks valitud juuksuriõpilane saab müügi oma tasude arvestusse.
- Kviitung saadetakse kliendile e-postiga kohe pärast makset. Aadress on eeltäidetud broneeringu e-postiga ja seda saab enne makset muuta või tühjaks jätta. Kviitungi lehelt saab selle uuesti saata (ka teisele aadressile) või printida. Makse saab tühistada ainult omanik (arve avaneb uuesti).
- "Kustuta arve" eemaldab arve koos ridadega. Poe laost müüdud toodete tellimused tühistatakse ja tooted lähevad lattu tagasi; broneering jääb alles ja ootab uuesti maksmist. Avatud arve saab kustutada juhendaja, makstud arve ainult omanik. Kui poe tellimuse tühistamine ei õnnestu, jääb arve alles.
- Makse võib jagada sularaha, kaardi ja ülekande vahel: iga makseviisi reale käib summa, mille klient sellega annab, ja "Veel maksta" näitab jääki. Sularaha reale käib kliendi tegelikult antud summa: kui kokku tuleb rohkem kui arve, näitab kassa "Tagasi anda" ja sularahana läheb kirja ainult arve katmiseks kulunud osa. Nupp "Kogu jääk" paneb reale täpselt järelejäänud summa. Päeva käive ja kviitung näitavad jagatud makset makseviiside kaupa.
- Kassa ei suhtle kaarditerminali ega pangaga: makseviis on märge selle kohta, kuidas klient maksis. Kviitung ei ole ametlik arve (ettevõtte registrikoodi ja käibemaksu ridu sellel ei ole).

## Broneerimisvorm ja töögraafik

- Esimesel sammul on teenuste grupid üksteise all; grupile vajutades avanevad selle teenused (laial ekraanil paremal kõrval, telefonis grupi all).
- Kalendris saab liikuda ainult nende kuude vahel, mille töögraafik on koostatud (Seaded → "Aegu pakutakse ainult nendes kuudes..."; alates 0.9.3 vaikimisi sees). Viimase koostatud kuu all on teade, et hilisemate kuude graafik on koostamisel ja kaugema aja jaoks võib kirjutada e-postile. Kui ühtegi kuud pole koostatud, näeb klient vabandavat teadet kalendri asemel. Aadress on seadete "Kirjade saatja e-post".

## Kasutajad ja sisselogimine

- Töölaua vaates **Kasutajad** (ainult omanik) saab luua juuksuriõpilase, juhendaja ja omaniku kontosid, muuta nime, e-posti ja rolli, siduda konto juuksuriõpilasega ning konto peatada või taastada. Peatatud konto logitakse kohe välja ja sisse ta enam ei saa; andmed jäävad alles.
- Parooli ei määra ega näe keegi peale kasutaja enda. Uus kasutaja saab e-kirja lingiga (kehtib 24 tundi), kust ta seab töölaual endale parooli. "Saada kutse uuesti" või "Saada parooli link" saadab uue lingi.
- Hallata saab ainult selle plugina rollidega kontosid. WordPressi administraatoreid ja modellide andmebaasi juhendajaid näidatakse nimekirjas, aga muuta saab neid ainult WordPressis. Enda rolli muuta ega ennast peatada ei saa.
- **Sisselogimine Google'i kontoga** (Seaded → Sisselogimine Google'i kontoga): Google Cloud Console'is tuleb luua OAuth klient (Web application) ja lisada seadetes näidatud tagasisuunamise aadress. Sisse saab ainult see, kelle Google'i kinnitatud e-post on sama mis olemasoleva töölaua konto e-post; uusi kontosid Google'i kaudu ei teki. Administraatori konto Google'iga sisse ei saa, kui seda eraldi ei lubata.
- Töögraafikus avab kuupäeval klikkimine selle päeva päevaplaani.
- Alates 0.14.2 on töögraafiku tabelis kuupäevad veergudes ja juuksuriõpilased ridades, et palju õpilasi mahuks korraga ekraanile. Tabel kerib vasakult paremale, nimede veerg ja kuupäevade rida jäävad paigale, käesolev kuu avaneb tänase päeva juurest. Kellaaja lahter läheb klõpsamisel laiemaks; punane number lahtri nurgas on selle päeva broneeringute arv.
- Alates 0.14.3 saab töögraafikus panna tunde ka päevale, mil salong on lahtiolekuaegade järgi suletud (hall veerg), ja tavalisel päeval lahtiolekuajast varasemaks või hilisemaks. Töögraafikus eraldi märgitud tunnid liidetakse selle päeva lahtiolekuajale, nii et need ajad on näha päevaplaanis ja kliendid saavad neid broneerida. Suletud päeval nädalapõhi ei kehti ja "kõik päevad" linnuke suletud päevi ei märgi.
- Alates 0.14.4 loetakse kellaaegu ka kujul "12.00 - 19.00" (punkt, tühikud kriipsu ümber) ja "12-19"; varem salvestus selline lahtiolekuaeg tühjana. Kui kellaajast aru ei saada, jääb senine lahtiolekuaeg alles ja kuvatakse veateade.
- Alates 0.14.5 kellaaegu ei kirjutata, vaid valitakse: lahtiolekuaegades, juuksuriõpilase nädalapõhjas ja erandites on algus ja lõpp valikuna, töögraafiku lahtris avab kellaajal klõps väikese valikuakna. Pausiga päeva (10:00-13:00, 13:30-16:00) saab endiselt käsitsi kirjutada ("kirjuta käsitsi"). Valiku samm on 30 minutit, lühema broneerimise ajasammu korral 15 minutit.
- Alates 0.15.0 on töögraafiku salvestamine ja avalikuks tegemine eraldi: graafiku võib salvestada pikalt ette, klientidele läheb avalikuks ainult kuu, millel on linnuke "Avalik klientidele" (linnukese saab ka maha võtta). Salvestatud, aga avalikustamata kuu on salongi töötajatele päevaplaanis näha märkega "pole avalik". Varem salvestatud kuud jäävad avalikuks.
- Alates 0.15.0 avab päevaplaanis juuksuriõpilase nimel klõps tema nädalavaate (tööaeg ja broneeringud päevade kaupa); nooltega saab liikuda nädalate kaupa, kuupäeval klõps viib päevaplaani.
- Alates 0.15.1 on päevaplaan värvilisem: igal juuksuriõpilasel on oma värv ja nimetähtedega ring, broneeringu kaart on õpilase värvi. Staatus jääb selgelt eristuvaks: kohal on roheline, ei tulnud punane, tühistatud hall. Tänasel päeval näitab punane joon praegust kellaaega.
- Alates 0.16.0 valib juuksuriõpilane oma värvi ise: päevaplaanis klõps oma nimetähtedega ringil (omanik ja admin saavad muuta kõigi värve, ka töötaja vormis). Broneeringu kaardi värv näitab staatust (Broneeritud sinine, Kohal roheline, Ei tulnud punane, Tühistatud hall), arvega broneering on matt hall; kaardi vasak triip on õpilase värvi. Ajatabelis on täistunnid rasvaselt ja 15, 30, 45 eraldi kirjas. Uue broneeringu aja saab valida hiirega tühjal kohal lohistades. Arve tegemisel liigub broneeringu lõpp arve kellaajale (varem tehtud arve lühendab, hiljem tehtud pikendab, ümardatud 5 minutile); kui arve tehakse rohkem kui tund pärast planeeritud lõppu, jääb aeg samaks. Andmebaasi versioon 14 lisab töötajale veeru `color`.
- Alates 0.16.1 saadetakse vähem e-kirju. Salongi teavituskiri läheb ainult siis, kui klient ise broneerib, muudab või tühistab (töötaja enda tehtud muudatuste kohta salongile kirja ei tule). Töötaja tehtud muudatuse korral saab klient kirja ainult uue broneeringu, algusaja muutumise või tühistamise kohta, ainult tulevase aja puhul ja ainult siis, kui broneeringu aknas on linnuke "teavita klienti" sees. Staatus, arve, teine juuksuriõpilane, teenus ja kommentaar kirja ei saada.
- Alates 0.16.2 läheb töötaja tehtud aja muutmise kiri kliendile 10 minuti pärast: kui vahepeal aega veel parandatakse, saab klient ühe kirja lõpliku ajaga, ja kui aeg pannakse tagasi algsele, ei lähe kirja üldse. Kiri saadetakse WordPressi ajastatud tööga (WP-Cron), nii et vähese külastusega lehel võib see paar minutit hilineda.
- Alates 0.17.0 on olemas värviladu (Broneeringud → Värviladu, töölaual "Värviladu"). Salongi värvid, pulbrid ja vesinikud on seal grammides: laoseis on liikumiste summa (lattu võtmine, kulu broneeringule, inventuuri parandus). Värvid lisatakse poe tootenimekirjast (üks otsinguga või kõik korraga nime järgi, nt "Fuente"); kood, pakendi suurus ja vaikimisi segusuhe võetakse toote nimest ja neid saab parandada. Pakendi lattu võtmisel saab linnukesega kanda selle ka veebipoe laost maha: poodi tehakse 0 € tellimus märkega "Akadeemia sisekasutus" (vajab kirjutamisõigusega API-võtit); tagasivõtmine tühistab tellimuse. Päevaplaanis on broneeringu aknas osa "Värvid ja vesinik": värv otsitakse nime või koodi järgi (nt "cream 7.1"), lisatakse grammid, vesiniku grammid arvutatakse värvi segusuhte järgi (1:1, 1:1,5, 1:2) ja neid saab selle kliendi juures muuta. Kulu on näha kliendikaardil ja järgmisel korral broneeringu aknas ("Eelmine kord"). Kulunud värv lisatakse kliendi arvele materjali grammihinnaga (valik värvilaos; oksüdant vaikimisi arvele ei lähe, pulber läheb pulbri hinnaga). Andmebaasi versioon 15 lisab tabelid `sb_colors` ja `sb_color_moves`.
- Alates 0.17.1 saab värve ja vesinikku lisada ka kassas arve lehel (sama otsing ja segusuhe mis broneeringu aknas; ainult broneeringuga arvel, sest kulu läheb kliendikaardile). Värvikast on eraldi failides `assets/js/colors.js` ja `assets/css/colors.css`.
- Alates 0.17.2 võetakse pakend poe laost ise: kui broneeringu aknas või kassas lisatud värvi (või vesinikku) on värvilaos vajalikust vähem ja värv on poe tootega seotud, tehakse poodi 0 € tellimus "Akadeemia sisekasutus" puuduvate pakendite jaoks, pakendi grammid lisatakse värvilattu, kasutatud grammid lähevad arvele ja jääk jääb värvilattu. Otsing leiab ka poe tooted (nimes kaubamärk, vaikimisi "Fuente"), mida värvilaos veel pole; esimesel kasutamisel lisatakse need värvilattu. Kui pood keeldub (toode otsas või API-võtmel pole kirjutamisõigust), läheb kulu ikka kirja, laoseis miinusesse ja kasutaja näeb teadet. Sisse-välja lülitatav värvilao lehel ("Kliendi arve ja poe ladu").

## Kujundus (alates 0.18.0)

Töölaud ja avalik broneerimisvorm on minimalistlikud: valge taust, must tekst, suured paksud pealkirjad, pillikujulised nupud (põhinupp must, ülejäänud helehallid), ümarate nurkadega heledad teatekastid ja pehmed pastelsed toonid olekute jaoks. Töölaua vasak menüü on rühmadena (Igapäevatöö, Raha ja ladu, Seadistus, Konto): rühmal on ikoon, lingid on hallid ja aktiivne on paksus kirjas. Avalehel on kiirlingid pastelsete pillidena. Avalikul broneerimisvormil on alates 0.18.1 musta asemel pastelne liivakuld (nupud, valitud teenus ja päev), et vorm oleks kerge ja õhuline. Juuksuriõpilase enda valitud värv ja broneeringu oleku värvid päevaplaanis jäid alles. Funktsioone see versioon ei muuda.

Värvid on CSS muutujates: töölaual `assets/css/dashboard.css` (`--sbd-*`), avalikul vormil `assets/css/booking.css` (`--sb-*`). WordPressi adminis (Broneeringud → ...) kehtib endiselt WordPressi enda kujundus.

## Päris cron jagatud majutusel

WordPressi sisseehitatud cron käivitub ainult siis, kui keegi lehte külastab. Et meeldetuletused läheksid õigel ajal:

1. Lisa `wp-config.php` faili: `define( 'DISABLE_WP_CRON', true );`
2. Lisa majutuse halduspaneelis (Zone: Veebiserver → Crontab; cPanel: Cron Jobs) töö, mis käivitub iga 15 minuti järel:

   ```
   */15 * * * * wget -q -O /dev/null "https://sasipeaakadeemia.ee/wp-cron.php?doing_wp_cron" >/dev/null 2>&1
   ```

## E-kirjade kohaletoimetamine

Kirjad saadetakse `wp_mail` kaudu aadressilt info@oppesalong.ee. Et need rämpsposti ei läheks, seadista SMTP-plugin (nt WP Mail SMTP) saatma läbi teie enda postiserveri ning kontrolli, et domeenil oppesalong.ee on SPF ja DKIM kirjed.

## Topeltbroneeringu vältimine

Iga salvestamine (avalik vorm, admin, lohistamine) võtab andmebaasis salongi ühise luku (`GET_LOCK`), alustab transaktsiooni ja arvutab aja vabaduse uuesti. Ühine lukk on vajalik, sest juhendaja maht (korraga juhendatavaid kliente) kehtib üle kõigi juuksuriõpilaste.

## Veebipoe ühenduse seadistamine

1. Poe adminis (sasipea.ee): WooCommerce → Seaded → Täpsemalt → REST API → Lisa võti. Kirjeldus nt "Akadeemia broneering", õigus "Lugemine/kirjutamine".
2. Kopeeri Consumer key ja Consumer secret plugina seadetesse (Broneeringud → Seaded → Veebipoe ladu) koos poe aadressiga. Ühendus töötab ainult üle HTTPS-i.
3. Seadete lehel peab ilmuma "Ühendus poega töötab".

NB! Proovi esmalt ühe odava tootega: müü, kontrolli poes tellimust ja laoseisu, eemalda müük ja kontrolli, et tellimus tühistus ja ladu taastus. Triipkoodiga otsing kasutab poe GTIN/EAN välja ja varuna SKU välja (osal toodetel on triipkood seal). Otsing käib tootenimekirja koopiast, mis uueneb kord ööpäevas ja nupuga "Uuenda tootenimekirja"; esimest korda tuleb nuppu ise vajutada. WooCommerce võib iga salongimüügi kohta saata poe administraatorile "uus tellimus" kirja.

## Testid

```
php tests/run.php          # ilma lisatarkvarata
composer install && composer test   # PHPUnitiga
```

Testid katavad vaba aja arvutuse (tööaeg, pausid, puhver, kattumised, juhendaja maht, etteteatamine, suveaja vahetus, juuksuriõpilase lisaaeg) ning taseme soodustuse, lisaaja, tasude ja käibemaksu arvutuse.

## Käsitsi testimise nimekiri

Avalik vorm (telefonis):
- [ ] Teenuste nimekiri, kestused ja hinnad on õiged; "+ materjal" on õigete teenuste juures.
- [ ] E, L ja P on kalendris hallid; T ja N pakuvad aegu 12–19, K ja R 10–16.
- [ ] Viimane pakutav algusaeg lõpeb enne sulgemist (nt 5 h triibutamine T: viimane 14:00).
- [ ] Tühja vormi saatmisel on iga välja juures veateade.
- [ ] Pärast broneerimist tuleb kinnitus ekraanile ja e-postile; .ics avaneb kalendris õige kellaajaga.
- [ ] Kirja link "Tühista või muuda aega" avab broneeringu; aja muutmine ja tühistamine töötavad.
- [ ] Vähem kui 24 h enne algust enam tühistada ei saa ja kuvatakse telefoninumber.
- [ ] Kaks inimest broneerivad korraga sama aja samale juuksuriõpilasele: üks saab teate, et aeg pole enam vaba.

Admin:
- [ ] Päevaplaanis on uus broneering õige juuksuriõpilase veerus.
- [ ] Lohistamine teisele ajale ja teisele juuksuriõpilasele; hõivatud ajale lohistades tuleb veateade.
- [ ] Staatused Kohal, Ei tulnud, Tühistas salong.
- [ ] Kinnine aeg kogu salongile: avalikus vormis sel ajal aegu ei pakuta.
- [ ] Juuksuriõpilase päeva erand (vaba päev) eemaldab tema ajad avalikust vormist.
- [ ] Juuksuriõpilase rolliga kasutaja näeb ainult enda veergu ega saa midagi muuta; "Juuksuriõpilase vaate" linnukesed peidavad ja näitavad telefoni, hinda ja kommentaari.
- [ ] Töögraafik: uue kuu salvestamine, vaba päev ja lühem päev jõuavad avalikku vormi ja päevaplaani.
- [ ] Noorempraktikandi juures on hind soodsam ja teenus pikem; kinnitusel on õige lõpuaeg ja hind.
- [ ] Broneeringu lohistamine teise taseme juuksuriõpilasele arvutab hinna ja kestuse ümber; ainult aja muutmine neid ei muuda.
- [ ] Materjali (grammid) ja toote lisamine broneeringu juurde; summa on õige ja rea saab eemaldada.
- [ ] Tasude lehel on kuu kokkuvõte õige nii protsendi kui kindla summaga; CSV avaneb Excelis täpitähtedega.
- [ ] Juuksuriõpilane näeb "Minu tasu" ainult siis, kui see on Seadetes lubatud, ja ainult enda rida.
- [ ] Poe toote otsing nime ja triipkoodiga; müük tekitab poes tellimuse ja vähendab laoseisu; eemaldamine tühistab tellimuse.
- [ ] Otsas olevat toodet müüa ei saa; laoseisust suurem kogus annab veateate.
- [ ] Käibemaksu aruanne: summad klapivad Tasude lehe käibega; enne määra algust on käibemaks 0.
- [ ] Salongi teavituskirjad jõuavad aadressile info@oppesalong.ee.

## Mis on veel tegemata

- Otsene sidumine pluginaga `sasipea-modellid` (ootab selle koodi). Praegu on olemas filtrid `sb_find_model_id`, `sb_model_db_optin` ja `sb_model_admin_url`.
- Saloninfra CSV-import.
- Tõlkefail (.pot). Kõik tekstid PHP-s on tõlgitavad; JavaScripti tekstid on praegu otse eesti keeles.
- 2. etapp: ICS-kalendrivood, materjali arvestus, aruanded, ootenimekiri, SMS.

## Üleminek Saloninfrast

- [ ] Staging-keskkonnas läbi testitud.
- [ ] Tulevased Saloninfra broneeringud sisestatud päevaplaani (või imporditud, kui import on valmis).
- [ ] Kodulehe "Broneeri" lingid viivad lehele `/broneeri/`.
- [ ] Facebooki lehe nupp "Book now" viib lehele `/broneeri/`.
- [ ] Google'i ettevõtteprofiili broneerimislink on vahetatud.
- [ ] Saloninfra online-broneering on suletud.


## Modellide andmebaas (alates 0.14.0)

Modellide andmebaas, modelliks registreerumise vorm ja juuksuriõpilaste avaldused on nüüd selle plugina osa (kaust `modellid/`). Varem olid need eraldi pluginas "Sasipea Modellid".

Andmeid ei viida kuhugi üle. Uus kood loeb täpselt samu andmeid, mida vana plugin kirjutas: modellid (postitüüp `sam_modell`), kategooriad (`sam_sugu`, `sam_juuksed`, `sam_pikkus`, `sam_teenus`), väljad `_sam_*`, seaded `sam_settings` ja pildid kaitstud kaustas `wp-content/uploads/sam-private`. Seetõttu on kõik varem registreeritud modellid ja pildid pärast üleminekut kohe olemas.

Üleminek:

1. Tee varukoopia (andmebaas ja kaust `wp-content/uploads/sam-private`).
2. Uuenda "Sasipea broneering" versioonile 0.14.0 või uuemale. Kuni vana plugin on sees, töötab kõik vanaviisi; töölaua menüüs on "Modellid", kus on selgitus ja nupp vana plugina välja lülitamiseks (alates 0.14.1).
3. Töölaud → Modellid → "Lülita vana plugin välja ja ava modellid" (või Pluginad → "Sasipea Modellid" → Lülita välja). Ära vajuta kohe "Kustuta"; lülita ainult välja.
4. Ava salongi töölaud: menüüs on "Modellid" (ja "Avaldused", kui Fluent Forms on kasutusel). Kontrolli, et modellide arv ja pildid on samad.
5. Kui kõik on õige, võib vana plugina hiljem ka kustutada. Sellel ei ole kustutamisel andmeid eemaldavat koodi, kuid varukoopia olgu enne olemas.

Tagasi saab igal ajal: lülita vana plugin uuesti sisse, siis jääb selle plugina modellide osa ootele.

Mis jääb samaks: lühikood `[sam_modell_vorm]` (modelliks registreerumise vorm) töötab edasi samal lehel. Vana juhendaja leht (`[sam_juhendaja]`) näitab linki salongi töölauale. Modelle näevad omanik ja juhendaja; juuksuriõpilane ei näe. Modellide seaded (teavituse e-post, säilitusaeg, avalduste vorm) ja kategooriad on WordPressi halduses menüüs Modellid.

## Pop-up aken ja soliidsem vorm (alates 0.19.0)

Avalik broneerimisvorm on rahulikum ja akadeemilisem: serif-pealkirjad (Cormorant Garamond, fail on plugina kaustas `assets/fonts/`, välist päringut ei tehta), peened jooned, väiksema raadiusega nurgad, sammude riba (1 Teenus, 2 Juuksuriõpilane, 3 Aeg, 4 Andmed) ja valge kinnituskaart. Põhitoon on endiselt pastelne liivakuld.

Vormi saab avada ka lehe peal pop-up aknas:

- `[sasipea_broneeri_nupp]` lisab nupu "Broneeri aeg". Klõps avab akna samal lehel, klient ei lahku lehelt.
- `[sasipea_broneeri_nupp tekst="Pane aeg kinni"]` muudab nupu teksti; `klass="..."` annab nupule teema enda klassi.
- `[sasipea_broneeri_nupp tekst=""]` lisab ainult akna. Selle avab iga link samal lehel, mille aadress lõpeb `#broneeri` (näiteks menüülink või Elementori nupp).
- Telefonis täidab aken kogu ekraani. Akna sulgemisel valikud säilivad, pärast kinnitatud broneeringut algab uus avamine algusest.
- Leht `/broneeri/` lühikoodiga `[sasipea_broneering]` töötab edasi; sinna viivad e-kirjade lingid ja nupp siis, kui JavaScript puudub.

Nupp töötab lehel, kuhu plugin on paigaldatud.

## Liikumine pluginate vahel ja tagasi WordPressi (alates 0.20.0)

- Töölaua menüüs on lehe adminil (õigus `manage_options`) link **WordPressi töölaud**. Salongi rollidega kasutajad (omanik, juhendaja, juuksuriõpilane) seda ei näe ja WP adminni ei pääse.
- Kui inimesel on ligipääs ka teise Sasipea pluginasse (nt Sasipea Lisatööd), tekib menüü ülaossa vahetaja **Broneerimine | Lisatööd**. Ühe ligipääsuga inimene vahetajat ei näe.
- Sidumine on nõrk: plugin lisab end filtrisse `sasipea_apps` (`label`, `url`, `order`) ainult siis, kui praegusel kasutajal on töölauale õigus. Teise plugina koodi ei kutsuta, seega töötab kumbki ka üksi.
- Filter `sasipea_staff_roles` ütleb, millised teiste pluginate rollid ei ava WP adminni (vaikimisi `sl_tootaja`). Nii jääb juhendaja, kes on ka lisatööde töötaja, ikka töölauale.

## 0.20.1: parandused enne päris kasutust

Leitud põhjaliku läbitestimisega päris WordPressis (MariaDB), kõik on kontrollitud ka pärast parandust.

- **Sisselogimise piirang** loeb nüüd ainult ebaõnnestunud katseid (20 tk 10 minuti jooksul ühelt IP-lt). Varem loeti ka õnnestunud sisselogimisi, nii et salongi ühisest võrgust sai 10 minuti jooksul sisse ainult 10 inimest.
- **Kliendikaart**: sama telefon või e-post ei tähenda enam automaatselt sama inimest. Kui eesnimi erineb (ema broneerib tütrele), tehakse uus kliendikaart ja vana kliendi nimi, ajalugu ja värviretseptid jäävad puutumata. Tühi väli ei kustuta enam kliendikaardil olevat perekonnanime, telefoni ega e-posti.
- **Kasutajad**: inimesele, kellel on juba konto teise Sasipea plugina kaudu (lisatööde töötaja), saab töölaualt salongi rolli juurde anda. Varem tuli teade "Selle e-posti aadressiga konto on juba olemas". Adminni ja muude rollidega kontosid siit endiselt ei puututa.
- Avalik API: vigane kuupäev (nt `2026-13`) annab vea 400, mitte PHP vea 500. Massiiv tekstivälja asemel lükatakse tagasi. Broneerimise päringupiirang loeb ainult korrektselt täidetud vormi saatmisi.
- Töölaua aadressi `?day=` ei satu enam WordPressi enda päringusse (PHP teade logis).
- Telefonis: Tasude ja Käibemaksu vaade ei lähe enam ekraanist laiemaks, laiad tabelid on keritavad.
- Zip ei sisalda enam testide kausta (testid sai veebist käivitada); testijooksja töötab ainult käsurealt.

## Avaleht ja lehe oma raam (alates 0.21.0)

Seaded → Lehe kujundus → "Kasuta plugina oma avalehte". Kui linnuke on sees:

- lehe avaleht on plugina oma: suur nupp "Broneeri aeg" (viib broneerimislehele), asukoht, lahtiolekuajad ja kontakt seadetest ning sisselogimise kaardid juuksuriõpilasele ja juhendajale (mõlemad `/salong/`);
- kõik WordPressi lehed (nt `/broneeri/`, privaatsuspoliitika) saavad sama päise ja jaluse, teema kujundust ei kasutata;
- otsingumootorite eest peitmine järgib WordPressi seadet (Seaded → Lugemine).

Vaikimisi on see välja lülitatud, et pluginat saaks kasutada ka päris kodulehe sees. Teised Sasipea pluginad lisavad oma sisselogimise kaardi filtriga `sasipea_home_entries` (võti => `title`, `text`, `url`, `button`, `order`); Sasipea Lisatööd 0.3.2 lisab kaardi "Töötaja" (`/tood/`).

## 0.21.6: klientidele ainult juuksuriõpilase eesnimi

Juuksuriõpilase perekonnanime võõrastele ei näidata. Avalik broneerimisvorm, kliendile minevad e-kirjad (`{praktikant}`), broneeringu haldamise leht ja kalendrifail (.ics) näitavad nime esimest sõna ("Cätlyn Tirp" → "Cätlyn"). Töölaual (/salong/) ja salongile minevates teavitustes jääb täisnimi. Kahe sama eesnimega õpilase eristamiseks kirjuta nimi nii, et esimene sõna erineb (nt "Mari-K Kask").

## 0.21.7: sisselogimise pop-up

Päise ja jaluse link "Sisselogimine" avab igal lehel pop-up akna, kus saab valida rolli (juuksuriõpilane, juhendaja, töötaja). Ilma JavaScriptita viib link avalehe sisselogimise jaotisse.

## 0.21.8: erandtunnid töögraafikus teise värviga

- Töögraafikus on lahter kollakas, kui juuksuriõpilase kellaaeg erineb selle päeva lahtiolekuajast või kui salong on sel päeval tavaliselt suletud. Tabeli kohal on värvide selgitus; värv muutub kohe, kui kellaaega muuta.
- Juuksuriõpilase lehelt on eemaldatud eraldi osa "Päevade erandid": see tegi sama, mida töögraafik (samad andmed), ja näitas iga salvestatud kuu päeva eraldi reana. Üksiku päeva teised tunnid või vaba päev märgitakse nüüd ainult töögraafikus.
- (0.21.9 eemaldas pausiga päeva sisestuse täielikult, vt allpool.)

## 0.21.9: lõuna päevaplaanis, pausiga päeva sisestus eemaldatud

- Kellaaja valikust (töögraafik, nädalapõhi, lahtiolekuajad) on eemaldatud pausiga päeva sisestus (kaks ajavahemikku). Varem salvestatud kahe vahemikuga päevad jäävad alles ja on tekstina muudetavad.
- Lõuna või muu paus märgitakse päevaplaanis kinnise ajana: lohista tühjal alal soovitud vahemik ja vali avanenud aknas "Pane see aeg hoopis kinni (lõuna, paus)", või kasuta nuppu "Kinnine aeg". Põhjuseks on kiirvalikud Lõuna, Koolitus, Toimetused salongis.
- Töögraafikus on iga juuksuriõpilase nime all kuu tööaeg tundides. Kinnine aeg, mille põhjuses on "lõuna" või "paus" (selle õpilase oma või kogu salongi oma), arvatakse tööajast maha selles osas, mis jääb graafiku tundide sisse.

## 0.22.0: töötaja profiilikaart ja palgalehed

- **Minu profiil** (menüü Konto): iga töölaua kasutaja muudab ise oma eesnime, perekonnanime, telefoni, sünnipäeva, aadressi, isikukoodi, pangakonto (IBAN) ja pildi. Nimi ja pilt lähevad kaasa juuksuriõpilase reale ja kasutajakontole.
- **Töötajad** (menüü Seadistus, ainult omanik): kõigi juuksuriõpilaste, juhendajate ja omanike nimekiri ning iga inimese kaart jaotistega Põhiandmed, Kasutajakonto, Aktiivsed broneeringud, Palga andmed, Palgalehed. Ainult omanik muudab ametit, töölepingu algust ja lõppu ning lisainfot (lisainfot näeb ainult omanik).
- **Kasutajakonto**: kontota inimese kaardilt viib nupp lehe Kasutajad vormile, kus nimi, e-post ja seotud juuksuriõpilane on eeltäidetud. Konto ja kutse tekivad alles seal nupuvajutusega.
- **Palgalehed**: viimase 12 kuu kokkuvõte (tasu teenustelt, materjalilt, toodetelt; brutosumma, makse ei arvutata). Juuksuriõpilane näeb oma tasu ainult siis, kui seade "näeb oma tasu" on sees.
- Teised pluginad lisavad palgalehele rea filtriga `sasipea_pay_extra( array $read, int $user_id, string $kuu )` (rida: `label`, `cents`, `note`). Sasipea Lisatööd 0.3.3 lisab sinna kuu kinnitatud lisatasu. Kumbki plugin töötab ka üksi.
- Õigused: igaüks avab ainult enda kaardi, omanik kõiki. Isikukood ja pangakonto on tabelis `sb_profiles` ja neid loeb ainult klass `Profile`; REST-i, e-kirjadesse ega avalikule vormile need ei jõua. Andmebaasi versioon 16 (uus tabel, olemasolevaid ei muudeta).

## 0.24.0: soodustus, kui teenus broneeritakse koos teise teenusega

- Teenuse juures (Teenused, Muuda) on uus rida **Koos teise teenusega**: mitu protsenti on hind soodsam ja mitu minutit aeg lühem, kui klient broneerib selle teenuse samasse aega koos mõne teise teenusega. 0 tähendab, et soodustust ei ole.
- Uuendamisel saavad teenused, mille teenuse liigi nimes on "hooldus", automaatselt −30 % ja −15 min.
- Kui kõigil valitud teenustel on see seade (näiteks kaks hooldust), jääb kõige kallim täishinnaga ja teised on soodsamad.
- Juuksuriõpilase taseme soodustus ja lisaaeg arvestatakse pärast seda, iga teenuse kohta eraldi.
- Klient näeb broneerimisvormis teenuse juures märget "Koos teise teenusega −30 %", valitud teenuste kastis soodsamat hinda koos läbikriipsutatud tavahinnaga ja rida "Koos broneerides säästad ...". Sama hind on kinnituskirjas, päevaplaanis ja kassas.
- Andmebaasi versioon 17 (teenuste tabelis väljad `combo_discount_pct` ja `combo_minus_min`).

## 0.25.0: salongi arvuti ühiskonto

- Uus roll **Salongi arvuti** (`sb_salong`) klientide teenindamiseks, et keegi ei peaks salongi arvutis isikliku kontoga sees olema. Näeb: Avaleht, Päevaplaan (broneeringute lisamine ja muutmine), Kassa, Kliendid, Värviladu ja Töögraafik (ainult vaatamiseks). Ei näe: tasud ja palgalehed, käibemaks, tooted, töötajate kaardid, juuksuriõpilaste ja teenuste seadistus, kasutajad, seaded, modellid ja avaldused, Minu profiil, Minu konto. WordPressi adminni ei pääse.
- **Sisselogimine ilma paroolita**: omanik määrab lehel Kasutajad (jaotis "Salongi arvuti") PIN-koodi (4 kuni 6 numbrit) ja vajutab salongi arvutis "Tee sellest arvutist salongi arvuti". Edaspidi on selles arvutis sisselogimise lehel ja pop-up aknas valik "Salongi arvuti" koos PIN-i väljaga. Teistes seadmetes seda valikut ei ole ja selle kontoga sisse ei saa (ka mitte WordPressi sisselogimislehelt ega parooli lähtestamisega).
- **Paus**: kui arvutis pole valitud aja jooksul (30 min kuni 8 h, vaikimisi 2 h) midagi tehtud, logitakse ühiskonto välja ja PIN-i küsitakse uuesti. Viis valet PIN-i lukustab selle arvuti kümneks minutiks.
- Omanik saab arvuti igal ajal eemaldada (seanss lõpeb järgmise klõpsuga) ja PIN-i vahetada (kõik ühiskonto seansid lõpevad). Lubada saab kuni viis arvutit.
- **Kes teenindas** ei sõltu sisse logitud kontost: tasu läheb broneeringu juuksuriõpilasele ja toote müügil küsib kassa müüjat nagu varem. Makstud arve taasavamine ja kustutamine jääb omanikule.
- Ühiskontole ei saadeta ühtegi e-kirja ja andmebaasi versioon ei muutu. Kood: `includes/Kiosk.php`, testid `tests/KioskTest.php`.

## 0.26.0: lisateenus kassas ja päevaplaanis

- **Kassa**: broneeringu arvel on jaotis **Lisa teenus**. Valitud teenus lisatakse sama juuksuriõpilase broneeringule, arve teenuse rida ja summa uuenevad ning tasu läheb sama juuksuriõpilase arvestusse. Koos teise teenusega kehtiv soodustus (0.24.0) arvestatakse automaatselt. Broneeringu aeg kalendris ei muutu. Lisatud teenuse saab samast kohast eemaldada.
- **Päevaplaan**: broneeringu aknas (uus ja muutmine) on link **+ Lisa teenus samasse aega**. Hind ja kestus arvutatakse uuesti, aeg peab kalendris vaba olema.
- Teenuste lisamisel või eemaldamisel muutub hind teenuste hinnavahe võrra, nii et käsitsi kokku lepitud hind jääb alles.
- Ühel broneeringul on kuni 5 teenust. Andmebaasi versioon ei muutu (17).


## 0.27.0: Meeskond (kõik inimesed ühes kohas)

Senised kolm lehte (Töötajad, Juuksuriõpilased, Kasutajad) on üks leht **Meeskond** (`/salong/?vaade=meeskond`, WP adminis `sb-people`).

- Nimekirjas on kõik inimesed koos rollide märkidega (Juuksuriõpilane, Juhendaja, Omanik, Administraator, teiste pluginate rollid nagu Lisatööd) ja konto seisuga. Lehe lõpus on salongi arvuti (ühiskonto) seaded.
- **Lisa meeskonnaliige**: üks vorm, rollid linnukestega. Juuksuriõpilane lisatakse mitteaktiivsena (kliendid näevad teda alles siis, kui omanik märgib ta aktiivseks). Kutse e-kiri läheb välja ainult linnukesega "Saada kutse e-kiri kohe"; muidu on konto seis "Kutse saatmata" ja kutse saab saata kaardilt.
- Kaardi vahelehed: Põhiandmed, **Rollid ja konto** (juuksuriõpilaseks tegemine, töölaua konto loomine, roll, e-post, kutse, peatamine, teiste pluginate jaotised), **Broneerimine** (endine juuksuriõpilase muutmise vorm: värv, aktiivsus, tase, erisused, tasumäärad, nädalapõhi, teenused), Aktiivsed broneeringud, Palga andmed, Palgalehed. Nimi ja pilt on ainult Põhiandmetes.
- Vanad aadressid (`vaade=praktikandid`, `vaade=kasutajad`, `vaade=tootajad`, WP admini `sb-staff`, `sb-users`) suunatakse Meeskonda, `edit=N` õige kaardi õigele vahelehele.
- Nõrk sidumine teiste Sasipea pluginatega (filtrid, ühtegi teise plugina funktsiooni otse ei kutsuta): `sasipea_people` (read nimekirja), `sasipea_person_roles` (rollid lisamise vormi), `sasipea_person_add` (uue inimese lisamine), `sasipea_person_sections` (jaotised kaardil; vormid tulevad tagasi parameetritega `sasipea_ok` / `sasipea_viga`), `sasipea_people_url` (Meeskonna aadress).
- Andmebaasi versioon ei muutu. Kood: `includes/Profile.php`, `includes/Users.php` (lehte enam ei ole, ainult salvestamine), `includes/Admin.php` (`staff_form`, `create_staff`, `old_page_target`). Testid `tests/ProfileTest.php`.

## 0.32.0: poe tellimus tehakse alles arve maksmisel

Kaubi otsus 02.12.2026: "kui arve ei ole kinnitatud, siis ei oleks pidanud müük toimima".

- Poe toote lisamine arvele (kassas) või broneeringu juurde (päevaplaanis) ei tee enam kohe poodi tellimust. Rida saab nime ja hinna poest (`Woo::quote()`), laoseis ei muutu.
- "Lõpeta makse" teeb poodi tellimused kõigile arve poe toodetele (`Repo::complete_shop_sales()`). Kui pood keeldub (toode otsas, ühendus maas), makset ei salvestata ja kassa näitab põhjust.
- Maksmata rea eemaldamine ei puuduta poodi. Makstud arve kustutamine tühistab tellimuse nagu enne.
- Tasude lehe eraldi müük (ilma arveta) teeb tellimuse endiselt kohe. Värvituubi automaatne võtmine poe laost värvi segamisel ei muutunud.
- Tabelis `sb_sales` uued veerud `woo_product_id` ja `woo_variation_id` (andmebaasi versioon 18, sama mis 0.31.0).

## 0.31.1: arve kustutamine viib ka värvid lattu tagasi

Arve kustutamisel (ja värvirea eemaldamisel arvelt) kustutatakse nüüd ka värvilao kulu (`sb_color_moves`, kind `use`), nii et grammid tulevad värvilattu tagasi. Enne jäi kulu värvilattu alles, kuigi arve rida oli kadunud. Poe laost müüdud tooted läksid lattu tagasi juba varem (poe tellimus tühistatakse). Kood: `Repo::delete_sale()`.

## 0.31.0: kassa avamine, sulgemine ja sularaha liikumised

- **Kassa avamine**: Kassa lehel avab töötaja hommikul kassa oma nimega ja kirjutab vahetusraha summa (vaikimisi eelmisel sulgemisel loetud summa). Nimi valitakse nimekirjast või kirjutatakse ise, sest salongi arvuti on ühiskonto.
- **Sissemaksed ja väljamaksed**: avatud kassasse saab lisada sularaha liikumisi (summa, selgitus, kes tegi). Kassa näitab, palju sularaha peab kassas olema: vahetusraha + sularahamüük + sissemaksed − väljamaksed.
- **Päeva lõpp**: päevalõpu aruandel kirjutatakse loetud sularaha ja soovi korral terminali summa, kassa näitab vahe. "Kinnita ja sulge kassa" salvestab summad, vahe, sulgeja nime ja kellaaja. Suletud kassaga makseid teha ei saa; "Ava kassa uuesti" kustutab sulgemise andmed.
- Kassa avamata jätmine makseid ei takista (ainult teade).
- Andmebaasi versioon 18: tabelid `sb_cash_days` ja `sb_cash_moves`. Kood: `Kassa::cash_state()`, `Kassa::cash_box()`, `handle_open_day/move/close_day/reopen_day`.

## 0.30.0: kassa päevalõpu aruanne

Kassa päeva vaates on nupp **Päevalõpu aruanne** (`vaade=kassa&day=...&aruanne=1`). Aruandel on koond makseviiside kaupa (summa ja tehingute arv), võrdlus kaardimakseterminali päevaaruande ja loetud sularahaga (tegelik summa sisestatakse, vahe arvutatakse brauseris ja seda ei salvestata), käive liigiti (teenused, tooted, materjal) ja kõik päeva maksed ridahaaval. Aruanne näitab hoiatust, kui päeval on maksmata broneeringuid või pooleli müüke. Prinditav. Andmebaasi versioon ei muutu. Kood: `Kassa::day_report()` ja `Kassa::page_report()`.

## 0.29.0: värvid arvel selgemalt

Arvel, broneeringu värvikastis ja kliendikaardi retseptis on värvikoodi ees liin (nt "Cream 11.0", "Shine 10.11"), vesinik on kirjas kui "vesinik 6%". Värviread on tumedad ja rasvased, vesinikuread heledad. Nimetus arvutatakse kuvamisel, nii et ka varem lisatud read saavad liini juurde.

## 0.28.1: päevaplaanis ei sega puhver

- Seade "Puhver teenuste vahel" kehtib nüüd ainult kliendi online-broneerimisel. Päevaplaanis võib töötaja panna või pikendada aega kohe eelmise broneeringu lõpust; keelatud on ainult päris kattumine. Enne ei saanud kohe eelmise järel algavale ajale teenust lisada.

## 0.28.0: päevaplaanis saab aja panna ka üle tööaja

- Kui töötaja lisab või muudab päevaplaanis aega (näiteks lisab lõikusele hoolduse) ja see ei mahu ära, ütleb teade nüüd täpse põhjuse: "Läheb üle tööaja: aeg kestaks kuni 19:45, tööaeg lõpeb 19:00" või "Ei mahu ära: ... alates 14:00 on juuksuriõpilasel järgmine broneering või kinnine aeg".
- Teate all on valikud: **Salvesta ikka (üle tööaja)** ja **Salvesta kuni HH:MM (aeg, mis on saadaval)**. Töögraafikut muutma ei pea.
- Teise broneeringu või kinnise ajaga kattuda ei saa; siis pakutakse ainult lühemat aega kuni järgmise broneeringuni.
- Kliendi online-broneerimine ja kliendi enda aja muutmine on sama range kui enne.
- **Aja venitamine hiirega**: broneeringu alumisest servast tirides saab aega 15 minuti kaupa pikemaks või lühemaks teha. Algus ja hind jäävad samaks ning kliendile kirja ei saadeta. Sama kontroll: üle tööaja küsitakse kinnitust, teise broneeringu peale ei saa.
- Ka broneeringu teise kohta lohistamisel küsib nüüd aken sama kinnitust, kui aeg läheb üle tööaja.


## 0.33.0: avalehe sisselogimise plokk päisesse

Avalehelt on sisselogimise plokk (rollikaardid) eemaldatud; sama valik avaneb päise lingist "Sisselogimine". Sisseloginud kasutajale on lingi nimi "Töölaud" ja aknas on tema töölauad (Broneerimine, Lisatööd; filter `sasipea_apps`), lehe adminile ka "WordPressi töölaud", ning "Logi välja".

## 0.34.0

- Tasude lehel on juuksuriõpilase alusandmete jaotise pealkiri nüüd "Nimi: teenused ja müük ükshaaval" (enne "Nimi: read", mis nägi välja nagu ingliskeelne sõna).

## 0.36.0: kassa avamine pop-up aknana

Kaubi soov 02.12.2026: "enne ei saa kassat teha kui loetud". Kui tänane kassa on avamata, avaneb Kassa lehel ja maksmata arve lehel pop-up "Kassa on avamata" (avaja nimi ja loetud vahetusraha). Akent ei saa kinni panna (ka Esc-iga mitte), välja saab ainult lingiga "Tagasi päevaplaani". Avamata kassaga ei saa ka serveri poolel makset lõpetada ega müüki ilma broneeringuta alustada. Varasemate päevade vaatamine, kviitungid ja päevalõpu aruanne on avatavad ka avamata kassaga. Kood: `Kassa::open_dialog()`, `Kassa::needs_opening()`. 0.36.1: Chrome sulges akna Esc-iga siiski; nüüd avaneb aken sulgemisel kohe uuesti.

## 0.35.0

- Tühistatud broneeringu saab päriselt kustutada: päevaplaanis on tühistatud broneeringul prügikasti ikoon ja broneeringu kaardil nupp "Kustuta broneering päriselt". Enne kustutamist küsitakse kinnitust.
- Kustutada saab ainult administraator ja salongi omanik (juhendaja, salongi arvuti ja juuksuriõpilane prügikasti ei näe).
- Koos broneeringuga kaovad selle ajalugu, lahtine arve ja juurde märgitud read; märgitud värvid tulevad värvilattu tagasi. Kliendikaart jääb alles.
- Makstud arvega broneeringut ei kustutata: enne tuleb arve Kassas kustutada, et päeva kassa ja tasud paigast ei läheks.

## 0.37.0: kirjade saatja

WordPressi enda kirjad (kutse, parooli taastamine jm) ei lähe enam välja nimelt "WordPress <wordpress@...>", vaid seadetes määratud saatja nime ja aadressiga (`Mailer`, filtrid `wp_mail_from` ja `wp_mail_from_name`). Sisaldab 0.36.1 (kassa avamise aken ei sulgu Esc-iga).

## 0.38.0: turvaülevaatus ja koristus

Mõlemad pluginad vaadati enne avalikuks minekut turva poolest üle. Parandatud:

- Päevaplaani andmetes (`/admin/day`) ei saadeta enam töötajate tasumäärasid ega kasutaja ID-sid; juuksuriõpilane ja salongi arvuti neid ei näe.
- Makstud arve rida ja eraldi (broneeringuta) müüki saab kustutada ainult administraator ja omanik; juhendaja ja salongi arvuti saavad eemaldada ainult lahtise arve ridu.
- Parooli äraarvamise piirang (20 valet katset 10 minuti jooksul samalt aadressilt) kehtib igal sisselogimise teel: /salong/, /tood/, wp-login.php (`Hardening`). XML-RPC on välja lülitatud.
- Kasutajanimesid ei saa väljastpoolt küsida (REST `/wp/v2/users`, `?author=1`, sisukaart); wp-login.php ei ütle, kas vale oli nimi või parool.
- Rakenduseparoole saab teha ainult lehe administraator.
- Turvapäised (`X-Content-Type-Options`, `Referrer-Policy`, HTTPS-il `Strict-Transport-Security`).
- Külastaja aadressi päist `CF-Connecting-IP` usutakse ainult siis, kui päring tuli päriselt Cloudflare'i võrgust (enne sai modelli vormi piirangust võltsitud päisega mööda).
- Salongi arvuti PIN-i valede katsete loendur ei lase paralleelsete päringutega rohkem proovida.
- Kirja kalendrimanus (.ics) tehakse juhusliku nimega ajutisse faili.

Üldise turvakatte (kõik peale sisselogimise piirangu) saab vajadusel välja lülitada: `add_filter( 'sb_harden_site', '__return_false' );`

Koristus: eemaldatud kasutamata kood (vanad "päevade erandite" käsitlejad, `Repo::exceptions`, `sam_deactivate`), plugina eemaldamine kustutab ka salongi arvuti seaded ja rolli, kaustast `dist/` on vanad zip-failid eemaldatud.

## 0.39.0: tervisekontroll

Plugin kontrollib igal ööl ise, kas kõik töötab (`Health`), ja saadab kirja teavituste aadressile ainult siis, kui midagi on valesti. Sama vea kohta tuleb kiri kõige rohkem kord ööpäevas; kui viga kaob, tuleb üks kiri "jälle korras".

- Kontrollitakse: taustatöö (kas cron on viimase 2 tunni jooksul käinud), saatmata meeldetuletused, kirjade saatmise vead viimase ööpäeva jooksul, veebipoe ühendus ja tootenimekirja värskus, andmebaasi versioon, teavituste aadress.
- Töölaua avalehel näeb omanik ja administraator märki "Süsteem töötab" (roheline) või "Vajab tähelepanu" (punane) koos nimekirja ja nupuga "Kontrolli kohe".
- Kui taustatöö ise seisab, tehakse kontroll omaniku töölaua avamisel ja kiri läheb sealt.
- Teised pluginad lisavad oma rea filtriga `sasipea_health_checks` (Lisatööd 0.4.2 lisab lisatööde kalendri).

## 0.43.0: kinnine aeg ja vaba päeva kinnitus

- Päevaplaani nupp "Blokeeri aeg" on nüüd "Kinnine aeg" (aken "Lisa kinnine aeg", nupp "Pane aeg kinni"). Põhjuse kiirvalikud on Lõuna, Koolitus ja Toimetused salongis; "Puhkus" on valikust eemaldatud (käsitsi saab põhjuseks kirjutada mida tahes). Lõuna ja paus arvatakse töögraafiku tööajast maha nagu enne.
- Kui töötaja paneb aja päevale, mil juuksuriõpilane töögraafiku järgi ei tööta (või salong on suletud), ütleb teade "Ei ole tööpäev" ja kinnitusnupp on "Salvesta ikka (ei ole tööpäev)". Enne oli seal sama tekst mis tööaja ületamisel. Kliendid vabale päevale ise broneerida ei saa.

## 0.44.0: kassa kuuaruanne

- Kassa lehel on omanikul nupp "Kuuaruanne" (`&kuu=2026-12`): käive liigiti (teenused, materjal, oma tooted; veebipoe laost müüdud tooted eraldi real, sest need on veebipoe tellimused), laekumine makseviiside kaupa, sularaha sisse- ja väljamaksed, tabel päevade kaupa, kassa liikumised ja sulgemised (loetud sularaha vahe).
- Arvesse lähevad makstud arved makse kuupäeva järgi (sama alus mis päevalõpu aruandel), seega kuu päevade summa võrdub päevalõpu aruannete summaga.
- "Laadi alla (Excel/CSV)" annab faili `kassa-kuuaruanne-2026-12.csv` (semikoolon, koma kümnenderaldajana, avaneb Excelis): rida iga päeva kohta ja KOKKU rida, lõpus kassa liikumised. "Prindi" teeb paberi või PDF-i raamatupidajale.
- Kuuaruannet näeb ainult omanik ja administraator (`sb_manage_settings`). Andmebaasi versioon ei muutunud.

## 0.45.0: vormid teise kodulehe sees (pop-up)

Broneerimine ja modelliks registreerumine saavad avaneda pop-up aknas teise kodulehe sees (nt sasipeaakadeemia.ee), ilma et klient sealt lahkuks. Andmed jõuavad siia pluginasse.

- Teisele lehele lisatakse üks rida (täpne rida on kirjas Seaded → Vormid teisel kodulehel):
  `<script src="https://aeg.sasipea.ee/wp-content/plugins/sasipea-broneering/assets/js/embed.js" async></script>`
- Akna avab link, mille aadress lõpeb `#broneeri` või `#modelliks`, link lehele `/broneeri/` või `/modelliks/` ning element atribuudiga `data-sasipea="broneeri"` või `data-sasipea="modell"`. Ilma JavaScriptita viib link tavalisele lehele.
- Aknas on raam (iframe) aadressiga `/?sb_embed=broneeri` või `/?sb_embed=modell` (`includes/Embed.php`): vorm ilma päise ja jaluseta. Küpsiseid pole vaja, seega töötab ka brauserites, mis kolmanda osapoole küpsised keelavad.
- Raami tohivad näidata ainult seades `embed_origins` nimetatud lehed (päis `Content-Security-Policy: frame-ancestors`), vaikimisi sasipeaakadeemia.ee.
- Pärast õnnestunud broneeringut või registreerumist algab akna järgmine avamine puhtalt lehelt.

## 0.46.0: "Muud tööd" on nüüd "Lisatööd"

- Kõik kasutajale nähtavad kohad, kus oli kirjas "Muud tööd" (töölaudade valik päise lingi "Töölaud" all, vahetaja menüü ülaosas, Meeskonna rollimärk ja kaardi jaotis, palgalehe veerg, sisselogimise akna kaart "Töötaja"), ütlevad nüüd "Lisatööd". Aadressid ja andmed ei muutunud. Käib koos Lisatööd 0.4.3-ga.

## 0.47.0: Sotsiaalmeedia

Uus vaade **Sotsiaalmeedia** töölaual (`/salong/?vaade=sotsiaalmeedia`, näevad omanik ja lehe admin).

- **Kuukalender**: iga postitus oma päeval, värv oleku järgi (Kinnitamata, Kinnitatud, Ajastatud, Avaldatud). Telefonis on kalender päevade nimekiri.
- **Järgmisena üles laadida**: hilinenud ja lähimad avaldamata postitused.
- **Postituse kaart**: konto (nt Fuente), kuupäev, teema, tekst, story pealkiri, albumi link, vihje pildi kohta, märkus ja siia üles laaditud pildid või video (JPG, PNG, WebP, GIF, MP4, MOV). Nupp „Kopeeri tekst“ lisab teksti lõppu konto ühise lõpu (lingid ja teemaviited); faile saab alla laadida.
- **Pildid ja videod**: mida on vaja pildistada või filmida, tähtaeg ja linnuke „Tehtud“.
- **Import CSV-failist**: postituste kalendri tabel (Kuupäev, Olek, Teema, Postituse tekst, Pilt, Story pealkiri, Märkus) ja piltide tabel (Tähtaeg, Postituse kuupäev, Postitus, Vajalikkus, Mida teha, Formaat, Tehtud). Sama rida teist korda ei lisata.

Plugin ise Instagrami ega Facebooki ei postita. Andmebaas: tabelid `sb_social_posts` ja `sb_social_tasks`, seade `sb_social` (DB versioon 20). Kood: `includes/Social.php`, `assets/css/social.css`, testid `tests/SocialTest.php`.

## 0.48.0: roll Sotsiaalmeedia

- Uus roll **Sotsiaalmeedia** (`sb_sotsiaal`, õigus `sb_social`): inimene logib sisse aadressil `/salong/` ja näeb ainult vaadet Sotsiaalmeedia ning „Minu konto“. Broneeringuid, kassat, kliente, tasusid ega seadeid ta ei näe; WordPressi adminni ei pääse.
- Rolli saab anda lehel Meeskond: „Lisa meeskonnaliige“ (linnuke Sotsiaalmeedia) või inimese kaardil vahelehel „Rollid ja konto“. Sobib ka inimesele, kellel on juba lisatööde töötaja konto.
- Vaadet Sotsiaalmeedia näevad nüüd need, kellel on õigus `sb_social`: admin, omanik ja uus roll. DB versioon 21 (lisab rolli ja õiguse).

## 0.49.0: Sotsiaalmeedia kolis Lisatööde alla

- Vaade Sotsiaalmeedia ei ole enam salongi töölaual: see on nüüd Lisatööde pluginas (`/tood/?v=sotsiaalmeedia`, Lisatööd 0.5.0). Postitused, pildiread ja kontode ühised lõpud toob Lisatööd ise üle, midagi uuesti sisestada pole vaja.
- Vana aadress `/salong/?vaade=sotsiaalmeedia` suunab uuele (filter `sasipea_social_url`), nii et järjehoidjad ja varem antud lingid töötavad edasi.
- Roll Sotsiaalmeedia (`sb_sotsiaal`) ja õigus `sb_social` on eemaldatud; ligipääsu annab nüüd linnuke „Sotsiaalmeedia“ lisatööde töötaja juures. DB versioon 22.

## 0.50.0: päevaplaani kellajoon liigub ise ja ühtsed joonikoonid

- Punane praeguse aja joon päevaplaanis uueneb ise iga poole minuti järel (ja kohe, kui leht uuesti nähtavale tuleb); lehte ei pea uuesti laadima. Aeg arvutatakse salongi ajavööndis (WordPressi ajavöönd, Europe/Tallinn), mitte seadme kella järgi. Kellaaegade veerus on joone juures väike silt praeguse kellaajaga. Kui kesköö saab mööda, läheb „täna“ ise uuele päevale.
- Päevaplaanis on üks joonikoonide komplekt (sama joonepaksus mis töölaua menüüs): nooled, „Broneering“, „Kinnine aeg“, staatuse märgid broneeringu kaardil (broneeritud, kohal, arve tehtud, ei tulnud, tühistatud), kinnise aja lukk, kirjade seis ja akna sulgemine. Tekstimärgid ✓ ✕ € ! × on asendatud.
- Juuksuriõpilase ring on pastelne (hele taust, tume serif-täht) erksa täisvärvi asemel; värvi saab endiselt ringil klõpsates valida.

## 0.51.0: Salongi tooted (salongi müügiladu ja kasutusele võtmine)

Uus leht **Salongi tooted** (töölaual Värvilao all, WP adminis Broneeringud → Salongi tooted; näevad juhendaja, omanik ja salongi arvuti).

- **Salongi müügiladu**: müügitooted salongi riiulil tükkides. Toode otsitakse veebipoest (nimi, triipkood, tootekood; nimi ja hind loetakse sealt) ja võetakse lattu soovitud arv tükke. Inventuuri jaoks saab iga toote juures tegeliku arvu sisse kirjutada. **Veebipoe laoseisu see leht ei muuda** (Kaubi otsus 04.12.2026: kasutusele võetakse salongi müügilaost).
- **Võta kasutusele**: müügilao real nupp, mis võtab 1 tk salongi kasutusse. Kassasse ega kliendi arvele midagi ei lähe.
- **Praegu kasutuses**: iga pakend eraldi real (kes ja millal võttis, mitu päeva kasutuses, mitu on müügilaos veel). "Sai otsa, võta uus" kannab pakendi maha ja võtab müügilaost samast tootest uue (nupp on olemas ainult siis, kui laos on); "Sai otsa" kannab maha ilma uut võtmata.
- **Kuu kokkuvõte**: kuus kasutusele võetud tooted, tükid ja summa poe müügihinnas.
- **Parandused**: "võeti ekslikult, võta tagasi" viib pakendi müügilattu tagasi; "ei saanudki otsa" viib maha kantud pakendi tagasi kasutusse.

Andmebaasi versioon 23 lisab tabelid `sb_salon_stock`, `sb_salon_stock_moves` (laoseis = liikumiste summa) ja `sb_salon_items` (üks rida = üks kasutuses või maha kantud pakend). Kood: `includes/SalonItems.php`, testid `tests/SalonItemsTest.php`. Veebipoest ainult loetakse.

Teadaolev piir: kassas müüdud toode läheb endiselt veebipoe laost maha (tellimus poodi), mitte salongi müügilaost.

## 0.52.0: Salongi tooted võetakse veebipoe laost (nagu värvid)

Kaubi otsus 04.12.2026 õhtul: Akadeemias müüdavad ja kasutatavad Fuente tooted lähevad maha veebipoe kaudu, nagu värvid.

- Lehel **Salongi tooted** on nüüd vaikimisi töökord "veebipoe laost": "Võta toode kasutusele" otsib toote poest ja teeb 0 € tellimuse märkega "Akadeemia sisekasutus (salongi tooted)" (meta `_sb_salon_use`), poe laoseis väheneb 1 võrra. "Sai otsa, võta uus" võtab poe laost järgmise; kui poes on otsas, ei muudeta midagi. Tagasivõtmine tühistab tellimuse.
- Kassamüük läheb nagu seni veebipoodi tasutud tellimusena (meta `_sb_salon_sale`), nii et müük ja sisekasutus on poes eristatavad.
- 0.51.0 salongi oma müügiladu (tükid) jäi alles teise töökorrana; omanik saab lehe allosas valida "Kust tooted kasutusele võetakse". Seade `salon_source` (`shop` / `own`).
- Andmebaasi versioon 24: tabelis `sb_salon_items` veerg `woo_order_id`.

NB! See on esimene koht koos värvilao ja kassaga, mis kirjutab päris veebipoodi; vajab kirjutamisõigusega API-võtit.

## 0.53.0: Akadeemia kasutusladu veebipoe kõrval

- Salongi oma ladu kannab nüüd nime **Akadeemia kasutusladu** ja on lehel "Salongi tooted" näha mõlemas töökorras. Sinna lisatakse tooted, mis on salongis juba olemas (nt Saloninfra laost "Akadeemia kasutus" üle toodud kogused); veebipoe laoseisu lisamine ei muuda.
- Kasutuslattu saab lisada ka toote, mida veebipoes pole (nimi käsitsi, nt tarvik).
- "Sai otsa, võta uus" võtab enne Akadeemia kasutuslaost; kui see on tühi ja toode on veebipoega seotud, võetakse uus veebipoe laost (0 € sisekasutuse tellimus).
- Andmebaas ei muutu (versioon 24).

## 0.54.0: üks leht "Ladu"

Menüüs on Värvilao ja Salongi toodete asemel üks punkt **Ladu**. Lehe ülaosas valitakse ladu:

- **Kasutusladu**: alamlehed "Värvid" (senine värviladu, grammides) ja "Tooted ja tarvikud" (senine Salongi tooted, tükkides).
- **Müügiladu**: müügitoodete laoseis loetakse veebipoest (ainult vaatamine, otsing nime või koodi järgi) ja kuu müük kassast toodete kaupa. Kassamüük võtab toote veebipoe laost nagu enne.

Vanad aadressid (`?vaade=varviladu`, `?vaade=salongi-tooted`) töötavad edasi; uued on `?vaade=ladu` ja `?vaade=muugiladu`. Andmebaas ei muutu. Kood: `includes/Stock.php`, testid `tests/StockTest.php`.

## 0.55.0: lühike menüü ja kastidega lehed

Kaubi soov: vähem kerimist, silmaga peab kohe näha olema, mis kus asub.

- Töölaua menüüs on üks rida vaate kohta, ikoon ees (omanikul 10 rida varasema 18 asemel). Rühmad **Raha**, **Seadistus** ja **Konto** avavad lehe, kus selle rühma vaated on kastidena (ikoon, nimi, lühike selgitus). Kasti taga oleval lehel on üleval link tagasi.
- **Seaded** on jagatud kaheksaks lühikeseks leheks (`?vaade=seaded&jaotis=lahtiolek|reeglid|salong|kujundus|opilased|raha|kirjad|uhendused`). Vormis on endiselt kõik väljad (teised jaotised peidetuna), nii et ühe jaotise salvestamine ei muuda teisi. `?vaade=seaded` ilma jaotiseta ja WP admini leht näitavad kõike korraga nagu enne.
- "Logi välja" on menüü all nime kõrval ja Konto lehel; "WordPressi töölaud" on Konto lehel.
- Pop-up akna sulgemisnupp teisel kodulehel ei päri enam selle lehe teema nupukujundust (`assets/js/embed.js`).

Andmebaas ei muutu. Kood: `Dashboard::hubs()`, `Dashboard::view_hub()`, `Admin::settings_sections()`.

## 0.55.1: kast "Tooted" peidetud, kui pood on ühendatud

Kui veebipood on ühendatud ja plugina oma tootenimekiri on tühi, siis lehel Raha kasti "Tooted" ei näidata (kõik tooted müüakse veebipoe kaudu). Aadress `?vaade=tooted` töötab edasi ja kast tuleb tagasi, kui ühendus eemaldada või oma toode lisada. Vanad müügiread ei muutu.

## 0.56.0: arve ainult materjalidele

Kaubi soov 04.12.2026: kassas "Müük ilma broneeringuta" peab saama müüa ka materjali (värv, vesinik grammides). Broneeringuta arve lehel on nüüd sama kast "Materjal: värvid ja vesinik" mis broneeringuga arvel. Kulu läheb värvilaost maha ja rida arvele (`Colors::add_use_ticket()`, `Colors::uses_for_ticket()`, REST `admin/tickets/{id}/colors`, `admin/color-uses` parameetriga `payment_id`). Kulurida on arvega seotud müügirea kaudu (`color_moves.sale_id`, `booking_id` on tühi); rea eemaldamine või arve kustutamine toob grammid lattu tagasi. Ilma müügihinnata (materjalita) värvi broneeringuta arvele lisada ei saa.

0.56.1: hinnata materjal (nt vesinik seadega "ei lisa arvele") läheb broneeringuta arvele 0 € reana, et kulu jääks arvega seotuks; 0.56.0 andis selle peale vea.

## 0.57.0: inventuur triipkoodiga

Lao lehel on kolmas valik **Inventuur** (`?vaade=inventuur`). Triipkoodilugejaga skaneeritud kood lisab toote tabelisse; sama toode (sama triipkood või tootekood) liidetakse kokku. Koguse saab ette anda enne skaneerimist ("Mitu tk") või muuta tabelis. Toode leitakse koodi järgi Akadeemia kasutuslaost, värvilaost või veebipoest (ainult lugemine); tundmatule koodile saab kirjutada nime.

Tabel näitab loetud kogust, kasutuslao seisu ja vahet. "Kanna Akadeemia kasutuslao seisuks" paneb loetud kogused kasutuslattu (uued tooted lisatakse, värvid ja nimeta koodid jäävad vahele; soovi korral lähevad lugemata tooted nulli). Tabeli saab alla laadida (CSV Excelile) ja printida. Veebipoe laoseisu inventuur ei muuda.

Andmebaasi versioon 25 lisab tabeli `sb_inventory_lines`. Kood: `includes/Inventory.php`, testid `tests/InventoryTest.php`. Number 0.56.0 on kassa lõime kasutuses.

## 0.58.0: kompaktne värviladu

Kaubi soov: värvilao nimekiri oli väga pikk (live'is 127 rida, üle 10 000 piksli).

- Ülemine rida: **Nimekiri**, **+ Lisa värv**, **Segusuhe**, **Arve ja poe ladu** (viimane ainult omanikule). Varem nimekirja all olnud vormid on nende nuppude taga (`&osa=lisa|segusuhe|arve`).
- Liini valik nimekirja kohal (Cream, Clean, Shine, Powder, Vesinik ...; liin tuleb värvi nimest, `Colors::line()`), iga liini juures värvide arv.
- Nimekiri on lehtedena, 20 rida lehel, all lehe numbrid ning Eelmine/Järgmine (`&lk=`). Otsing ja "Ainult otsas või vähe" otsivad kõigilt lehtedelt (`&q=`, `&vahe=1`). Read on madalamad.

Sisaldab 0.56.0/0.56.1 (kassa) ja 0.57.0 (inventuur triipkoodiga). Andmebaas ei muutu (versioon 25).

## 0.58.1: värvide arve seaded lehel Seadistus

Värvilao ülemiselt realt on nupp "Arve ja poe ladu" ära. Need kolm ühekordset seadet (mis materjali hinnaga kulunud värv arvele läheb, kas puuduv pakend võetakse poe laost ise, mis nimega poe tooteid otsing näitab) on nüüd lehel Seadistus kastis "Värvid arvel ja poe ladu" (`?vaade=seaded&jaotis=varvid`). Seaded ise ja nende mõju kassale ei muutu.

## 0.59.0: teenus broneeringuta arvel

Kaubi soov 04.12.2026: kassas "Müük ilma broneeringuta" arvele peab saama lisada ka teenuse. Teenused elavad arvel endal (`sb_payments.service_ids`, DB 26), hind arvutatakse müüja taseme ja koos broneerimise soodustuse järgi (`Repo::combo`, `Repo::service_terms`), hinda saab makse juures muuta. Päevaplaani broneeringut ei teki. Makstud teenus läheb müüja tasu arvestusse ja käibemaksu aruandesse makse kuupäevaga (`Repo::payroll_data`). Kood: `Kassa::handle_service()`, `Kassa::has_service()`, `Kassa::ticket_services_after()`.

## 0.59.1: pudel ja kott, mitte tuub

Kaubi parandus 04.12.2026: Activator (vesinik) ja Shine on pudelis, Powder (pulber) kotis, ainult muu värv on tuubis. Värvilaos näidatakse pakendi sõna nime järgi (`Colors::pack_kind`, `Colors::pack_word`): "≈ 1,5 pudelit", "≈ 4 kotti", "Mitu pudelit", liikumise märkus "2 pudelit". Tabeli päised on "Pakend" ja "Pakendeid". Andmebaas ei muutu.

## 0.60.0: klient broneeringuta arvel ja arved kliendikaardil

Kaubi soov 04.12.2026: broneeringuta arvele peab saama kliendi panna (otsing telefoni, eesnime või perekonnanimega, või uus klient), et ost jääks kliendi ajalukku; kõik arved jäävad kliendile alles ja näha on, mida ta ostis ja mis värve kasutati. Arve lehel kast "Klient" (`Kassa::client_box()`, `Kassa::handle_client()`, `sb_payments.client_id`, DB 27). Kliendikaardil uus tabel "Arved": kõik makstud arved (broneeringuga ja ilma) ridade kaupa koos toodete, värvide ja grammidega (`Repo::client_purchases()`).

## 0.61.0: arve leht uue paigutusega

Kaubi soov 04.12.2026 (Saloninfra kassa pildi järgi, valik "Paigutus + kastid 1 ja 2"): maksmata arve lehel on üleval klient, arve kuupäev koos märkustega (ei trükita) ja infotekst (trükitakse kviitungile ja läheb kviitungi e-kirja); selle all üks rida teenindaja, otsingu "Otsi toodet või teenust" ja nuppudega Teenus, Materjal, Toode; siis üks arve tabel (Kood, Nimetus, Teenindaja, Hind, Kogus, Kokku), makseviisid ühes reas ja all Tühista, Pane ootele, Kinnita arve. Kood: `Kassa::page_ticket_open()`, `handle_meta()`, `handle_staff()`; DB 28 (`sb_payments.invoice_date`, `notes`, `info_text`). Varasema kuupäevaga arve läheb selle päeva aruandesse; suletud kassaga päeva ei saa valida. KM %, rea soodustus, promokood ja "Muud" jäid teadlikult välja.

## 0.62.0: kinkekaardid

- **Müük.** Arvel on nupp "Kinkekaart": kirjuta summa (vaba) ja lisa arvele. Kood (kujul SK-XXXX-XXXX) tekib siis, kui arve kinnitatakse; kood ja kehtivuse lõpp on kviitungil ja kviitungi e-kirjas. Kaart kehtib 12 kuud.
- **Vastuvõtt.** Makseviiside hulgas on "Kinkekaart": kirjuta kood, kassa näitab jääki ja kehtivust ning pakub summa. Kasutamata osa jääb kaardile; kui arve on suurem, makstakse ülejäänu muu makseviisiga. Uut kinkekaarti kinkekaardiga osta ei saa.
- **Nimekiri.** Kassa lehel nupp "Kinkekaardid": kood, müügi kuupäev, klient, summa, jääk, kehtivus ja seis; otsing koodi järgi.
- **Arvestus.** Kinkekaardi müük on ettemaks, mitte käive: päeva ja kuu aruandes on see eraldi real ("Kinkekaartide müük") ega lähe tasude ega käibemaksu arvestusse. Käive tekib siis, kui kaardiga makstakse (teenus või toode läheb käibesse nagu ikka, makseviis on "Kinkekaart").
- **Tühistamine.** Makse tühistamisel või arve kustutamisel läheb kinkekaardiga makstud summa kaardile tagasi. Müüdud kinkekaardi rida ei saa eemaldada, kui kaardiga on juba makstud.
- Andmebaasi versioon 29: tabelid `sb_giftcards` ja `sb_giftcard_uses`, veerg `sb_payments.gift_cents`.

## 0.63.0: Kassa avaneb kohe arve vaates

Kaubi soov 04.12.2026: menüüst "Kassa" avaneb kohe arve (viimane tühi pooleli müük või uus; müüjaks sisselogitud töötaja või viimase arve teenindaja, arvel muudetav). Klient valitakse arvel; kui klienti ei valita, läheb arvele "Eraisik". Arve lehe paremas ülanurgas on menüü "Kassa toimingud": päeva vaade (maksed ja ootel arved), sissemakse või väljamakse, päeva lõpp ja kassa sulgemine, päevalõpu aruanne, kinkekaardid, kuuaruanne. Päeva vaade on aadressil `&paev=1` ja seal on nupp "Uus arve". Tühi arve ei ole enam "pooleli müük". Kui tänane kassa on suletud, avaneb päeva vaade. Kood: `Kassa::default_ticket()`, `ops_menu()`, `wants_new_ticket()`.

## 0.64.0: teenused arvel eraldi ridadel

Kaubi soov 04.12.2026: mitu teenust ei ole arvel enam üks koondrida. Iga teenus on eraldi real oma hinnaga (hind real muudetav), koos broneerimise soodustus on rea all kirjas ja real on nupp "Eemalda". Makstud arvel, kviitungi e-kirjas ja kliendikaardil on teenused samuti eraldi; maksmisel salvestatakse read veergu `sb_payments.service_lines` (DB 30). Kood: `Kassa::service_lines()`, `Kassa::ticket_service_lines()`.

## 0.65.0: arve lehe toonid

Kaubi soov 04.12.2026: arve leht oli liiga ühtlaselt valge. Iga osa on nüüd oma heleda tooniga: klient (liiv), kuupäev ja märkused (helesinine), infotekst (helelilla), lisamise rida (liivakuld), nupud Teenus (roheline), Materjal (lilla), Toode (sinine), Kinkekaart (roosa) ja nende paneelid sama tooniga, tabeli päis ja "Kokku maksta" liivakuld, makseviisid heleroheline kast. Ainult CSS.

## 0.66.0: teenindaja vahetus arve real

Kaubi soov 04.12.2026: kui üks õpilane tegi ema ja teine lapse, peab arvel saama teenindajat rea kaupa vahetada. Arve tabeli veerus "Teenindaja" on nüüd igal real valik: toote, materjali ja kinkekaardi real igal arvel, teenuse real broneeringuta arvel (broneeringuga arvel tuleb teenuse teenindaja broneeringust). Teenuse hind arvutatakse rea teenindaja taseme järgi ja tasu arvestuses läheb iga rida oma teenindajale. Arve üldise teenindaja vahetamine seab kõik teenuseread uuesti temale. Andmebaasi versioon 31 (`sb_payments.service_staff`); makstud arve teenuseread salvestavad ka teenindaja.

## 0.66.1: Kassa ei tee igal avamisel uut tühja arvet

Viga alates 0.63.0: menüüst Kassa avades pidi avanema viimane tühi arve, aga iga kord tehti uus (kliendita arve `client_id` on NULL ja võrdlus andis NULL). Seetõttu jäid arve numbritesse vahed. Nüüd avaneb viimane tühi arve uuesti.

## 0.67.0: sasipea.ee kinkekaardid

Kaubi soov 05.12.2026: üks kinkekaart (kood `SASI-XXXX-XXXX`) kehtib Tartu Sasipea Salongis, Sasipea Akadeemias ja e-poes sasipea.ee. Kaardi jääk, kehtivus ja ajalugu on ainult sasipea.ee-s; kassa küsib ja muudab neid liidese `…/wp-json/wc/sasipea-kk/v1/` kaudu (`includes/Integrations/GiftApi.php`). Autentimine käib sama WooCommerce'i API-võtmega, mis on seadetes "Veebipoe ladu"; võti on ainult serveri poolel ja seda ei logita. Uut seadistust ei ole.

- **Vastuvõtt.** Makseviisi "Kinkekaart" koodiväli tunneb SASI-koodi ära, küsib sasipea.ee-st jäägi, kehtivuse ja saaja ning pakub summaks väiksema arve jäägist ja kaardi jäägist. "Kinnita arve" võtab summa kaardilt maha (`kasuta`). Kui see ei õnnestu, jääb arve lahti ja kassa näitab liidese teadet. Ülejäänu makstakse muu makseviisiga. Arve juurde jääb kood, summa ja jääk pärast makset (kviitungil ja kviitungi e-kirjas).
- **Tühistus.** Makse tühistamisel ("Tühista makse ja ava arve uuesti") ja arve kustutamisel pannakse summa kaardile tagasi (`tagasta`, sama viide ja summa). Kui tagastus ei õnnestu, arvet ei muudeta.
- **Müük.** Arve nupp "Kinkekaart": summa 1 kuni 1000 €, soovi korral kellele, kellelt ja tervitus. Kood tekib sasipea.ee-s arve kinnitamisel; kood ja kehtivuse lõpp on arve real (kviitung ja e-kiri). Kui arve all on kliendi e-posti aadress, saadab sasipea.ee kaardi PDF-i kohe sinna. Kviitungi lehel ja lehel Kinkekaardid on nupp "Prindi kinkekaart" (avab sasipea.ee PDF-i). Müügirea eemaldamisel või arve kustutamisel müük tühistatakse (`tyhista`); kui kaarti on juba kasutatud, arvet ei kustutata ja näidatakse põhjust. Makse tühistamine (arve avaneb uuesti) müüdud kaarti ei tühista, nagu varem.
- **Vanad SK-kaardid** kehtivad edasi ja töötavad vanaviisi (ka siis, kui sasipea.ee ei vasta). Uusi SK-koode enam ei tehta. Kood eristatakse eesliite järgi.
- **Leht Kinkekaardid.** Otsing kogu SASI-koodiga näitab sasipea.ee andmeid (seis, jääk, algne summa, kehtivus, saaja, müügikoht). Nimekirjas on sellest kassast müüdud SASI-kaardid (ilma jäägita) ja eraldi vanad SK-kaardid. Kõik kaardid ja kuuaruanne on sasipea.ee-s: WooCommerce → Kinkekaardid → Aruanne.
- **Kui sasipea.ee ei vasta** (ooteaeg 10 s): "Kinkekaardi kontroll ei õnnestunud, proovi uuesti." Kinkekaardiga siis maksta ega kinkekaarti müüa ei saa, muu kassatöö jätkub.
- **Viited.** Makse viide on `AK-<arve nr>`; kui sama arve makse tühistatakse ja makstakse uuesti, on uus viide `AK-<arve nr>-2` jne, sest liides loeb sama viitega päringu korduseks. Müügi viide on `AK-<arve nr>-M<rea nr>` (ühel arvel võib olla mitu kaarti). Kui vastus jääb tulemata, saadetakse uuel katsel sama viide, nii et raha ei võeta kaks korda ja kaarti ei tehta kaks korda. Kui pärast tulemata vastust makstakse arve muul viisil ja sasipea.ee ikka ei vasta, jääb toiming lehele Kinkekaardid ("Kinnitamata kinkekaardi toimingud", nupp "Proovi uuesti").
- **Arvestus** on sama: kinkekaardi müük on ettemaks (eraldi rida päeva- ja kuuaruandes), kinkekaardiga makstud teenus on käive.

Andmebaasi versioon 32: tabel `sb_giftcard_remote` (kassa enda tehtud müügid ja kasutused koos viitega; jääki seal ei hoita).
