# BagPicker

BagPicker är en utbildningsbutik för golfutrustning, byggd med WordPress och WooCommerce. Butiken låter besökaren utforska golfutrustning och få regelbaserade förslag genom Quick Build. Priser, lagersaldon och köp är simulerade. Ingen betalning tas ut och inga varor skickas.

[Öppna BagPicker](https://bagpicker.hampusandersson.dev/)

## Projektets delar

- WooCommerce hanterar produktadministration, lager, varukorg, kassa och simulerade beställningar.
- Det egna BagPicker-temat använder PHP, HTML, CSS och Vanilla JavaScript.
- BagPicker-pluginet innehåller rekommendationsreglerna för Quick Build, produktmetadata, batchändringar och aktivitetsloggen.
- Besöksstatistik kan samlas in med Google Analytics 4 via Google Tag Manager efter besökarens samtycke.

## Kör lokalt

```sh
npm ci
npm run dev
```

Öppna [den lokala butiken](http://127.0.0.1:9400/). WordPress Playground använder en lokal SQLite-databas. Vid första start aktiverar projektets Blueprint WooCommerce, BagPicker-temat och BagPicker-pluginet samt lägger till en testprodukt. Hela demokatalogen importeras separat. [Katalog och import](catalog/README.md)

## Drift

Produktionssajten körs via Coolify och Docker Compose med WordPress, Apache, PHP 8.3 och MariaDB. Compose använder separata beständiga volymer för WordPress och databasen. Vid containerstart kopieras tema, plugin och katalog från imagen till WordPress-volymen.

För en separat lokal Docker-installation, kopiera `.env.example` till `.env` om filen saknas, ange lokala databasuppgifter och kör `docker compose up -d --build`. Slutför WordPress-installationen, installera och aktivera WooCommerce och aktivera BagPicker-temat och BagPicker-pluginet. Värdporten anges med `WP_PORT` och adressen är som standard `127.0.0.1`. Produktionsmiljön använder sin egen konfiguration och databas.

## Länkar

- [Butik](https://bagpicker.hampusandersson.dev/shop/)
- [Quick Build](https://bagpicker.hampusandersson.dev/quick-build/)
- [Produkter i WooCommerce](https://bagpicker.hampusandersson.dev/wp-admin/edit.php?post_type=product)
- [BagPicker-batch](https://bagpicker.hampusandersson.dev/wp-admin/tools.php?page=bagpicker-batch)
- [BagPicker-logg](https://bagpicker.hampusandersson.dev/wp-admin/tools.php?page=bagpicker-log)
- [Katalog och import](catalog/README.md)

Adminlänkarna kräver inloggning. Inloggningsuppgifter delas privat via Itslearning.

## Katalog och källor

Katalogen använder verkliga golfmodeller och källstödda produktegenskaper. Delar av katalogen bygger på [Golf Equipment Database av GolferX](https://github.com/golferx/golf-equipment-database), licensierad under [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/). Uppgifterna har anpassats för utbildningsbutiken.

## Integritet

Besökaren kan tacka ja eller nej till statistik och ändra sitt val via Cookieinställningar i sidfoten. Nödvändiga WooCommerce-cookies för varukorg och konto fungerar oberoende av valet. Se butikens sida Cookies och integritet för information om cookies, statistik och simulerade köp.
