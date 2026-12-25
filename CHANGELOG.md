# Changelog

All notable changes to this project are documented in this file, in the [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) format. The project uses [Semantic Versioning](https://semver.org/).

## [1.0.0-beta.3] - 2026-12-25

### Fixed
- Keeping `oppref` in redirects can no longer cause an endless redirect with SEO modules that strip unknown parameters. The SEO Pro whitelist patch is back.
- Amounts use the currency's standard minor unit instead of the shop's display decimals.
- The Conversions API respects cookie consent mode and the customer data setting.
- Orders with a failed, denied or canceled status are no longer sent as conversions.
- `items_added` includes the price of the chosen options.
- Server events are sent after the page is delivered, and failed ones are retried with later orders.

## [1.0.0-beta.2] - 2026-11-30

### Changed
- The `oppref` protection is now universal instead of tied to specific extensions:
  - an OCMOD patch on `Response::redirect()` keeps `oppref` through any server redirect (SEO Pro, other SEO URL modules, language and HTTPS redirects);
  - an inline `<head>` script keeps `oppref` when any script rewrites the address with `history.replaceState`/`pushState`.
- Removed the SEO Pro whitelist and hpmodel patches, which the universal safeguards replace.

## [1.0.0-beta.1] - 2026-11-30

### Added
- OpenAI Measurement Pixel on every page, added as an OpenCart Analytics extension.
- Events: `contents_viewed`, `items_added`, `checkout_started` and `order_created`, with server-side prices in the visitor's currency.
- Hashed customer data (email, phone, customer ID, name) and plain-text location data.
- Cookie consent mode.
- Optional Conversions API `order_created` from the server, deduplicated with the pixel and carrying the stored ad click (`oppref`).
- OCMOD operation that keeps `oppref` in SEO Pro redirects.
