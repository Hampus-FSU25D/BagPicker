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

No reuse-cleared photos of exact catalog models were found. Manufacturer media is not automatically reusable: [Titleist's media center](https://mediacenter.titleist.com/en-US/about/) limits its assets to editorial use; [PING's terms](https://ping.com/en-us/legal/terms-of-use) restrict copying, distribution and transfer of its site content; and [Callaway's terms](https://prodpwa.callawaygolf.com/legal) reserve site content for personal, non-commercial use unless it gives written permission. Searches of Wikimedia Commons found some exact photographs of older golf models, but none matched products in this catalog. No manufacturer feed or written image permission is available in this project.

The image manifest reuses three existing Commons files: [Golf-driver 1.jpg](https://commons.wikimedia.org/wiki/File:Golf-driver_1.jpg) by Skitterphoto (CC0), [Golf clubs.jpg](https://commons.wikimedia.org/wiki/File:Golf_clubs.jpg) by post406 / Jeff Egnaczyk (CC BY 2.0), and [Golf bag and clubs.jpg](https://commons.wikimedia.org/wiki/File:Golf_bag_and_clubs.jpg) by Alejandrocuadro (CC0). A [Titleist 975D driver photo](https://commons.wikimedia.org/wiki/File:975D_Driver_by_Terry_McCabe.jpg) by Lovethepirk (CC BY-SA 3.0) depicts an older model and is used only as an illustrative Titleist driver image. Other representative images come from Pexels under its [free photo license](https://www.pexels.com/license/) and a Rawpixel page that marks its image CC0. Each source, creator, license, category, matching level, modification status and attribution note is in `images.json`.

No photo depicts an exact catalog model or its product family. Two photos match a brand and category (Titleist driver and TaylorMade irons). Generic photos cover drivers, iron sets, wedges, putters and bags. The search did not produce suitable fairway wood or hybrid images, so those 49 products retain the neutral “Produktbild saknas” placeholder. Of 196 products, 147 have a representative photograph and 49 use the placeholder. Product pages disclose each representative photo as “Illustrationsbild – produktens utseende kan avvika.” and link to its source and license. Pexels permits use on e-commerce sites; those photos are downloaded into WordPress Media Library during import and are not included as repository assets.

`images.json` is an SKU-indexed image manifest. The image-only importer downloads remote assets into the Media Library, validates image formats, records SHA-256 and license metadata, and sets alt text and matching-level metadata. It removes only the obsolete image-credit paragraph from existing product descriptions; all other description content, specifications, prices, inventory, variations, SKUs, categories and BagPicker recommendation metadata are preserved. Existing media is retained. Repeated execution reuses existing source files and equivalent hashes. For an existing Docker environment, run:

```sh
docker compose exec wordpress php -r 'require "/var/www/html/wp-load.php"; require "/var/www/html/wp-content/plugins/bagpicker/catalog/import.php"; $result = bagpicker_update_catalog_images(); echo wp_json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);'
```

Attribution is shown below each product image and stored on its Media Library attachment. The image updater removes old category-photo credits from descriptions so changed images do not leave stale attributions.

## Import

`import.php` uses WordPress APIs and WooCommerce CRUD. In Docker, the `catalog/` directory is mounted read-only inside the plugin; run the PHP command in the project README to invoke `bagpicker_import_demo_catalog()` with WordPress bootstrapped. The full importer matches parents and variations by stable SKU, reuses the seven product categories and six global attributes, creates missing attribute/tag terms and applies the image manifest. The image-only function, `bagpicker_update_catalog_images()`, lets the already imported catalog receive image assignments without updating other product fields. Both are idempotent and use WooCommerce CRUD; neither resets nor writes directly to the database.
`research-candidates.json` is preserved for attribution and provenance. The source snapshot lacks field-level citations; product descriptions disclose this limitation. Classifications are only populated from source fields that map clearly to approved BagPicker values; optional fields otherwise remain unset. Normal catalog editing remains in WooCommerce Admin.
