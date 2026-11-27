# BagPicker catalog research candidates

## Status

research-candidates.json is a research staging file, not a WooCommerce import file. It contains 181 distinct source records across six club categories from the pinned Golf Equipment Database snapshot. All are marked research_candidate and import_ready: false. Two brand/model names recur across categories (Srixon ZX5 Mk II and ZX7 Mk II), representing different club types.

The source records preserve model, brand, year, category, and source specifications. Unknown facts remain null or unknown. No purchasable variation is generated from a Cartesian combination of loft, handedness, flex, wedge configuration, or iron position. The source's loft and iron-position details remain under source_record until checked against actual retail offers.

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
- Callaway Media Europe (https://callawaymedia.com/europe/), Titleist Media Center (https://mediacenter.titleist.com/en-US/assets/), and TaylorMade/PING websites were checked for image sources. Access to an asset library does not establish reuse permission. TaylorMade's terms prohibit copying or distributing website materials without prior written consent; PING's terms also restrict reproducing and distributing content. No images were downloaded or included.

## Required enrichment before import

For each candidate, verify the current manufacturer model and official specification URL, new-product availability from a Swedish retailer, a stable internal WooCommerce SKU, SEK price and observation date, and exact purchasable variations. Record an image URL and usage permission only when established. Do not promote a candidate to import_ready until required facts and category-specific metadata are checked.

For iron sets, keep per-iron source specifications separate from an actual purchasable set composition. For every club, verify each option combination against a real offer; model-level handedness and loft fields are not a purchasable-variant matrix.

_bagpicker_enabled is no for every candidate. Classifications and their sources remain blank pending review against the project research and manufacturer evidence. source_record.msrp is retained only as source data; it is not mapped to a SEK retail price or used as a price.
