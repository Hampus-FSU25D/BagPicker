# BagPicker
BagPicker är en utbildningsdemo byggd med WordPress och WooCommerce. Delar av sortimentet och specifikationerna är illustrativa eller uppskattade. Priser, lager och köp simuleras. Katalogen är ingen auktoritativ referens för golfutrustning. Demobeställningar registreras utan betalning eller leverans.

Delar av katalogen bygger på [Golf Equipment Database av GolferX](https://github.com/golferx/golf-equipment-database), licensierad under [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/). De posterna har anpassats till utbildningsbutiken.

## Teknik

WordPress, WooCommerce, PHP, Vanilla JavaScript, HTML och CSS. Lokalt används WordPress Playground CLI med Node.js/npm som utvecklingsverktyg. Produktion är planerad med Docker Compose, WordPress/Apache och MariaDB. Frivillig statistik använder Google Analytics 4 via Google Tag Manager.

## Lokal utveckling

Kräver Node.js 20.18 eller senare med npm. I projektmappen:

```sh
npm install
npm run dev
```

Öppna [http://127.0.0.1:9400](http://127.0.0.1:9400). WordPress Admin finns på [http://127.0.0.1:9400/wp-admin](http://127.0.0.1:9400/wp-admin). Playground auto-inloggning använder adminanvändaren `admin`.

Stoppa servern med `Ctrl+C`. Playground sparar WordPress och databasen utanför repot under användarens `.wordpress-playground/sites/`, så innehåll och inställningar finns kvar vid omstart. Temat och pluginet monteras direkt från `theme/bagpicker/` och `plugin/bagpicker/`.

Playground använder SQLite lokalt; produktion använder MariaDB. Databaserna är separata och synkroniseras inte. Tema och plugin använder WordPress/WooCommerce-API:er och innehåller ingen Playground- eller SQLite-specifik logik.

WooCommerce installeras och aktiveras lokalt av Playground-blueprinten. Den skapar vid första starten en svensk butik i SEK och en fiktiv testprodukt för utveckling. Blueprintfilen kontrollerar att testdatan inte skapas om vid omstarter. Demo-katalogen importeras separat med WooCommerce CRUD och stabila SKU:n. Katalogen monteras till pluginets `catalog/`-katalog i Playground och Docker.

## Docker Compose

Docker Compose är produktionsmiljön. För lokal kontroll med Docker, skapa `.env` från `.env.example` om den saknas och byt lösenorden. Starta sedan Docker Desktop och kör:

```sh
docker compose up -d
```

WordPress nås på `http://localhost:8080` (porten kan ändras med `WP_PORT`). MariaDB exponeras inte på en värdport. WordPress-filer och databasdata lagras i separata Docker-volymer. Lokal Playground-data och Docker-data är oberoende.

När Docker-miljön är igång kan katalogen importeras eller uppdateras utan extra beroenden med WordPress och WooCommerce laddade:

```sh
docker compose exec wordpress php -r 'require "/var/www/html/wp-load.php"; require "/var/www/html/wp-content/plugins/bagpicker/catalog/import.php"; $result = bagpicker_import_demo_catalog(); echo wp_json_encode($result, JSON_PRETTY_PRINT);'
```

Ingen produktionsserver, tunnel, DNS, TLS eller extern betalning är konfigurerad.

## Aktivera besöksstatistik

BagPicker behöver ID:t för en GTM-webbcontainer och Measurement ID:t för en GA4-webbström. Lägg dem som `BAGPICKER_GTM_ID` och `BAGPICKER_GA4_ID` i miljön. Med Docker Compose anges de i `.env` och WordPress-containern återskapas med `docker compose up -d wordpress`. I Playground kan motsvarande konstanter definieras i den befintliga sajtens lokala `wp-config.php` före inläsningen av WordPress. Båda värdena behövs för att BagPicker ska ladda GTM. Vid godkänt samtycke går det att granska `window.dataLayer` även med tom konfiguration.

1. Skapa en anpassad **taggmall** i GTM med koden nedan. Ge mallen läsrättighet för cookien `bagpicker_statistics`, skrivrättighet för de fyra samtyckestyperna och tillåt angivna nycklar för `gtagSet`. Skapa en tagg från mallen och använd **Consent Initialization – All Pages**. BagPicker laddar containern först när besökaren har godkänt statistik. Vid återkallelse inaktiverar BagPicker det konfigurerade mät-ID:t, tar bort Analytics-cookies och laddar om sidan utan GTM. Sätt inte in GTM:s iframe för besökare utan JavaScript. [Googles instruktioner för samtyckesmallar](https://developers.google.com/tag-platform/tag-manager/templates/consent-apis)

   ```js
   const setDefaultConsentState = require('setDefaultConsentState');
   const updateConsentState = require('updateConsentState');
   const getCookieValues = require('getCookieValues');
   const gtagSet = require('gtagSet');

   setDefaultConsentState({
     analytics_storage: 'denied', ad_storage: 'denied',
     ad_user_data: 'denied', ad_personalization: 'denied'
   });
   if (getCookieValues('bagpicker_statistics')[0] === 'granted') {
     updateConsentState({ analytics_storage: 'granted' });
   }
   gtagSet({ ads_data_redaction: true, url_passthrough: false });
   data.gtmOnSuccess();
   ```

2. Skapa datalagervariabler för `bagpicker_measurement_id`, `page_location`, `page_title`, `page_referrer`, `purchase_mode`, `cart_source` och `recommendation_strategy`. Lägg till **Google tag** med `bagpicker_measurement_id` som Tag ID och **Initialization – All Pages** som trigger. Kräv ytterligare samtycke för `analytics_storage` på både Google-taggen och GA4-händelsetaggen. Lägg in sidvariablerna som konfigurationsparametrar. Sätt `send_page_view`, `allow_google_signals` och `allow_ad_personalization_signals` till `false`, och `ignore_referrer` till `true`. Behåll standardprefix för cookies. Sätt `cookie_domain` till `none` och `cookie_path` till `/` så att bannern kan rensa BagPickers Analytics-cookies vid återkallelse. Sidvariablerna använder publika eller generella sidvägar och en fast referrer så att sökord, ordernycklar och externa hänvisningsadresser hålls utanför analysen. [Googles konfigurationsparametrar](https://developers.google.com/analytics/devguides/collection/ga4/reference/config), [Manuella sidvisningar](https://developers.google.com/analytics/devguides/collection/ga4/views)
3. Skapa en **Google Analytics: GA4 Event**-tagg med samma mät-ID och `{{Event}}` som händelsenamn. Använd en anpassad händelsetrigger med regex `^(page_view|view_item|add_to_cart|begin_checkout|purchase|quick_build_generate|quick_build_select|quick_build_add_to_cart)$`. Aktivera **Send ecommerce data** med **Data Layer** som källa. Mappa `purchase_mode`, `cart_source` och `recommendation_strategy` till motsvarande händelseparametrar. Demoköp har `purchase_mode: simulation` och ett transaktions-ID med prefixet `demo-`.
4. Stäng av **Förbättrad mätning** för webbströmmen i GA4, inklusive automatiska sidvisningar vid ändringar i webbläsarhistoriken. Använd en separat demoegendom för att hålla simulerad omsättning borta från eventuell skarp rapportering. Registrera gärna `purchase_mode` som en händelsebaserad anpassad dimension för filtrering. Håll Google Signals, användaruppgifter och annonskopplingar avstängda.
5. Kontrollera med **GTM Preview** att statistik godkänns, att de tre annonssamtyckena är nekade och att taggarna aktiveras en gång per relevant händelse. Kontrollera sedan nätverkets `collect`-anrop och att samma händelser tas emot i **GA4 DebugView**. Testa även nekat och återkallat samtycke i en vanlig flik utan Preview. Publicera containern efter verifiering. Komplettera sidan **Cookies och integritet** i WordPress med ansvarig kontakt och lagringstider.

## Ansvar

Temat ansvarar för presentationen. Pluginet innehåller BagPicker-produktmetadata och metoder för demoköp och demoleverans. WooCommerce hanterar produkter, simulerade priser och lager, varukorg, kassa och orderhistorik.
