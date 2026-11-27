# BagPicker demo catalog

## Status

`research-candidates.json` remains the unchanged source/staging dataset. `products.json` is the reusable import dataset: 181 candidate club models plus 15 documented golf bag models, with internal SKU, source-linked specifications, simulated SEK prices and stock, WooCommerce attributes, BagPicker metadata and limited demonstration variations. It contains 196 parent products and 293 variations.

The store is an educational demonstration. Retailer availability is not required. Prices, stock and purchasing are simulated and must not be presented as verified retailer information. Import products once into each WordPress environment; then use WooCommerce Admin to maintain them. No external product API is needed at runtime.

Pricing uses source MSRP only as relative positioning, applies category-specific multipliers and age reductions, rounds to retail-style amounts, and clamps to the category ranges in `products.json`. Prices are generated demo values, not currency conversions or market observations. Stock is deterministic for reproducibility; most products are in stock and a small subset are out of stock.

Variations use a limited selection of nominal lofts or documented iron positions. SKUs are BagPicker identifiers, not manufacturer part numbers. Iron variations are demo set compositions assembled from documented per-club specifications, not claims about authentic retail packages. Swing speed ranges, carry predictions and fitting estimates are excluded.

## Source and license

Golf Equipment Database by GolferX, Inc.
Website: https://golfequipmentdatabase.com/
Pinned snapshot: https://github.com/golferx/golf-equipment-database/tree/aa29809272b02ba7688153960347fd0e5d744a38
License: Creative Commons Attribution-ShareAlike 4.0 International: https://creativecommons.org/licenses/by-sa/4.0/

This file adapts selected records from the source and adds BagPicker staging fields. The adapted dataset is made available under CC BY-SA 4.0. Attribution: “Golf Equipment Database by GolferX, Inc. (https://golferx.io), licensed CC BY-SA 4.0.” Changes: selected six club categories, normalized category slugs, retained source records, and added import-readiness and unknown-value fields.

The pinned snapshot is dated 2026-06-30 and does not contain per-field source URLs or verification status, although the current website describes per-field provenance. It cannot establish current new-product availability, exact purchasable variations, Swedish prices, SKUs, official product URLs, or image reuse permission by itself.

The live export endpoint was also inspected on 2026-11-27. Its metadata reports 337 records (232 club models in the six relevant categories), while the current dataset page reports 377 records across 11 categories. The live export is not merged into this file: it is unpinned, its reported total does not match the page, and its exported club records also omit per-field citations and verification states. The exact pinned snapshot keeps this candidate set reproducible.

## Supplementary sources reviewed

- GolfClubAPI (https://golfclubapi.com/docs) advertises a public API without a key and asks for attribution. Its documentation does not provide a formal license text or bulk redistribution terms, and its catalog includes historical equipment. Not incorporated.
- GolfData (https://golfdata.co/license/, https://golfdata.co/terms/, https://golfdata.co/docs/) allows certain published index data under CC BY 4.0 and describes keyless API access, but prohibits redistributing bulk API records as another dataset. Its prices are observations, not retailer guarantees, and are not specifically Swedish. Not incorporated.
- iFroth Golf (https://ifrothgolf.com/data) states that its gear data is CC BY 4.0 and the endpoint needs no key. Its page advertises approximate GBP/USD/AUD prices and retailer availability. The API returned HTTP 402 “DEPLOYMENT_DISABLED” when accessed on 2026-11-27, so no records were incorporated.
- Channel3 (https://channel3.ai/developers) advertises product offers, API keys, and sales commissions. A clear open-data redistribution license was not found on the developer page. Not incorporated; no key or paid account created.
- Manufacturer product images were not included because reuse permission was not established. The catalog instead uses three clearly identified CC0 / CC BY category placeholders described below.

## Product and image sources

Bag models are selected from official [Titleist](https://www.titleist.com/golf-bag-selector/en/app.html?sendResult=true) and [PING](https://ping.com/en-us/shop/bags?page=1) catalogues. Product facts and types are linked on each product record. Prices and stock are simulated.

No suitable reuse-cleared photos of exact catalog models were found. The three Media Library assets are category placeholders, not product photos: [Golf-driver 1.jpg](https://commons.wikimedia.org/wiki/File:Golf-driver_1.jpg) by Skitterphoto (CC0), [Golf clubs.jpg](https://commons.wikimedia.org/wiki/File:Golf_clubs.jpg) by post406 / Jeff Egnaczyk (CC BY 2.0), and [Golf bag and clubs.jpg](https://commons.wikimedia.org/wiki/File:Golf_bag_and_clubs.jpg) by Alejandrocuadro (CC0). Product alt text and attachment descriptions identify the images as illustrative placeholders. The importer downloads these fixed files during import and records author, license and source on each attachment. It does not request images during normal operation.

Genuine model-specific images obtained: 0. Additional gallery images: 0. Products assigned placeholders: 196. No product-specific image without established reuse rights was included.

## Import

`import.php` uses WordPress APIs and WooCommerce CRUD. In Docker, the `catalog/` directory is mounted read-only inside the plugin; run the PHP command in the project README to invoke `bagpicker_import_demo_catalog()` with WordPress bootstrapped. The importer matches parents and variations by stable SKU, reuses the seven product categories and six global attributes, creates missing attribute/tag terms, saves BagPicker metadata, and downloads and assigns the licensed category images. Its function accepts a category slug to keep local Playground requests small. Reruns update matching products and media attachments rather than creating duplicates. It does not reset or write directly to the database.
`research-candidates.json` is preserved for attribution and provenance. The source snapshot lacks field-level citations; product descriptions disclose this limitation. Classifications are only populated from source fields that map clearly to approved BagPicker values; optional fields otherwise remain unset. Normal catalog editing remains in WooCommerce Admin.
