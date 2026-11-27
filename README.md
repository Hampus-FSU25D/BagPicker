# BagPicker
BagPicker är en utbildningsdemo byggd med WordPress och WooCommerce. Sortimentet använder verkliga golfmodeller och källstödda specifikationer. Priser i SEK, lager och köpflöde simuleras; inga beställningar genomförs.

## Teknik

WordPress, WooCommerce, PHP, Vanilla JavaScript, HTML och CSS. Lokalt används WordPress Playground CLI med Node.js/npm som utvecklingsverktyg. Produktion är planerad med Docker Compose, WordPress/Apache och MariaDB. Google Analytics via Google Tag Manager tillkommer senare.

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

## Ansvar

Temat ansvarar för presentationen. Pluginet innehåller BagPicker-produktmetadata för framtida byggarfunktionalitet. WooCommerce hanterar produkter, simulerade priser och lager, varukorg och kassa.

## AI-stöd

AI användes som stöd för katalogmappning, importkod, textbearbetning och verifiering. Källmaterial och licenser anges i katalogfilerna. Simulerade kommersiella värden är projektdata, inte marknadsresearch. Studenten ansvarar för granskning och slutliga produktval.
