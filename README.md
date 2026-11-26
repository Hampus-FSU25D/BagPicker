# BagPicker

BagPicker är ett skolprojekt för en svensk golfbutik med en golfbagsbyggare. Just nu finns en grundläggande WordPress- och WooCommerce-installation för lokal utveckling.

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

WooCommerce installeras och aktiveras lokalt av Playground-blueprinten. Den skapar vid första starten en svensk butik i SEK och en fiktiv testprodukt till priset 999 kr. Blueprintfilen kontrollerar att testdatan inte skapas om vid omstarter.

## Docker Compose

Docker Compose är produktionsmiljön. För lokal kontroll med Docker, skapa `.env` från `.env.example` om den saknas och byt lösenorden. Starta sedan Docker Desktop och kör:

```sh
docker compose up -d
```

WordPress nås på `http://localhost:8080` (porten kan ändras med `WP_PORT`). MariaDB exponeras inte på en värdport. WordPress-filer och databasdata lagras i separata Docker-volymer. Lokal Playground-data och Docker-data är oberoende.

Ingen produktionsserver, tunnel, DNS, TLS eller extern betalning är konfigurerad.

## Ansvar

Temat ansvarar för presentationen. Pluginet är en tom grund för framtida BagPicker-funktionalitet. WooCommerce hanterar produkter, priser, lager, varukorg, kassa och ordrar.

## AI-stöd

AI användes i denna fas som hjälp med Playground- och WooCommerce-konfiguration, minimal tema- och plugingrund samt verifiering. Projektbeslut och slutlig granskning ligger hos studenten.
